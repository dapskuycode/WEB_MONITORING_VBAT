<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\PaymentAmountMismatchException;
use App\Http\Controllers\Controller;
use App\Models\PaymentTransaction;
use App\Models\WebhookLog;
use App\Services\MidtransService;
use App\Services\PaymentSettlementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;

class WebhookController extends Controller
{
    public function __construct(private MidtransService $midtrans, private PaymentSettlementService $settlement) {}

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
            'payload' => Arr::except($payload, 'signature_key'),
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

            if (! $this->settlement->apply($transaction, $payload)) {
                return $this->alreadyProcessed($webhookLog, $orderId);
            }

            $webhookLog->update([
                'status' => 'processed',
                'processed_at' => now(),
            ]);

            return response()->json(['message' => 'Webhook processed'], 200);

        } catch (PaymentAmountMismatchException $e) {
            $webhookLog->update([
                'status' => 'failed',
                'error_message' => $e->getMessage(),
            ]);

            return response()->json(['error' => 'Amount mismatch'], 422);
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

    private function alreadyProcessed(WebhookLog $webhookLog, string $orderId): JsonResponse
    {
        $webhookLog->update([
            'status' => 'processed',
            'processed_at' => now(),
        ]);
        Log::info('Midtrans webhook replay ignored (already processed)', ['order_id' => $orderId]);

        return response()->json(['message' => 'Already processed'], 200);
    }
}
