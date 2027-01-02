<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PushNotification;
use App\Services\LmsNotificationService;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationApiController extends Controller
{
    private NotificationService $notificationService;

    public function __construct(NotificationService $notificationService)
    {
        $this->notificationService = $notificationService;
    }

    /**
     * Ambil daftar notifikasi yang sudah terkirim / siap ditampilkan di inbox aplikasi.
     */
    public function getNotifications(Request $request): JsonResponse
    {
        $user = $request->user('sanctum');
        // This inbox is public, so it only carries messages addressed to everyone.
        $notifications = PushNotification::where('target_audience', 'all')->where('status', 'sent')
            // Everyone who had an account at the time finds the message in the personal inbox. A null count means it was never delivered there.
            ->when($user, fn ($q) => $q->where(fn ($q) => $q->whereNull('success_count')->orWhere('sent_at', '<', $user->created_at ?? '1970-01-01')))
            ->latest('sent_at')
            ->latest('id')
            ->limit(30)
            ->get();

        $data = $notifications->map(function ($notif) {
            return [
                'id' => (string) $notif->id,
                'title' => $notif->title,
                'body' => $notif->message,
                'target_url' => $notif->deep_link ?: null,
                'target_audience' => $notif->target_audience,
                // The same category as the personal inbox, so a guest sees an announcement as one too.
                'category' => LmsNotificationService::preferenceFor($notif->eventType()),
                'sent_at' => $notif->sent_at ? $notif->sent_at->toIso8601String() : $notif->created_at->toIso8601String(),
                'status' => $notif->status,
                'sponsor_name' => 'Sponsor Resmi VbatPonsel',
            ];
        });

        return response()->json([
            'success' => true,
            'message' => 'Daftar notifikasi berhasil diambil',
            'data' => $data,
        ]);
    }

    /**
     * User-facing notification inbox (Phase 5 — REQ-ANA-02).
     * GET /api/v1/user/notifications
     */
    public function listUserNotifications(Request $request): JsonResponse
    {
        $user = $request->user();
        $perPage = min(max((int) $request->input('per_page', 20), 1), 100);

        $result = $this->notificationService->listForRecipient(
            'user',
            $user->id,
            $perPage,
        );

        return response()->json([
            'success' => true,
            'message' => 'User notifications retrieved',
            'data' => $result['data'],
            'meta' => $result['meta'],
        ]);
    }

    /**
     * Mark a user notification as read.
     */
    public function markUserNotificationRead(Request $request, int $id): JsonResponse
    {
        $user = $request->user();

        $ok = $this->notificationService->markAsRead($id, 'user', $user->id);

        if (! $ok) {
            return response()->json([
                'success' => false,
                'message' => 'Notification not found',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Marked as read',
        ]);
    }

    /**
     * Mark all user notifications as read.
     */
    public function markAllUserNotificationsRead(Request $request): JsonResponse
    {
        $user = $request->user();
        $count = $this->notificationService->markAllAsRead('user', $user->id);

        return response()->json([
            'success' => true,
            'message' => "{$count} notification(s) marked as read",
            'data' => ['count' => $count],
        ]);
    }
}
