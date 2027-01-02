<?php

use App\Models\AdminAuditLog;
use App\Models\Badge;
use App\Models\LearningMaterial;
use App\Models\LmsUpload;
use App\Models\PaymentTransaction;
use App\Models\PushNotification;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Services\AccountDeletionService;
use App\Services\BroadcastService;
use App\Services\FcmAccessToken;
use App\Services\GamificationService;
use App\Services\LmsFileService;
use App\Services\LmsNotificationService;
use App\Services\LmsOfflineService;
use App\Services\LmsUploadService;
use App\Services\MidtransService;
use App\Services\PaymentSettlementService;
use App\Services\QuizAttemptService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('lms:privatize-pdfs {--apply : Copy, verify SHA-256, then remove the public original}', function () {
    $paths = LearningMaterial::withTrashed()->whereNotNull('pdf_path')->pluck('pdf_path')
        ->merge(Storage::disk('public')->allFiles('learning/pdfs'))->unique();
    $failures = 0;
    $moved = 0;
    foreach ($paths as $path) {
        $source = app(LmsFileService::class)->path('public', $path);
        if (! $source) {
            if (! app(LmsFileService::class)->path('lms', $path)) {
                $failures++;
            }

            continue;
        }
        if (! $this->option('apply')) {
            $moved++;

            continue;
        }
        $disk = Storage::disk('lms');
        try {
            $hash = hash_file('sha256', $source);
            if (! $disk->exists($path)) {
                $stream = fopen($source, 'rb');
                try {
                    $disk->put($path, $stream);
                } finally {
                    fclose($stream);
                }
            }
            $target = app(LmsFileService::class)->path('lms', $path);
            if (! $target || hash_file('sha256', $target) !== $hash || hash_file('sha256', $source) !== $hash) {
                $failures++;

                continue;
            }
            if (! Storage::disk('public')->delete($path)) {
                $failures++;

                continue;
            }
            $moved++;
        } catch (Throwable $e) {
            report($e);
            $failures++;
        }
    }
    $this->info(($this->option('apply') ? 'Privatized' : 'Dry run; would privatize').": {$moved}; missing/failed: {$failures}");
    $this->comment('Audit webserver/CDN caches, backups, and alternate public copies before release.');

    return $failures ? 1 : 0;
})->purpose('Move legacy LMS PDFs out of public storage; dry run by default');

Artisan::command('lms:expire-quiz-attempts', function () {
    $count = 0;
    QuizAttempt::where('status', 'active')->where('deadline_at', '<=', now())->select('id')->chunkById(100, function ($attempts) use (&$count) {
        foreach ($attempts as $attempt) {
            app(QuizAttemptService::class)->expireById($attempt->id);
            $count++;
        }
    });
    $this->info("Expired attempts processed: {$count}");
})->purpose('Finalize timed-out LMS attempts using their saved answer snapshots');

Schedule::command('lms:expire-quiz-attempts')->everyMinute()->withoutOverlapping();

Artisan::command('lms:scan-uploads {--id=}', function () {
    $query = LmsUpload::where('status', 'quarantine');
    if ($this->option('id')) {
        $query->whereKey($this->option('id'));
    }
    foreach ($query->oldest()->limit(25)->get() as $upload) {
        $result = app(LmsUploadService::class)->scan($upload->id);
        $this->line($result->id.': '.$result->status.' '.($result->reason ?? ''));
    }
});
Schedule::command('lms:scan-uploads')->everyMinute()->withoutOverlapping();

Artisan::command('lms:send-assignment-reminders', function () {
    $sent = app(LmsNotificationService::class)->sendDeadlineReminders();
    $this->info("Assignment reminders enqueued: {$sent}");
})->purpose('Enqueue H-1 (24h) deadline reminders for published LMS assignments');
Schedule::command('lms:send-assignment-reminders')->hourly()->withoutOverlapping();

Artisan::command('notifications:access-expiry', function () {
    $this->info('Access notices enqueued: '.app(LmsNotificationService::class)->sendAccessExpiryNotices());
})->purpose('Tell people that their last class access ends in 7 days, tomorrow, or has ended');
Artisan::command('notifications:streak-reminder', function () {
    $this->info('Streak reminders enqueued: '.app(LmsNotificationService::class)->sendStreakReminders());
})->purpose('Remind people whose learning streak ends tonight');
// Both send one message per person and day, so the later runs only catch up after an outage. The short lock lets them do so after a crash.
Schedule::command('notifications:access-expiry')->cron('0 9-23 * * *')->timezone('Asia/Jakarta')->withoutOverlapping(30);
Schedule::command('notifications:streak-reminder')->cron('0 19-23 * * *')->timezone('Asia/Jakarta')->withoutOverlapping(30);

