<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\InfoContent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InfoContentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = InfoContent::published()->orderByDesc('published_at')->orderByDesc('id');

        if ($request->filled('category') && $request->string('category')->toString() !== 'Semua') {
            $query->where('category', $request->string('category')->trim()->toString());
        }

        if ($request->filled('q')) {
            $term = addcslashes($request->string('q')->trim()->toString(), '\\%_');
            $query->where(function ($sub) use ($term) {
                $sub->where('title', 'like', "%{$term}%")
                    ->orWhere('body', 'like', "%{$term}%")
                    ->orWhere('category', 'like', "%{$term}%");
            });
        }

        if ($request->boolean('featured')) {
            $query->where('is_featured_popup', true);
        }

        $contents = $query->get();

        return response()->json([
            'success' => true,
            'data' => $contents->map(fn (InfoContent $c) => $this->serialize($c))->values(),
        ]);
    }

    public function show(string $slug): JsonResponse
    {
        $content = InfoContent::published()->where('slug', $slug)->first();

        if (! $content) {
            return response()->json(['success' => false, 'message' => 'Not found'], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $this->serialize($content),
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
