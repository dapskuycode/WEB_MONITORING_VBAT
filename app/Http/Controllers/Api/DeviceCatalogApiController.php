<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use App\Models\DeviceBrand;
use App\Models\DeviceModel;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class DeviceCatalogApiController extends Controller
{
    public function brands(): JsonResponse
    {
        $brands = DeviceBrand::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $popular = $brands->where('is_popular', true)->map(fn (DeviceBrand $b) => [
            'id' => $b->id,
            'name' => $b->name,
            'slug' => $b->slug,
            'logo_url' => $b->logo_url,
        ])->values();

        $all = $brands->map(fn (DeviceBrand $b) => [
            'id' => $b->id,
            'name' => $b->name,
            'slug' => $b->slug,
            'logo_url' => $b->logo_url,
            'is_popular' => (bool) $b->is_popular,
        ])->values();

        return response()->json([
            'success' => true,
            'data' => [
                'popular' => $popular,
                'all' => $all,
            ],
        ]);
    }

    public function modelsByBrand(Request $request, string $slug): JsonResponse
    {
        $brand = DeviceBrand::where('is_active', true)
            ->where(function ($q) use ($slug) {
                $q->where('slug', strtolower($slug))
                    ->orWhereRaw('LOWER(name) = ?', [strtolower($slug)]);
            })
            ->first();

        if (! $brand) {
            return response()->json([
                'success' => false,
                'message' => 'Brand tidak ditemukan.',
            ], 404);
        }

        $query = $brand->models()->where('is_active', true);

        match ($request->string('filter')->toString()) {
            'latest' => $query->where('is_latest', true),
            'has_course' => $query->where('has_course', true),
            'has_sparepart' => $query->where('has_sparepart', true),
            default => null,
        };

        if ($request->filled('q')) {
            $term = addcslashes(mb_substr($request->string('q')->trim()->toString(), 0, 100), '\\%_');
            $query->where(function ($sub) use ($term) {
                $sub->where('model_name', 'like', "%{$term}%")
                    ->orWhere('series_name', 'like', "%{$term}%");
            });
        }

        $models = $query->orderBy('series_name')->orderBy('model_name')->get()
            ->map(fn (DeviceModel $m) => [
                'id' => $m->id,
                'series' => $m->series_name,
                'name' => $m->model_name,
                'has_course' => (bool) $m->has_course,
                'has_sparepart' => (bool) $m->has_sparepart,
                'is_latest' => (bool) $m->is_latest,
            ])->values();

        return response()->json([
            'success' => true,
            'data' => [
                'brand' => [
                    'id' => $brand->id,
                    'name' => $brand->name,
                    'slug' => $brand->slug,
                    'logo_url' => $brand->logo_url,
                ],
                'models' => $models,
            ],
        ]);
    }

    public function storeBrand(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'slug' => ['nullable', 'string', 'max:120', 'unique:device_brands,slug'],
            'logo_url' => ['nullable', 'string', 'max:500', 'url:https'],
            'is_popular' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
        ]);

        $brand = DeviceBrand::create([
            'name' => $validated['name'],
            'slug' => $validated['slug'] ?? Str::slug($validated['name']),
            'logo_url' => $validated['logo_url'] ?? null,
            'is_popular' => (bool) ($validated['is_popular'] ?? false),
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
            'is_active' => true,
        ]);

        AdminAuditLog::create([
            'action' => 'device_brand.created',
            'actor_type' => User::class,
            'actor_id' => $request->user()->id,
            'target_type' => DeviceBrand::class,
            'target_id' => $brand->id,
            'after_state' => $brand->only(['name', 'slug', 'is_popular']),
            'reason' => 'Created by super_admin',
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 255),
        ]);

        return response()->json(['success' => true, 'data' => $brand], 201);
    }

    public function storeModel(Request $request, int $brandId): JsonResponse
    {
        $brand = DeviceBrand::findOrFail($brandId);
        $validated = $request->validate([
            'series_name' => ['required', 'string', 'max:100'],
            'model_name' => ['required', 'string', 'max:160'],
            'has_course' => ['sometimes', 'boolean'],
            'has_sparepart' => ['sometimes', 'boolean'],
            'is_latest' => ['sometimes', 'boolean'],
        ]);

        $model = $brand->models()->create([
            'series_name' => $validated['series_name'],
            'model_name' => $validated['model_name'],
            'has_course' => (bool) ($validated['has_course'] ?? false),
            'has_sparepart' => (bool) ($validated['has_sparepart'] ?? false),
            'is_latest' => (bool) ($validated['is_latest'] ?? false),
            'is_active' => true,
        ]);

        return response()->json(['success' => true, 'data' => $model], 201);
    }
}
