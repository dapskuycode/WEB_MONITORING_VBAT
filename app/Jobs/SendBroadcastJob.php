<?php

namespace App\Jobs;

use App\Models\PushNotification;
use App\Services\BroadcastService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendBroadcastJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @param list<int> $userIds */
    public function __construct(public int $broadcastId, public array $userIds) {}

    public function handle(BroadcastService $service): void
    {
        $broadcast = PushNotification::whereKey($this->broadcastId)->first();
        if ($broadcast !== null) { // null: an admin deleted it before it went out
            $service->deliver($broadcast, $this->userIds);
        }
    }
}
