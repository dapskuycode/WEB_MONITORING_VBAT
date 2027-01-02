<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BestDeal;
use App\Models\Sponsor;
use App\Models\SponsorProduct;
use App\Services\ProductPricingService;
use App\Support\ProductLinkRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class SponsorProductApiController extends Controller
{
    /**
     * List products with optional filters.
     *
     * GET /api/v1/products
     */
    public function index(Request $request): JsonResponse
    {
        $query = SponsorProduct::with(['sponsor'])
            ->where('is_active', true)
            ->whereHas('sponsor', fn ($s) => $s->where('is_active', true));

        if ($request->has('sponsor_id')) {
            $query->where('sponsor_id', $request->input('sponsor_id'));
        }

        if ($request->has('search')) {
            $query->where(function ($q) use ($request) {
                $q->where('name', 'like', '%'.addcslashes($request->string('search')->toString(), '\\%_').'%')
                    ->orWhere('description', 'like', '%'.addcslashes($request->string('search')->toString(), '\\%_').'%');
            });
        }

        if ($request->has('min_price')) {
            $query->where('price', '>=', $request->input('min_price'));
        }

        if ($request->has('max_price')) {
            $query->where('price', '<=', $request->input('max_price'));
        }

        if ($request->has('is_featured')) {
            $query->where('is_featured', $request->boolean('is_featured'));
        }

        $perPage = min(max((int) $request->input('per_page', 20), 1), 100);
        $products = $query->orderBy('order')->orderByDesc('created_at')->paginate($perPage);
        $activeEvents = ProductPricingService::activeEvents();

        return response()->json([
            'success' => true,
            'data' => $products->getCollection()
                ->map(fn (SponsorProduct $p) => ProductPricingService::withEventFields($p, $activeEvents))
                ->all(),
            'meta' => [
                'current_page' => $products->currentPage(),
                'last_page' => $products->lastPage(),
                'per_page' => $products->perPage(),
                'total' => $products->total(),
            ],
            'message' => null,
        ]);
    }

    /**
     * Show single product.
     *
     * GET /api/v1/products/{id}
     */
    public function show(int $id): JsonResponse
    {
        $product = SponsorProduct::with(['sponsor'])->findOrFail($id);
        $activeEvents = ProductPricingService::activeEvents();

        $related = SponsorProduct::with(['sponsor'])
            ->where('is_active', true)
            ->where('id', '!=', $product->id)
            ->whereHas('sponsor', fn ($s) => $s->where('is_active', true))
            ->orderByRaw('CASE WHEN sponsor_id = ? THEN 0 ELSE 1 END', [$product->sponsor_id])
            ->orderBy('order')
            ->limit(6)
            ->get()
            ->map(fn (SponsorProduct $p) => ProductPricingService::withEventFields($p, $activeEvents))
            ->all();

        $payload = ProductPricingService::withEventFields($product, $activeEvents);
        $payload['related_products'] = $related;

        return response()->json([
            'success' => true,
            'data' => $payload,
            'meta' => null,
            'message' => null,
        ]);
    }

    /**
     * Create product for a sponsor.
     *
     * POST /api/v1/products
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'sponsor_id' => ['nullable', 'exists:sponsors,id'],
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255', 'unique:sponsor_products'],
            'description' => ['nullable', 'string'],
            'price' => ['required', 'numeric', 'min:0'],
            'discount_price' => ['nullable', 'numeric', 'gt:0', 'lt:price'], // 0 would show "Rp0"; no discount = null (BUG-035)
            'image_path' => ProductLinkRules::image(),
            'shopee_url' => ['nullable', 'string', 'max:500'],
            'tokopedia_url' => ['nullable', 'string', 'max:500'],
            'is_featured' => ['boolean'],
            'order' => ['integer', 'min:0'],
        ]);

        // ─── Ownership resolution (Decision D-009) ───────────────────────
        // sponsor_id is resolved from the authenticated user's sponsor relationship,
        // NOT trusted from the client payload. Super admins may optionally specify
        // a different sponsor_id.
        $user = $request->user();

        if ($user->isSuperAdmin() && isset($validated['sponsor_id'])) {
            $sponsor = Sponsor::findOrFail($validated['sponsor_id']);
        } else {
            $sponsor = $user->sponsor;
            if (! $sponsor) {
                return response()->json([
                    'success' => false,
                    'data' => null,
                    'errors' => ['sponsor' => ['Authenticated user has no associated sponsor account']],
                    'message' => 'Authorization failed',
                ], 403);
            }
        }

        // Enforce domain validation on marketplace URLs (REQ-SF-02)
        $domainErrors = $this->validateMarketplaceUrls($validated);
        if (! empty($domainErrors)) {
            return response()->json([
                'success' => false,
                'data' => null,
                'errors' => $domainErrors,
                'message' => 'Validation failed',
            ], 422);
        }

        // At least one marketplace URL required
        if (empty($validated['shopee_url']) && empty($validated['tokopedia_url'])) {
            return response()->json([
                'success' => false,
                'data' => null,
                'errors' => ['marketplace' => ['At least one marketplace URL (Shopee or Tokopedia) is required']],
                'message' => 'Validation failed',
            ], 422);
        }

        DB::beginTransaction();
        try {
            // SPONSOR-05: Batas Kuota & Aturan Unggah Bulanan
            $maxProducts = $sponsor->getMonthlyProductQuota();
            if ($maxProducts !== null && $sponsor->hasReachedProductQuota()) {
                DB::rollBack();

                return response()->json([
                    'success' => false,
                    'data' => null,
                    'errors' => ['kuota_produk' => ["Batas kuota produk bulanan ({$maxProducts} produk) untuk tier {$sponsor->tier} telah tercapai. Kuota akan di-reset pada tanggal 1 bulan depan, atau hubungi Admin untuk menaikkan tier."]],
                    'message' => "Batas kuota produk bulanan ({$maxProducts} produk) telah tercapai.",
                ], 422);
            }

            // Force sponsor_id from server-resolved sponsor (not client payload)
            $validated['sponsor_id'] = $sponsor->id;

            // Auto-generate slug if not provided
            if (empty($validated['slug'])) {
                $validated['slug'] = \Str::slug($validated['name']);
            }

            $product = SponsorProduct::create($validated);
            DB::commit();

            return response()->json([
                'success' => true,
                'data' => $product->load('sponsor'),
                'meta' => null,
                'message' => 'Product created successfully',
            ], 201);
        } catch (\Throwable $e) {
            DB::rollBack();
            report($e);

            return response()->json([
                'success' => false,
                'data' => null,
                'errors' => ['general' => ['Terjadi kesalahan di server. Silakan coba lagi.']],
                'message' => 'Failed to create product',
            ], 500);
        }
    }

    /**
     * Update product.
     *
     * PUT /api/v1/products/{id}
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $product = SponsorProduct::with('sponsor')->findOrFail($id);

        $this->authorizeProductMutation($request, $product);

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'slug' => ['sometimes', 'string', 'max:255', 'unique:sponsor_products,slug,'.$id],
            'description' => ['nullable', 'string'],
            // A price-only update must stay above the stored discount; a sent discount is checked by its own rule (BUG-012).
            'price' => ['sometimes', 'numeric', 'min:0', function (string $attribute, mixed $value, \Closure $fail) use ($request, $product) {
                if (! $request->exists('discount_price') && $product->discount_price !== null && is_numeric($value) && $value <= $product->discount_price) {
                    $fail('Harga normal harus lebih besar dari harga diskon yang tersimpan.');
                }
            }],
            // Compare with the effective price: the new one if sent, otherwise the stored one (BUG-019).
            'discount_price' => ['nullable', 'numeric', 'gt:0', function (string $attribute, mixed $value, \Closure $fail) use ($request, $product) {
                $price = $request->input('price', $product->price);
                if (is_numeric($price) && $value >= $price) {
                    $fail('Harga diskon harus lebih kecil dari harga normal.');
                }
            }],
            'image_path' => ProductLinkRules::image(),
            'shopee_url' => ['nullable', 'string', 'max:500'],
            'tokopedia_url' => ['nullable', 'string', 'max:500'],
            'is_featured' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'order' => ['sometimes', 'integer', 'min:0'],
        ]);

        $domainErrors = $this->validateMarketplaceUrls($validated);
        if (! empty($domainErrors)) {
            return response()->json([
                'success' => false,
                'data' => null,
                'errors' => $domainErrors,
                'message' => 'Validation failed',
            ], 422);
        }

        DB::beginTransaction();
        try {
            $product->update($validated);
            DB::commit();

            return response()->json([
                'success' => true,
                'data' => $product->fresh()->load('sponsor'),
                'meta' => null,
                'message' => 'Product updated successfully',
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            report($e);

            return response()->json([
                'success' => false,
                'data' => null,
                'errors' => ['general' => ['Terjadi kesalahan di server. Silakan coba lagi.']],
                'message' => 'Failed to update product',
            ], 500);
        }
    }

    /**
     * Soft delete product.
     *
     * DELETE /api/v1/products/{id}
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $product = SponsorProduct::with('sponsor')->findOrFail($id);

        $this->authorizeProductMutation($request, $product);

        DB::beginTransaction();
        try {
            $product->delete();
            DB::commit();

            return response()->json([
                'success' => true,
                'data' => null,
                'meta' => null,
                'message' => 'Product deleted successfully',
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            report($e);

            return response()->json([
                'success' => false,
                'data' => null,
                'errors' => ['general' => ['Terjadi kesalahan di server. Silakan coba lagi.']],
                'message' => 'Failed to delete product',
            ], 500);
        }
    }

    /**
     * Upload product image.
     *
     * POST /api/v1/products/{id}/image
     */
    public function uploadImage(Request $request, int $id): JsonResponse
    {
        $product = SponsorProduct::with('sponsor')->findOrFail($id);

        $this->authorizeProductMutation($request, $product);

        $validated = $request->validate([
            'image' => ['required', 'image', 'mimes:jpeg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp', 'max:2048'],
        ]);

        // store() names the file from its content; the client extension could be .html (BUG-032).
        $path = $validated['image']->store('sponsor/products', 'public');

        $product->update(['image_path' => $path]);

        return response()->json([
            'success' => true,
            'data' => [
                'image_path' => $path,
                'image_url' => Storage::disk('public')->url($path),
            ],
            'meta' => null,
            'message' => 'Image uploaded successfully',
        ]);
    }

    /**
     * Submit product directly to active Best Deal program (SPONSOR-06).
     *
     * POST /api/v1/products/{product}/best-deal
     */
    public function submitToBestDeal(Request $request, SponsorProduct $product): JsonResponse
    {
        $this->authorizeProductMutation($request, $product);

        $sponsor = $product->sponsor;
        if (! $sponsor) {
            return response()->json([
                'success' => false,
                'data' => null,
                'message' => 'Sponsor tidak ditemukan.',
            ], 404);
        }

        if (strtolower($sponsor->tier ?? '') === 'kontribusi') {
            return response()->json([
                'success' => false,
                'data' => null,
                'errors' => ['tier' => ['Tier Kontribusi tidak memiliki slot Best Deal. Silakan hubungi admin untuk upgrade tier.']],
                'message' => 'Tier Kontribusi tidak memiliki slot Best Deal.',
            ], 422);
        }

        $activeBestDeal = BestDeal::active()->first();
        if (! $activeBestDeal) {
            $activeBestDeal = BestDeal::create([
                'title' => 'BEST DEALS VBAT',
                'description' => 'Program promo produk pilihan terbaik dari mitra resmi.',
                'is_active' => true,
                'selection_type' => 'auto',
            ]);
        }

        if ($sponsor->hasReachedBestDealSlots($activeBestDeal, $product)) {
            $message = "Slot Best Deal tier Anda sudah penuh ({$sponsor->getBestDealSlotQuota()} slot).";

            return response()->json([
                'success' => false,
                'data' => null,
                'errors' => ['tier' => [$message]],
                'message' => $message,
            ], 422);
        }

        $tierRank = match (strtolower($sponsor->tier ?? '')) {
            'diamond' => 1,
            'platinum' => 2,
            'gold' => 3,
            'silver' => 4,
            'bronze' => 5,
            default => 6,
        };

        $activeBestDeal->products()->syncWithoutDetaching([
            $product->id => [
                'badge_text' => 'BEST DEAL '.strtoupper($sponsor->tier ?? ''),
                'order' => $tierRank,
            ],
        ]);

        return response()->json([
            'success' => true,
            'data' => [
                'product_id' => $product->id,
                'best_deal_id' => $activeBestDeal->id,
                'badge_text' => 'BEST DEAL '.strtoupper($sponsor->tier ?? ''),
                'order' => $tierRank,
            ],
            'message' => "Produk '{$product->name}' berhasil diajukan dan langsung tayang di Best Deal!",
        ]);
    }

    /**
     * Remove product from active Best Deal program (SPONSOR-06).
     *
     * DELETE /api/v1/products/{product}/best-deal
     */
    public function removeFromBestDeal(Request $request, SponsorProduct $product): JsonResponse
    {
        $this->authorizeProductMutation($request, $product);

        $activeBestDeal = BestDeal::active()->first();
        if ($activeBestDeal) {
            $activeBestDeal->products()->detach($product->id);
        }

        return response()->json([
            'success' => true,
            'data' => null,
            'message' => "Produk '{$product->name}' telah ditarik dari Best Deal.",
        ]);
    }

    /**
     * Ensure the authenticated sponsor user can only mutate their own products.
     * Super admins are allowed to mutate any product.
     */
    private function authorizeProductMutation(Request $request, SponsorProduct $product): void
    {
        $user = $request->user();

        if ($user->isSuperAdmin()) {
            return;
        }

        $sponsor = $user->sponsor;

        if (! $sponsor || $product->sponsor_id !== $sponsor->id) {
            abort(response()->json([
                'success' => false,
                'data' => null,
                'errors' => ['authorization' => ['You are not authorized to manage this product']],
                'message' => 'Authorization failed',
            ], 403));
        }
    }

    /**
     * Validate marketplace URLs are https and belong to allowed domains (Shopee/Tokopedia, BUG-040).
     *
     * @return array<string, list<string>>
     */
    private function validateMarketplaceUrls(array $validated): array
    {
        $errors = [];

        foreach (['shopee_url', 'tokopedia_url'] as $field) {
            if (empty($validated[$field])) {
                continue;
            }

            if (! ProductLinkRules::isMarketplaceUrl($validated[$field])) {
                $errors[$field] = ['The '.str_replace('_', ' ', $field).' must be an https link from shopee.co.id or tokopedia.com'];
            }
        }

        return $errors;
    }
}
