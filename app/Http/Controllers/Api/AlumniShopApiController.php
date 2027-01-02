<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AlumniShop;
use App\Models\City;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AlumniShopApiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = AlumniShop::query()
            ->publicDirectory()
            ->with('user:id,name')
            ->orderByDesc('verified_at');

        if ($request->filled('q')) {
            $term = addcslashes(mb_substr($request->string('q')->trim()->toString(), 0, 100), '\\%_');
            $query->where(function ($sub) use ($term) {
                $sub->where('shop_name', 'like', "%{$term}%")
                    ->orWhere('address', 'like', "%{$term}%")
                    ->orWhere('city_name', 'like', "%{$term}%");
            });
        }

        if ($request->filled('city') && $request->string('city')->toString() !== 'Semua') {
            $city = addcslashes($request->string('city')->trim()->toString(), '\\%_');
            $query->where('city_name', 'like', "%{$city}%");
        }

        $shops = $query->get()->map(fn (AlumniShop $s) => [
            'id' => $s->id,
            'name' => $s->shop_name,
            'owner_name' => $s->user?->name ?? 'Alumni VBAT',
            'address' => $s->address,
            'city' => $s->city_name ?? '',
            'whatsapp' => $s->whatsapp_number,
            'specialties' => $s->specialties ?? [],
            'verified_at' => $s->verified_at?->toISOString(),
        ])->values();

        return response()->json([
            'success' => true,
            'data' => $shops,
        ]);
    }

    public function myShop(Request $request): JsonResponse
    {
        $shop = AlumniShop::where('user_id', $request->user()->id)->first();

        return response()->json([
            'success' => true,
            'data' => $shop ? $this->ownerData($shop) : null,
        ]);
    }

    public function upsertMyShop(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'shop_name' => ['required', 'string', 'min:3', 'max:160'],
            'address' => ['required', 'string', 'min:5', 'max:500'],
            'city_name' => ['nullable', 'string', 'max:120'],
            'province_id' => ['nullable', 'integer', 'exists:provinces,id'],
            'city_id' => ['nullable', 'integer', 'exists:cities,id'],
            'whatsapp_number' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+\-\s]+$/'],
            'specialties' => ['nullable', 'array', 'max:8'],
            'specialties.*' => ['string', 'max:40'],
            'is_public_opt_in' => ['required', 'boolean'],
        ]);

        if (isset($validated['province_id'], $validated['city_id']) && ! City::whereKey($validated['city_id'])->where('province_id', $validated['province_id'])->exists()) {
            throw ValidationException::withMessages(['city_id' => 'Kota/kabupaten tidak termasuk dalam provinsi yang dipilih.']);
        }

        $user = $request->user();
        $existing = AlumniShop::where('user_id', $user->id)->first();

        $needsReview = ! $existing
            || $existing->shop_name !== $validated['shop_name']
            || $existing->address !== $validated['address']
            || $existing->whatsapp_number !== ($validated['whatsapp_number'] ?? null);

        $shop = AlumniShop::updateOrCreate(
            ['user_id' => $user->id],
            [
                'shop_name' => $validated['shop_name'],
                'address' => $validated['address'],
                'city_name' => $validated['city_name'] ?? null,
                'province_id' => $validated['province_id'] ?? null,
                'city_id' => $validated['city_id'] ?? null,
                'whatsapp_number' => $validated['whatsapp_number'] ?? null,
                'specialties' => $validated['specialties'] ?? [],
                'is_public_opt_in' => (bool) $validated['is_public_opt_in'],
                'verification_status' => $needsReview ? 'pending' : $existing->verification_status,
            ]
        );

        return response()->json([
            'success' => true,
            'message' => 'Data konter alumni berhasil disimpan.',
            'data' => $this->ownerData($shop),
        ]);
    }

    /** @return array<string, mixed> */
    private function ownerData(AlumniShop $shop): array
    {
        return [...$shop->toArray(), 'rejection_reason' => $shop->rejectionReason()];
    }

    public function moderate(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in(['approved', 'rejected', 'pending'])],
            'reason' => ['nullable', 'required_if:status,rejected', 'string', 'max:500'],
        ]);

        $shop = AlumniShop::findOrFail($id);
        $shop->moderate($validated['status'], $request->user(), $validated['reason'] ?? null);

        return response()->json([
            'success' => true,
            'message' => 'Status moderasi konter alumni diperbarui.',
            'data' => $shop->fresh(),
        ]);
    }
}
