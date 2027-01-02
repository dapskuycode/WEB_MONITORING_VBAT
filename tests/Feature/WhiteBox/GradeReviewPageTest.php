<?php

namespace Tests\Feature\WhiteBox;

use App\Livewire\GradeReview;
use App\Models\LearningMaterial;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class GradeReviewPageTest extends TestCase
{
    use BuildsLms, RefreshDatabase;

    private User $instructor;

    private User $student;

    private LearningMaterial $own;

    private LearningMaterial $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->instructor = $this->instructor();
        $this->student = $this->student();
        $this->own = $this->material($this->instructor);
        $this->other = $this->material($this->instructor());
        $this->actingAs($this->instructor);
    }

    public function test_work_of_another_class_is_neither_listed_nor_opened(): void
    {
        $attempt = $this->attempt($this->quiz($this->other, ['title' => 'Kuis asing']), $this->student);
        $submission = $this->submission($this->assignment($this->other, ['title' => 'Tugas asing']), $this->student);

        Livewire::test(GradeReview::class)->set('filter', 'all')->assertDontSee('Kuis asing')->set('mode', 'submissions')->assertDontSee('Tugas asing');
        Livewire::test(GradeReview::class)->call('open', $attempt->id)->assertForbidden();
        Livewire::test(GradeReview::class)->call('openSubmission', $submission->id)->assertForbidden();
        Livewire::test(GradeReview::class)->set('mode', 'gradebook')->set('gradebookCourseId', $this->other->lesson->course_id)->assertSet('gradebookCourseId', $this->other->lesson->course_id)->assertDontSee('Tugas asing');
    }

    public function test_a_case_study_is_added_up_from_its_criteria_and_an_empty_one_stays_open(): void
    {
        $attempt = $this->attempt($this->quiz($this->own), $this->student);
        $snapshot = $attempt->snapshot;
        $snapshot['questions'][] = ['id' => 999, 'question_type' => 'case_study', 'question_text' => 'Analisis', 'points' => 10,
            'rubric' => [['id' => 'ukur', 'label' => 'Ukur', 'max_points' => 6], ['id' => 'simpul', 'label' => 'Simpul', 'max_points' => 4]]];
        $attempt->update(['snapshot' => $snapshot]);

        $page = Livewire::test(GradeReview::class)->call('open', $attempt->id)->assertSet('grades.1.criteria', ['ukur' => null, 'simpul' => null])
            ->set('grades.0.points', '')->set('grades.1.criteria', ['ukur' => '6', 'simpul' => ''])->set('reason', 'Baru sebagian.')->call('saveDraft')->assertHasNoErrors()->assertSet('gradeVersion', 1);
        $this->assertSame([null, null], array_column($page->get('grades'), 'points'));
        $page->set('reason', 'Coba terbitkan.')->call('publish')->assertHasErrors('grades');

        $page->set('grades.0.points', '10')->set('grades.1.criteria', ['ukur' => '5', 'simpul' => '3'])->set('reason', 'Sudah lengkap.')->call('saveDraft')->assertHasNoErrors()->call('publish')->assertHasNoErrors();
        $this->assertSame([90.0, true], [(float) $attempt->fresh()->score, (bool) $attempt->fresh()->is_passed]);
    }

    public function test_two_reviewers_cannot_overwrite_each_other(): void
    {
        $attempt = $this->attempt($this->quiz($this->own), $this->student);
        [$first, $second] = [Livewire::test(GradeReview::class)->call('open', $attempt->id), Livewire::test(GradeReview::class)->call('open', $attempt->id)];

        $first->set('grades.0.points', 10)->set('reason', 'Penilai satu.')->call('saveDraft')->assertHasNoErrors();
        $second->set('grades.0.points', 0)->set('reason', 'Penilai dua.')->call('saveDraft')->assertHasErrors('review')->assertSee('Nilai berubah');
        $this->assertSame(1, $attempt->fresh()->grade_version);
    }

    public function test_an_assignment_is_drafted_published_and_returned_on_the_page(): void
    {
        $submission = $this->submission($this->assignment($this->own), $this->student);
        $page = Livewire::test(GradeReview::class)->set('mode', 'submissions')->call('openSubmission', $submission->id)->assertSet('submissionScore', null);

        $page->set('submissionScore', 101)->set('submissionFeedback', 'Baik sekali')->set('submissionReason', 'Lengkap semua')->call('saveSubmissionDraft')->assertHasErrors('score');
        $page->set('submissionScore', 80)->call('saveSubmissionDraft')->assertHasNoErrors()->assertSet('submissionGradeVersion', 1)->assertSet('submissionScore', 80.0)->assertSet('submissionFeedback', 'Baik sekali');
        $this->assertNull($submission->fresh()->score);

        $page->set('submissionReason', 'Terbitkan nilai')->call('publishSubmission')->assertHasNoErrors()->assertSee('Nilai tugas dipublikasikan');
        $this->assertSame(['graded', 80.0], [$submission->fresh()->status, (float) $submission->fresh()->score]);

        $page->set('submissionFeedback', 'Ulangi')->set('submissionReason', '')->call('returnSubmission')->assertHasErrors('reason');
        $page->set('submissionReason', 'Foto buram')->set('resubmitDeadline', '')->call('returnSubmission')->assertHasNoErrors();
        $this->assertSame(['returned', true, null], [$submission->fresh()->status, (bool) $submission->fresh()->resubmit_allowed, $submission->fresh()->resubmit_deadline_at]);
    }

    public function test_an_old_page_cannot_grade_or_return_changed_work(): void
    {
        $submission = $this->submission($this->assignment($this->own), $this->student);
        $open = fn () => Livewire::test(GradeReview::class)->set('mode', 'submissions')->call('openSubmission', $submission->id)->set('submissionScore', 50)->set('submissionFeedback', 'Cukup baik')->set('submissionReason', 'Dinilai');
        [$first, $grade, $return] = [$open(), $open(), $open()];
        $first->call('publishSubmission')->assertHasNoErrors();

        $grade->call('publishSubmission')->assertHasErrors('submission')->assertSee('Status submission berubah');
        $return->call('returnSubmission')->assertHasErrors('submission');
        $this->assertSame('graded', $submission->fresh()->status);
    }

    public function test_nothing_is_saved_without_an_opened_review(): void
    {
        foreach (['saveDraft', 'publish', 'saveSubmissionDraft', 'publishSubmission', 'returnSubmission'] as $action) {
            Livewire::test(GradeReview::class)->call($action)->assertStatus(422);
        }
    }
}
