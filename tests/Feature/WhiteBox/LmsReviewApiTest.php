<?php

namespace Tests\Feature\WhiteBox;

use App\Models\LearningMaterial;
use App\Models\LmsAssignmentDraft;
use App\Models\QuizAttempt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Review of quizzes and assignments: who sees and changes which work, and what a stale or wrong grade does. */
class LmsReviewApiTest extends TestCase
{
    use BuildsLms, RefreshDatabase;

    private User $instructor;

    private User $student;

    private LearningMaterial $own;

    private LearningMaterial $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeTime();
        $this->instructor = $this->instructor();
        $this->student = $this->student();
        $this->own = $this->material($this->instructor);
        $this->other = $this->material($this->instructor());
    }

    /** @return list<int> */
    private function ids(string $path): array
    {
        return array_column($this->getJson('/api/v1/admin/lms'.$path)->assertOk()->assertHeader('Cache-Control')->json('data'), 'id');
    }

    private function asInstructor(): static
    {
        return $this->actingAs($this->instructor, 'sanctum');
    }

    public function test_the_quiz_review_list_is_limited_to_the_classes_of_the_reviewer(): void
    {
        $mine = $this->attempt($this->quiz($this->own), $this->student);
        $scoped = $this->attempt($this->quiz($this->own, ['placement' => 'end_of_course', 'target_course_id' => $this->own->lesson->course_id]), $this->student, ['grade_status' => 'published', 'score' => 80]);
        $foreign = $this->attempt($this->quiz($this->other), $this->student);
        $this->attempt($this->quiz($this->own), $this->student, ['status' => 'active']);

        $this->asInstructor();
        $this->assertSame([$scoped->id, $mine->id], $this->ids('/reviews'));
        $this->assertSame([$mine->id], $this->ids('/reviews?status=pending_review'));
        $this->assertSame([$scoped->id, $mine->id], $this->ids('/reviews?course_id='.$this->own->lesson->course_id));
        $this->getJson('/api/v1/admin/lms/reviews?course_id='.$this->other->lesson->course_id)->assertForbidden();
        $this->getJson('/api/v1/admin/lms/reviews?status=none')->assertUnprocessable();
        $this->getJson('/api/v1/admin/lms/reviews/'.$foreign->id)->assertForbidden();
        $this->getJson('/api/v1/admin/lms/reviews/'.$scoped->id)->assertOk()->assertJsonPath('data.id', $scoped->id);

        $this->actingAs($this->admin(), 'sanctum');
        $this->assertSame([$foreign->id, $scoped->id, $mine->id], $this->ids('/reviews'));
        $this->assertSame([$foreign->id], $this->ids('/reviews?course_id='.$this->other->lesson->course_id));

        $this->actingAs($this->student, 'sanctum')->getJson('/api/v1/admin/lms/reviews')->assertForbidden();
    }

    public function test_the_quiz_review_list_pages_by_twenty(): void
    {
        $quiz = $this->quiz($this->own);
        foreach (range(1, 21) as $i) {
            $this->attempt($quiz, $this->student);
        }

        $this->asInstructor()->getJson('/api/v1/admin/lms/reviews?page=2')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta', ['page' => 2, 'last_page' => 2]);
    }

    public function test_an_instructor_cannot_grade_an_attempt_of_another_class(): void
    {
        $attempt = $this->attempt($this->quiz($this->other), $this->student);
        $grades = ['grades' => [['question_id' => $attempt->snapshot['questions'][0]['id'], 'points' => 10]]];

        $this->asInstructor()->postJson("/api/v1/admin/lms/reviews/{$attempt->id}/draft", $this->keyed(['expected_version' => 0, 'reason' => 'Mencoba menilai.', ...$grades]))->assertForbidden();

        $this->assertSame(0, $attempt->fresh()->grade_version);
    }

    public function test_an_active_attempt_cannot_be_graded(): void
    {
        $attempt = $this->attempt($this->quiz($this->own), $this->student, ['status' => 'active']);

        $this->asInstructor()->postJson("/api/v1/admin/lms/reviews/{$attempt->id}/draft", $this->keyed(['expected_version' => 0, 'reason' => 'Terlalu cepat.',
            'grades' => [['question_id' => $attempt->snapshot['questions'][0]['id'], 'points' => 1]]]))->assertConflict();
    }

    private function caseAttempt(): QuizAttempt
    {
        $attempt = $this->attempt($this->quiz($this->own), $this->student);
        $snapshot = $attempt->snapshot;
        $snapshot['questions'][] = ['id' => 999, 'question_type' => 'case_study', 'question_text' => 'Analisis', 'options' => [], 'correct_answer' => '', 'points' => 10,
            'rubric' => [['id' => 'ukur', 'label' => 'Ukur', 'max_points' => 6], ['id' => 'simpul', 'label' => 'Simpul', 'max_points' => 4]]];
        $attempt->update(['snapshot' => $snapshot]);

        return $attempt;
    }

    /** @param array<string, mixed> $grade */
    #[DataProvider('wrongCaseGrades')]
    public function test_a_case_study_grade_must_match_its_rubric(array $grade, string $field): void
    {
        $attempt = $this->caseAttempt();

        $this->asInstructor()->postJson("/api/v1/admin/lms/reviews/{$attempt->id}/draft", $this->keyed(['expected_version' => 0, 'reason' => 'Menilai studi kasus.', 'grades' => [['question_id' => 999, ...$grade]]]))
            ->assertUnprocessable()->assertJsonValidationErrors($field);

        $this->assertSame(0, $attempt->fresh()->grade_version);
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function wrongCaseGrades(): array
    {
        return [
            'above the question' => [['points' => 10.5, 'criteria' => ['ukur' => 6, 'simpul' => 4]], 'grades'],
            'criterion missing' => [['points' => 6, 'criteria' => ['ukur' => 6]], 'criteria'],
            'criterion unknown' => [['points' => 6, 'criteria' => ['ukur' => 6, 'lain' => 0]], 'criteria'],
            'criterion above its maximum' => [['points' => 7, 'criteria' => ['ukur' => 7, 'simpul' => 0]], 'criteria'],
            'criterion negative' => [['points' => 5, 'criteria' => ['ukur' => 6, 'simpul' => -1]], 'criteria'],
            'criterion not a number' => [['points' => 6, 'criteria' => ['ukur' => 6, 'simpul' => 'x']], 'criteria'],
            'sum differs' => [['points' => 9, 'criteria' => ['ukur' => 6, 'simpul' => 4]], 'criteria'],
        ];
    }

    public function test_a_grade_is_published_only_when_every_question_has_points(): void
    {
        $attempt = $this->caseAttempt();
        $mcq = $attempt->snapshot['questions'][0]['id'];
        $case = ['question_id' => 999, 'points' => 4, 'criteria' => ['ukur' => 4, 'simpul' => 0]];
        $url = "/api/v1/admin/lms/reviews/{$attempt->id}";
        $this->asInstructor();

        $this->postJson($url.'/publish', $this->keyed(['expected_version' => 0, 'reason' => 'Tanpa draft.']))->assertConflict();
        $this->postJson($url.'/draft', $this->keyed(['expected_version' => 0, 'reason' => 'Baru satu soal.', 'grades' => [$case]]))->assertOk();
        $this->postJson($url.'/publish', $this->keyed(['expected_version' => 1, 'reason' => 'Belum lengkap.']))->assertUnprocessable()->assertJsonValidationErrors('grades');
        $this->postJson($url.'/draft', $this->keyed(['expected_version' => 1, 'reason' => 'Dua soal.', 'grades' => [$case, ['question_id' => $mcq, 'points' => 10]]]))->assertOk();
        $this->postJson($url.'/publish', $this->keyed(['expected_version' => 2, 'reason' => 'Sudah lengkap.']))->assertOk()->assertJsonPath('data.grade_status', 'published');

        $attempt->refresh();
        $this->assertSame([70.0, true], [(float) $attempt->score, (bool) $attempt->is_passed]); // 14 of 20 points, pass mark 70
    }

    public function test_assignments_are_listed_and_filtered_per_managed_class(): void
    {
        $first = $this->assignment($this->own, ['sort_order' => 1]);
        $draft = $this->assignment($this->own, ['sort_order' => 2, 'status' => 'draft']);
        $foreign = $this->assignment($this->other);
        $course = $this->own->lesson->course_id;

        $this->asInstructor();
        $this->assertSame([$first->id, $draft->id], $this->ids('/assignments'));
        $this->assertSame([$draft->id], $this->ids('/assignments?status=draft'));
        $this->assertSame([$first->id, $draft->id], $this->ids("/assignments?course_id={$course}&lesson_id={$this->own->lesson_id}"));
        $this->assertSame([], $this->ids('/assignments?lesson_id='.$this->other->lesson_id));
        $this->getJson('/api/v1/admin/lms/assignments?course_id='.$this->other->lesson->course_id)->assertForbidden();
        $this->getJson('/api/v1/admin/lms/assignments?status=x')->assertUnprocessable();
        $this->actingAs($this->admin(), 'sanctum');
        $this->assertSame([$first->id, $draft->id, $foreign->id], $this->ids('/assignments'));
        $this->actingAs($this->student, 'sanctum')->getJson('/api/v1/admin/lms/assignments')->assertForbidden();
    }

    public function test_submissions_are_listed_and_filtered_per_managed_class(): void
    {
        $assignment = $this->assignment($this->own);
        $pending = $this->submission($assignment, $this->student, ['submitted_at' => now()->subHour()]);
        $returned = $this->submission($this->assignment($this->own), $this->student, ['status' => 'returned', 'grade_status' => 'returned', 'is_late' => true]);
        $foreign = $this->submission($this->assignment($this->other), $this->student);
        $course = $this->own->lesson->course_id;

        $this->asInstructor();
        $this->assertSame([$returned->id, $pending->id], $this->ids('/submissions'));
        $this->assertSame([$returned->id], $this->ids('/submissions?status=returned'));
        $this->assertSame([$pending->id], $this->ids('/submissions?status=pending_review'));
        $this->assertSame([$pending->id], $this->ids("/submissions?course_id={$course}&assignment_id={$assignment->id}"));
        $this->getJson('/api/v1/admin/lms/submissions?course_id='.$this->other->lesson->course_id)->assertForbidden();
        $this->getJson('/api/v1/admin/lms/submissions?assignment_id='.$foreign->assignment_id)->assertForbidden();
        $this->getJson('/api/v1/admin/lms/submissions?assignment_id=999999')->assertNotFound();
        $this->getJson('/api/v1/admin/lms/submissions/'.$foreign->id)->assertForbidden();
        $this->getJson('/api/v1/admin/lms/submissions/'.$pending->id)->assertOk()->assertJsonPath('data.text_body', 'Jawaban')->assertJsonPath('data.user.id', $this->student->id)->assertJsonPath('data.score', null);

        $this->actingAs($this->admin(), 'sanctum');
        $this->assertEqualsCanonicalizing([$returned->id, $pending->id, $foreign->id], $this->ids('/submissions'));
        $this->actingAs($this->student, 'sanctum')->getJson('/api/v1/admin/lms/submissions')->assertForbidden();
    }

    public function test_an_assignment_changes_only_with_its_current_revision_and_stays_in_its_module(): void
    {
        $assignment = $this->assignment($this->own, ['due_at' => now()->addDay(), 'late_submission_allowed' => true, 'late_until' => now()->addDays(2)])->fresh();
        $url = '/api/v1/admin/lms/assignments/'.$assignment->id;
        $input = ['lesson_id' => $this->own->lesson_id, 'title' => 'Judul baru', 'instructions' => 'Kerjakan ulang.', 'expected_revision' => $assignment->revision];
        $this->asInstructor();

        $this->putJson($url, [...$input, 'expected_revision' => $assignment->revision + 1])->assertConflict();
        $this->putJson($url, array_diff_key($input, ['expected_revision' => 1]))->assertUnprocessable()->assertJsonValidationErrors('expected_revision');
        $second = $this->material($this->instructor);
        $this->putJson($url, [...$input, 'lesson_id' => $second->lesson_id])->assertUnprocessable()->assertJsonValidationErrors('lesson_id');
        $this->putJson($url, [...$input, 'lesson_id' => $this->other->lesson_id])->assertForbidden();
        $this->putJson($url, [...$input, 'late_until' => now()->toIso8601String()])->assertUnprocessable()->assertJsonValidationErrors('late_until');
        $this->assertSame('Tugas', $assignment->fresh()->title);

        // Fields that were not sent keep their value.
        $this->putJson($url, $input)->assertOk()->assertJsonPath('data.title', 'Judul baru')->assertJsonPath('data.revision', $assignment->revision + 1)->assertJsonPath('data.status', 'published');
        $this->assertTrue($assignment->fresh()->due_at->equalTo($assignment->due_at));
        $this->assertTrue($assignment->fresh()->late_until->equalTo($assignment->late_until));
    }

    public function test_an_assignment_of_another_class_cannot_be_changed(): void
    {
        $assignment = $this->assignment($this->other)->fresh();
        $this->asInstructor()->putJson('/api/v1/admin/lms/assignments/'.$assignment->id, ['title' => 'x', 'instructions' => 'y', 'expected_revision' => $assignment->revision])->assertForbidden();
        $this->postJson("/api/v1/admin/lms/assignments/{$assignment->id}/status", ['status' => 'closed', 'expected_revision' => $assignment->revision])->assertForbidden();
        $this->assertSame('published', $assignment->fresh()->status);
    }

    public function test_a_rubric_needs_unique_criteria(): void
    {
        $rubric = [['id' => 'a', 'label' => 'A', 'max_points' => 50], ['id' => 'a', 'label' => 'B', 'max_points' => 50]];
        $this->asInstructor()->postJson('/api/v1/admin/lms/assignments', ['lesson_id' => $this->own->lesson_id, 'title' => 'T', 'instructions' => 'I', 'rubric' => $rubric])
            ->assertUnprocessable()->assertJsonValidationErrors('rubric');
    }

    public function test_the_score_of_an_assignment_stays_within_its_maximum_and_matches_the_rubric(): void
    {
        $rubric = [['id' => 'a', 'label' => 'A', 'max_points' => 30], ['id' => 'b', 'label' => 'B', 'max_points' => 20]];
        $submission = $this->submission($this->assignment($this->own, ['max_score' => 50, 'rubric' => $rubric]), $this->student);
        $url = "/api/v1/admin/lms/submissions/{$submission->id}/draft";
        $grade = fn (float $score, array $criteria = []) => $this->keyed(['expected_version' => 0, 'score' => $score, 'feedback' => 'Cukup baik.', 'reason' => 'Penilaian.', 'criteria' => $criteria]);
        $this->asInstructor();

        $this->postJson($url, $grade(50.01))->assertJsonValidationErrors('score');
        $this->postJson($url, $grade(30, ['a' => 30]))->assertJsonValidationErrors('criteria');
        $this->postJson($url, $grade(31, ['a' => 31, 'b' => 0]))->assertJsonValidationErrors('criteria');
        $this->postJson($url, $grade(40, ['a' => 30, 'b' => 20]))->assertJsonValidationErrors('criteria');
        $this->assertSame(0, (int) $submission->fresh()->grade_version);

        $key = $grade(35, ['a' => 25, 'b' => 10]);
        $this->postJson($url, $key)->assertOk()->assertJsonPath('data.grade_version', 1)->assertJsonPath('data.score', null);
        // The same request again changes nothing; the same key with other content is refused.
        $this->postJson($url, $key)->assertOk()->assertJsonPath('data.grade_version', 1);
        $this->postJson($url, [...$key, 'score' => 20, 'criteria' => ['a' => 20, 'b' => 0]])->assertConflict();

        $this->postJson("/api/v1/admin/lms/submissions/{$submission->id}/publish", $this->keyed(['expected_version' => 1, 'reason' => 'Terbitkan draft.']))->assertOk()
            ->assertJsonPath('data.score', 35)->assertJsonPath('data.score_percent', 70)->assertJsonPath('data.is_passed', true)->assertJsonPath('data.history.1.criteria', ['a' => 25, 'b' => 10]);
    }

    public function test_returning_work_keeps_the_saved_draft_and_tells_the_student_why(): void
    {
        $assignment = $this->assignment($this->own);
        $submission = $this->submission($assignment, $this->student);
        LmsAssignmentDraft::create(['assignment_id' => $assignment->id, 'user_id' => $this->student->id, 'text_body' => 'Draf lama', 'upload_ids' => [], 'version' => 3, 'allow_resubmit' => false]);
        $url = "/api/v1/admin/lms/submissions/{$submission->id}/return";
        $input = $this->keyed(['expected_version' => 0, 'feedback' => 'Tambah foto.', 'reason' => 'Bukti kurang.', 'resubmit_deadline_at' => now()->addDay()->toIso8601String()]);

        $this->asInstructor()->postJson($url, $input)->assertOk()->assertJsonPath('data.status', 'returned');
        $this->postJson($url, $input)->assertOk();
        $this->postJson($url, [...$input, 'feedback' => 'Lain lagi.'])->assertConflict();
        $this->assertDatabaseCount('lms_submission_grade_revisions', 1);

        $this->actingAs($this->student, 'sanctum')->getJson('/api/v1/lms/assignments/'.$assignment->id)->assertOk()->assertJsonPath('data.can_submit', true)
            ->assertJsonPath('data.draft.text_body', 'Draf lama')->assertJsonPath('data.draft.version', 4)->assertJsonPath('data.draft.last_return_feedback', 'Tambah foto.');

        $this->travel(25)->hours();
        $this->postJson("/api/v1/lms/assignments/{$assignment->id}/submit", $this->keyed(['text_body' => 'Terlambat']))->assertUnprocessable()->assertJsonValidationErrors('due_at');
    }

    public function test_a_draft_is_saved_exactly_as_the_student_left_it(): void
    {
        $assignment = $this->assignment($this->own);
        $url = "/api/v1/lms/assignments/{$assignment->id}/draft";
        $this->actingAs($this->student, 'sanctum');

        $first = $this->keyed(['text_body' => 'Jawaban pertama', 'upload_ids' => []]);
        $this->putJson($url, $first)->assertOk()->assertJsonPath('data.draft.version', 1);
        $this->putJson($url, $first)->assertOk()->assertJsonPath('data.draft.version', 1);
        $this->putJson($url, [...$first, 'text_body' => 'Lain'])->assertConflict();
        $this->putJson($url, $this->keyed(['text_body' => 'Jawaban kedua', 'upload_ids' => [], 'expected_version' => 1]))->assertOk()->assertJsonPath('data.draft.text_body', 'Jawaban kedua');

        // The app always sends both fields; an emptied answer must stay empty.
        $this->putJson($url, $this->keyed(['text_body' => '', 'upload_ids' => [], 'expected_version' => 2]))->assertOk()->assertJsonPath('data.draft.text_body', '')->assertJsonPath('data.draft.version', 3);
    }

    /** @param array<string, mixed> $attributes */
    #[DataProvider('incompleteWork')]
    public function test_incomplete_work_is_not_accepted(array $attributes, array $input, string $field): void
    {
        $assignment = $this->assignment($this->own, $attributes);
        $this->actingAs($this->student, 'sanctum')->postJson("/api/v1/lms/assignments/{$assignment->id}/submit", $this->keyed($input))->assertUnprocessable()->assertJsonValidationErrors($field);
        $this->assertDatabaseCount('lms_assignment_submissions', 0);
    }

    /** @return array<string, array{array<string, mixed>, array<string, mixed>, string}> */
    public static function incompleteWork(): array
    {
        $ids = ['aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa', 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb'];

        return [
            'text required' => [['requires_text' => true], ['text_body' => '   '], 'text_body'],
            'file required' => [['requires_attachment' => true], ['text_body' => 'Jawaban'], 'upload_ids'],
            'nothing at all' => [[], [], 'text_body'],
            'too many files' => [['max_files' => 1], ['text_body' => 'Jawaban', 'upload_ids' => $ids], 'upload_ids'],
        ];
    }
}
