<?php

namespace Tests\Feature;

use App\Services\FcmAccessToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class LmsOpsStatusTest extends TestCase
{
    use RefreshDatabase;

    private ?string $credentials = null;

    protected function tearDown(): void
    {
        if ($this->credentials) {
            unlink($this->credentials);
        }
        parent::tearDown();
    }

    /** @return array<string, mixed> */
    private function opsStatus(): array
    {
        $this->assertSame(0, Artisan::call('lms:ops-status', ['--wait' => 0]));

        return json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);
    }

    private function configureFcm(string $projectInFile): void
    {
        $this->credentials = tempnam(sys_get_temp_dir(), 'fcm');
        file_put_contents($this->credentials, json_encode(['project_id' => $projectInFile]));
        config(['lms.fcm_project_id' => 'vbat-qa', 'lms.fcm_credentials' => $this->credentials]);
    }

    public function test_reports_every_missing_piece(): void
    {
        config(['lms.fcm_project_id' => null, 'lms.fcm_credentials' => null, 'queue.default' => 'database']);

        $status = $this->opsStatus();

        $this->assertFalse($status['scheduler_running']);
        $this->assertFalse($status['queue_worker_running']);
        $this->assertFalse($status['push_authenticated']);
        $this->assertCount(4, $status['problems']);
        $this->assertSame(0, $status['pending_jobs']);
        $this->assertSame(1, $this->opsStatus()['pending_jobs']);
    }

    public function test_reports_healthy_when_scheduler_worker_and_fcm_respond(): void
    {
        $this->configureFcm('vbat-qa');
        $this->mock(FcmAccessToken::class, fn ($m) => $m->shouldReceive('get')->andReturn('token'));
        Cache::put('lms:scheduler-heartbeat', now()->timestamp);

        $status = $this->opsStatus();

        $this->assertTrue($status['scheduler_running']);
        $this->assertTrue($status['queue_worker_running']);
        $this->assertTrue($status['push_authenticated']);
        $this->assertSame([], $status['problems']);
    }

    public function test_rejects_credentials_of_another_project_and_hides_provider_errors(): void
    {
        $this->configureFcm('other-project');
        $this->assertStringContainsString('berbeda', implode(' ', $this->opsStatus()['problems']));

        config(['lms.fcm_project_id' => 'other-project']);
        $this->mock(FcmAccessToken::class, fn ($m) => $m->shouldReceive('get')->andThrow(new \RuntimeException('private-key-data')));
        $status = $this->opsStatus();
        $this->assertFalse($status['push_authenticated']);
        $this->assertStringNotContainsString('private-key-data', json_encode($status));
    }
}
