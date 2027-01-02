<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\InfoContent;
use App\Models\RuleConfig;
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

        // % and _ are ordinary characters here, not LIKE wildcards.
        $like = '%'.addcslashes($q, '\\%_').'%';

        $products = SponsorProduct::with('sponsor:id,name,tier,logo_path')
            ->where('is_active', true)
            ->whereHas('sponsor', fn ($s) => $s->where('is_active', true))
            ->where(function ($sub) use ($like) {
                $sub->where('name', 'like', $like)
                    ->orWhere('description', 'like', $like);
            })
            ->limit($limit)
            ->get()
            ->map(function (SponsorProduct $p) {
                $sponsorLogo = $this->resolvePublicUrl($p->sponsor?->logo_path);

                return [
                    'id' => $p->id,
                    'name' => $p->name,
                    'price' => (int) round((float) $p->price),
                    'discount_price' => $p->discount_price ? (int) round((float) $p->discount_price) : null,
                    'image_url' => $this->resolvePublicUrl($p->image_path),
                    'store' => $p->sponsor?->name ?? 'Mitra VBAT',
                    'tier' => $p->sponsor?->tier ?? 'Silver',
                    'partner_logo' => $sponsorLogo,
                    'sponsor_logo' => $sponsorLogo,
                ];
            })->values();

        $courses = Course::published()
            ->where(function ($sub) use ($like) {
                $sub->where('title', 'like', $like)
                    ->orWhere('description', 'like', $like);
            })
            ->limit($limit)
            ->get()
            ->map(fn (Course $c) => [
                'id' => $c->id,
                'title' => $c->title,
                'description' => $c->description,
                'course_type' => $c->type,
            ])->values();

        $partners = Sponsor::query()
            ->where('is_active', true)
            ->where(function ($sub) use ($like) {
                $sub->where('name', 'like', $like)
                    ->orWhere('description', 'like', $like);
            })
            ->limit($limit)
            ->get()
            ->map(function (Sponsor $s) {
                $logo = $this->resolvePublicUrl($s->logo_path);

                return [
                    'id' => $s->id,
                    'name' => $s->name,
                    'tier' => $s->tier,
                    'logo' => $logo,
                    'logo_url' => $logo,
                ];
            })->values();

        $info = InfoContent::published()
            ->where(function ($sub) use ($like) {
                $sub->where('title', 'like', $like)
                    ->orWhere('body', 'like', $like)
                    ->orWhere('category', 'like', $like);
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
            'data' => RuleConfig::setting('popular_searches'),
        ]);
    }

    private function resolvePublicUrl(?string $path): ?string
    {
        if (! $path) {
            return null;
        }
        $trimmed = trim($path);
        if ($trimmed === '') {
            return null;
        }
        if (str_starts_with($trimmed, 'http://') || str_starts_with($trimmed, 'https://') || str_starts_with($trimmed, 'assets/')) {
            return $trimmed;
        }
        if (str_starts_with($trimmed, '/storage/')) {
            return url($trimmed);
        }

        return url('storage/'.ltrim($trimmed, '/'));
    }
}
