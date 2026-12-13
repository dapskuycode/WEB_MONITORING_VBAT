<?php

namespace Tests\Feature\Api;

use App\Models\Course;
use App\Models\Entitlement;
use App\Models\LearningMaterial;
use App\Models\Lesson;
use App\Models\Quiz;
use App\Models\QuizQuestion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class LmsMaterialCompletionTest extends TestCase
{
    use RefreshDatabase;

    private User $student;

    private Course $course;

    private LearningMaterial $text;

    private LearningMaterial $link;

    private Quiz $quiz;

    private QuizQuestion $question;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeTime();
        $this->student = User::factory()->create(['role' => 'teknisi']);
        $this->course = Course::create(['code' => 'CRS-T12', 'title' => 'Kelas T12', 'slug' => 'kelas-t12', 'type' => Course::TYPE_IPHONE, 'status' => 'published', 'published_at' => now()]);
        $lesson = Lesson::create(['course_id' => $this->course->id, 'code' => 'MOD-T12', 'title' => 'Modul', 'sort_order' => 1, 'status' => 'published']);
        $this->text = LearningMaterial::factory()->create(['lesson_id' => $lesson->id, 'material_type' => 'text_content', 'content_text' => 'Isi bacaan wajib.',
            'external_url' => null, 'youtube_url' => null, 'youtube_video_id' => null, 'pdf_path' => null, 'status' => 'published', 'is_required' => true, 'sort_order' => 1]);
        $this->link = LearningMaterial::factory()->create(['lesson_id' => $lesson->id, 'material_type' => 'external_link', 'external_url' => 'https://example.com/panduan',
            'content_text' => null, 'youtube_url' => null, 'youtube_video_id' => null, 'pdf_path' => null, 'status' => 'published', 'is_required' => true, 'sort_order' => 2]);
        $this->quiz = Quiz::create(['learning_material_id' => $this->link->id, 'title' => 'Kuis Tautan', 'max_attempts' => 0, 'passing_score' => 70, 'is_active' => true,
            'is_required' => true, 'placement' => 'after_material', 'target_course_id' => $this->course->id, 'target_module_id' => $lesson->id]);
        $this->question = $this->quiz->questions()->create(['question_text' => 'Pilih satu', 'options' => [['label' => 'Pertama', 'value' => 'a'], ['label' => 'Kedua', 'value' => 'b']], 'correct_answer' => 'a', 'points' => 1]);
        Entitlement::create(['user_id' => $this->student->id, 'package_type' => Course::TYPE_IPHONE, 'source' => 'manual', 'granted_at' => now()]);
        $this->actingAs($this->student);
    }

    private function complete(LearningMaterial $material, string $step, ?string $hash = null)
    {
        $hash ??= $this->getJson("/api/v1/lms/materials/{$material->id}/content")->assertOk()->json('data.source_hash');

        return $this->postJson("/api/v1/lms/materials/{$material->id}/complete", ['step' => $step, 'source_hash' => $hash]);
    }

    private function finish(LearningMaterial $material): void
    {
        $this->complete($material, 'reached_end')->assertOk();
        $this->complete($material, 'confirm')->assertOk()->assertJsonPath('data.progress.completed', true);
    }

    /** @return array<string, mixed> */
    private function activity(string $kind, int $id): array
    {
        $activities = collect($this->getJson("/api/v1/lms/courses/{$this->course->id}")->assertOk()->json('data.modules'))->flatMap(fn ($m) => $m['activities']);

        return $activities->first(fn ($a) => $a['kind'] === $kind && $a['id'] === $id);
    }

    public function test_text_material_completes_after_reached_end_and_confirm(): void
    {
        $this->getJson("/api/v1/lms/materials/{$this->text->id}/content")->assertOk()
            ->assertJsonPath('data.content_text', 'Isi bacaan wajib.')->assertJsonPath('data.external_url', null)
            ->assertJsonPath('data.progress.reached_end', false)->assertJsonPath('data.progress.completed', false);
        $this->complete($this->text, 'reached_end')->assertOk()->assertJsonPath('data.progress.reached_end', true)->assertJsonPath('data.progress.completed', false)
            ->assertJsonMissingPath('data.content_text');
        $this->complete($this->text, 'reached_end')->assertOk();
        $this->complete($this->text, 'confirm')->assertOk()->assertJsonPath('data.progress.completed', true);
        $this->complete($this->text, 'confirm')->assertOk()->assertJsonPath('data.progress.completed', true);
        $this->assertDatabaseCount('lms_reading_progress', 1);
        $this->assertTrue($this->activity('material', $this->text->id)['progress']['completed']);
    }

    public function test_confirm_without_reached_end_is_rejected(): void
    {
        $this->complete($this->text, 'confirm')->assertUnprocessable()->assertJsonPath('message', 'Baca sampai akhir atau buka tautan sebelum menandai selesai.');
        $this->complete($this->text, 'skip')->assertUnprocessable();
        $this->postJson("/api/v1/lms/materials/{$this->text->id}/complete", ['step' => 'confirm'])->assertUnprocessable();
    }

    public function test_link_material_completes(): void
    {
        $this->finish($this->text);
        $this->getJson("/api/v1/lms/materials/{$this->link->id}/content")->assertOk()
            ->assertJsonPath('data.external_url', 'https://example.com/panduan')->assertJsonPath('data.content_text', null);
        $this->finish($this->link);
        $this->assertTrue($this->activity('material', $this->link->id)['progress']['completed']);
    }

    public function test_locked_material_cannot_be_completed(): void
    {
        $hash = hash('sha256', 'external_link|https://example.com/panduan');
        $this->complete($this->link, 'reached_end', $hash)->assertForbidden()->assertJsonPath('message', 'Selesaikan aktivitas wajib sebelumnya terlebih dahulu.');
        $this->getJson("/api/v1/lms/materials/{$this->link->id}/content")->assertForbidden();
        $this->assertDatabaseCount('lms_reading_progress', 0);
    }

    public function test_non_text_or_link_material_is_rejected(): void
    {
        $video = LearningMaterial::factory()->youtube()->create(['lesson_id' => $this->text->lesson_id, 'status' => 'published', 'is_required' => false, 'sort_order' => 0]);
        $this->getJson("/api/v1/lms/materials/{$video->id}/content")->assertUnprocessable();
        $this->complete($video, 'reached_end', str_repeat('a', 64))->assertUnprocessable();
    }

    public function test_completion_unlocks_attached_quiz_and_reaches_100_percent(): void
    {
        $this->assertFalse($this->activity('quiz', $this->quiz->id)['can_open']);
        $this->finish($this->text);
        $this->finish($this->link);
        $this->assertTrue($this->activity('quiz', $this->quiz->id)['can_open']);

        $attempt = $this->postJson("/api/v1/lms/quizzes/{$this->quiz->id}/attempts", ['request_id' => (string) Str::uuid()])->assertOk()->json('data');
        $saved = $this->postJson("/api/v1/lms/attempts/{$attempt['id']}/answers", ['request_id' => (string) Str::uuid(), 'expected_version' => $attempt['version'],
            'answers' => [['question_id' => $this->question->id, 'value' => 'a']]])->assertOk()->json('data');
        $this->postJson("/api/v1/lms/attempts/{$attempt['id']}/submit", ['request_id' => (string) Str::uuid(), 'expected_version' => $saved['version']])->assertOk();

        $this->getJson("/api/v1/lms/courses/{$this->course->id}")->assertOk()->assertJsonPath('data.course.progress.percent', 100)
            ->assertJsonPath('data.course.progress.completed', true);
    }

    public function test_content_change_requires_completion_again(): void
    {
        $old = $this->getJson("/api/v1/lms/materials/{$this->text->id}/content")->json('data.source_hash');
        $this->finish($this->text);
        $this->text->update(['content_text' => 'Isi bacaan yang diperbarui.']);
        $this->assertFalse($this->activity('material', $this->text->id)['progress']['completed']);
        $this->complete($this->text, 'reached_end', $old)->assertStatus(409)->assertJsonPath('message', 'Materi sudah diperbarui, muat ulang.');
        $this->finish($this->text);
    }

    public function test_student_without_entitlement_gets_403(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'teknisi']));
        $this->getJson("/api/v1/lms/materials/{$this->text->id}/content")->assertForbidden();
        $this->complete($this->text, 'reached_end', str_repeat('a', 64))->assertForbidden();
        $this->assertDatabaseCount('lms_reading_progress', 0);
    }
}
