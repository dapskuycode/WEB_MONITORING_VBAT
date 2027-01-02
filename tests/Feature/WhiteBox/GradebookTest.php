<?php

namespace Tests\Feature\WhiteBox;

use App\Models\LearningMaterial;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GradebookTest extends TestCase
{
    use BuildsLms, RefreshDatabase;

    private User $instructor;

    private User $ani;

    private User $budi;

    private LearningMaterial $own;

    private Quiz $quiz;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeTime();
        $this->instructor = $this->instructor();
        $this->ani = $this->student();
        $this->ani->update(['name' => 'Ani Nilai', 'email' => 'ani@example.com']);
        $this->budi = $this->student('bundling');
        $this->budi->update(['name' => 'Budi Nilai', 'email' => 'budi@example.com']);
        $this->own = $this->material($this->instructor);
        $this->quiz = $this->quiz($this->own, ['weight' => 3]);
    }

    /** @return array<int, array<string, mixed>> rows by student id */
    private function rows(string $query = ''): array
    {
        $rows = $this->actingAs($this->instructor, 'sanctum')->getJson("/api/v1/admin/lms/courses/{$this->own->lesson->course_id}/gradebook{$query}")->assertOk()->json('data.rows');

        return collect($rows)->keyBy('student.id')->all();
    }

    /** @param array<string, mixed> $attributes */
    private function graded(float $score, array $attributes = []): QuizAttempt
    {
        return $this->attempt($this->quiz, $this->ani, ['grade_status' => 'published', 'score' => $score, 'is_passed' => $score >= 70, 'grade_version' => 1, ...$attributes]);
    }

    public function test_quiz_cells_show_published_pending_and_missing_work(): void
    {
        $key = 'quiz:'.$this->quiz->id;
        $pending = $this->attempt($this->quiz, $this->ani);
        $rows = $this->rows();
        $this->assertSame(['pending_review', $pending->id, null], [$rows[$this->ani->id]['cells'][$key]['status'], $rows[$this->ani->id]['cells'][$key]['attempt_id'], $rows[$this->ani->id]['summary']['weighted_score_percent']]);
        $this->assertSame(['not_submitted', null], [$rows[$this->budi->id]['cells'][$key]['status'], $rows[$this->budi->id]['cells'][$key]['attempt_id']]);

        $this->graded(40);
        $this->graded(90);
        $cell = $this->rows()[$this->ani->id]['cells'][$key];
        $this->assertSame(['published', 90.0, true], [$cell['status'], (float) $cell['score'], $cell['is_passed']]);
    }

    public function test_the_average_weighs_quizzes_and_assignments_and_skips_weight_zero_and_open_work(): void
    {
        $this->graded(80);
        $assignment = fn (float $weight) => $this->assignment($this->own, ['weight' => $weight]);
        $published = ['grade_status' => 'published', 'status' => 'graded', 'is_passed' => true];
        $this->submission($assignment(1), $this->ani, [...$published, 'score' => 40, 'score_percent' => 40]);
        $this->submission($assignment(0), $this->ani, [...$published, 'score' => 1, 'score_percent' => 1]);
        $this->submission($assignment(9), $this->ani);
        $returned = $this->submission($assignment(9), $this->ani, ['status' => 'returned', 'grade_status' => 'returned', 'is_late' => true]);

        $summary = $this->rows()[$this->ani->id]['summary'];
        $this->assertSame([70.0, 3, 1, 1, 0, 5], [(float) $summary['weighted_score_percent'], $summary['published_count'], $summary['pending_count'], $summary['returned_count'], $summary['not_submitted_count'], $summary['total_assessments']]);

        $mine = $this->actingAs($this->ani, 'sanctum')->getJson("/api/v1/lms/courses/{$this->own->lesson->course_id}/grades")->assertOk()->json('data');
        $this->assertSame(70.0, (float) $mine['summary']['weighted_score_percent']);
        $row = collect($mine['items'])->firstWhere('key', 'assignment:'.$returned->assignment_id);
        $this->assertSame(['returned', null, true], [$row['status'], $row['score'], $row['is_late']]);
        $this->assertStringNotContainsString('grade_version', json_encode($mine));
    }

    public function test_the_gradebook_is_searched_and_filtered(): void
    {
        $this->graded(80);

        $this->assertSame([$this->budi->id], array_keys($this->rows('?q=budi@')));
        $this->assertSame([$this->ani->id], array_keys($this->rows('?q=Ani')));
        $this->assertSame([$this->ani->id], array_keys($this->rows('?status=published')));
        $this->assertSame([$this->budi->id], array_keys($this->rows('?status=not_submitted')));
        $this->assertSame([], $this->rows('?status=returned'));
        $this->assertCount(2, $this->rows('?status=all'));
    }

    public function test_the_gradebook_lists_learners_of_the_class_only(): void
    {
        $iphone = $this->student('iphone');
        $withoutAccess = User::factory()->create();
        $guestLearner = User::factory()->create();
        $this->attempt($this->quiz, $guestLearner);

        $this->assertEqualsCanonicalizing([$this->ani->id, $this->budi->id, $guestLearner->id], array_keys($this->rows()));
        $this->actingAs($this->instructor(), 'sanctum')->getJson("/api/v1/admin/lms/courses/{$this->own->lesson->course_id}/gradebook")->assertForbidden();
        foreach ([$iphone, $withoutAccess] as $outsider) {
            $this->actingAs($outsider, 'sanctum')->getJson("/api/v1/lms/courses/{$this->own->lesson->course_id}/grades")->assertForbidden();
        }
    }

    public function test_publishing_in_bulk_is_all_or_nothing_and_safe_to_repeat(): void
    {
        $attempt = $this->attempt($this->quiz, $this->ani);
        $submission = $this->submission($this->assignment($this->own), $this->budi);
        $this->actingAs($this->instructor, 'sanctum');
        $this->postJson("/api/v1/admin/lms/reviews/{$attempt->id}/draft", $this->keyed(['expected_version' => 0, 'reason' => 'Draf kuis', 'grades' => [['question_id' => $attempt->snapshot['questions'][0]['id'], 'points' => 7]]]))->assertOk();
        $items = [['kind' => 'quiz', 'id' => $attempt->id, 'expected_version' => 1], ['kind' => 'assignment', 'id' => $submission->id, 'expected_version' => 1]];
        $url = '/api/v1/admin/lms/gradebook/bulk-publish';

        // The assignment has no draft yet, so the quiz is not published either.
        $this->postJson($url, $this->keyed(['reason' => 'Terbitkan semua', 'items' => $items]))->assertConflict();
        $this->assertSame('pending_review', $attempt->fresh()->grade_status);

        $this->postJson("/api/v1/admin/lms/submissions/{$submission->id}/draft", $this->keyed(['expected_version' => 0, 'score' => 75, 'feedback' => 'Baik', 'reason' => 'Draf tugas']))->assertOk();
        $request = $this->keyed(['reason' => 'Terbitkan semua', 'items' => $items]);
        $first = $this->postJson($url, $request)->assertOk()->assertJsonPath('data.published_count', 2)->json('data');
        $this->assertSame([70.0, true], [(float) $attempt->fresh()->score, (bool) $attempt->fresh()->is_passed]);

        $this->assertSame($first, $this->postJson($url, $request)->assertOk()->json('data'));
        $this->assertSame(2, $attempt->fresh()->grade_version);
        $this->postJson($url, [...$request, 'reason' => 'Alasan lain'])->assertConflict();
        $this->postJson($url, [...$this->keyed(['reason' => 'Terbitkan']), 'items' => []])->assertUnprocessable();
    }

    public function test_an_instructor_cannot_publish_grades_of_another_class_in_bulk(): void
    {
        $foreign = $this->attempt($this->quiz($this->material($this->instructor())), $this->ani);
        $own = $this->submission($this->assignment($this->own), $this->budi);
        $this->actingAs($this->instructor, 'sanctum');
        $this->postJson("/api/v1/admin/lms/submissions/{$own->id}/draft", $this->keyed(['expected_version' => 0, 'score' => 75, 'feedback' => 'Baik', 'reason' => 'Draf tugas']))->assertOk();

        $this->postJson('/api/v1/admin/lms/gradebook/bulk-publish', $this->keyed(['reason' => 'Terbitkan', 'items' => [
            ['kind' => 'assignment', 'id' => $own->id, 'expected_version' => 1], ['kind' => 'quiz', 'id' => $foreign->id, 'expected_version' => 0]]]))->assertForbidden();

        $this->assertSame('pending_review', $own->fresh()->grade_status);
    }
}
