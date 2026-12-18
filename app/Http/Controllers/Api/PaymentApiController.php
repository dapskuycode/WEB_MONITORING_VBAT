<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Payment\CreateTransactionRequest;
use App\Models\PaymentPackage;
use App\Models\PaymentTransaction;
use App\Services\MidtransService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PaymentApiController extends Controller
{
    public function __construct(private MidtransService $midtrans) {}

    /**
     * GET /api/v1/payment/packages — Public catalog
     */
    public function packages(): JsonResponse
    {
        $packages = PaymentPackage::where('is_active', true)
            ->orderBy('sort_order')
            ->get(['id', 'code', 'name', 'description', 'price', 'type', 'subscription_months']);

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
        $validated = $request->validated();

        $package = PaymentPackage::where('is_active', true)
            ->find($validated['package_id']);

        if (! $package) {
            return response()->json([
                'success' => false,
                'error' => ['code' => 'PACKAGE_INACTIVE'],
                'message' => 'Paket belajar sedang tidak aktif.',
            ], 422);
        }

        try {
            $result = $this->midtrans->createTransaction(
                $request->user(),
                $package,
                $validated['payment_method'] ?? 'all',
            );

            return response()->json([
                'success' => true,
                'message' => 'Transaksi pembayaran berhasil dibuat.',
                'data' => $result,
            ], 201);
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

        return response()->json([
            'success' => true,
            'data' => $transaction,
        ]);
    }
}
