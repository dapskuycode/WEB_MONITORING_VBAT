<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Payment\CreateTransactionRequest;
use App\Models\Entitlement;
use App\Models\PaymentPackage;
use App\Models\PaymentTransaction;
use App\Models\RuleConfig;
use App\Models\User;
use App\Services\AccessRuleService;
use App\Services\MidtransService;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class PaymentApiController extends Controller
{
    public function __construct(private MidtransService $midtrans) {}

    /**
     * GET /api/v1/payment/packages — Public catalog
     */
    public function packages(Request $request, AccessRuleService $rules): JsonResponse
    {
        $user = $request->user('sanctum');
        $packages = PaymentPackage::where('is_active', true)
            ->orderBy('sort_order')
            ->get()
            ->filter(fn (PaymentPackage $package) => ! $package->isRenewalOnly() || ($user && $this->hadAccess($user, $package)))
            ->values()
            ->map(function (PaymentPackage $package) use ($user, $rules) {
                $data = $package->only(['id', 'code', 'name', 'description', 'price', 'type', 'subscription_months', 'original_price', 'access_days']);
                $data['course_types'] = $package->courseTypes();
                $data['renewal_only'] = $package->isRenewalOnly();
                if ($user) {
                    $data['final_price'] = $rules->bestPrice($user, $package)['price'];
                }

                return $data;
            });

        return response()->json([
            'success' => true,
            'data' => $packages,
        ]);
    }

    /**
     * POST /api/v1/payment/transactions — Create Midtrans Snap transaction (VA & QRIS)
     */
    public function createTransaction(CreateTransactionRequest $request): JsonResponse
    {
        if (! RuleConfig::setting('payments_enabled')) {
            return response()->json([
                'success' => false,
                'error' => ['code' => 'PAYMENTS_DISABLED'],
                'message' => 'Pembayaran di aplikasi sedang dinonaktifkan. Silakan hubungi admin.',
            ], 503);
        }

        $validated = $request->validated();
        $package = PaymentPackage::where('is_active', true)
            ->whereKey($validated['package_id'])
            ->first();

        if (! $package) {
            return response()->json([
                'success' => false,
                'error' => ['code' => 'PACKAGE_INACTIVE'],
                'message' => 'Paket belajar sedang tidak aktif.',
            ], 422);
        }

        if ($package->isRenewalOnly() && ! $this->hadAccess($request->user(), $package)) {
            return response()->json([
                'success' => false,
                'error' => ['code' => 'RENEWAL_NOT_ELIGIBLE'],
                'message' => 'Paket perpanjangan hanya untuk alumni atau pemilik akses berjangka untuk semua kelas di paket ini.',
            ], 422);
        }

        if ($this->ownsForever($request->user(), $package)) {
            return response()->json([
                'success' => false,
                'error' => ['code' => 'PACKAGE_ALREADY_OWNED'],
                'message' => 'Anda sudah memiliki akses selamanya untuk semua kelas di paket ini.',
            ], 422);
        }

        try {
            $result = $this->midtrans->checkout(
                $request->user(),
                $package,
                $validated['payment_method'] ?? 'all',
                $request->boolean('replace_pending'),
            );

            return response()->json([
                'success' => true,
                'message' => $result['created'] ? 'Transaksi pembayaran berhasil dibuat.' : 'Transaksi yang belum dibayar masih bisa dilanjutkan.',
                'data' => $result['order'],
            ], $result['created'] ? 201 : 200);
        } catch (\RuntimeException $e) {
            return response()->json([
                'success' => false,
                'error' => ['code' => 'PAYMENT_GATEWAY_UNAVAILABLE'],
                'message' => 'Layanan pembayaran sedang tidak tersedia. Silakan coba beberapa saat lagi.',
            ], 503);
        }
    }

    /**
     * GET /api/v1/payment/transactions — User transaction history (auth required)
     */
    public function transactions(Request $request): JsonResponse
    {
        $transactions = PaymentTransaction::with('package:id,code,name')
            ->where('user_id', Auth::id())
            ->latest()
            ->paginate(20);

        return response()->json($transactions);
    }

    /**
     * GET /api/v1/payment/transactions/{id} — Get single transaction detail (ownership enforced)
     */
    public function transactionDetail(int $id): JsonResponse
    {
        $transaction = PaymentTransaction::with('package')
            ->where('user_id', Auth::id())
            ->findOrFail($id);

        if ($transaction->status === 'pending' && $transaction->updated_at?->lessThan(now()->subSeconds(10))) {
            $transaction->touch(); // before the call, so polling clients do not queue up behind a slow gateway
            try {
                $transaction = $this->midtrans->sync($transaction);
            } catch (\Throwable $e) {
                Log::warning('Midtrans sync failed', ['order_id' => $transaction->external_reference, 'error' => $e::class]);
            }
        }

        return response()->json([
            'success' => true,
            'data' => $transaction,
        ]);
    }

    /** Akses gratis yang menawarkan perpanjangan, atau akses berjangka (aktif maupun habis) untuk setiap kelas di paket. */
    private function hadAccess(User $user, PaymentPackage $package): bool
    {
        $types = $package->courseTypes();
        $rules = app(AccessRuleService::class);

        $classes = array_diff($types, [Entitlement::PACKAGE_PREMIUM]) ?: $types;
        if ($classes !== [] && array_filter($classes, fn (string $type) => ! $rules->renewalEligible($user, $type)) === []) {
            return true;
        }

        return $this->holdsEvery(
            array_diff($types, [Entitlement::PACKAGE_PREMIUM]),
            $user->entitlements()->where('status', '!=', Entitlement::STATUS_REVOKED)->whereNotNull('expires_at'),
        );
    }

    /** Membeli lagi tidak menambah apa pun: setiap kelas di paket sudah dimiliki tanpa batas waktu. */
    private function ownsForever(User $user, PaymentPackage $package): bool
    {
        $types = $package->courseTypes();

        return $this->holdsEvery(
            array_diff($types, [Entitlement::PACKAGE_PREMIUM]) ?: $types,
            $user->entitlements()->active()->whereNull('expires_at'),
        );
    }

    /**
     * @param  array<string>  $types
     * @param  HasMany<Entitlement, User>  $entitlements
     */
    private function holdsEvery(array $types, HasMany $entitlements): bool
    {
        $held = $entitlements->pluck('package_type')->all();
        if (in_array(Entitlement::PACKAGE_BUNDLING, $held, true)) {
            array_push($held, Entitlement::PACKAGE_ANDROID, Entitlement::PACKAGE_IPHONE);
        }

        return $types !== [] && array_diff($types, $held) === [];
    }
}
