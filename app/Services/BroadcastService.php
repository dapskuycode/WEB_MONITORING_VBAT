<?php

namespace App\Services;

use App\Jobs\SendBroadcastJob;
use App\Models\Course;
use App\Models\Entitlement;
use App\Models\PushNotification;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Delivers an admin or sponsor message as one personal notification per recipient. */
class BroadcastService
{
    public function __construct(private LmsNotificationService $notifications, private EntitlementService $access) {}

    /** Send now. Does nothing when the message was sent or changed since it was loaded. */
    public function dispatch(PushNotification $broadcast): void
    {
        // The database queue stores its jobs in this same transaction, so a crash never leaves a half-sent broadcast.
        DB::transaction(function () use ($broadcast) {
            $claimed = PushNotification::whereKey($broadcast->id)->where('status', $broadcast->status)->where('status', '!=', 'sent')
                ->update(['status' => 'sent', 'sent_at' => now(), 'success_count' => 0, 'failure_count' => 0]);
            if ($claimed) {
                User::select('id')->chunkById(200, fn ($users) => SendBroadcastJob::dispatch($broadcast->id, array_values($users->map(fn (User $user) => $user->id)->all()))->onQueue('bulk'));
            }
        });
        $broadcast->refresh();
    }

    /**
     * Announce the broadcast to those of these users it is meant for, each at most once.
     *
     * @param  list<int>  $userIds
     */
    public function deliver(PushNotification $broadcast, array $userIds): void
    {
        $type = $broadcast->sponsor_id !== null || $broadcast->kind === 'promo' ? 'broadcast_promo' : 'broadcast_announcement';
        foreach (User::whereKey($userIds)->get() as $user) {
            if ($this->isFor($broadcast->target_audience, $user)) {
                $this->notifications->enqueueEvent($user->id, "broadcast:{$broadcast->id}:{$user->id}", $type, $broadcast->title, $broadcast->message,
                    $broadcast->deep_link ?? '', ['broadcast_id' => $broadcast->id]);
            }
        }
    }

    private function isFor(string $audience, User $user): bool
    {
        $hasClass = fn (string $type) => $this->access->accessForType($user, $type)['has_access'];

        return match ($audience) {
            'all' => true,
            'android' => $hasClass(Course::TYPE_ANDROID),
            'iphone' => $hasClass(Course::TYPE_IPHONE),
            // The app also treats anyone with a running class as premium.
            'premium' => $hasClass(Course::TYPE_ANDROID) || $hasClass(Course::TYPE_IPHONE) || Entitlement::hasAccess($user->id, Entitlement::PACKAGE_PREMIUM),
            default => $user->role === $audience,
        };
    }
}
