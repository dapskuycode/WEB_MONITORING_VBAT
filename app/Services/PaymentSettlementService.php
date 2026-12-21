<?php

namespace App\Services;

use App\Exceptions\PaymentAmountMismatchException;
use App\Models\Entitlement;
use App\Models\PaymentTransaction;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Applies a Midtrans status to a transaction and grants or revokes what was bought.
 */
class PaymentSettlementService
{
    public function __construct(private AccessRuleService $rules, private LmsNotificationService $notifications) {}

    /**
     * The caller must have authenticated the payload (webhook signature or Midtrans status API).
     *
     * @param  array<string, mixed>  $payload
     * @return bool false when the transition is ignored
     *
     * @throws PaymentAmountMismatchException
     */
    public function apply(PaymentTransaction $transaction, array $payload): bool
    {
        // The signature does not cover transaction_status, so a "paid" that contradicts its own status code is not trusted.
        if (in_array($payload['transaction_status'] ?? '', ['settlement', 'capture'], true) && (string) ($payload['status_code'] ?? '') !== '200') {
            Log::warning('Midtrans payment status without status code 200 ignored', ['order_id' => $transaction->external_reference]);

            return false;
        }

        return DB::transaction(function () use ($transaction, $payload) {
            // Serialize concurrent notifications for one order and decide on the locked row only:
            // a notification committed meanwhile (e.g. a refund) must not be overwritten.
            $transaction = PaymentTransaction::whereKey($transaction->id)->lockForUpdate()->firstOrFail();
            $incoming = (string) ($payload['transaction_status'] ?? '');
            if ($this->isIgnoredTransition($transaction->status, $incoming)) {
                return false;
            }
            if ((int) round((float) ($payload['gross_amount'] ?? 0)) !== (int) $transaction->amount) {
                Log::error('Midtrans amount does not match the transaction', [
                    'order_id' => $transaction->external_reference,
                    'expected' => $transaction->amount,
                    'received' => $payload['gross_amount'] ?? null,
                ]);

                throw new PaymentAmountMismatchException('Amount mismatch');
            }

            $oldStatus = $transaction->status;
            match ($incoming) {
                'capture' => ($payload['fraud_status'] ?? 'accept') === 'accept' ? $this->settle($transaction, $payload) : null,
                'settlement' => $this->settle($transaction, $payload),
                'pending' => $transaction->update(['status' => 'pending']),
                'deny', 'cancel' => $transaction->update(['status' => 'cancelled', 'cancelled_at' => now()]),
                'expire' => $transaction->update(['status' => 'expired']),
                'refund', 'chargeback' => $this->refund($transaction),
                default => null,
            };

            // Merge: the Snap redirect_url stays available to resume the payment. The signature is dropped
            // because clients can read this field and it would let them sign a forged notification.
            $transaction->update(['midtrans_response' => [
                ...($transaction->midtrans_response ?? []),
                ...Arr::except($payload, 'signature_key'),
            ]]);

            Log::info('Midtrans status applied', [
                'order_id' => $transaction->external_reference,
                'old_status' => $oldStatus,
                'new_status' => $transaction->status,
            ]);

            return true;
        });
    }

    /**
     * Complete a purchase settled before premium and the membership card were part of a settlement.
     *
     * @return bool whether something is (or, without $write, would be) added
     */
    public function backfill(PaymentTransaction $transaction, bool $write): bool
    {
        return DB::transaction(function () use ($transaction, $write) {
            $transaction = PaymentTransaction::whereKey($transaction->id)->lockForUpdate()->firstOrFail();
            if ($transaction->status !== 'settlement') {
                return false;
            }
            $user = $this->lockUser($transaction);
            $grants = $user->entitlements()->where('transaction_reference', $transaction->external_reference)->get();
            $classes = $grants->where('status', '!=', Entitlement::STATUS_REVOKED);
            $class = $classes->firstWhere('expires_at', null) ?? $classes->sortByDesc('expires_at')->first();
            $needsPremium = $class !== null && ! $grants->contains('package_type', Entitlement::PACKAGE_PREMIUM);
            $card = $user->membership;
            $needsCard = $card === null || ($card->status === 'active' && $card->expires_at !== null);

            if ($write && $needsPremium) {
                $this->grant($transaction, Entitlement::PACKAGE_PREMIUM, $class->starts_at, $class->expires_at);
            }
            if ($write && $needsCard) {
                $this->issueCard($user, $transaction);
            }

            return $needsPremium || $needsCard;
        });
    }

