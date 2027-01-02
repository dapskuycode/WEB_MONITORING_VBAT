<?php

namespace Tests\Feature\WhiteBox;

use App\Livewire\Admin\UserManager;
use App\Models\Entitlement;
use App\Models\LearningMaterial;
use App\Models\LmsUpload;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\TestCase;

class OfflineLearningTest extends TestCase
{
    use BuildsLms, RefreshDatabase;

    private const DEVICE = 'device-a1';

    private User $student;

    private LearningMaterial $pdf;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-20 10:00:00');
        Storage::fake('lms');
        Storage::fake('public');
        $this->student = $this->student();
        $this->pdf = $this->pdf();
        $this->actingAs($this->student, 'sanctum');
    }

    private function pdf(int $pages = 2): LearningMaterial
    {
        $id = (string) Str::uuid();
        $path = "learning/pdfs/{$id}.pdf";
        Storage::disk('lms')->put($path, '%PDF-1.4 '.$id);
        LmsUpload::create(['id' => $id, 'user_id' => User::factory()->create()->id, 'purpose' => 'course_material', 'original_name' => 'modul.pdf', 'mime_type' => 'application/pdf',
            'size_bytes' => 1000, 'sha256' => hash('sha256', '%PDF-1.4 '.$id), 'path' => $path, 'status' => 'ready', 'page_count' => $pages]);

        return $this->material(null, ['material_type' => 'pdf_document', 'content_text' => null, 'pdf_upload_id' => $id, 'pdf_path' => $path]);
    }

    private function issue(?LearningMaterial $material = null, string $device = self::DEVICE, ?string $key = null): TestResponse
    {
        return $this->postJson('/api/v1/lms/materials/'.($material ?? $this->pdf)->id.'/offline-license', ['request_id' => $key ?? (string) Str::uuid(), 'device_id' => $device]);
    }

    private function license(): string
    {
        return $this->issue()->assertCreated()->json('data.license_id');
    }

    /** @param array<string, mixed> $event */
    private function syncOne(string $license, array $event = [], array $body = []): TestResponse
    {
        return $this->postJson('/api/v1/lms/offline/sync', ['device_id' => self::DEVICE, 'events' => [[
            'event_id' => (string) Str::uuid(), 'license_id' => $license, 'material_id' => $this->pdf->id, 'sequence' => 1, 'event_type' => 'reading_progress',
            'occurred_at' => now()->toIso8601String(), 'page' => 1, ...$event,
        ]], ...$body])->assertOk();
    }

    private function assertRejected(string $reason, TestResponse $response): void
    {
        $response->assertJsonPath('data.rejected_count', 1)->assertJsonPath('data.accepted_count', 0)->assertJsonPath('data.results.0.reason', $reason);
        $this->assertSame(0, DB::table('lms_reading_progress')->whereNotNull('completed_at')->count());
    }

    public function test_the_list_shows_own_licences_per_device_and_marks_ended_ones(): void
    {
        $id = $this->license();
        $other = $this->issue($this->pdf(), 'device-a2')->assertCreated()->json('data.license_id');

        $this->getJson('/api/v1/lms/offline/licenses')->assertOk()->assertJsonCount(2, 'data.licenses')->assertJsonCount(2, 'data.devices')->assertJsonPath('data.max_devices', 2);
        $this->getJson('/api/v1/lms/offline/licenses?device_id=device-a2')->assertOk()->assertJsonCount(1, 'data.licenses')->assertJsonPath('data.licenses.0.license_id', $other);

        $this->travel(168)->hours();
        $this->getJson('/api/v1/lms/offline/licenses?device_id='.self::DEVICE)->assertOk()->assertJsonPath('data.licenses.0.license_id', $id)->assertJsonPath('data.licenses.0.status', 'expired');

        $this->actingAs($this->student(), 'sanctum')->getJson('/api/v1/lms/offline/licenses')->assertOk()->assertJsonCount(0, 'data.licenses')->assertJsonCount(0, 'data.devices');
    }

    public function test_a_second_request_for_the_same_document_refreshes_the_licence_instead_of_adding_one(): void
    {
        $id = $this->license();
        $this->travel(2)->days();

        $this->issue()->assertCreated()->assertJsonPath('data.license_id', $id)->assertJsonPath('data.expires_at', now()->addHours(168)->toIso8601String());

        $this->assertSame(1, DB::table('lms_offline_licenses')->count());
    }

    public function test_a_used_request_id_answers_only_for_the_same_document_and_device(): void
    {
        $key = (string) Str::uuid();
        $id = $this->issue(key: $key)->assertCreated()->json('data.license_id');

        $this->issue(key: $key)->assertCreated()->assertJsonPath('data.license_id', $id);
        $this->issue($this->pdf(), key: $key)->assertConflict();
        $this->issue(device: 'device-a2', key: $key)->assertConflict();
    }

    public function test_the_storage_quota_of_a_device_is_exact(): void
    {
        config(['lms.offline_quota_bytes' => 2000]);
        $this->license();
        $this->issue($this->pdf())->assertCreated();
        $this->issue($this->pdf())->assertUnprocessable();
        $this->issue($this->pdf(), 'device-a2')->assertCreated();
        // The same document does not count twice.
        $this->issue()->assertCreated();
    }

    public function test_only_the_owner_or_an_admin_revokes_a_licence(): void
    {
        $id = $this->license();
        $url = "/api/v1/lms/offline/licenses/{$id}";
        $this->actingAs($this->student(), 'sanctum')->postJson($url.'/revoke')->assertForbidden();

        $this->actingAs($this->student, 'sanctum')->postJson($url.'/revoke')->assertOk()->assertJsonPath('data.status', 'revoked')->assertJsonPath('data.revoke_reason', 'user_revoked');
        $this->get($url.'/file', ['X-LMS-Device-Id' => self::DEVICE])->assertForbidden();
        $this->postJson($url.'/renew', ['device_id' => self::DEVICE])->assertForbidden();
        $this->postJson('/api/v1/lms/offline/licenses/'.Str::uuid().'/revoke')->assertNotFound();

        $second = $this->license();
        $this->assertNotSame($id, $second);
        $this->actingAs($this->admin(), 'sanctum')->postJson("/api/v1/lms/offline/licenses/{$second}/revoke")->assertOk()->assertJsonPath('data.revoke_reason', 'admin_revoked');
        $this->actingAs($this->student, 'sanctum');
        $third = $this->license();
        $this->actingAs($this->admin(), 'sanctum')->postJson("/api/v1/lms/offline/licenses/{$third}/revoke", ['reason' => 'Ponsel hilang'])->assertOk()->assertJsonPath('data.revoke_reason', 'Ponsel hilang');
    }

    public function test_an_admin_revokes_the_device_of_someone_else_but_a_student_only_an_own_one(): void
    {
        $this->license();
        $this->actingAs($this->student(), 'sanctum')->postJson('/api/v1/lms/offline/devices/'.self::DEVICE.'/revoke', ['user_id' => $this->student->id])
            ->assertOk()->assertJsonPath('data.revoked_licenses', 0);
        $this->assertDatabaseHas('lms_offline_licenses', ['user_id' => $this->student->id, 'status' => 'active']);

        $this->actingAs($this->admin(), 'sanctum')->postJson('/api/v1/lms/offline/devices/'.self::DEVICE.'/revoke', ['user_id' => $this->student->id])
            ->assertOk()->assertJsonPath('data.revoked_licenses', 1);

        $this->actingAs($this->student, 'sanctum');
        $this->issue()->assertForbidden();
    }

    public function test_a_licence_is_not_renewed_after_the_document_became_a_reading_text(): void
    {
        $id = $this->license();
        $this->pdf->update(['material_type' => 'text_content', 'content_text' => 'Isi baru', 'pdf_upload_id' => null, 'pdf_path' => null]);

        $this->postJson("/api/v1/lms/offline/licenses/{$id}/renew", ['device_id' => self::DEVICE])->assertUnprocessable();
    }

    public function test_renewal_checks_owner_device_and_current_access(): void
    {
        $id = $this->license();
        $url = "/api/v1/lms/offline/licenses/{$id}/renew";
        $this->postJson($url, ['device_id' => 'device-a2'])->assertForbidden();
        $this->actingAs($this->student(), 'sanctum')->postJson($url, ['device_id' => self::DEVICE])->assertNotFound();

        $this->actingAs($this->student, 'sanctum');
        Entitlement::where('user_id', $this->student->id)->update(['expires_at' => now()->addHours(5)]);
        $this->postJson($url, ['device_id' => self::DEVICE])->assertOk()->assertJsonPath('data.expires_at', now()->addHours(5)->toIso8601String());

        Entitlement::where('user_id', $this->student->id)->update(['status' => 'revoked']);
        $this->postJson($url, ['device_id' => self::DEVICE])->assertForbidden();
    }

    public function test_reading_in_order_completes_the_document_once(): void
    {
        $id = $this->license();
        $this->syncOne($id, ['page' => 1])->assertJsonPath('data.results.0.progress.percent', 50);
        $this->syncOne($id, ['sequence' => 2, 'page' => 2, 'confirm_read' => true])->assertJsonPath('data.results.0.progress.completed', true)->assertJsonPath('data.results.0.progress.percent', 100);

        // Going back to page 1 keeps the completion.
        $this->syncOne($id, ['sequence' => 3, 'page' => 1])->assertJsonPath('data.results.0.progress.completed', true)->assertJsonPath('data.results.0.progress.max_page', 2);
        $this->assertSame(1, DB::table('lms_reading_progress')->whereNotNull('completed_at')->count());
    }

    public function test_each_invalid_event_is_rejected_with_its_own_reason_and_no_progress(): void
    {
        $id = $this->license();

        $this->assertRejected('invalid_page_or_completion_order', $this->syncOne($id, ['page' => 3]));
        $this->assertRejected('invalid_page_or_completion_order', $this->syncOne($id, ['page' => null]));
        $this->assertRejected('invalid_page_or_completion_order', $this->syncOne($id, ['page' => 1, 'confirm_read' => true]));
        $this->assertRejected('license_invalid_or_expired', $this->syncOne($id, ['license_id' => null]));
        $this->assertRejected('license_invalid_or_expired', $this->syncOne((string) Str::uuid()));
        $this->assertRejected('license_invalid_or_expired', $this->syncOne($id, ['material_id' => $this->pdf()->id]));
        $this->assertRejected('clock_skew_exceeded', $this->syncOne($id, [], ['client_time' => now()->addSeconds(301)->toIso8601String()]));
        $this->assertRejected('device_unauthorized', $this->syncOne($id, [], ['device_id' => 'device-unknown']));

        $foreign = $this->actingAs($this->student(), 'sanctum')->issue()->assertCreated()->json('data.license_id');
        $this->actingAs($this->student, 'sanctum');
        $this->assertRejected('license_invalid_or_expired', $this->syncOne($foreign));
    }

    public function test_the_clock_limits_are_inclusive(): void
    {
        $id = $this->license();
        $this->syncOne($id, ['occurred_at' => now()->addSeconds(300)->toIso8601String()], ['client_time' => now()->addSeconds(300)->toIso8601String()])->assertJsonPath('data.accepted_count', 1);
        $this->syncOne($id, ['sequence' => 2, 'occurred_at' => now()->subSeconds(86400)->toIso8601String()])->assertJsonPath('data.accepted_count', 1);
        $this->assertRejected('event_too_old', $this->syncOne($id, ['sequence' => 3, 'occurred_at' => now()->subSeconds(86401)->toIso8601String()]));
    }

    public function test_reading_after_the_access_was_revoked_is_not_counted(): void
    {
        $id = $this->license();
        Entitlement::where('user_id', $this->student->id)->update(['status' => 'revoked']);

        $this->assertRejected('entitlement_revoked_or_expired', $this->syncOne($id));
    }

    public function test_a_used_event_id_with_other_content_is_a_conflict_and_a_rejected_one_stays_rejected(): void
    {
        $id = $this->license();
        $event = ['event_id' => (string) Str::uuid(), 'page' => 1, 'occurred_at' => now()->toIso8601String()];
        $this->syncOne($id, $event)->assertJsonPath('data.accepted_count', 1);
        $this->syncOne($id, $event)->assertJsonPath('data.accepted_count', 1)->assertJsonPath('data.results.0.idempotent_replay', true);
        $this->assertRejected('event_id_conflict', $this->syncOne($id, [...$event, 'page' => 2]));

        $bad = ['event_id' => (string) Str::uuid(), 'sequence' => 2, 'page' => 9, 'occurred_at' => now()->toIso8601String()];
        $this->syncOne($id, $bad)->assertJsonPath('data.rejected_count', 1);
        $this->syncOne($id, $bad)->assertJsonPath('data.rejected_count', 1)->assertJsonPath('data.results.0.idempotent_replay', true);
    }

    public function test_a_password_or_role_change_by_the_admin_really_revokes_the_licences(): void
    {
        $id = $this->license();
        $admin = $this->admin();

        $this->actingAs($admin, 'sanctum')->putJson('/api/v1/admin/users/'.$this->student->id, ['role' => 'technician'])->assertOk();

        $this->actingAs($this->student->fresh(), 'sanctum');
        $this->getJson('/api/v1/lms/offline/licenses')->assertOk()->assertJsonPath('data.licenses.0.status', 'revoked');
        $this->get("/api/v1/lms/offline/licenses/{$id}/file", ['X-LMS-Device-Id' => self::DEVICE])->assertForbidden();
        $this->issue()->assertCreated();
    }

    public function test_the_users_page_revokes_the_licences_like_the_api_does(): void
    {
        foreach ([['role' => 'technician'], ['password' => 'Sandi-Baru1', 'password_confirmation' => 'Sandi-Baru1']] as $n => $change) {
            $this->actingAs($this->student->fresh(), 'sanctum');
            $id = $this->license();
            $this->actingAs($this->admin());
            $page = Livewire::test(UserManager::class)->call('openEditModal', $this->student->id);
            foreach ($change as $field => $value) {
                $page->set($field, $value);
            }
            $page->call('save')->assertHasNoErrors();

            $this->assertSame('revoked', DB::table('lms_offline_licenses')->where('id', $id)->value('status'), "change {$n}");
        }
    }

    public function test_a_push_token_is_revoked_for_the_own_device_only(): void
    {
        $token = ['device_id' => 'phone-01', 'push_token' => 'fcm-token-'.str_repeat('x', 40), 'platform' => 'android'];
        $this->postJson('/api/v1/lms/notifications/push-token', $token)->assertOk();
        $url = '/api/v1/lms/notifications/push-token/revoke';

        $this->actingAs(User::factory()->create(), 'sanctum')->postJson($url, ['device_id' => 'phone-01'])->assertOk()->assertJsonPath('data.revoked', false);
        $this->actingAs($this->student, 'sanctum')->postJson($url, ['device_id' => 'abc'])->assertUnprocessable();
        $this->postJson($url, ['device_id' => 'phone-01'])->assertOk()->assertJsonPath('data.revoked', true);
        $this->assertSame(0, DB::table('lms_device_push_tokens')->where('status', 'active')->count());
    }
}
