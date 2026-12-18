<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use App\Models\AlumniShop;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AlumniShopApiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = AlumniShop::query()
            ->publicDirectory()
            ->with('user:id,name')
            ->orderByDesc('verified_at');

        if ($request->filled('q')) {
            $term = mb_substr($request->string('q')->trim()->toString(), 0, 100);
            $query->where(function ($sub) use ($term) {
                $sub->where('shop_name', 'like', "%{$term}%")
                    ->orWhere('address', 'like', "%{$term}%")
                    ->orWhere('city_name', 'like', "%{$term}%");
            });
        }

        if ($request->filled('city') && $request->string('city')->toString() !== 'Semua') {
            $city = $request->string('city')->trim()->toString();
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
            'data' => $shop,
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

        $user = $request->user();
        $existing = AlumniShop::where('user_id', $user->id)->first();

        $needsReview = ! $existing
            || $existing->shop_name !== $validated['shop_name']
            || $existing->address !== $validated['address'];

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
            'data' => $shop,
        ]);
    }

    public function moderate(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in(['approved', 'rejected', 'pending'])],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $actor = $request->user();
        $shop = AlumniShop::findOrFail($id);
        $before = $shop->only(['verification_status', 'verified_by', 'verified_at']);

        DB::transaction(function () use ($shop, $validated, $actor, $before, $request) {
            $shop->verification_status = $validated['status'];
            $shop->verified_by = $validated['status'] === 'approved' ? $actor->id : null;
            $shop->verified_at = $validated['status'] === 'approved' ? now() : null;
            $shop->save();

            AdminAuditLog::create([
                'action' => 'alumni_shop.moderated',
                'actor_type' => User::class,
                'actor_id' => $actor->id,
                'target_type' => AlumniShop::class,
                'target_id' => $shop->id,
                'before_state' => $before,
                'after_state' => $shop->only(['verification_status', 'verified_by', 'verified_at']),
                'reason' => $validated['reason'] ?? 'Moderated by super_admin',
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 255),
            ]);
        });

        return response()->json([
            'success' => true,
            'message' => 'Status moderasi konter alumni diperbarui.',
            'data' => $shop->fresh(),
        ]);
    }
}
