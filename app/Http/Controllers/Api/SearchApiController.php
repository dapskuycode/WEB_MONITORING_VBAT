<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\InfoContent;
use App\Models\Sponsor;
use App\Models\SponsorProduct;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SearchApiController extends Controller
{
    public function search(Request $request): JsonResponse
    {
        $q = mb_substr(trim((string) $request->input('q', '')), 0, 100);
        $limit = min(max((int) $request->input('limit', 12), 1), 30);

        if ($q === '') {
            return response()->json([
                'success' => true,
                'data' => [
                    'products' => [],
                    'courses' => [],
                    'partners' => [],
                    'info' => [],
                ],
            ]);
        }

        $products = SponsorProduct::with('sponsor:id,name,tier')
            ->where('is_active', true)
            ->where(function ($sub) use ($q) {
                $sub->where('name', 'like', "%{$q}%")
                    ->orWhere('description', 'like', "%{$q}%");
            })
            ->limit($limit)
            ->get()
            ->map(fn (SponsorProduct $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'price' => (int) round((float) $p->price),
                'discount_price' => $p->discount_price ? (int) round((float) $p->discount_price) : null,
                'image_url' => $p->image_path,
                'store' => $p->sponsor?->name ?? 'Mitra VBAT',
                'tier' => $p->sponsor?->tier ?? 'Silver',
            ])->values();

        $courses = Course::query()
            ->where(function ($sub) use ($q) {
                $sub->where('title', 'like', "%{$q}%")
                    ->orWhere('description', 'like', "%{$q}%");
            })
            ->limit($limit)
            ->get()
            ->map(fn (Course $c) => [
                'id' => $c->id,
                'title' => $c->title,
                'description' => $c->description,
                'course_type' => $c->course_type ?? 'free',
            ])->values();

        $partners = Sponsor::query()
            ->where('is_active', true)
            ->where(function ($sub) use ($q) {
                $sub->where('name', 'like', "%{$q}%")
                    ->orWhere('description', 'like', "%{$q}%");
            })
            ->limit($limit)
            ->get()
            ->map(fn (Sponsor $s) => [
                'id' => $s->id,
                'name' => $s->name,
                'tier' => $s->tier,
                'logo' => $s->logo_path,
            ])->values();

        $info = InfoContent::published()
            ->where(function ($sub) use ($q) {
                $sub->where('title', 'like', "%{$q}%")
                    ->orWhere('body', 'like', "%{$q}%")
                    ->orWhere('category', 'like', "%{$q}%");
            })
            ->orderByDesc('published_at')
            ->limit($limit)
            ->get()
            ->map(fn (InfoContent $c) => [
                'id' => $c->id,
                'slug' => $c->slug,
                'title' => $c->title,
                'category' => $c->category ?? 'Pengumuman',
                'body' => $c->body,
                'external_url' => $c->external_url,
            ])->values();

        return response()->json([
            'success' => true,
            'data' => [
                'products' => $products,
                'courses' => $courses,
                'partners' => $partners,
                'info' => $info,
            ],
        ]);
    }

    public function popular(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => [
                'LCD iPhone',
                'IC Power',
                'Solder Uap',
                'Skema Android',
                'Baterai Original',
                'Multimeter',
            ],
        ]);
    }
}