Artisan::command('notifications:send-scheduled', function () {
    // After a longer outage an old message does more harm than good; the admin panel shows it as missed.
    $due = PushNotification::where('status', 'scheduled')->whereBetween('scheduled_at', [now()->subDay(), now()])->get();
    foreach ($due as $broadcast) {
        app(BroadcastService::class)->dispatch($broadcast);
    }
    $this->info("Scheduled broadcasts sent: {$due->count()}");
})->purpose('Send the approved broadcasts whose scheduled time has come');
Schedule::command('notifications:send-scheduled')->everyMinute()->withoutOverlapping(5);

Artisan::command('lms:cleanup-offline-licenses', function () {
    $expired = app(LmsOfflineService::class)->cleanupExpiredLicenses();
    $this->info("Offline licenses marked expired: {$expired}");
})->purpose('Mark expired offline reading licenses as expired');
Schedule::command('lms:cleanup-offline-licenses')->everyFifteenMinutes()->withoutOverlapping();

Artisan::command('payments:backfill-grants {--apply : Write the missing premium access and membership cards}', function () {
    $count = 0;
    PaymentTransaction::where('status', 'settlement')->chunkById(100, function ($transactions) use (&$count) {
        foreach ($transactions as $transaction) {
            $count += (int) app(PaymentSettlementService::class)->backfill($transaction, (bool) $this->option('apply'));
        }
    });
    $this->info(($this->option('apply') ? 'Completed' : 'Dry run; would complete').": {$count}");
})->purpose('Give buyers from before the settlement fix their premium access and membership card; dry run by default');

Artisan::command('gamification:backfill {--apply : Award the badges}', function () {
    if (Badge::doesntExist()) {
        $this->error('No badges in the database: run GamificationSeeder first.');

        return 1;
    }
    $counts = [];
    User::chunkById(100, function ($users) use (&$counts) {
        foreach ($users as $user) {
            foreach (GamificationService::dueBadges($user) as $badge) {
                $counts[$badge->code] = ($counts[$badge->code] ?? 0) + 1;
            }
            if ($this->option('apply')) {
                GamificationService::evaluateBadges($user);
            }
        }
    });
    foreach ($counts as $code => $count) {
        $this->line("{$code}: {$count}");
    }
    $this->info(($this->option('apply') ? 'Awarded' : 'Dry run; would award').': '.array_sum($counts));

    return 0;
})->purpose('Award the badges that existing learning history already proves; dry run by default, never writes streaks');

Artisan::command('accounts:erase-self-deleted {--force : Erase the data; this cannot be undone}', function (AccountDeletionService $deletion) {
    $own = 0;
    $byAdmin = 0;
    $unknown = [];
    User::onlyTrashed()->chunkById(100, function ($users) use ($deletion, &$own, &$byAdmin, &$unknown) {
        foreach ($users as $user) {
            if ($deletion->isErased($user)) {
                continue;
            }
            // An account can be restored and deleted again: the last deletion counts.
            $action = AdminAuditLog::where('target_type', User::class)->where('target_id', $user->id)
                ->whereIn('action', ['account.self_deleted', 'user.deleted'])->latest('id')->value('action');
            if ($action === 'account.self_deleted') {
                $own++;
                if ($this->option('force')) {
                    $deletion->erase($user);
                }
            } elseif ($action === 'user.deleted') {
                $byAdmin++;
            } else {
                $unknown[] = [$user->id, $user->role, $user->deleted_at];
            }
        }
    });
    $this->info(($this->option('force') ? 'Erased' : 'Dry run; would erase').": {$own}");
    $this->line("Deleted by an admin, left alone: {$byAdmin}");
    $this->line('Deleted without a record of who did it, left alone: '.count($unknown));
    if ($unknown !== []) {
        // Until 22 December 2026 the web settings page deleted an account without writing an audit log.
        $this->table(['User ID', 'Role', 'Deleted at'], $unknown);
    }
})->purpose('Erase the personal data of accounts their owners deleted before deletion did so itself; dry run by default');

Artisan::command('payments:sync-pending', function () {
    $checked = 0;
    $failures = 0;
    // A pending order has no age limit: after an outage of days it must still be closed, or the buyer sees it as waiting forever.
    // A denied attempt closes the order here, but the buyer can still pay on the same Midtrans page for a while.
    PaymentTransaction::where('created_at', '<=', now()->subMinutes(2))
        ->where(fn ($q) => $q->where('status', 'pending')
            ->orWhere(fn ($q) => $q->where('status', 'cancelled')->where('created_at', '>=', now()->subHours(48))))
        ->chunkById(100, function ($transactions) use (&$checked, &$failures) {
            foreach ($transactions as $transaction) {
                $checked++;
                try {
                    app(MidtransService::class)->sync($transaction);
                } catch (Throwable $e) {
                    $failures++;
                    Log::warning('Midtrans sync failed', ['order_id' => $transaction->external_reference, 'error' => $e::class]);
                }
            }
        });
    $this->info("Pending payments checked: {$checked}; failed: {$failures}");

    return $failures ? 1 : 0;
})->purpose('Ask Midtrans for the status of pending payments whose webhook was missed');
Schedule::command('payments:sync-pending')->everyFiveMinutes()->withoutOverlapping(10);

