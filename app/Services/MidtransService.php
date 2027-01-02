<?php

namespace App\Services;

use App\Models\PaymentPackage;
use App\Models\PaymentTransaction;
use App\Models\User;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class MidtransService
{
    // Always all of them: an open order is returned again, so it must not be tied to one bank.
    private const ENABLED_PAYMENTS = ['bca_va', 'bni_va', 'bri_va', 'echannel', 'permata_va', 'other_va', 'other_qris', 'gopay', 'shopeepay'];

    private string $serverKey;

    private string $clientKey;

    private string $snapUrl;

    private bool $isProduction;

    public function __construct()
    {
        // No fallback key: an unset key must fail closed, never sign with a value known from the repo.
        $this->serverKey = (string) config('services.midtrans.server_key');
        $this->clientKey = (string) config('services.midtrans.client_key');
        $this->isProduction = (bool) (config('services.midtrans.is_production') ?? false);
        $this->snapUrl = $this->isProduction
            ? 'https://app.midtrans.com/snap/v1/transactions'
            : 'https://app.sandbox.midtrans.com/snap/v1/transactions';
    }

    /**
     * At most one payable order per buyer and package: an open order is returned again, or cancelled at
     * Midtrans before a new one is created.
     *
     * @return array{created: bool, order: array<string, mixed>}
     *
     * @throws \RuntimeException when Midtrans cannot create or cancel; an existing order then stays as it was
     */
    public function checkout(User $user, PaymentPackage $package, ?string $paymentMethod, bool $replacePending): array
    {
        $this->ensureServerKey();

        try {
            // A cache lock, not a row lock: it spans calls to Midtrans, and a settlement must not wait for those.
            return Cache::lock("payment-checkout:{$user->id}", 60)->block(15, function () use ($user, $package, $paymentMethod, $replacePending) {
                $price = app(AccessRuleService::class)->bestPrice($user, $package)['price'];
                $open = PaymentTransaction::where('user_id', $user->id)->where('payment_package_id', $package->id)
                    ->where('status', 'pending')->where('created_at', '>', now()->subHours(24))->latest('id')->get();

                foreach ($open as $order) {
                    $hasLink = isset($order->midtrans_response['redirect_url']);
                    if ($hasLink && ! $replacePending && (int) $order->amount === $price) {
                        return ['created' => false, 'order' => [...$this->orderData($order), 'package_price' => $price]];
                    }
                    if ($this->cancel($order)) {
                        continue;
                    }
                    if ($hasLink) {
                        // No method chosen yet: Midtrans cannot cancel it, and its link can still be paid.
                        return ['created' => false, 'order' => [...$this->orderData($order), 'package_price' => $price]];
                    }
                    PaymentTransaction::whereKey($order->id)->where('status', 'pending')->update(['status' => 'failed']); // nobody ever got a link
                }

                return ['created' => true, 'order' => [...$this->createTransaction($user, $package, $paymentMethod), 'package_price' => $price]];
            });
        } catch (LockTimeoutException) {
            throw new \RuntimeException('Another checkout of this buyer is still running');
        }
    }

    /**
     * Create Midtrans Snap transaction (supports Virtual Account & QRIS)
     */
    public function createTransaction(
        User $user,
        PaymentPackage $package,
        ?string $paymentMethod = null,
    ): array {
        $this->ensureServerKey();

        $orderId = 'VBAT-'.now()->format('Ymd').'-'.strtoupper(Str::random(8));

        // Harga dihitung di server dari paket dan aturan promo, tidak pernah dari klien.
        $price = app(AccessRuleService::class)->bestPrice($user, $package)['price'];

        // Create pending transaction record (amount ALWAYS taken from DB package)
        $transaction = PaymentTransaction::create([
            'user_id' => $user->id,
            'payment_package_id' => $package->id,
            'external_reference' => $orderId,
            'amount' => $price,
            'package_snapshot' => $package->terms(),
            'payment_method' => $paymentMethod ?? 'all',
            'status' => 'pending',
        ]);

        $payload = [
            'transaction_details' => [
                'order_id' => $orderId,
                'gross_amount' => $price,
            ],
            'enabled_payments' => self::ENABLED_PAYMENTS,
            'customer_details' => [
                'first_name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone ?? '',
            ],
            'item_details' => [[
                'id' => $package->code,
                'price' => $price,
                'quantity' => 1,
                'name' => $package->name,
            ]],
            'callbacks' => [
                'finish' => config('app.url').'/payment/finish',
                // Without this a failed or expired payment ends on the merchant default page (example.com).
                'error' => config('app.url').'/payment/finish',
            ],
        ];

        try {
            $response = Http::withBasicAuth($this->serverKey, '')
                ->withHeaders([
                    'Accept' => 'application/json',
                    'Content-Type' => 'application/json',
                    // Per-order webhook URL, so payments settle at once without a dashboard setting.
                    'X-Override-Notification' => (string) (config('services.midtrans.notification_url') ?: rtrim((string) config('app.url'), '/').'/api/v1/webhooks/midtrans'),
                ])
                ->post($this->snapUrl, $payload);
        } catch (ConnectionException) {
            $transaction->update(['status' => 'failed']);
            throw new \RuntimeException('Midtrans is unreachable');
        }

        if ($response->failed()) {
            $transaction->update(['status' => 'failed']);
            throw new \RuntimeException('Midtrans API error: HTTP '.$response->status());
        }

        $data = $response->json();
        $transaction->update(['midtrans_response' => $data]);

        return $this->orderData($transaction);
    }

    /** @return array<string, mixed> */
    private function orderData(PaymentTransaction $transaction): array
    {
        return [
            'transaction_id' => $transaction->id,
            'order_id' => $transaction->external_reference,
            'amount' => (int) $transaction->amount,
            'payment_method' => $transaction->payment_method,
            'snap_token' => $transaction->midtrans_response['token'] ?? null,
            'redirect_url' => $transaction->midtrans_response['redirect_url'] ?? null,
        ];
    }

    /** @return bool false when Midtrans does not know the order, because no payment method was chosen yet */
    private function cancel(PaymentTransaction $transaction): bool
    {
        $payload = $this->callApi('POST', $transaction->external_reference, 'cancel');
        $code = (string) ($payload['status_code'] ?? '');
        if ($code === '404') {
            return false;
        }
        if ($code !== '200') {
            throw new \RuntimeException('Midtrans did not cancel the order: status code '.$code);
        }

        app(PaymentSettlementService::class)->apply($transaction, [...$payload, 'transaction_status' => 'cancel', 'gross_amount' => $transaction->amount]);
        if ($transaction->refresh()->status !== 'cancelled') {
            throw new \RuntimeException('The order changed while it was being cancelled');
        }

        return true;
    }

    /**
     * Verify webhook signature
     */
    public function verifySignature(string $orderId, string $statusCode, string $grossAmount, string $signature): bool
    {
        if ($this->serverKey === '') {
            Log::error('Midtrans server key is not configured; webhook signature rejected', ['order_id' => $orderId]);

            return false;
        }

        $hash = hash('sha512', $orderId.$statusCode.$grossAmount.$this->serverKey);

        return hash_equals($hash, $signature);
    }

    /**
     * Bring a transaction up to date with Midtrans, e.g. after a missed webhook.
     *
     * @throws \RuntimeException when Midtrans gives no usable answer; the transaction is then left as it was
     */
    public function sync(PaymentTransaction $transaction): PaymentTransaction
    {
        $payload = $this->getTransactionStatus($transaction->external_reference);

        if ((string) ($payload['status_code'] ?? '') === '404') {
            // Midtrans only knows an order once a payment method is chosen, and a Snap link lives 24 hours.
            if ($transaction->created_at?->lessThan(now()->subHours(25))) {
                PaymentTransaction::whereKey($transaction->id)->where('status', 'pending')->update(['status' => 'expired']);
            }
        } elseif (! isset($payload['transaction_status'])) {
            throw new \RuntimeException('Midtrans returned no transaction status');
        } else {
            app(PaymentSettlementService::class)->apply($transaction, $payload);
        }

        return $transaction->refresh();
    }

    /**
     * Get transaction status from Midtrans; status_code is '404' for an order it does not know.
     */
    public function getTransactionStatus(string $orderId): array
    {
        return $this->callApi('GET', $orderId, 'status');
    }

    /** @return array<string, mixed> */
    private function callApi(string $method, string $orderId, string $action): array
    {
        $this->ensureServerKey();

        $host = $this->isProduction ? 'https://api.midtrans.com' : 'https://api.sandbox.midtrans.com';

        try {
            $response = Http::withBasicAuth($this->serverKey, '')->acceptJson()->timeout(10)->send($method, "{$host}/v2/{$orderId}/{$action}");
        } catch (ConnectionException) {
            throw new \RuntimeException('Midtrans is unreachable');
        }

        if ($response->notFound()) {
            return ['status_code' => '404'];
        }
        if ($response->failed()) {
            throw new \RuntimeException("Midtrans {$action} failed: HTTP ".$response->status());
        }

        return (array) $response->json();
    }

    private function ensureServerKey(): void
    {
        if ($this->serverKey === '') {
            throw new \RuntimeException('Midtrans server key is not configured (MIDTRANS_SERVER_KEY).');
        }
    }
}
