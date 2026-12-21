<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\City;
use App\Models\Province;
use App\Services\AvatarService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DemographicApiController extends Controller
{
    /**
     * Poin 1.4:
     * Update Kelengkapan Profil (Demografi: Tanggal Lahir, Gender, Domisili)
     */
    public function updateDemographics(Request $request): JsonResponse
    {
        // Normalize gender if Indonesian term is passed
        $genderInput = $request->input('gender');
        if ($genderInput !== null && in_array(strtolower(trim((string) $genderInput)), ['laki-laki', 'male'])) {
            $genderInput = 'male';
        } elseif ($genderInput !== null && in_array(strtolower(trim((string) $genderInput)), ['perempuan', 'female'])) {
            $genderInput = 'female';
        }
        if ($request->has('gender')) {
            $request->merge(['gender' => $genderInput]);
        }

        // Normalize province if province_name is provided
        if ($request->filled('province_name') && ! $request->filled('province_id')) {
            // Exact first: "Kota Padang" is also the start of "Kota Padangsidimpuan".
            $province = Province::where('name', $request->input('province_name'))->first()
                ?? Province::where('name', 'LIKE', '%'.$request->input('province_name').'%')->first();
            if ($province) {
                $request->merge(['province_id' => $province->id]);
            }
        }

        // If city_name is provided but city_id is missing, look up city
        if ($request->filled('city_name') && ! $request->filled('city_id')) {
            // Exact first: "Kota Padang" is also the start of "Kota Padangsidimpuan".
            $city = City::where('name', $request->input('city_name'))->first()
                ?? City::where('name', 'LIKE', '%'.$request->input('city_name').'%')->first();
            if ($city) {
                $request->merge([
                    'city_id' => $city->id,
                    'province_id' => $request->input('province_id') ?? $city->province_id,
                ]);
            }
        }

        $validated = $request->validate([
            'user_id' => 'prohibited',
            'email' => 'prohibited',
            'name' => 'nullable|string|max:255',
            'birth_date' => 'nullable|date|before:today',
            'gender' => 'nullable|string|in:male,female,laki-laki,perempuan',
            'province_id' => 'nullable|integer|exists:provinces,id',
            'city_id' => 'nullable|integer|exists:cities,id',
            'district' => 'nullable|string|max:255',
            'village' => 'nullable|string|max:255',
            'phone' => 'nullable|string|max:50',
            'whatsapp' => 'nullable|string|max:50',
            'address' => 'nullable|string',
            'instagram' => 'nullable|string|max:255',
            'facebook' => 'nullable|string|max:255',
            'tiktok' => 'nullable|string|max:255',
            'youtube' => 'nullable|string|max:255',
        ]);

        if (! empty($validated['province_id']) && ! empty($validated['city_id'])) {
            $cityBelongsToProvince = City::where('id', $validated['city_id'])
                ->where('province_id', $validated['province_id'])
                ->exists();

            if (! $cityBelongsToProvince) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Kota/kabupaten tidak sesuai dengan provinsi yang dipilih.',
                    'errors' => [
                        'city_id' => ['Kota/kabupaten tidak termasuk dalam provinsi yang dipilih.'],
                    ],
                ], 422);
            }
        }

        $user = $request->user();

        if (! $user) {
            return response()->json([
                'status' => 'error',
                'message' => 'Pengguna tidak ditemukan',
            ], 401);
        }

        $fields = [
            'name', 'birth_date', 'gender', 'province_id', 'city_id',
            'district', 'village', 'phone', 'whatsapp', 'address',
            'instagram', 'facebook', 'tiktok', 'youtube',
        ];

        foreach ($fields as $field) {
            if ($request->has($field)) {
                $user->{$field} = $validated[$field] ?? $request->input($field);
            }
        }

        // Automatically calculate profile_completed based on mandatory * fields
        $user->profile_completed = $user->isProfileComplete();
        $user->save();

        return response()->json([
            'status' => 'success',
            'message' => 'Data profil berhasil diperbarui ke database',
            'data' => [
                'user_id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'age' => $user->age,
                'birth_date' => $user->birth_date?->format('Y-m-d'),
                'gender' => $user->gender,
                'phone' => $user->phone,
                'whatsapp' => $user->whatsapp,
                'address' => $user->address,
                'city' => $user->city?->name,
                'province' => $user->province?->name,
                'district' => $user->district,
                'village' => $user->village,
                'instagram' => $user->instagram,
                'facebook' => $user->facebook,
                'tiktok' => $user->tiktok,
                'youtube' => $user->youtube,
                'profile_completed' => (bool) $user->profile_completed,
            ],
        ]);
    }

    public function uploadAvatar(Request $request, AvatarService $avatars): JsonResponse
    {
        $request->validate([
            'avatar' => ['bail', 'required', 'image', 'mimes:jpg,jpeg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp', 'max:2048'],
        ], [
            'avatar.required' => 'Pilih foto terlebih dahulu.',
            'avatar.image' => 'Gunakan foto JPG, PNG, atau WEBP.',
            'avatar.mimes' => 'Gunakan foto JPG, PNG, atau WEBP.',
            'avatar.mimetypes' => 'Gunakan foto JPG, PNG, atau WEBP.',
            'avatar.max' => 'Ukuran foto maksimal 2 MB.',
            'avatar.uploaded' => 'Foto gagal diunggah. Ukuran foto maksimal 2 MB.',
        ]);

        $avatars->replace($request->user(), $request->file('avatar'));

        return response()->json(['success' => true, 'data' => ['avatar_url' => $request->user()->avatarUrl()]]);
    }

    public function deleteAvatar(Request $request, AvatarService $avatars): JsonResponse
    {
        $avatars->replace($request->user(), null);

        return response()->json(['success' => true, 'data' => ['avatar_url' => null]]);
    }

    public function getProvinces(): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => Province::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function getCitiesByProvince(int $provinceId): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => City::where('province_id', $provinceId)->orderBy('name')->get(['id', 'name', 'type']),
        ]);
    }

    public function getNotificationPreferences(Request $request): JsonResponse
    {
        $prefs = $request->user()->notification_preferences ?? [];

        return response()->json([
            'success' => true,
            'data' => [
                'reminder' => (bool) ($prefs['reminder'] ?? true),
                'transaction' => (bool) ($prefs['transaction'] ?? true),
                'forum' => (bool) ($prefs['forum'] ?? true),
                'promo' => (bool) ($prefs['promo'] ?? false),
            ],
        ]);
    }

    public function updateNotificationPreferences(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'reminder' => ['sometimes', 'boolean'],
            'transaction' => ['sometimes', 'boolean'],
            'forum' => ['sometimes', 'boolean'],
            'promo' => ['sometimes', 'boolean'],
        ]);

        $user = $request->user();
        $current = $user->notification_preferences ?? [
            'reminder' => true,
            'transaction' => true,
            'forum' => true,
            'promo' => false,
        ];

        $merged = [
            'reminder' => (bool) ($validated['reminder'] ?? $current['reminder'] ?? true),
            'transaction' => (bool) ($validated['transaction'] ?? $current['transaction'] ?? true),
            'forum' => (bool) ($validated['forum'] ?? $current['forum'] ?? true),
            'promo' => (bool) ($validated['promo'] ?? $current['promo'] ?? false),
        ];

        $user->notification_preferences = $merged;
        $user->save();

        return response()->json([
            'success' => true,
            'message' => 'Preferensi notifikasi disimpan.',
            'data' => $merged,
        ]);
    }
}
