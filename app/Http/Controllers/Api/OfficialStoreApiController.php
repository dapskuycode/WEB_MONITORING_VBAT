<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\OfficialStoreProduct;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OfficialStoreApiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = OfficialStoreProduct::query()->where('is_active', true);

        if ($request->filled('category') && $request->string('category')->toString() !== 'Semua') {
            $query->where('category', $request->string('category')->trim()->toString());
        }

        if ($request->filled('q')) {
            $term = addcslashes(mb_substr($request->string('q')->trim()->toString(), 0, 100), '\\%_');
            $query->where(function ($sub) use ($term) {
                $sub->where('name', 'like', "%{$term}%")
                    ->orWhere('description', 'like', "%{$term}%");
            });
        }

        if ($request->filled('min_price')) {
            $query->where('price', '>=', max(0, (float) $request->input('min_price')));
        }
        if ($request->filled('max_price')) {
            $query->where('price', '<=', max(0, (float) $request->input('max_price')));
        }

        match ($request->string('sort')->toString()) {
            'price_asc' => $query->orderBy('price'),
            'price_desc' => $query->orderByDesc('price'),
            default => $query->orderBy('sort_order')->orderByDesc('id'),
        };

        $items = $query->get()->map(fn (OfficialStoreProduct $p) => [
            'id' => $p->id,
            'slug' => $p->slug,
            'name' => $p->name,
            'category' => $p->category,
            'price' => (int) round((float) $p->price),
            'badge' => $p->badge ?? 'Resmi',
            'description' => $p->description,
            'image_url' => $p->image_url,
            'fulfillment_type' => $p->fulfillment_type,
            'marketplace_url' => $p->marketplace_url,
            'store' => 'VBAT Official',
            'tier' => 'Diamond',
            'ratingInfo' => $p->fulfillment_type === 'in_app_ebook'
                ? 'Baca di aplikasi'
                : 'Beli di marketplace',
        ])->values();

        return response()->json([
            'success' => true,
            'data' => $items,
        ]);
    }
}
