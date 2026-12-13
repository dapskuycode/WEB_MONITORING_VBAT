<?php

namespace Tests\Feature\Admin;

use App\Livewire\QuizManager;
use App\Models\Course;
use App\Models\LearningMaterial;
use App\Models\Lesson;
use App\Models\Quiz;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class QuizGradingModeValidationTest extends TestCase
{
    use RefreshDatabase;

    private const MESSAGE = 'Kuis dengan soal studi kasus harus memakai penilaian manual/campuran.';

    private User $admin;

    private LearningMaterial $material;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'super_admin']);
        $course = Course::create(['title' => 'Kursus BUG-004', 'slug' => 'bug-004', 'type' => 'android', 'status' => 'published']);
        $lesson = Lesson::create(['course_id' => $course->id, 'title' => 'Modul', 'status' => 'published']);
        $this->material = LearningMaterial::factory()->youtube()->create(['lesson_id' => $lesson->id, 'status' => 'published', 'sort_order' => 1]);
        $this->actingAs($this->admin);
    }

    private function quiz(string $mode): Quiz
    {
        return Quiz::create(['learning_material_id' => $this->material->id, 'title' => 'Kuis '.$mode, 'is_active' => true, 'grading_mode' => $mode]);
    }

    private function addCaseStudy(Quiz $quiz): void
    {
        $quiz->questions()->create(['question_type' => 'case_study', 'question_text' => 'Analisis kasus', 'options' => [], 'correct_answer' => '',
            'points' => 10, 'rubric' => [['id' => 'evidence', 'label' => 'Bukti', 'max_points' => 10]], 'answer_aliases' => []]);
    }

    private function caseStudyForm(Quiz $quiz)
    {
        return Livewire::test(QuizManager::class)->call('manageQuestions', $quiz->id)
            ->set('questionType', 'case_study')->set('questionText', 'Analisis tegangan berdasarkan bukti.')->set('questionPoints', 10)
            ->set('questionRubric', [['id' => 'evidence', 'label' => 'Bukti pengukuran', 'max_points' => 10]])->call('saveQuestion');
    }

    public function test_auto_quiz_rejects_case_study_question(): void
    {
        $quiz = $this->quiz('auto');

        $this->caseStudyForm($quiz)->assertHasErrors('grading_mode')->assertSee(self::MESSAGE);

        $this->assertDatabaseCount('quiz_questions', 0);
    }

    public function test_cannot_switch_quiz_with_case_study_to_auto(): void
    {
        $quiz = $this->quiz('hybrid');
        $this->addCaseStudy($quiz);

        Livewire::test(QuizManager::class)->call('editQuiz', $quiz->id)->set('quizGradingMode', 'auto')->call('saveQuiz')
            ->assertHasErrors('grading_mode');

        $this->assertSame('hybrid', $quiz->fresh()->grading_mode);
    }

    public function test_manual_and_hybrid_accept_case_study(): void
    {
        foreach (['manual', 'hybrid'] as $mode) {
            $quiz = $this->quiz($mode);
            $this->caseStudyForm($quiz)->assertHasNoErrors();
            $this->assertSame(1, $quiz->questions()->where('question_type', 'case_study')->count());
        }
    }

    public function test_api_update_and_add_question_enforce_rule(): void
    {
        $hybrid = $this->quiz('hybrid');
        $this->addCaseStudy($hybrid);
        $this->putJson('/api/v1/quizzes/'.$hybrid->id, ['grading_mode' => 'auto'])
            ->assertStatus(422)->assertJsonValidationErrors(['grading_mode' => self::MESSAGE]);
        $this->assertSame('hybrid', $hybrid->fresh()->grading_mode);

        $auto = $this->quiz('auto');
        $this->postJson('/api/v1/quizzes/'.$auto->id.'/questions', ['question_type' => 'case_study', 'question_text' => 'Analisis', 'points' => 10,
            'rubric' => [['id' => 'evidence', 'label' => 'Bukti', 'max_points' => 10]]])
            ->assertStatus(422)->assertJsonValidationErrors(['grading_mode' => self::MESSAGE]);
        $this->assertSame(0, $auto->questions()->count());

        $mcq = $auto->questions()->create(['question_text' => 'Pilih A', 'options' => [['label' => 'A', 'value' => 'a'], ['label' => 'B', 'value' => 'b']], 'correct_answer' => 'a', 'points' => 10]);
        $this->putJson('/api/v1/quiz-questions/'.$mcq->id, ['question_type' => 'case_study', 'question_text' => 'Analisis', 'points' => 10,
            'rubric' => [['id' => 'evidence', 'label' => 'Bukti', 'max_points' => 10]]])
            ->assertStatus(422)->assertJsonValidationErrors(['grading_mode' => self::MESSAGE]);
        $this->assertSame('mcq', $mcq->fresh()->question_type);
    }
}
