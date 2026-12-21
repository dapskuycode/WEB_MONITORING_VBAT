<?php

namespace App\Jobs;

use App\Services\LmsNotificationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Announces one event to a group of users; the event key keeps a repeated job from announcing it twice. */
class NotifyUsersJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @param list<int> $userIds */
    public function __construct(
        public array $userIds,
        public string $key,
        public string $eventType,
        public string $title,
        public string $body,
        public string $deepLink,
    ) {}

    public function handle(LmsNotificationService $service): void
    {
        foreach ($this->userIds as $userId) {
            $service->enqueueEvent($userId, "{$this->key}:{$userId}", $this->eventType, $this->title, $this->body, $this->deepLink);
        }
    }
}
