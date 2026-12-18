<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreInfoContentRequest;
use App\Models\AdminAuditLog;
use App\Models\InfoContent;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AdminInfoApiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $perPage = min(max((int) $request->input('per_page', 20), 1), 100);
        $items = InfoContent::query()
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => $items->getCollection()->map(fn (InfoContent $c) => $this->serialize($c))->values(),
            'meta' => [
                'current_page' => $items->currentPage(),
                'last_page' => $items->lastPage(),
                'per_page' => $items->perPage(),
                'total' => $items->total(),
            ],
        ]);
    }

    public function store(StoreInfoContentRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $actor = $request->user();

        $item = DB::transaction(function () use ($validated, $actor, $request) {
            $baseSlug = Str::slug($validated['title']);
            $slug = $baseSlug !== '' ? $baseSlug : 'info';
            $suffix = 1;
            while (InfoContent::where('slug', $slug)->exists()) {
                $slug = "{$baseSlug}-{$suffix}";
                $suffix++;
            }

            $item = InfoContent::create([
                'slug' => $slug,
                'title' => $validated['title'],
                'category' => $validated['category'],
                'body' => $validated['body'],
                'is_premium' => (bool) ($validated['is_premium'] ?? false),
                'whatsapp_number' => $validated['whatsapp_number'] ?? null,
                'cta_label' => $validated['cta_label'] ?? null,
                'external_url' => $validated['external_url'] ?? null,
                'image_url' => $validated['image_url'] ?? null,
                'is_featured_popup' => (bool) ($validated['is_featured_popup'] ?? false),
                'created_by' => $actor->id,
                'published_at' => ($validated['publish_now'] ?? true) ? now() : null,
            ]);

            AdminAuditLog::create([
                'action' => 'info_content.created',
                'actor_type' => User::class,
                'actor_id' => $actor->id,
                'target_type' => InfoContent::class,
                'target_id' => $item->id,
                'before_state' => null,
                'after_state' => $item->only(['slug', 'title', 'category', 'external_url', 'is_featured_popup']),
                'reason' => 'Published by super_admin via API',
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 255),
            ]);

            return $item;
        });

        return response()->json([
            'success' => true,
            'message' => 'Informasi berhasil dipublikasikan.',
            'data' => $this->serialize($item),
        ], 201);
    }

    public function update(StoreInfoContentRequest $request, int $id): JsonResponse
    {
        $actor = $request->user();
        $item = InfoContent::findOrFail($id);
        $validated = $request->validated();
        $before = $item->only(['title', 'category', 'body', 'external_url', 'cta_label', 'is_featured_popup']);

        DB::transaction(function () use ($item, $validated, $before, $actor, $request) {
            $item->update([
                'title' => $validated['title'],
                'category' => $validated['category'],
                'body' => $validated['body'],
                'is_premium' => (bool) ($validated['is_premium'] ?? $item->is_premium),
                'whatsapp_number' => $validated['whatsapp_number'] ?? null,
                'cta_label' => $validated['cta_label'] ?? null,
                'external_url' => $validated['external_url'] ?? null,
                'image_url' => $validated['image_url'] ?? $item->image_url,
                'is_featured_popup' => (bool) ($validated['is_featured_popup'] ?? $item->is_featured_popup),
            ]);

            AdminAuditLog::create([
                'action' => 'info_content.updated',
                'actor_type' => User::class,
                'actor_id' => $actor->id,
                'target_type' => InfoContent::class,
                'target_id' => $item->id,
                'before_state' => $before,
                'after_state' => $item->only(['title', 'category', 'body', 'external_url', 'cta_label', 'is_featured_popup']),
                'reason' => 'Updated by super_admin via API',
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 255),
            ]);
        });

        return response()->json([
            'success' => true,
            'message' => 'Informasi berhasil diperbarui.',
            'data' => $this->serialize($item->fresh()),
        ]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $actor = $request->user();
        $item = InfoContent::findOrFail($id);
        $before = $item->only(['slug', 'title', 'category']);

        DB::transaction(function () use ($item, $before, $actor, $request) {
            AdminAuditLog::create([
                'action' => 'info_content.deleted',
                'actor_type' => User::class,
                'actor_id' => $actor->id,
                'target_type' => InfoContent::class,
                'target_id' => $item->id,
                'before_state' => $before,
                'after_state' => null,
                'reason' => 'Deleted by super_admin via API',
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 255),
            ]);
            $item->delete();
        });

        return response()->json([
            'success' => true,
            'message' => 'Informasi berhasil dihapus.',
        ]);
    }

    private function serialize(InfoContent $c): array
    {
        return [
            'id' => $c->id,
            'slug' => $c->slug,
            'title' => $c->title,
            'category' => $c->category ?? 'Pengumuman',
            'body' => $c->body,
            'is_premium' => (bool) $c->is_premium,
            'whatsapp_number' => $c->whatsapp_number,
            'cta_label' => $c->cta_label,
            'external_url' => $c->external_url,
            'image_url' => $c->image_url,
            'is_featured_popup' => (bool) $c->is_featured_popup,
            'published_at' => $c->published_at?->toISOString(),
        ];
    }
}
