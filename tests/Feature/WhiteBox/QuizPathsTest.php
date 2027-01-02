<?php

namespace Tests\Feature\WhiteBox;

use App\Models\Entitlement;
use App\Models\LearningMaterial;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Services\LmsGradingService;
use App\Services\LmsMaterialCompletionService;
use App\Services\QuizAttemptService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Basis paths of QuizAttemptService::mutate and the automatic grading. See docs/testing/white-box.md. */
class QuizPathsTest extends TestCase
{
    use BuildsLms, RefreshDatabase;

    private User $student;

    private LearningMaterial $material;

    private Quiz $quiz;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-20 10:00:00');
        $this->student = $this->student();
        $this->material = $this->material(null, ['is_required' => true]);
        $this->quiz = $this->quiz($this->material, ['time_limit_minutes' => 10, 'placement' => 'after_material', 'target_course_id' => $this->material->lesson->course_id]);
        $this->read();
        $this->actingAs($this->student, 'sanctum');
    }

    private function read(): void
    {
        DB::table('lms_reading_progress')->insert(['user_id' => $this->student->id, 'material_id' => $this->material->id, 'source_hash' => LmsMaterialCompletionService::sourceHash($this->material->fresh()),
            'last_page' => 1, 'max_page' => 1, 'reached_end_at' => now(), 'completed_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    }

    /** @return array<string, mixed> */
    private function start(): array
    {
        return $this->postJson("/api/v1/lms/quizzes/{$this->quiz->id}/attempts", $this->keyed())->assertOk()->json('data');
    }

    /** @param array<string, mixed> $input */
    private function send(int $attempt, string $step, array $input = []): TestResponse
    {
        return $this->postJson("/api/v1/lms/attempts/{$attempt}/{$step}", $this->keyed(['expected_version' => 0, ...$input]));
    }

    private function questionId(): int
    {
        return $this->quiz->questions()->value('id');
    }

    public function test_submit_after_the_source_changed_invalidates_the_attempt_without_a_grade(): void
    {
        $attempt = $this->start();
        $this->material->update(['content_text' => 'Isi yang sudah diperbaiki.']);
        $this->read();

        $this->send($attempt['id'], 'submit')->assertOk()->assertJsonPath('data.status', 'invalidated')->assertJsonPath('data.final_reason', 'source_changed')->assertJsonPath('data.score', null);

        $this->assertDatabaseCount('lms_grade_revisions', 0);
    }

    public function test_submit_at_the_deadline_grades_what_was_saved_before_it(): void
    {
        $attempt = $this->start();
        $this->send($attempt['id'], 'answers', ['answers' => [['question_id' => $this->questionId(), 'value' => 'a']]])->assertOk();

        $this->travel(10)->minutes();
        $this->send($attempt['id'], 'answers', ['expected_version' => 1, 'answers' => [['question_id' => $this->questionId(), 'value' => 'b']]])->assertOk()
            ->assertJsonPath('data.status', 'expired')->assertJsonPath('data.score', 100)->assertJsonPath('data.passed', true);
        $this->assertSame('2026-12-20 10:10:00', QuizAttempt::sole()->submitted_at->format('Y-m-d H:i:s'));
    }

    public function test_submit_one_second_before_the_deadline_counts_as_submitted(): void
    {
        $attempt = $this->start();
        $this->travel(599)->seconds();

        $this->send($attempt['id'], 'submit')->assertOk()->assertJsonPath('data.status', 'submitted')->assertJsonPath('data.score', 0)->assertJsonPath('data.passed', false);
    }

    public function test_a_request_id_is_bound_to_its_content_and_an_old_version_is_refused(): void
    {
        $attempt = $this->start();
        $save = $this->keyed(['expected_version' => 0, 'answers' => [['question_id' => $this->questionId(), 'value' => 'a']]]);
        $url = "/api/v1/lms/attempts/{$attempt['id']}";
        $this->postJson($url.'/answers', $save)->assertOk()->assertJsonPath('data.version', 1);
        $this->postJson($url.'/answers', $save)->assertOk()->assertJsonPath('data.version', 1);
        $this->postJson($url.'/submit', ['request_id' => $save['request_id'], 'expected_version' => 0])->assertConflict();

        $this->send($attempt['id'], 'submit')->assertConflict();
        $this->send($attempt['id'], 'submit', ['expected_version' => 1])->assertOk()->assertJsonPath('data.score', 100);
        // A second submit never grades again.
        $this->send($attempt['id'], 'submit', ['expected_version' => 2])->assertOk()->assertJsonPath('data.version', 2);
        $this->assertDatabaseCount('lms_grade_revisions', 1);
    }

    public function test_an_attempt_is_closed_for_others_and_after_the_access_ended(): void
    {
        $attempt = $this->start();
        $this->actingAs($this->student(), 'sanctum');
        $this->send($attempt['id'], 'submit')->assertNotFound();

        $this->actingAs($this->student, 'sanctum');
        Entitlement::where('user_id', $this->student->id)->update(['expires_at' => now()]);
        $this->send($attempt['id'], 'submit')->assertForbidden();
        $this->assertSame('active', QuizAttempt::sole()->status);
    }

    public function test_the_scheduler_ignores_an_attempt_that_is_gone(): void
    {
        app(QuizAttemptService::class)->expireById(987654);
        $attempt = $this->start();
        app(QuizAttemptService::class)->expireById($attempt['id']);
        $this->assertSame('active', QuizAttempt::sole()->status);
    }

    /**
     * @param  list<array<string, mixed>>  $questions
     * @param  array<int, mixed>  $answers
     */
    #[DataProvider('gradings')]
    public function test_automatic_grading(string $mode, array $questions, array $answers, ?float $score, bool $passed): void
    {
        $base = ['question_text' => 'S', 'options' => [], 'correct_answer' => 'a', 'answer_aliases' => [], 'rubric' => [], 'points' => 10];
        $attempt = $this->attempt($this->quiz, $this->student, ['answers' => $answers, 'grade_status' => 'none',
            'snapshot' => ['title' => 'K', 'passing_score' => 70, 'max_attempts' => 0, 'time_limit_minutes' => null, 'grading_mode' => $mode, 'grading_policy' => 'highest',
                'questions' => array_map(fn ($question, $index) => [...$base, 'id' => $index + 1, ...$question], $questions, array_keys($questions))]]);

        app(LmsGradingService::class)->automated($attempt);

        $attempt->refresh();
        $this->assertSame([$score, $passed, $score === null ? 'pending_review' : 'published'], [$attempt->score === null ? null : (float) $attempt->score, (bool) $attempt->is_passed, $attempt->grade_status]);
    }

    /** @return array<string, array{string, list<array<string, mixed>>, array<int, mixed>, ?float, bool}> */
    public static function gradings(): array
    {
        $mcq = ['question_type' => 'mcq'];
        $short = ['question_type' => 'short_answer', 'answer_aliases' => [['aliases' => ['multimeter', 'AVO meter'], 'weight' => 3], ['aliases' => ['3,7'], 'weight' => 1]]];
        $case = ['question_type' => 'case_study'];

        return [
            'G1 right option' => ['auto', [$mcq], [1 => 'a'], 100.0, true],
            'G2 wrong option' => ['auto', [$mcq], [1 => 'b'], 0.0, false],
            'G2 not answered' => ['auto', [$mcq], [], 0.0, false],
            'G3 all keyword groups' => ['hybrid', [$short], [1 => 'Pakai AVO-meter, hasilnya 3,7 volt'], 100.0, true],
            'G4 one group gives its share' => ['hybrid', [$short], [1 => 'MULTIMETER digital'], 75.0, true],
            'G5 no group, part of a word is no match' => ['hybrid', [$short], [1 => 'multimeters'], 0.0, false],
            'G5 empty text' => ['hybrid', [$short], [1 => ''], 0.0, false],
            'G6 no keyword groups at all' => ['hybrid', [['question_type' => 'short_answer']], [1 => 'apa saja'], 0.0, false],
            'G7 case study waits for a person' => ['hybrid', [$mcq, $case], [1 => 'a', 2 => 'analisis'], null, false],
            'G8 manual mode waits even for options' => ['manual', [$mcq], [1 => 'a'], null, false],
            'G9 exactly the pass mark' => ['auto', [[...$mcq, 'points' => 7], [...$mcq, 'points' => 3]], [1 => 'a', 2 => 'b'], 70.0, true],
            'G9 just below the pass mark' => ['auto', [[...$mcq, 'points' => 699], [...$mcq, 'points' => 301]], [1 => 'a', 2 => 'b'], 69.9, false],
        ];
    }

    public function test_a_start_request_cannot_be_used_for_another_quiz(): void
    {
        $key = ['request_id' => (string) Str::uuid()];
        $this->postJson("/api/v1/lms/quizzes/{$this->quiz->id}/attempts", $key)->assertOk();
        $this->postJson('/api/v1/lms/quizzes/'.$this->quiz($this->material, ['target_course_id' => $this->material->lesson->course_id, 'placement' => 'after_material'])->id.'/attempts', $key)->assertConflict();
        $this->assertSame(1, QuizAttempt::count());
    }
}
