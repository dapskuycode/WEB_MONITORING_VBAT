<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BenefitCategory;
use App\Models\Sponsor;
use App\Models\SponsorBenefitOverride;
use App\Models\SponsorProduct;
use App\Models\SponsorTier;
use App\Policies\SponsorPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class SponsorApiController extends Controller
{
    /**
     * List all active sponsors with tier info.
     *
     * GET /api/v1/sponsors
     */
    public function index(Request $request): JsonResponse
    {
        $query = Sponsor::with(['sponsorTier', 'province', 'city'])
            ->where('is_active', true);

        // Filter by tier
        if ($request->has('tier')) {
            $query->whereHas('sponsorTier', fn ($q) => $q->where('slug', $request->input('tier')));
        }

        // Filter by province
        if ($request->has('province_id')) {
            $query->where('province_id', $request->input('province_id'));
        }

        // Search by name
        if ($request->has('search')) {
            $query->where('name', 'like', '%'.$request->input('search').'%');
        }

        $perPage = min((int) $request->input('per_page', 20), 100);
        $sponsors = $query->orderByDesc('weight')->orderByDesc('created_at')
            ->paginate($perPage);

        // Append badge metadata to each sponsor
        $items = collect($sponsors->items())->map(function ($sponsor) {
            $tier = $sponsor->sponsorTier;
            $sponsor->logo_url = $sponsor->logo_path
                ? Storage::disk('public')->url($sponsor->logo_path) : null;
            $sponsor->logo = $sponsor->logo_url;
            $sponsor->tier_badge = [
                'label' => $tier?->badge_label ?? strtoupper($sponsor->tier ?? ''),
                'color' => $tier?->badge_color ?? '#999999',
                'icon_url' => $tier?->icon_url
                    ? Storage::disk('public')->url($tier->icon_url) : null,
            ];
            return $sponsor;
        });

        return response()->json([
            'success' => true,
            'data' => $items,
            'meta' => [
                'current_page' => $sponsors->currentPage(),
                'last_page' => $sponsors->lastPage(),
                'per_page' => $sponsors->perPage(),
                'total' => $sponsors->total(),
            ],
            'message' => null,
        ]);
    }

    /**
     * List active sponsors with their products formatted specifically for the Flutter Brand & Partner Showcase.
     * GET /api/v1/sponsors/partners
     */
    public function showcase(): JsonResponse
    {
        $sponsors = Sponsor::with([
                'sponsorTier',
                'products' => function ($q) {
                    $q->where('is_active', true)->orderBy('order')->take(8);
                }
            ])
            ->where('is_active', true)
            ->orderByDesc('weight')
            ->orderBy('id')
            ->get();

        $data = $sponsors->map(function ($sponsor) {
            $tier = $sponsor->sponsorTier;

            $colorHex = $tier?->badge_color
                ?: match (strtolower($sponsor->tier ?? '')) {
                    'diamond' => '#00B4D8',
                    'platinum' => '#6C5CE7',
                    'gold' => '#FD761A',
                    'silver' => '#718096',
                    'bronze' => '#A0522D',
                    'kontribusi' => '#0284C7',
                    'free' => '#64748B',
                    default => '#3182CE',
                };

            $logo = $sponsor->logo_path;
            if ($logo) {
                if (str_starts_with($logo, 'http') || str_starts_with($logo, 'assets/')) {
                    // Keep URL or asset path as is
                } else {
                    $logo = Storage::disk('public')->url($logo);
                }
            } else {
                // CW-09: tidak ada jalur logo contoh. Bila kosong, biarkan kosong
                // supaya aplikasi menampilkan ikon bawaan.
                $logo = '';
            }

            $headerImage = $sponsor->header_image_url;
            if ($headerImage && ! str_starts_with($headerImage, 'http') && ! str_starts_with($headerImage, 'assets/')) {
                $headerImage = Storage::disk('public')->url($headerImage);
            }

            return [
                'id' => $sponsor->id,
                'name' => $sponsor->name,
                'short_name' => explode(' ', $sponsor->name)[0] ?? $sponsor->name,
                'tier' => strtoupper($sponsor->tier ?? ''),
                // APP-02: label badge dipakai apa adanya dari database. Aplikasi
                // membersihkan awalan "Sponsor" sebelum ditampilkan.
                'tier_label' => $tier?->badge_label ?: ($sponsor->tier ?? ''),
                // WR-01: warna tier hanya untuk badge/label, bukan latar halaman.
                'tier_color' => $colorHex,
                'verified' => true,
                'logo' => $logo,
                'header_image_url' => $headerImage,
                'description' => $sponsor->description ?? '',
                // WM-01: Website dan Marketplace dikirim terpisah. Yang kosong
                // tidak ditampilkan oleh aplikasi.
                'website_url' => $sponsor->website_url ?? '',
                'marketplace_url' => $sponsor->marketplace_url ?? '',
                'products' => $sponsor->products->map(function ($p) {
                    $pImage = $p->image_path;
                    if ($pImage && ! str_starts_with($pImage, 'http') && ! str_starts_with($pImage, 'assets/')) {
                        $pImage = Storage::disk('public')->url($pImage);
                    }
                    return [
                        'id' => $p->id,
                        'name' => $p->name,
                        'price' => (float) $p->price,
                        'category' => $p->category ?? '',
                        // CW-09: tidak ada gambar contoh bila produk belum punya.
                        'image' => $pImage ?: '',
                        'rating' => (string) ($p->rating ?? ''),
                        'sold' => $p->sold_count ? ((string) $p->sold_count) : '',
                        'link' => $p->shopee_url ?: ($p->tokopedia_url ?: ''),
                    ];
                })->values(),
            ];
        });

        return response()->json([
            'status' => 'success',
            'data' => $data,
        ]);
    }

    /**
     * Get a single sponsor with full details including benefits.
     *
     * GET /api/v1/sponsors/{id}
     */
    public function show(int $id): JsonResponse
    {
        $sponsor = Sponsor::with([
            'sponsorTier',
            'province',
            'city',
            'products' => function ($q) {
                $q->where('is_active', true)->orderBy('order');
            },
        ])->findOrFail($id);

        // Resolve all effective benefits for this sponsor
        $benefits = BenefitCategory::where('is_active', true)
            ->orderBy('sort_order')
            ->get()
            ->map(function ($category) use ($sponsor) {
                return [
                    'slug' => $category->slug,
                    'name' => $category->name,
                    'value_type' => $category->value_type,
                    'value' => $sponsor->resolveBenefit($category->slug),
                ];
            });

        $tier = $sponsor->sponsorTier;

        // Append badge metadata and absolute asset URLs
        $sponsorData = array_merge($sponsor->toArray(), [
            'logo_url' => $sponsor->logo_path
                ? Storage::disk('public')->url($sponsor->logo_path) : null,
            'logo' => $sponsor->logo_path
                ? Storage::disk('public')->url($sponsor->logo_path) : null,
            'co_branding_header_url' => $sponsor->co_branding_header_url
                ? Storage::disk('public')->url($sponsor->co_branding_header_url) : null,
            'co_branding_splash_url' => $sponsor->co_branding_splash_url
                ? Storage::disk('public')->url($sponsor->co_branding_splash_url) : null,
            'tier_badge' => [
                'label' => $tier?->badge_label ?? strtoupper($sponsor->tier ?? ''),
                'color' => $tier?->badge_color ?? '#999999',
                'icon_url' => $tier?->icon_url
                    ? Storage::disk('public')->url($tier->icon_url) : null,
            ],
            'effective_benefits' => $benefits,
        ]);

        return response()->json([
            'success' => true,
            'data' => $sponsorData,
            'meta' => null,
            'message' => null,
        ]);
    }

    /**
     * Create a new sponsor.
     *
     * POST /api/v1/sponsors
     */
    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', Sponsor::class);

        $validated = $request->validate([
            'user_id' => ['nullable', 'exists:users,id'],
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:255', 'unique:sponsors'],
            'description' => ['nullable', 'string'],
            'logo_path' => ['nullable', 'string', 'max:500'],
            'website_url' => ['nullable', 'url', 'max:500'],
            'tier_slug' => ['required', 'exists:sponsor_tiers,slug'],
            'weight' => ['integer', 'min:0'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'contact_email' => ['nullable', 'email'],
            'phone' => ['nullable', 'string', 'max:30'],
            'whatsapp' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string'],
            'province_id' => ['nullable', 'exists:provinces,id'],
            'city_id' => ['nullable', 'exists:cities,id'],
        ]);

        $tier = SponsorTier::where('slug', $validated['tier_slug'])->firstOrFail();

        DB::beginTransaction();
        try {
            $sponsor = Sponsor::create(array_merge(
                $validated,
                [
                    'tier_id' => $tier->id,
                    'tier' => $tier->slug, // Keep legacy column in sync
                    'is_active' => true,
                ]
            ));

            DB::commit();

            return response()->json([
                'success' => true,
                'data' => $sponsor->load(['sponsorTier', 'province', 'city']),
                'meta' => null,
                'message' => 'Sponsor created successfully',
            ], 201);
        } catch (\Throwable $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'data' => null,
                'errors' => ['general' => [$e->getMessage()]],
                'message' => 'Failed to create sponsor',
            ], 500);
        }
    }

    /**
     * Update an existing sponsor.
     *
     * PUT /api/v1/sponsors/{id}
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $sponsor = Sponsor::findOrFail($id);
        Gate::authorize('update', $sponsor);

        $rules = [
            'user_id' => ['nullable', 'exists:users,id'],
            'name' => ['sometimes', 'string', 'max:255'],
            'slug' => ['sometimes', 'string', 'max:255', 'unique:sponsors,slug,'.$id],
            'description' => ['nullable', 'string'],
            'logo_path' => ['nullable', 'string', 'max:500'],
            'website_url' => ['nullable', 'url', 'max:500'],
            'tier_slug' => ['sometimes', 'exists:sponsor_tiers,slug'],
            'weight' => ['sometimes', 'integer', 'min:0'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'is_active' => ['sometimes', 'boolean'],
            'contact_email' => ['nullable', 'email'],
            'phone' => ['nullable', 'string', 'max:30'],
            'whatsapp' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string'],
            'province_id' => ['nullable', 'exists:provinces,id'],
            'city_id' => ['nullable', 'exists:cities,id'],
        ];

        $isAdmin = $request->user()->isSuperAdmin();
        if (! $isAdmin) {
            foreach (SponsorPolicy::ADMIN_ONLY_FIELDS as $field) {
                $rules[$field][] = 'prohibited';
            }
        }

        $validated = $request->validate($rules);
        if (! $isAdmin) {
            // 'prohibited' passes empty values (null), which would still clear these columns.
            $validated = Arr::except($validated, SponsorPolicy::ADMIN_ONLY_FIELDS);
        }

        DB::beginTransaction();
        try {
            // If tier_slug is provided, resolve to tier_id
            if (isset($validated['tier_slug'])) {
                $tier = SponsorTier::where('slug', $validated['tier_slug'])->firstOrFail();
                $validated['tier_id'] = $tier->id;
                $validated['tier'] = $tier->slug;
                unset($validated['tier_slug']);
            }

            $sponsor->update($validated);

            DB::commit();

            return response()->json([
                'success' => true,
                'data' => $sponsor->fresh()->load(['sponsorTier', 'province', 'city']),
                'meta' => null,
                'message' => 'Sponsor updated successfully',
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'data' => null,
                'errors' => ['general' => [$e->getMessage()]],
                'message' => 'Failed to update sponsor',
            ], 500);
        }
    }

    /**
     * Soft delete a sponsor.
     *
     * DELETE /api/v1/sponsors/{id}
     */
    public function destroy(int $id): JsonResponse
    {
        $sponsor = Sponsor::findOrFail($id);
        Gate::authorize('delete', $sponsor);

        DB::beginTransaction();
        try {
            $sponsor->delete();
            DB::commit();

            return response()->json([
                'success' => true,
                'data' => null,
                'meta' => null,
                'message' => 'Sponsor deleted successfully',
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();

            return response()->json([
                'success' => false,
                'data' => null,
                'errors' => ['general' => [$e->getMessage()]],
                'message' => 'Failed to delete sponsor',
            ], 500);
        }
    }

    /**
     * Upload sponsor logo and return the path.
     *
     * POST /api/v1/sponsors/{id}/logo
     */
    public function uploadLogo(Request $request, int $id): JsonResponse
    {
        $sponsor = Sponsor::findOrFail($id);

        // Authorization: Admin / Owner can upload for any sponsor; sponsor user only for their own sponsor
        $user = $request->user();
        if ($user && $user->isSponsor() && $sponsor->user_id !== $user->id) {
            return response()->json([
                'success' => false,
                'data' => null,
                'errors' => ['unauthorized' => ['Anda hanya dapat mengunggah logo untuk profil sponsor Anda sendiri.']],
                'message' => 'Unauthorized: Hanya pemilik akun sponsor atau admin yang dapat mengganti logo.',
            ], 403);
        }

        $validated = $request->validate([
            'logo' => ['required', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'], // 2MB max
        ], [
            'logo.required' => 'Berkas logo wajib diunggah.',
            'logo.image' => 'Berkas harus berupa gambar valid (JPG, PNG, atau WEBP). Dokumen non-gambar seperti PDF tidak diizinkan.',
            'logo.mimes' => 'Format berkas logo yang diperbolehkan hanya JPG, PNG, atau WEBP.',
            'logo.max' => 'Ukuran berkas logo tidak boleh melebihi 2MB.',
        ]);

        $path = $validated['logo']->storeAs(
            'sponsors/logos',
            $sponsor->slug.'-'.time().'.'.$validated['logo']->getClientOriginalExtension(),
            'public'
        );

        $sponsor->update(['logo_path' => $path]);
        $url = asset('storage/' . ltrim($path, '/'));

        return response()->json([
            'success' => true,
            'data' => [
                'logo_path' => $path,
                'logo_url' => $url,
                'logo' => $url,
            ],
            'meta' => null,
            'message' => 'Logo sponsor berhasil diperbarui',
        ]);
    }

    /**
     * Upload co-branding assets (header banner & splash screen logo).
     * Only available for Diamond-tier sponsors.
     *
     * POST /api/v1/sponsors/{id}/co-branding
     */
    public function uploadCoBranding(Request $request, int $id): JsonResponse
    {
        $sponsor = Sponsor::findOrFail($id);

        // Verify this sponsor is Diamond tier
        if ($sponsor->tier !== 'diamond' && ($sponsor->sponsorTier?->slug !== 'diamond')) {
            return response()->json([
                'success' => false,
                'data' => null,
                'message' => 'Co-branding assets are only available for Diamond-tier sponsors.',
            ], 403);
        }

        $validated = $request->validate([
            'header_banner' => ['nullable', 'image', 'mimes:jpeg,png,webp', 'max:5120'], // 5MB
            'splash_logo' => ['nullable', 'image', 'mimes:jpeg,png,webp', 'max:2048'],
        ]);

        $updates = [];

        if (!empty($validated['header_banner'])) {
            $path = $validated['header_banner']->storeAs(
                'sponsor/co-branding',
                $sponsor->slug.'-header-'.time().'.'.$validated['header_banner']->getClientOriginalExtension(),
                'public'
            );
            $updates['co_branding_header_url'] = $path;
        }

        if (!empty($validated['splash_logo'])) {
            $path = $validated['splash_logo']->storeAs(
                'sponsor/co-branding',
                $sponsor->slug.'-splash-'.time().'.'.$validated['splash_logo']->getClientOriginalExtension(),
                'public'
            );
            $updates['co_branding_splash_url'] = $path;
        }

        if (empty($updates)) {
            return response()->json([
                'success' => false,
                'data' => null,
                'message' => 'At least one file (header_banner or splash_logo) must be provided.',
            ], 422);
        }

        $sponsor->update($updates);

        return response()->json([
            'success' => true,
            'data' => [
                'co_branding_header_url' => $sponsor->co_branding_header_url
                    ? Storage::disk('public')->url($sponsor->co_branding_header_url) : null,
                'co_branding_splash_url' => $sponsor->co_branding_splash_url
                    ? Storage::disk('public')->url($sponsor->co_branding_splash_url) : null,
            ],
            'meta' => null,
            'message' => 'Co-branding assets uploaded successfully.',
        ]);
    }

    /**
     * Dedicated storefront page for a sponsor.
     * Shows profile, tier info, badge, and paginated products.
     *
     * GET /api/v1/sponsors/{id}/storefront
     */
    public function storefront(int $id): JsonResponse
    {
        $sponsor = Sponsor::with(['sponsorTier', 'province', 'city'])
            ->where('is_active', true)
            ->findOrFail($id);

        $tier = $sponsor->sponsorTier;

        // Build badge data
        $badge = [
            'label' => $tier?->badge_label ?? strtoupper($sponsor->tier ?? ''),
            'color' => $tier?->badge_color ?? '#999999',
            'icon_url' => $tier?->icon_url ? Storage::disk('public')->url($tier->icon_url) : null,
        ];

        // Paginated products for this sponsor
        $perPage = min((int) request('per_page', 20), 100);
        $products = SponsorProduct::with('sponsor')
            ->where('sponsor_id', $sponsor->id)
            ->where('is_active', true)
            ->orderBy('order')
            ->orderByDesc('created_at')
            ->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => [
                'sponsor' => array_merge($sponsor->toArray(), [
                    'logo_url' => $sponsor->logo_path
                        ? Storage::disk('public')->url($sponsor->logo_path) : null,
                    'co_branding_header_url' => $sponsor->co_branding_header_url
                        ? Storage::disk('public')->url($sponsor->co_branding_header_url) : null,
                    'co_branding_splash_url' => $sponsor->co_branding_splash_url
                        ? Storage::disk('public')->url($sponsor->co_branding_splash_url) : null,
                ]),
                'tier_info' => $tier ? [
                    'id' => $tier->id,
                    'slug' => $tier->slug,
                    'name' => $tier->name,
                    'badge_label' => $tier->badge_label,
                    'badge_color' => $tier->badge_color ?? '#999999',
                    'icon_url' => $tier->icon_url
                        ? Storage::disk('public')->url($tier->icon_url) : null,
                    'sort_order' => $tier->sort_order,
                ] : null,
                'badge' => $badge,
                'products' => $products->items(),
            ],
            'meta' => [
                'current_page' => $products->currentPage(),
                'last_page' => $products->lastPage(),
                'per_page' => $products->perPage(),
                'total_products' => $products->total(),
            ],
            'message' => null,
        ]);
    }

    /**
     * List all available tiers with their benefit summary.
     *
     * GET /api/v1/sponsors/tiers
     */
    public function listTiers(): JsonResponse
    {
        $tiers = SponsorTier::with(['benefitCategories'])
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get()
            ->map(function ($tier) {
                return array_merge($tier->toArray(), [
                    'badge_color' => $tier->badge_color ?? '#999999',
                    'icon_url' => $tier->icon_url
                        ? Storage::disk('public')->url($tier->icon_url) : null,
                    'benefit_summary' => $tier->benefitCategories->map(fn ($bc) => [
                        'slug' => $bc->slug,
                        'name' => $bc->name,
                        'value_type' => $bc->value_type,
                        'value' => $bc->pivot?->value,
                        'label' => $bc->pivot?->label,
                    ]),
                ]);
            });

        return response()->json([
            'success' => true,
            'data' => $tiers,
            'meta' => null,
            'message' => null,
        ]);
    }
}
