<?php

namespace App\Services;

use App\Models\PaymentPackage;
use App\Models\PaymentTransaction;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class MidtransService
{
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
     * Map mobile checkout payment method choice to Midtrans Snap enabled_payments.
     *
     * @return list<string>
     */
    public static function resolveEnabledPayments(?string $method): array
    {
        return match ($method) {
            'va_bca' => ['bca_va'],
            'va_bni' => ['bni_va'],
            'va_bri' => ['bri_va'],
            'va_mandiri' => ['echannel'],
            'qris' => ['other_qris', 'gopay', 'shopeepay'],
            default => [
                'bca_va',
                'bni_va',
                'bri_va',
                'echannel',
                'permata_va',
                'other_va',
                'other_qris',
                'gopay',
                'shopeepay',
            ],
        };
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

        $orderId = 'VBAT-' . now()->format('Ymd') . '-' . strtoupper(Str::random(8));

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
            'enabled_payments' => self::resolveEnabledPayments($paymentMethod),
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
                'finish' => config('app.url') . '/payment/finish',
            ],
        ];

        $response = Http::withBasicAuth($this->serverKey, '')
            ->withHeaders(['Accept' => 'application/json', 'Content-Type' => 'application/json'])
            ->post($this->snapUrl, $payload);

        if ($response->failed()) {
            $transaction->update(['status' => 'failed']);
            throw new \RuntimeException('Midtrans API error: ' . $response->body());
        }

        $data = $response->json();
        $transaction->update(['midtrans_response' => $data]);

        return [
            'transaction_id' => $transaction->id,
            'order_id' => $orderId,
            'amount' => $price,
            'payment_method' => $paymentMethod ?? 'all',
            'snap_token' => $data['token'] ?? null,
            'redirect_url' => $data['redirect_url'] ?? null,
        ];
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

        $hash = hash('sha512', $orderId . $statusCode . $grossAmount . $this->serverKey);
        return hash_equals($hash, $signature);
    }

    /**
     * Get transaction status from Midtrans
     */
    public function getTransactionStatus(string $orderId): array
    {
        $this->ensureServerKey();

        $url = $this->isProduction
            ? "https://api.midtrans.com/v2/{$orderId}/status"
            : "https://api.sandbox.midtrans.com/v2/{$orderId}/status";

        $response = Http::withBasicAuth($this->serverKey, '')
            ->get($url);

        if ($response->failed()) {
            throw new \RuntimeException('Failed to fetch transaction status: ' . $response->body());
        }

        return $response->json();
    }

    private function ensureServerKey(): void
    {
        if ($this->serverKey === '') {
            throw new \RuntimeException('Midtrans server key is not configured (MIDTRANS_SERVER_KEY).');
        }
    }
}
