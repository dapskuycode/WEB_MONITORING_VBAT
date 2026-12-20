<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use App\Models\HelpFaq;
use App\Models\User;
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

    public function appConfig(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => [
                'support_whatsapp' => (string) env('VBAT_SUPPORT_WHATSAPP', '62811268717'),
                'vip_whatsapp' => (string) env('VBAT_VIP_WHATSAPP', '62811268717'),
                'community_whatsapp' => (string) env('VBAT_COMMUNITY_WHATSAPP', '62811268717'),
                'supported_roles' => User::ROLES,
                'min_app_version' => (string) env('VBAT_MIN_APP_VERSION', '1.0.0'),
                'features' => [
                    'payments_enabled' => filter_var(env('VBAT_FEATURE_PAYMENTS', true), FILTER_VALIDATE_BOOLEAN),
                    'show_transaction_history' => filter_var(env('VBAT_FEATURE_TRANSACTION_HISTORY', true), FILTER_VALIDATE_BOOLEAN),
                    'wishlist_enabled' => filter_var(env('VBAT_FEATURE_WISHLIST', true), FILTER_VALIDATE_BOOLEAN),
                    'follow_enabled' => filter_var(env('VBAT_FEATURE_FOLLOW', false), FILTER_VALIDATE_BOOLEAN),
                    'image_search_enabled' => filter_var(env('VBAT_FEATURE_IMAGE_SEARCH', false), FILTER_VALIDATE_BOOLEAN),
                    'discussion_enabled' => filter_var(env('VBAT_FEATURE_DISCUSSION', false), FILTER_VALIDATE_BOOLEAN),
                    'language_menu_enabled' => filter_var(env('VBAT_FEATURE_LANGUAGE_MENU', false), FILTER_VALIDATE_BOOLEAN),
                    'superadmin_mobile_menu' => filter_var(env('VBAT_FEATURE_SUPERADMIN_MOBILE', false), FILTER_VALIDATE_BOOLEAN),
                ],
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
