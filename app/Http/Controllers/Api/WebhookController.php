<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Entitlement;
use App\Models\PaymentTransaction;
use App\Models\WebhookLog;
use App\Services\MidtransService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class WebhookController extends Controller
{
    public function __construct(private MidtransService $midtrans) {}

    /**
     * POST /api/webhooks/midtrans — Midtrans payment notification
     */
    public function midtrans(Request $request): JsonResponse
    {
        $payload = $request->all();

        $orderId = $payload['order_id'] ?? '';
        $statusCode = $payload['status_code'] ?? '';
        $grossAmount = $payload['gross_amount'] ?? '';
        $signature = $payload['signature_key'] ?? '';

        // Verify before persisting anything from this public endpoint (BUG-029).
        if (! $this->midtrans->verifySignature($orderId, $statusCode, $grossAmount, $signature)) {
            $externalId = substr((string) $orderId, 0, 255);
            WebhookLog::create([
                'webhook_type' => 'midtrans',
                'external_id' => $externalId,
                'status' => 'failed',
                'payload' => ['order_id' => $externalId],
                'signature_valid' => false,
                'error_message' => 'Invalid signature',
            ]);
            Log::warning('Midtrans webhook signature invalid', ['order_id' => $externalId]);

            return response()->json(['error' => 'Invalid signature'], 400);
        }

        $webhookLog = WebhookLog::create([
            'webhook_type' => 'midtrans',
            'external_id' => $orderId,
            'status' => 'received',
            'payload' => $payload,
            'signature_data' => compact('orderId', 'statusCode', 'grossAmount'),
            'signature_valid' => true,
        ]);

        try {
            // Find transaction
            $transaction = PaymentTransaction::where('external_reference', $orderId)->first();

            if (! $transaction) {
                $webhookLog->update([
                    'status' => 'failed',
                    'error_message' => 'Transaction not found',
                ]);

                return response()->json(['error' => 'Transaction not found'], 404);
            }

            $transactionStatus = $payload['transaction_status'] ?? '';
            $fraudStatus = $payload['fraud_status'] ?? 'accept';

            if ($this->isIgnoredTransition($transaction->status, $transactionStatus)) {
                return $this->alreadyProcessed($webhookLog, $orderId);
            }

            // Process transaction status
            $processed = DB::transaction(function () use ($transaction, $transactionStatus, $fraudStatus, $payload, $webhookLog) {
                // Serialize concurrent notifications for one order, then recheck on the locked row:
                // a notification committed meanwhile (e.g. a refund) must not be overwritten.
                $transaction = PaymentTransaction::whereKey($transaction->id)->lockForUpdate()->firstOrFail();
                if ($this->isIgnoredTransition($transaction->status, $transactionStatus)) {
                    return false;
                }
                $oldStatus = $transaction->status;

                // Map Midtrans status → internal status
                match ($transactionStatus) {
                    'capture' => $fraudStatus === 'accept' ? $this->handleSettlement($transaction, $payload) : null,
                    'settlement' => $this->handleSettlement($transaction, $payload),
                    'pending' => $transaction->update(['status' => 'pending']),
                    'deny', 'cancel' => $transaction->update(['status' => 'cancelled', 'cancelled_at' => now()]),
                    'expire' => $transaction->update(['status' => 'expired']),
                    'refund', 'chargeback' => $this->handleRefund($transaction),
                    default => null,
                };

                $transaction->update(['midtrans_response' => $payload]);

                $webhookLog->update([
                    'status' => 'processed',
                    'processed_at' => now(),
                ]);

                Log::info('Midtrans webhook processed', [
                    'order_id' => $transaction->external_reference,
                    'old_status' => $oldStatus,
                    'new_status' => $transaction->fresh()->status,
                ]);

                return true;
            });

            if (! $processed) {
                return $this->alreadyProcessed($webhookLog, $orderId);
            }

            return response()->json(['message' => 'Webhook processed'], 200);

        } catch (\Exception $e) {
            $webhookLog->update([
                'status' => 'failed',
                'error_message' => $e->getMessage(),
                'retry_count' => $webhookLog->retry_count + 1,
            ]);

            Log::error('Midtrans webhook processing failed', [
                'error' => $e->getMessage(),
                'order_id' => $payload['order_id'] ?? null,
            ]);

            return response()->json(['error' => 'Processing failed'], 500);
        }
    }

    /** Idempotency: refund is terminal; a settled transaction only accepts a reversal (BUG-031). */
    private function isIgnoredTransition(string $current, mixed $incoming): bool
    {
        return $current === 'refund'
            || ($current === 'settlement' && ! in_array($incoming, ['refund', 'chargeback'], true));
    }

    private function alreadyProcessed(WebhookLog $webhookLog, string $orderId): JsonResponse
    {
        $webhookLog->update([
            'status' => 'processed',
            'processed_at' => now(),
        ]);
        Log::info('Midtrans webhook replay ignored (already processed)', ['order_id' => $orderId]);

        return response()->json(['message' => 'Already processed'], 200);
    }

    /**
     * Handle settlement → grant entitlement
     */
    private function handleSettlement(PaymentTransaction $transaction, array $payload): void
    {
        $transaction->update([
            'status' => 'settlement',
            'settled_at' => now(),
            'payment_method' => $payload['payment_type'] ?? null,
        ]);

        // Grant entitlement based on package
        $terms = $transaction->package_snapshot ?? $transaction->package->terms();

        foreach ($terms['course_types'] as $courseType) {
            // Check existing entitlement (avoid duplicate)
            $existing = Entitlement::where('user_id', $transaction->user_id)
                ->where('package_type', $courseType)
                ->where('transaction_reference', $transaction->external_reference)
                ->exists();

            if ($existing) {
                Log::info('Entitlement already exists', [
                    'user_id' => $transaction->user_id,
                    'course_type' => $courseType,
                ]);

                continue;
            }

            $expiresAt = null; // one_time = permanent
            if ($terms['access_days']) {
                // Perpanjangan menambah sisa masa aktif, bukan memotongnya.
                $current = Entitlement::where('user_id', $transaction->user_id)
                    ->where('package_type', $courseType)->active()->max('expires_at');
                $expiresAt = ($current ? Carbon::parse($current) : now())->addDays($terms['access_days']);
            } elseif ($terms['type'] === 'subscription' && $terms['subscription_months']) {
                $expiresAt = now()->addMonths($terms['subscription_months']);
            }

            Entitlement::create([
                'user_id' => $transaction->user_id,
                'package_type' => $courseType,
                'status' => Entitlement::STATUS_ACTIVE,
                'starts_at' => now(),
                'expires_at' => $expiresAt,
                'source' => 'purchase',
                'transaction_reference' => $transaction->external_reference,
            ]);
        }
    }

    /**
     * Handle refund → revoke entitlement
     */
    private function handleRefund(PaymentTransaction $transaction): void
    {
        $transaction->update(['status' => 'refund']);

        // Revoke entitlements created by this transaction
        Entitlement::where('user_id', $transaction->user_id)
            ->where('transaction_reference', $transaction->external_reference)
            ->update(['status' => Entitlement::STATUS_REVOKED]);

        Log::info('Entitlements revoked due to refund', ['transaction_id' => $transaction->id]);
    }
}
