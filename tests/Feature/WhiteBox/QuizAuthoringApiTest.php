<?php

namespace Tests\Feature\WhiteBox;

use App\Models\LearningMaterial;
use App\Models\Lesson;
use App\Models\Quiz;
use App\Models\User;
use App\Services\LmsQuizPlacementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class QuizAuthoringApiTest extends TestCase
{
    use BuildsLms, RefreshDatabase;

    private User $instructor;

    private LearningMaterial $own;

    private LearningMaterial $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->instructor = $this->instructor();
        $this->own = $this->material($this->instructor);
        $this->other = $this->material($this->instructor());
        $this->actingAs($this->instructor, 'sanctum');
    }

    /** @return array<string, mixed> */
    private static function question(): array
    {
        return ['question_text' => 'Tegangan VBAT normal?', 'options' => [['label' => '3,7 V', 'value' => 'a'], ['label' => '12 V', 'value' => 'b']], 'correct_answer' => 'a', 'points' => 5];
    }

    public function test_a_new_quiz_gets_the_defaults_of_the_server(): void
    {
        $this->postJson('/api/v1/quizzes', ['learning_material_id' => $this->own->id, 'title' => 'Kuis VBAT'])->assertCreated()
            ->assertJsonPath('data.max_attempts', 0)->assertJsonPath('data.passing_score', 70)->assertJsonPath('data.time_limit_minutes', null);
        $this->postJson('/api/v1/quizzes', ['learning_material_id' => $this->other->id, 'title' => 'Kuis sisipan'])->assertForbidden();
        $this->postJson('/api/v1/quizzes', ['learning_material_id' => 999999, 'title' => 'X'])->assertUnprocessable();

        $this->assertSame(1, Quiz::count());
    }

    public function test_the_position_decides_the_scope_and_ignores_a_class_sent_by_the_client(): void
    {
        $input = ['learning_material_id' => $this->own->id, 'title' => 'Kuis', 'target_course_id' => $this->other->lesson->course_id];
        $course = $this->own->lesson->course_id;

        $module = $this->postJson('/api/v1/quizzes', [...$input, 'placement' => 'end_of_module'])->assertCreated()->assertJsonPath('data.target_course_id', $course)->assertJsonPath('data.target_module_id', $this->own->lesson_id)->json('data.id');
        $this->postJson('/api/v1/quizzes', [...$input, 'placement' => 'end_of_course'])->assertCreated()->assertJsonPath('data.target_course_id', $course)->assertJsonPath('data.target_module_id', null);
        $this->postJson('/api/v1/quizzes', [...$input, 'placement' => 'somewhere'])->assertUnprocessable();

        // Another position moves the scope, an update without a position keeps it.
        $this->putJson('/api/v1/quizzes/'.$module, ['placement' => 'end_of_course'])->assertOk()->assertJsonPath('data.target_module_id', null);
        $this->putJson('/api/v1/quizzes/'.$module, ['title' => 'Kuis akhir'])->assertOk()->assertJsonPath('data.placement', 'end_of_course')->assertJsonPath('data.title', 'Kuis akhir');
    }

    /** @param array<string, mixed> $input */
    #[DataProvider('emptyValues')]
    public function test_an_emptied_field_is_refused_with_a_message(array $input): void
    {
        $quiz = $this->quiz($this->own, ['passing_score' => 80, 'sort_order' => 2]);
        $before = $quiz->fresh()->only(['title', 'passing_score', 'is_active', 'sort_order']);

        $this->putJson('/api/v1/quizzes/'.$quiz->id, $input)->assertUnprocessable()->assertJsonValidationErrors(array_keys($input));
        $this->assertSame($before, $quiz->fresh()->only(['title', 'passing_score', 'is_active', 'sort_order']));

        $this->postJson('/api/v1/quizzes', ['learning_material_id' => $this->own->id, 'title' => 'Baru', ...$input])->assertUnprocessable()->assertJsonValidationErrors(array_keys($input));
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function emptyValues(): array
    {
        return ['title' => [['title' => '']], 'pass mark' => [['passing_score' => null]], 'active' => [['is_active' => null]], 'order' => [['sort_order' => null]]];
    }

    public function test_a_quiz_of_another_class_cannot_be_changed_or_deleted(): void
    {
        $quiz = $this->quiz($this->other);
        $question = $quiz->questions()->sole();

        $this->putJson('/api/v1/quizzes/'.$quiz->id, ['title' => 'x'])->assertForbidden();
        $this->deleteJson('/api/v1/quizzes/'.$quiz->id)->assertForbidden();
        $this->postJson("/api/v1/quizzes/{$quiz->id}/questions", self::question())->assertForbidden();
        $this->putJson('/api/v1/quiz-questions/'.$question->id, ['points' => 1])->assertForbidden();
        $this->deleteJson('/api/v1/quiz-questions/'.$question->id)->assertForbidden();

        $this->assertSame(['Kuis', 10], [$quiz->fresh()->title, $question->fresh()->points]);
    }

    public function test_a_quiz_with_answers_of_students_is_never_deleted(): void
    {
        $quiz = $this->quiz($this->own);
        $this->attempt($quiz, $this->student());
        $this->deleteJson('/api/v1/quizzes/'.$quiz->id)->assertConflict();
        $this->assertModelExists($quiz);

        $unused = $this->quiz($this->own);
        $this->deleteJson('/api/v1/quizzes/'.$unused->id)->assertOk();
        $this->assertModelMissing($unused);
    }

    public function test_questions_are_added_changed_partly_and_deleted(): void
    {
        $quiz = Quiz::create(['learning_material_id' => $this->own->id, 'title' => 'Kuis']);
        $id = $this->postJson("/api/v1/quizzes/{$quiz->id}/questions", self::question())->assertCreated()->assertJsonPath('data.correct_answer', 'a')->json('data.id');

        $this->putJson('/api/v1/quiz-questions/'.$id, ['points' => 8])->assertOk()->assertJsonPath('data.points', 8)->assertJsonPath('data.correct_answer', 'a');
        $this->putJson('/api/v1/quiz-questions/'.$id, ['correct_answer' => 'z'])->assertUnprocessable()->assertJsonValidationErrors('correct_answer');
        $this->assertSame('a', $quiz->questions()->sole()->correct_answer);
        $this->deleteJson('/api/v1/quiz-questions/'.$id)->assertOk();
        $this->assertSame(0, $quiz->questions()->count());
        $this->deleteJson('/api/v1/quiz-questions/'.$id)->assertNotFound();
    }

    public function test_the_old_attempt_endpoints_never_grade(): void
    {
        $quiz = $this->quiz($this->own);
        $this->actingAs($this->student(), 'sanctum');
        foreach (['start', 'submit'] as $step) {
            $this->postJson("/api/v1/quizzes/{$quiz->id}/{$step}-attempt", ['answers' => []])->assertStatus(410)->assertJsonPath('code', 'TRUSTED_ATTEMPT_REQUIRED');
        }
        $this->assertDatabaseCount('quiz_attempts', 0);
    }

    public function test_a_required_quiz_without_its_material_counts_as_missing_and_an_optional_one_is_left_out(): void
    {
        $course = $this->own->lesson->course;
        $empty = Lesson::factory()->create(['course_id' => $course->id, 'status' => 'published', 'sort_order' => 9]);
        $scope = ['placement' => 'end_of_module', 'target_course_id' => $course->id, 'target_module_id' => $empty->id];
        $this->quiz($this->own, [...$scope, 'is_required' => true]);
        $this->quiz($this->own, $scope);
        $after = $this->quiz($this->own, ['placement' => 'after_material', 'target_course_id' => $course->id, 'is_required' => true]);
        $final = $this->quiz($this->own, ['placement' => 'end_of_course', 'target_course_id' => $course->id, 'sort_order' => -1]);
        $this->quiz($this->own, ['placement' => 'after_material', 'target_course_id' => $course->id, 'is_required' => true, 'is_active' => false]);

        $result = app(LmsQuizPlacementService::class)->slots($course, LearningMaterial::whereKey($this->own->id)->get());

        $this->assertSame(1, $result['missing']);
        $this->assertSame([$after->id, $final->id], array_map(fn ($slot) => $slot['quiz']->id, $result['slots'][$this->own->id]));
        $this->assertSame([true, false], array_column($result['slots'][$this->own->id], 'required'));
    }
}
