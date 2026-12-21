<?php

namespace Tests\Feature;

use App\Models\Achievement;
use App\Models\Badge;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\Entitlement;
use App\Models\LearningMaterial;
use App\Models\Lesson;
use App\Models\LmsAssignment;
use App\Models\LmsAssignmentSubmission;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\Streak;
use App\Models\User;
use App\Services\GamificationService;
use App\Services\LmsDocumentInspection;
use App\Services\LmsUploadService;
use Database\Seeders\GamificationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class GamificationTriggerTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private User $admin;

    private Course $course;

    private Lesson $lesson;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-05 10:00:00');
        Storage::fake('lms');
        Storage::fake('public');
        $this->seed(GamificationSeeder::class);
        $this->user = User::factory()->create();
        $this->admin = User::factory()->create(['role' => 'super_admin']);
        $this->course = Course::create(['title' => 'Kelas', 'slug' => 'kelas', 'type' => Course::TYPE_ANDROID, 'status' => 'published', 'published_at' => now()]);
        $this->lesson = Lesson::create(['course_id' => $this->course->id, 'title' => 'Modul', 'sort_order' => 1, 'status' => 'published']);
        Entitlement::create(['user_id' => $this->user->id, 'package_type' => Course::TYPE_ANDROID, 'source' => 'manual', 'granted_at' => now()]);
        $this->actingAs($this->user);
    }

    private function material(string $type = 'text_content', array $extra = []): LearningMaterial
    {
        return LearningMaterial::factory()->create($extra + ['lesson_id' => $this->lesson->id, 'material_type' => $type, 'content_text' => 'Isi.',
            'external_url' => 'https://example.com/a', 'youtube_url' => null, 'youtube_video_id' => null, 'pdf_path' => null, 'status' => 'published', 'is_required' => true]);
    }

    private function completeMaterial(LearningMaterial $material): void
    {
        $hash = $this->getJson("/api/v1/lms/materials/{$material->id}/content")->assertOk()->json('data.source_hash');
        foreach (['reached_end', 'confirm'] as $step) {
            $response = $this->postJson("/api/v1/lms/materials/{$material->id}/complete", ['step' => $step, 'source_hash' => $hash])->assertOk();
        }
        $response->assertJsonPath('data.progress.completed', true);
    }

    private function pdf(): LearningMaterial
    {
        $id = $this->actingAs($this->admin)->postJson('/api/v1/lms/uploads', ['purpose' => 'course_material',
            'file' => UploadedFile::fake()->createWithContent('a.pdf', "%PDF-1.4\nfixture")])->assertStatus(202)->json('data.id');
        $this->mock(LmsDocumentInspection::class, fn ($m) => $m->shouldReceive('inspect')->andReturn(1));
        $upload = app(LmsUploadService::class)->scan($id);
        $this->actingAs($this->user);

        return $this->material('pdf_document', ['pdf_upload_id' => $upload->id, 'pdf_path' => $upload->path]);
    }

    /** A quiz the learner can open, without the material itself having counted as today's learning. */
    private function submitQuiz(array $question, string $answer): QuizAttempt
    {
        $material = $this->material();
        DB::table('lms_reading_progress')->insert(['user_id' => $this->user->id, 'material_id' => $material->id, 'completed_at' => now(),
            'source_hash' => hash('sha256', 'text_content|Isi.'), 'reached_end_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $quiz = Quiz::create(['learning_material_id' => $material->id, 'title' => 'Kuis', 'passing_score' => 70, 'is_active' => true, 'is_required' => true,
            'placement' => 'after_material', 'target_course_id' => $this->course->id, 'target_module_id' => $this->lesson->id]);
        $row = $quiz->questions()->create($question + ['question_text' => 'Soal', 'options' => [], 'correct_answer' => '', 'points' => 10]);
        $attempt = $this->postJson("/api/v1/lms/quizzes/{$quiz->id}/attempts", ['request_id' => (string) Str::uuid()])->assertOk()->json('data');
        $saved = $this->postJson("/api/v1/lms/attempts/{$attempt['id']}/answers", ['request_id' => (string) Str::uuid(), 'expected_version' => $attempt['version'],
            'answers' => [['question_id' => $row->id, 'value' => $answer]]])->assertOk()->json('data');
        $this->postJson("/api/v1/lms/attempts/{$attempt['id']}/submit", ['request_id' => (string) Str::uuid(), 'expected_version' => $saved['version']])->assertOk();

        return QuizAttempt::findOrFail($attempt['id']);
    }

    private function assertStreak(int $streak, ?string $date, bool $today): void
    {
        $this->actingAs($this->user)->getJson('/api/v1/streaks')->assertOk()
            ->assertExactJson(['success' => true, 'data' => ['current_streak' => $streak, 'last_activity_date' => $date, 'active_today' => $today]]);
    }

    private function hasBadge(string $code): bool
    {
        return Achievement::where('user_id', $this->user->id)->where('badge_id', Badge::where('code', $code)->value('id'))->exists();
    }

    public function test_completing_a_text_material_starts_a_streak_and_unlocks_the_badge_once(): void
    {
        $this->assertStreak(0, null, false);
        $material = $this->material();
        $this->completeMaterial($material);
        $this->completeMaterial($material);

        $this->assertStreak(1, '2027-01-05', true);
        $this->assertTrue($this->hasBadge('lesson_complete'));
        $this->assertDatabaseCount('achievements', 1);
        $this->getJson('/api/v1/achievements')->assertOk()->assertJsonPath('data.0.badge.code', 'lesson_complete');

        // Opening an already completed material again is not a new completion.
        $this->travelTo('2027-01-06 10:00:00');
        $this->completeMaterial($material);
        $this->assertStreak(1, '2027-01-05', false);
    }

    public function test_completing_a_link_counts(): void
    {
        $this->completeMaterial($this->material('external_link'));
        $this->assertStreak(1, '2027-01-05', true);
    }

    public function test_watching_a_video_to_the_end_counts(): void
    {
        config(['services.youtube.api_key' => 'fixture']);
        Http::fake(['www.googleapis.com/*' => Http::response(['items' => [['id' => 'dQw4w9WgXcQ',
            'status' => ['embeddable' => true, 'privacyStatus' => 'unlisted', 'uploadStatus' => 'processed'], 'contentDetails' => ['duration' => 'PT10S']]]])]);
        $video = LearningMaterial::factory()->youtube()->create(['lesson_id' => $this->lesson->id, 'status' => 'published', 'youtube_video_id' => 'dQw4w9WgXcQ']);
        $session = $this->postJson("/api/v1/lms/materials/{$video->id}/playback", ['request_id' => (string) Str::uuid()])->assertOk()->json('data.session_id');
        foreach ([0, 5, 10] as $i => $position) {
            $this->assertStreak(0, null, false);
            $this->travel($i ? 5 : 0)->seconds();
            $this->postJson("/api/v1/lms/playback/{$session}/events", ['event_id' => (string) Str::uuid(), 'sequence' => $i + 1,
                'position_seconds' => $position, 'state' => 'playing'])->assertOk()->assertJsonPath('data.progress.completed', $position === 10);
        }
        $this->assertStreak(1, '2027-01-05', true);
        $this->assertTrue($this->hasBadge('lesson_complete'));
    }

    public function test_reading_a_pdf_online_counts_after_the_confirmation(): void
    {
        $pdf = $this->pdf();
        $session = $this->postJson("/api/v1/lms/materials/{$pdf->id}/reading", ['request_id' => (string) Str::uuid()])->assertOk()->json('data.session_id');
        foreach ([1 => false, 2 => true] as $sequence => $confirm) {
            $this->assertStreak(0, null, false);
            $this->postJson("/api/v1/lms/reading/{$session}/events", ['event_id' => (string) Str::uuid(), 'sequence' => $sequence, 'page' => 1, 'confirm_read' => $confirm])->assertOk();
        }
        $this->assertStreak(1, '2027-01-05', true);
        $this->assertTrue($this->hasBadge('lesson_complete'));
    }

    public function test_reading_a_pdf_offline_counts_on_the_day_it_was_read_in_jakarta(): void
    {
        $pdf = $this->pdf();
        $license = $this->postJson("/api/v1/lms/materials/{$pdf->id}/offline-license", ['request_id' => (string) Str::uuid(), 'device_id' => 'hp-1', 'platform' => 'android'])
            ->assertStatus(201)->json('data.license_id');
        $event = fn (int $sequence, bool $confirm) => ['event_id' => (string) Str::uuid(), 'license_id' => $license, 'material_id' => $pdf->id, 'sequence' => $sequence,
            'event_type' => 'reading_progress', 'page' => 1, 'confirm_read' => $confirm, 'occurred_at' => '2027-01-05T17:30:00Z'];

        // Read at 00.30 WIB on the 6th (still the 5th in UTC), synchronised on the 7th.
        $this->travelTo('2027-01-07 00:10:00');
        $this->postJson('/api/v1/lms/offline/sync', ['device_id' => 'hp-1', 'events' => [$event(1, false), $event(2, true)]])
            ->assertOk()->assertJsonPath('data.accepted_count', 2);

        // The database keeps local time, so the UTC moment is stored as 00.30 WIB.
        $this->assertDatabaseHas('lms_reading_progress', ['material_id' => $pdf->id, 'reached_end_at' => '2027-01-06 00:30:00', 'completed_at' => '2027-01-06 00:30:00']);
        $this->assertSame(['2027-01-06 00:30:00'], DB::table('lms_offline_sync_events')->distinct()->pluck('occurred_at')->all());

        $this->assertStreak(1, '2027-01-06', false);
        $this->assertTrue($this->hasBadge('lesson_complete'));
    }

    public function test_an_automatically_passed_quiz_counts_and_a_failed_one_does_not(): void
    {
        $question = ['options' => [['label' => 'A', 'value' => 'a'], ['label' => 'B', 'value' => 'b']], 'correct_answer' => 'a'];
        $this->assertFalse($this->submitQuiz($question, 'b')->is_passed);
        $this->assertStreak(0, null, false);
        $this->lesson = Lesson::create(['course_id' => $this->course->id, 'title' => 'Modul 0', 'sort_order' => 0, 'status' => 'published']);
        $this->assertTrue($this->submitQuiz($question, 'a')->is_passed);
        $this->assertStreak(1, '2027-01-05', true);
    }

    public function test_a_manually_graded_quiz_counts_on_the_day_it_was_submitted(): void
    {
        $attempt = $this->submitQuiz(['question_type' => 'case_study', 'rubric' => [['id' => 'a', 'label' => 'Analisis', 'max_points' => 10]]], 'Jawaban.');
        $this->assertStreak(0, null, false);

        $this->travelTo('2027-01-06 09:00:00');
        $this->actingAs($this->admin)->postJson("/api/v1/admin/lms/reviews/{$attempt->id}/draft", ['request_id' => (string) Str::uuid(), 'expected_version' => $attempt->grade_version,
            'reason' => 'Sesuai rubrik.', 'grades' => [['question_id' => $attempt->snapshot['questions'][0]['id'], 'points' => 9, 'criteria' => ['a' => 9]]]])->assertOk();
        $this->assertStreak(0, null, false);
        $this->actingAs($this->admin)->postJson("/api/v1/admin/lms/reviews/{$attempt->id}/publish", ['request_id' => (string) Str::uuid(),
            'expected_version' => $attempt->grade_version + 1, 'reason' => 'Sesuai rubrik.'])->assertOk();

        $this->assertStreak(1, '2027-01-05', false);
        $this->assertDatabaseMissing('streaks', ['user_id' => $this->admin->id]);
    }

    public function test_a_passed_assignment_counts_on_the_day_it_was_submitted(): void
    {
        $assignment = LmsAssignment::create(['course_id' => $this->course->id, 'lesson_id' => $this->lesson->id, 'code' => 'T1', 'title' => 'Tugas', 'instructions' => 'Kerjakan.',
            'status' => 'published', 'is_required' => true, 'max_score' => 100, 'passing_score' => 75, 'weight' => 1, 'published_at' => now()]);
        $submission = LmsAssignmentSubmission::create(['assignment_id' => $assignment->id, 'user_id' => $this->user->id, 'version' => 1, 'receipt_code' => 'R1',
            'request_id' => (string) Str::uuid(), 'payload_hash' => 'x', 'files_snapshot' => [], 'assignment_snapshot' => [], 'submitted_at' => now()]);
        $publish = fn (int $version, int $score) => $this->actingAs($this->admin)->postJson("/api/v1/admin/lms/submissions/{$submission->id}/publish",
            ['request_id' => (string) Str::uuid(), 'expected_version' => $version, 'score' => $score, 'feedback' => 'Umpan balik.', 'reason' => 'Penilaian tugas.'])->assertOk();

        $this->travelTo('2027-01-06 09:00:00');
        $publish(0, 40);
        $this->assertStreak(0, null, false);
        $publish(1, 80);
        $this->assertStreak(1, '2027-01-05', false);
    }

    public function test_streak_counts_calendar_days_in_jakarta(): void
    {
        $this->travelTo('2027-01-05 23:59:00');
        GamificationService::recordLearning($this->user);
        $this->travelTo('2027-01-06 00:01:00');
        $this->assertSame(2, GamificationService::recordLearning($this->user)->current_streak);
        $this->assertSame(2, GamificationService::recordLearning($this->user)->current_streak);

        // Late news about an earlier day, and a device clock that is ahead past midnight.
        $this->assertSame(2, GamificationService::recordLearning($this->user, now()->subDay())->current_streak);
        $this->travelTo('2027-01-06 23:58:00');
        $this->assertSame('2027-01-06', GamificationService::recordLearning($this->user, now()->addMinutes(4))->last_activity_date->toDateString());

        $this->travelTo('2027-01-07 12:00:00');
        $this->assertStreak(2, '2027-01-06', false);
        $this->travelTo('2027-01-08 09:00:00');
        $this->assertStreak(0, '2027-01-06', false);
        $this->assertSame(1, GamificationService::recordLearning($this->user)->current_streak);
        $this->assertDatabaseCount('streaks', 1);
    }

    public function test_seven_days_in_a_row_unlock_streak_7(): void
    {
        for ($day = 1; $day <= 7; $day++) {
            $this->assertFalse($this->hasBadge('streak_7'));
            $this->travelTo("2027-02-0{$day} 08:00:00");
            GamificationService::learned($this->user->id);
        }
        $this->assertTrue($this->hasBadge('streak_7'));
    }

    private function passedAttempt(int $quizId, array $extra = []): void
    {
        QuizAttempt::create($extra + ['quiz_id' => $quizId, 'user_id' => $this->user->id, 'status' => 'submitted', 'source_hash' => 's', 'score' => 100, 'answers' => [],
            'snapshot' => ['grading_policy' => 'highest', 'passing_score' => 70], 'version' => 1, 'started_at' => now(), 'submitted_at' => now()])
            ->forceFill(['is_passed' => $extra['is_passed'] ?? true, 'grade_status' => 'published'])->save();
    }

    public function test_quiz_master_needs_ten_different_passed_quizzes(): void
    {
        $material = $this->material()->id;
        $quizzes = array_map(fn (int $i) => Quiz::create(['learning_material_id' => $material, 'title' => "Kuis {$i}", 'passing_score' => 70, 'is_active' => true])->id, range(1, 10));
        for ($i = 0; $i < 10; $i++) {
            $this->passedAttempt($quizzes[0]);
        }
        foreach (array_slice($quizzes, 1, 8) as $quiz) {
            $this->passedAttempt($quiz);
        }
        // Passed once, but the quiz takes the average, so the learner has not passed it.
        $average = ['snapshot' => ['grading_policy' => 'average', 'passing_score' => 70]];
        $this->passedAttempt($quizzes[9], $average);
        $this->passedAttempt($quizzes[9], $average + ['score' => 0, 'is_passed' => false]);
        GamificationService::evaluateBadges($this->user);
        $this->assertFalse($this->hasBadge('quiz_master'));

        $this->passedAttempt(Quiz::create(['learning_material_id' => $material, 'title' => 'Kuis 11', 'passing_score' => 70, 'is_active' => true])->id);
        GamificationService::evaluateBadges($this->user);
        $this->assertTrue($this->hasBadge('quiz_master'));
    }

    public function test_issuing_a_certificate_unlocks_certified_without_counting_as_learning(): void
    {
        $material = $this->material();
        DB::table('lms_reading_progress')->insert(['user_id' => $this->user->id, 'material_id' => $material->id, 'completed_at' => now(),
            'source_hash' => hash('sha256', 'text_content|Isi.'), 'reached_end_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $this->postJson("/api/v1/lms/courses/{$this->course->id}/certificate")->assertSuccessful();

        $this->assertTrue($this->hasBadge('certified'));
        $this->assertStreak(0, null, false);
    }

    public function test_a_gamification_failure_does_not_fail_or_roll_back_the_learning(): void
    {
        Exceptions::fake();
        Streak::creating(fn () => throw new \RuntimeException('streak store is broken'));
        $this->completeMaterial($this->material());

        $this->assertDatabaseCount('streaks', 0);
        $this->assertNotNull(DB::table('lms_reading_progress')->value('completed_at'));
        Exceptions::assertReported(\RuntimeException::class);
    }

    public function test_a_rolled_back_completion_does_not_count(): void
    {
        try {
            DB::transaction(function () {
                GamificationService::learned($this->user->id);
                throw new \RuntimeException('rolled back');
            });
        } catch (\RuntimeException) {
        }
        $this->assertStreak(0, null, false);
    }

    public function test_backfill_awards_proven_badges_only_with_apply_and_invents_no_streak(): void
    {
        $material = $this->material();
        DB::table('lms_reading_progress')->insert(['user_id' => $this->user->id, 'material_id' => $material->id, 'completed_at' => now()->subYear(),
            'source_hash' => 'x', 'created_at' => now(), 'updated_at' => now()]);
        $certificate = fn (User $user, string $status, string $type = 'course_completion') => Certificate::create(['user_id' => $user->id, 'title' => 'S', 'type' => $type,
            'certificate_number' => (string) Str::uuid(), 'issued_at' => now(), 'status' => $status]);
        $certificate($this->user, 'valid');
        $certificate($this->admin, 'revoked');

        $this->artisan('gamification:backfill')->expectsOutput('Dry run; would award: 2')->assertSuccessful();
        $this->assertDatabaseCount('achievements', 0);
        $this->artisan('gamification:backfill --apply')->expectsOutput('Awarded: 2')->assertSuccessful();
        $this->artisan('gamification:backfill --apply')->expectsOutput('Awarded: 0')->assertSuccessful();

        $this->assertTrue($this->hasBadge('lesson_complete'));
        $this->assertTrue($this->hasBadge('certified'));
        $this->assertDatabaseCount('achievements', 2);
        $this->assertDatabaseCount('streaks', 0);
    }
}
