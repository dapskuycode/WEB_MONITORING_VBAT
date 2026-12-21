<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use App\Models\Course;
use App\Models\HelpFaq;
use App\Models\User;
use App\Services\EntitlementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HelpConfigApiController extends Controller
{
    public function faqs(Request $request): JsonResponse
    {
        $query = HelpFaq::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id');

        if ($request->filled('category')) {
            $query->where('category', $request->string('category')->trim()->toString());
        }

        $items = $query->get()->map(fn (HelpFaq $f) => [
            'id' => $f->id,
            'category' => $f->category,
            'question' => $f->question,
            'answer' => $f->answer,
        ])->values();

        return response()->json([
            'success' => true,
            'data' => $items,
        ]);
    }

    public function appConfig(Request $request, EntitlementService $entitlements): JsonResponse
    {
        $user = $request->user('sanctum');
        $hasClass = $user && ($entitlements->accessForType($user, Course::TYPE_ANDROID)['has_access']
            || $entitlements->accessForType($user, Course::TYPE_IPHONE)['has_access']);

        return response()->json([
            'success' => true,
            'data' => [
                'public_web_url' => config('vbat.public_url'),
                'support_whatsapp' => config('vbat.whatsapp.support'),
                'vip_whatsapp' => $hasClass ? config('vbat.whatsapp.vip') : null,
                'community_whatsapp' => config('vbat.whatsapp.community'),
                'supported_roles' => User::ROLES,
                'min_app_version' => config('vbat.min_app_version'),
                'features' => config('vbat.features'),
            ],
        ]);
    }

    public function storeFaq(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'category' => ['nullable', 'string', 'max:60'],
            'question' => ['required', 'string', 'min:5', 'max:300'],
            'answer' => ['required', 'string', 'min:10', 'max:5000'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
        ]);

        $faq = HelpFaq::create([
            'category' => $validated['category'] ?? 'Umum',
            'question' => $validated['question'],
            'answer' => $validated['answer'],
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
            'is_active' => true,
        ]);

        AdminAuditLog::create([
            'action' => 'help_faq.created',
            'actor_type' => User::class,
            'actor_id' => $request->user()->id,
            'target_type' => HelpFaq::class,
            'target_id' => $faq->id,
            'after_state' => $faq->only(['category', 'question']),
            'reason' => 'Created by super_admin',
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 255),
        ]);

        return response()->json(['success' => true, 'data' => $faq], 201);
    }

    public function destroyFaq(Request $request, int $id): JsonResponse
    {
        $faq = HelpFaq::findOrFail($id);
        $faq->delete();

        return response()->json(['success' => true, 'message' => 'FAQ dihapus.']);
    }
}
