<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\CampaignLog;
use App\Models\SponsorProduct;
use App\Models\UserWishlist;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TrackerApiController extends Controller
{
    /**
     * Poin 5.2 & 4.6:
     * Endpoint API efisien untuk menyimpan log aktivitas/interaksi
     * (tracker untuk tayangan banner, klik, dan penambahan wishlist).
     */
    public function logInteraction(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'event_type' => 'required|string|in:view,click,wishlist',
            'campaign_id' => 'nullable|integer',
            'product_id' => 'nullable|integer',
            'product_name' => 'nullable|string',
        ]);

        $ip = $request->ip();
        $userAgent = $request->userAgent();

        // Identity only from the token; payload user_id/email are ignored (BUG-015).
        $userId = $request->user('sanctum')?->id;

        // Resolve product
        $product = null;
        if ($validated['event_type'] === 'wishlist') {
            // Same match as toggleWishlist: a guess would wishlist some other product.
            if (! empty($validated['product_id'])) {
                $product = SponsorProduct::where('is_active', true)->find($validated['product_id']);
            } elseif ($request->filled('product_name')) {
                $product = SponsorProduct::where('is_active', true)->where('name', trim($request->input('product_name')))->first();
            }
        } elseif (! empty($validated['product_id'])) {
            $product = SponsorProduct::find($validated['product_id']);
        }
        if (! $product && $validated['event_type'] !== 'wishlist' && $request->filled('product_name')) {
            $pName = trim($request->input('product_name'));
            $product = SponsorProduct::where('name', $pName)
                ->orWhere('name', 'LIKE', '%'.$pName.'%')
                ->first();
            if (! $product && str_contains(strtolower($pName), 'infinix')) {
                $product = SponsorProduct::where('name', 'LIKE', '%Infinix%')->first();
            }
        }

        // 1. Simpan Log Tracker. Apps can send stale ids, so unknown ones are stored as null to satisfy the foreign keys.
        CampaignLog::create([
            'campaign_id' => Campaign::whereKey($validated['campaign_id'] ?? null)->value('id'),
            'sponsor_product_id' => $product?->id ?? SponsorProduct::withTrashed()->whereKey($validated['product_id'] ?? null)->value('id'),
            'user_id' => $userId,
            'event_type' => $validated['event_type'],
            'ip_address' => $ip,
            'user_agent' => $userAgent,
            'created_at' => now(),
        ]);

        // 2. Increment Counter langsung pada Model terkait
        if ($product) {
            if ($validated['event_type'] === 'view') {
                $product->increment('view_count');
            } elseif ($validated['event_type'] === 'click') {
                $product->increment('click_count');
            } elseif ($validated['event_type'] === 'wishlist' && $userId) {
                UserWishlist::firstOrCreate([
                    'user_id' => $userId,
                    'sponsor_product_id' => $product->id,
                ]);
            }
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Interaksi berhasil direkam',
            'product_id' => $product?->id,
            'product_name' => $product?->name,
            'click_count' => $product?->click_count,
        ]);
    }

    /**
     * Poin 2.3:
     * Toggle Wishlist Produk
     */
    public function toggleWishlist(Request $request): JsonResponse
    {
        $userId = $request->user('sanctum')->id;

        // A product that is no longer for sale can still be taken off the list, never put on it.
        $validated = $request->validate([
            'product_id' => ['nullable', 'integer', Rule::exists('sponsor_products', 'id')->where(fn ($q) => $q
                ->where(fn ($q) => $q->where('is_active', true)->whereNull('deleted_at'))
                ->orWhereIn('id', UserWishlist::where('user_id', $userId)->select('sponsor_product_id')))],
            'product_name' => 'nullable|string',
        ]);

        // Old apps send only the name; a partial match would wishlist some other product.
        $product = null;
        if (! empty($validated['product_id'])) {
            $product = SponsorProduct::withTrashed()->whereKey($validated['product_id'])->first();
        } elseif ($request->filled('product_name')) {
            $product = SponsorProduct::where('name', trim($request->input('product_name')))->orderByDesc('is_active')->first();
        }

        $existing = $product ? UserWishlist::where('user_id', $userId)
            ->where('sponsor_product_id', $product->id)
            ->first() : null;

        if (! $product || (! $existing && (! $product->is_active || $product->trashed()))) {
            return response()->json([
                'status' => 'error',
                'message' => 'Produk tidak ditemukan',
            ], 404);
        }

        if ($existing) {
            $existing->delete();
            $isWishlisted = false;
        } else {
            UserWishlist::create([
                'user_id' => $userId,
                'sponsor_product_id' => $product->id,
            ]);
            $isWishlisted = true;

            // Catat ke campaign_logs juga
            CampaignLog::create([
                'sponsor_product_id' => $product->id,
                'user_id' => $userId,
                'event_type' => 'wishlist',
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'created_at' => now(),
            ]);
        }

        return response()->json([
            'status' => 'success',
            'is_wishlisted' => $isWishlisted,
            'product_id' => $product->id,
            'total_wishlists' => UserWishlist::where('sponsor_product_id', $product->id)->count(),
        ]);
    }

    /**
     * Get wishlist items for the authenticated user.
     */
    public function getUserWishlist(Request $request): JsonResponse
    {
        $userId = $request->user('sanctum')->id;

        $wishlists = UserWishlist::with('sponsorProduct.sponsor')
            ->where('user_id', $userId)
            ->whereHas('sponsorProduct', fn ($q) => $q->where('is_active', true))
            ->get();

        $items = $wishlists->map(function ($w) {
            $p = $w->sponsorProduct;
            $image = $p?->image_path;
            if ($image && ! str_starts_with($image, 'http') && ! str_starts_with($image, 'assets/')) {
                $image = url('storage/'.ltrim($image, '/'));
            }
            $logo = $p?->sponsor?->logo_path;
            if ($logo && ! str_starts_with($logo, 'http') && ! str_starts_with($logo, 'assets/')) {
                $logo = url('storage/'.ltrim($logo, '/'));
            }

            return [
                'id' => $p?->id,
                'name' => $p?->name ?? 'Produk Sponsor',
                'price' => 'Rp'.number_format($p?->price ?? 0, 0, ',', '.'),
                'image' => $image ?? '',
                'partner' => $p?->sponsor?->name ?? '',
                'tier' => $p?->sponsor?->tier ?? '',
                'partner_logo' => $logo ?? '',
                'sponsor_logo' => $logo ?? '',
                'link' => $p?->shopee_url ?? ($p?->tokopedia_url ?? ''),
            ];
        });

        return response()->json([
            'status' => 'success',
            'data' => $items,
        ]);
    }
}