// The one system cron entry (schedule:run) also keeps a queue worker alive, so no separate process manager is required.
// The worker exits after 55 seconds and is started again by the next run, which also picks up newly deployed code.
Schedule::command('queue:work --queue='.implode(',', LmsNotificationService::QUEUES).' --tries=3 --timeout=80 --max-time=55')->everyMinute()->withoutOverlapping(5)->runInBackground();

Schedule::call(static fn () => Cache::put('lms:scheduler-heartbeat', now()->timestamp, now()->addWeek()))
    ->everyMinute()->name('lms:scheduler-heartbeat');

Artisan::command('lms:ops-status {--wait=20 : Seconds to wait for a queue worker to run the probe job}', function () {
    $quarantine = Schema::hasTable('lms_uploads') ? LmsUpload::where('status', 'quarantine')->count() : 0;
    $expiredAttempts = Schema::hasTable('quiz_attempts')
        ? QuizAttempt::where('status', 'active')->where('deadline_at', '<=', now())->count()
        : 0;
    $activeLicenses = Schema::hasTable('lms_offline_licenses')
        ? DB::table('lms_offline_licenses')->where('status', 'active')->count()
        : 0;
    $queuedDispatches = Schema::hasTable('lms_notification_dispatches')
        ? DB::table('lms_notification_dispatches')->whereIn('status', ['queued', 'processing'])->count()
        : 0;
    $failedDispatches = Schema::hasTable('lms_notification_dispatches')
        ? DB::table('lms_notification_dispatches')->where('status', 'failed')->count()
        : 0;

    $project = config('lms.fcm_project_id');
    $credentials = config('lms.fcm_credentials');
    $credentialsReadable = is_string($credentials) && is_file($credentials) && is_readable($credentials);
    $projectMatches = $credentialsReadable && filled($project)
        && (json_decode((string) file_get_contents($credentials), true)['project_id'] ?? null) === $project;
    $pushAuthenticated = false;
    if ($projectMatches) {
        try {
            $pushAuthenticated = app(FcmAccessToken::class)->get() !== '';
        } catch (Throwable) {
            // Reported below without details: provider errors can contain credential data.
        }
    }

    $schedulerRunning = now()->timestamp - (int) Cache::get('lms:scheduler-heartbeat') < 180;
    $pendingByQueue = collect(LmsNotificationService::QUEUES)->mapWithKeys(fn (string $queue) => [$queue => Queue::size($queue)])->all();
    $pendingJobs = array_sum($pendingByQueue);

    $probe = 'lms:queue-probe:'.Str::uuid();
    dispatch(static function () use ($probe) {
        Cache::put($probe, true, now()->addMinutes(10));
    });
    $deadline = microtime(true) + (int) $this->option('wait');
    while (! ($workerRunning = Cache::has($probe)) && microtime(true) < $deadline) {
        usleep(500000);
    }
    $failedJobs = Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : 0;

    $problems = array_keys(array_filter([
        'Scheduler tidak berjalan: pasang cron `php artisan schedule:run` setiap menit.' => ! $schedulerRunning,
        'Queue worker tidak memproses job: periksa cron scheduler, lalu storage/logs.' => ! $workerRunning,
        'LMS_FCM_PROJECT_ID belum diisi di .env.' => blank($project),
        'LMS_FCM_CREDENTIALS belum diisi, atau berkasnya tidak bisa dibaca oleh user ini.' => ! $credentialsReadable,
        'project_id di berkas kredensial FCM berbeda dengan LMS_FCM_PROJECT_ID.' => $credentialsReadable && filled($project) && ! $projectMatches,
        'Google menolak kredensial FCM, atau server tidak bisa menghubungi Google.' => $projectMatches && ! $pushAuthenticated,
        "Ada {$failedJobs} job gagal: lihat `php artisan queue:failed`." => $failedJobs > 0,
    ]));

    $this->info(json_encode([
        'push_project_configured' => filled($project),
        'push_credentials_available' => $credentialsReadable,
        'push_authenticated' => $pushAuthenticated,
        'scheduler_running' => $schedulerRunning,
        'queue_worker_running' => $workerRunning,
        'pending_jobs' => $pendingJobs,
        'pending_jobs_by_queue' => $pendingByQueue,
        'failed_jobs' => $failedJobs,
        'antivirus_configured' => filled(config('lms.clamscan_binary')),
        'quarantine_uploads' => $quarantine,
        'overdue_quiz_attempts' => $expiredAttempts,
        'active_offline_licenses' => $activeLicenses,
        'queued_notification_dispatches' => $queuedDispatches,
        'failed_notification_dispatches' => $failedDispatches,
        'problems' => $problems,
    ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
})->purpose('Report operational queue, scan, attempt timeout, offline license, and notification dispatch counts');