    /** Refund is terminal; a settled transaction only accepts a reversal (BUG-031); a closed one is not reopened by a late pending. */
    private function isIgnoredTransition(string $current, string $incoming): bool
    {
        return $current === 'refund'
            || ($current === 'settlement' && ! in_array($incoming, ['refund', 'chargeback', 'partial_refund'], true))
            || ($incoming === 'pending' && in_array($current, ['expired', 'cancelled'], true))
            || ($current === 'cancelled' && in_array($incoming, ['cancel', 'deny'], true)); // keeps the first cancelled_at
    }

    /** @param array<string, mixed> $payload */
    private function settle(PaymentTransaction $transaction, array $payload): void
    {
        $transaction->update([
            'status' => 'settlement',
            'settled_at' => now(),
            'payment_method' => $payload['payment_type'] ?? null,
        ]);

        $user = $this->lockUser($transaction);
        $terms = $transaction->package_snapshot ?? $transaction->package->terms();
        $types = array_values(array_unique([...$terms['course_types'], Entitlement::PACKAGE_PREMIUM]));
        $owned = $user->entitlements()->where('transaction_reference', $transaction->external_reference)->pluck('package_type')->all();

        // All end dates first: the rows created below must not count as remaining time for premium.
        $ends = [];
        foreach (array_diff($types, $owned) as $type) {
            // Premium only gates Hardware Solution, so it lasts as long as the longest class.
            $ends[$type] = $this->expiry($user, $terms, $type === Entitlement::PACKAGE_PREMIUM ? $types : [$type]);
        }
        foreach ($ends as $type => $end) {
            $this->grant($transaction, $type, now(), $end);
        }

        $this->issueCard($user, $transaction);

        $this->notifications->enqueueEvent($user->id, "payment:{$transaction->id}:settled", 'payment_settled', 'Pembayaran berhasil',
            'Akses Anda sudah aktif. Buka aplikasi VBAT untuk melihat detailnya.', '/subscription');
    }

    /**
     * @param  array<string, mixed>  $terms
     * @param  list<string>  $types
     */
    private function expiry(User $user, array $terms, array $types): ?CarbonInterface
    {
        if ($terms['access_days']) {
            // Perpanjangan menambah sisa masa aktif, dari pembelian maupun akses gratis, bukan memotongnya.
            $ends = [now(), Date::parse($user->entitlements()->whereIn('package_type', $types)->active()->max('expires_at') ?? 'now')];
            foreach ($types as $type) {
                $ends[] = $this->rules->freeAccess($user, $type)['expires_at'] ?? now();
            }

            return max($ends)->addDays($terms['access_days']);
        }

        return $terms['type'] === 'subscription' && $terms['subscription_months']
            ? now()->addMonths($terms['subscription_months'])
            : null; // one_time = permanent
    }

    private function grant(PaymentTransaction $transaction, string $type, ?CarbonInterface $start, ?CarbonInterface $end): void
    {
        Entitlement::create([
            'user_id' => $transaction->user_id,
            'package_type' => $type,
            'status' => Entitlement::STATUS_ACTIVE,
            'starts_at' => $start,
            'expires_at' => $end,
            'source' => 'purchase',
            'transaction_reference' => $transaction->external_reference,
        ]);
    }

    private function issueCard(User $user, PaymentTransaction $transaction): void
    {
        MembershipService::createFromPurchase($user, ['purchase_type' => $transaction->package->code]);
    }

    /** Two orders of one buyer may settle at once: serialize them so there is one card and no lost remaining time. */
    private function lockUser(PaymentTransaction $transaction): User
    {
        return User::withTrashed()->whereKey($transaction->user_id)->lockForUpdate()->firstOrFail();
    }

    /** The membership card stays (KTA is permanent, D12). */
    private function refund(PaymentTransaction $transaction): void
    {
        $transaction->update(['status' => 'refund']);

        Entitlement::where('user_id', $transaction->user_id)
            ->where('transaction_reference', $transaction->external_reference)
            ->update(['status' => Entitlement::STATUS_REVOKED]);

        Log::info('Entitlements revoked due to refund', ['transaction_id' => $transaction->id]);
    }
}
