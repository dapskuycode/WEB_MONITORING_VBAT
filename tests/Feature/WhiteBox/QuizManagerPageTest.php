<?php

namespace Tests\Feature\WhiteBox;

use App\Livewire\QuizManager;
use App\Models\LearningMaterial;
use App\Models\Quiz;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class QuizManagerPageTest extends TestCase
{
    use BuildsLms, RefreshDatabase;

    private User $instructor;

    private LearningMaterial $own;

    private LearningMaterial $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->instructor = $this->instructor();
        $this->own = $this->material($this->instructor, ['title' => 'Materi sendiri']);
        $this->other = $this->material($this->instructor(), ['title' => 'Materi orang lain']);
        $this->actingAs($this->instructor);
    }

    public function test_an_instructor_sees_only_quizzes_and_materials_of_own_classes(): void
    {
        $this->quiz($this->own, ['title' => 'Kuis sendiri']);
        $this->quiz($this->own, ['title' => 'Kuis akhir kelas', 'target_course_id' => $this->own->lesson->course_id, 'placement' => 'end_of_course']);
        $this->quiz($this->other, ['title' => 'Kuis orang lain']);

        Livewire::test(QuizManager::class)->assertSee('Kuis sendiri')->assertSee('Kuis akhir kelas')->assertSee('Materi sendiri')
            ->assertDontSee('Kuis orang lain')->assertDontSee('Materi orang lain')
            ->set('searchTerm', 'akhir')->assertSee('Kuis akhir kelas')->assertDontSee('Kuis sendiri')
            ->set('searchTerm', 'orang lain')->assertDontSee('Kuis orang lain');
        Livewire::actingAs($this->admin())->test(QuizManager::class)->assertSee('Kuis orang lain')
            ->set('materialFilter', $this->own->id)->assertSee('Kuis sendiri')->assertDontSee('Kuis orang lain');
    }

    public function test_an_instructor_cannot_read_or_change_the_answer_key_of_another_class(): void
    {
        $quiz = $this->quiz($this->other);
        $question = $quiz->questions()->sole();
        $question->update(['question_text' => 'Soal rahasia']);

        foreach ([['editQuiz', $quiz->id], ['manageQuestions', $quiz->id], ['deleteQuiz', $quiz->id], ['editQuestion', $question->id], ['deleteQuestion', $question->id]] as [$action, $id]) {
            Livewire::test(QuizManager::class)->call($action, $id)->assertForbidden();
        }
        $this->assertModelExists($question);
    }

    public function test_a_quiz_id_sent_by_the_browser_does_not_show_the_answer_key_of_another_class(): void
    {
        $quiz = $this->quiz($this->other);

        Livewire::test(QuizManager::class)->set('managingQuizId', $quiz->id)->assertForbidden();
    }

    #[DataProvider('lockedIds')]
    public function test_the_browser_cannot_choose_the_quiz_or_question_by_itself(string $property): void
    {
        $quiz = $this->quiz($this->other);

        $this->expectException(CannotUpdateLockedPropertyException::class);
        Livewire::test(QuizManager::class)->set($property, $quiz->id);
    }

    /** @return array<string, array{string}> */
    public static function lockedIds(): array
    {
        return ['edited quiz' => ['selectedQuizId'], 'edited question' => ['selectedQuestionId']];
    }

    public function test_a_quiz_is_created_changed_and_the_form_is_cleared_after_each_save(): void
    {
        $page = Livewire::test(QuizManager::class)->set('quizTitle', 'Kuis LCD')->set('quizMaterialId', $this->own->id)->set('quizPlacement', 'end_of_module')
            ->set('quizTimeLimit', '')->set('quizRequired', true)->call('saveQuiz')->assertHasNoErrors()->assertSet('quizTitle', '')->assertSet('quizRequired', false)->assertSet('selectedQuizId', null);
        $quiz = Quiz::sole();
        $this->assertSame([$this->own->lesson->course_id, $this->own->lesson_id, null, true], [(int) $quiz->target_course_id, (int) $quiz->target_module_id, $quiz->time_limit_minutes, $quiz->is_required]);

        $page->call('editQuiz', $quiz->id)->assertSet('quizTitle', 'Kuis LCD')->set('quizTitle', 'Kuis LCD 2')->set('quizPassingScore', 101)->call('saveQuiz')->assertHasErrors('quizPassingScore')
            ->set('quizPassingScore', 100)->call('saveQuiz')->assertHasNoErrors();
        $this->assertSame(['Kuis LCD 2', 100], [$quiz->fresh()->title, $quiz->fresh()->passing_score]);
        $this->assertSame(1, Quiz::count());
    }

    public function test_a_quiz_is_never_put_on_a_material_of_another_class_nor_moved_after_an_attempt(): void
    {
        Livewire::test(QuizManager::class)->set('quizTitle', 'Sisipan')->set('quizMaterialId', $this->other->id)->call('saveQuiz')->assertForbidden();
        $this->assertSame(0, Quiz::count());

        $quiz = $this->quiz($this->own);
        $second = $this->material($this->instructor);
        Livewire::test(QuizManager::class)->call('editQuiz', $quiz->id)->set('quizMaterialId', $second->id)->call('saveQuiz')->assertHasNoErrors();
        $this->assertSame($second->id, $quiz->fresh()->learning_material_id);

        $this->attempt($quiz, $this->student());
        Livewire::test(QuizManager::class)->call('editQuiz', $quiz->id)->set('quizMaterialId', $this->own->id)->call('saveQuiz')->assertStatus(409);
        $this->assertSame($second->id, $quiz->fresh()->learning_material_id);
    }

    public function test_deleting_a_quiz_with_attempts_only_switches_it_off(): void
    {
        $used = $this->quiz($this->own);
        $this->attempt($used, $this->student());
        $unused = $this->quiz($this->own);

        // The quiz whose questions were open may be deleted too.
        Livewire::test(QuizManager::class)->call('manageQuestions', $unused->id)->set('activeTab', 'quizzes')->call('deleteQuiz', $used->id)->call('deleteQuiz', $unused->id)->assertOk();

        $this->assertFalse($used->fresh()->is_active);
        $this->assertModelMissing($unused);
    }

    public function test_every_question_type_survives_an_edit(): void
    {
        $quiz = $this->quiz($this->own);
        $mcq = $quiz->questions()->sole();
        $mcq->update(['correct_answer' => 'b']);
        $short = $quiz->questions()->create(['question_type' => 'short_answer', 'question_text' => 'Alat ukur?', 'options' => [], 'correct_answer' => '', 'points' => 4, 'rubric' => [],
            'answer_aliases' => [['aliases' => ['multimeter', 'avometer'], 'weight' => 2]]]);
        $case = $quiz->questions()->create(['question_type' => 'case_study', 'question_text' => 'Analisis', 'options' => [], 'correct_answer' => '', 'points' => 6, 'answer_aliases' => [],
            'rubric' => [['id' => 'bukti', 'label' => 'Bukti', 'max_points' => 6]]]);

        $page = Livewire::test(QuizManager::class)->call('manageQuestions', $quiz->id)->assertSet('activeTab', 'questions');
        $page->call('editQuestion', $mcq->id)->assertSet('questionCorrectAnswer', 1)->assertSet('questionOptions', ['A', 'B'])->set('questionPoints', 7)->call('saveQuestion')->assertHasNoErrors();
        $page->call('editQuestion', $short->id)->assertSet('questionAliasGroups', [['text' => 'multimeter, avometer', 'weight' => 2]])->set('questionText', 'Alat ukur tegangan?')->call('saveQuestion')->assertHasNoErrors();
        $page->call('editQuestion', $case->id)->assertSet('questionRubric.0.label', 'Bukti')->set('questionText', 'Analisis kasus')->call('saveQuestion')->assertHasNoErrors();

        $mcq->refresh();
        $this->assertSame(['B', 7], [collect($mcq->options)->firstWhere('value', $mcq->correct_answer)['label'], $mcq->points]);
        $this->assertSame(['Alat ukur tegangan?', ['multimeter', 'avometer']], [$short->fresh()->question_text, $short->fresh()->answer_aliases[0]['aliases']]);
        $this->assertSame(['Analisis kasus', 'Bukti'], [$case->fresh()->question_text, $case->fresh()->rubric[0]['label']]);
        $this->assertSame(3, $quiz->questions()->count());

        $page->call('deleteQuestion', $short->id)->assertDontSee('Alat ukur tegangan?')->call('backToQuizzes')->assertSet('managingQuizId', null)->assertSet('activeTab', 'quizzes');
        $this->assertModelMissing($short);
    }

    public function test_removing_an_option_keeps_the_marked_answer(): void
    {
        $page = Livewire::test(QuizManager::class)->call('manageQuestions', $this->quiz($this->own)->id)
            ->set('questionOptions', ['Salah 1', 'Salah 2', 'Benar', 'Salah 3'])->set('questionCorrectAnswer', '2');

        $page->call('removeOption', 0)->assertSet('questionOptions', ['Salah 2', 'Benar', 'Salah 3'])->set('questionText', 'Mana?')->call('saveQuestion')->assertHasNoErrors();

        $question = Quiz::sole()->questions()->latest('id')->first();
        $this->assertSame('Benar', collect($question->options)->firstWhere('value', $question->correct_answer)['label']);
    }

    public function test_removing_the_marked_option_asks_for_a_new_answer(): void
    {
        Livewire::test(QuizManager::class)->call('manageQuestions', $this->quiz($this->own)->id)->set('questionText', 'Mana?')
            ->set('questionOptions', ['Benar', 'Salah 1', 'Salah 2'])->set('questionCorrectAnswer', 0)->call('removeOption', 0)
            ->call('saveQuestion')->assertHasErrors('questionCorrectAnswer');
        $this->assertSame(1, Quiz::sole()->questions()->count());
    }

    public function test_rows_of_the_question_form_are_added_and_removed_but_two_options_stay(): void
    {
        $page = Livewire::test(QuizManager::class)->call('manageQuestions', $this->quiz($this->own)->id);

        $page->call('addOption')->assertCount('questionOptions', 5)->set('questionOptions', ['A', 'B'])->call('removeOption', 1)->assertSet('questionOptions', ['A', 'B']);
        $page->call('addAliasGroup')->assertCount('questionAliasGroups', 2)->set('questionAliasGroups.1.text', 'kedua')->call('removeAliasGroup', 0)->assertSet('questionAliasGroups', [['text' => 'kedua', 'weight' => 1]]);
        $page->call('addCriterion')->assertCount('questionRubric', 2)->set('questionRubric.1.label', 'Kedua')->call('removeCriterion', 0)->assertCount('questionRubric', 1)->assertSet('questionRubric.0.label', 'Kedua');
    }
}
