<?php

namespace Tests\Feature\WhiteBox;

use App\Models\LearningMaterial;
use App\Models\Lesson;
use App\Models\User;
use App\Services\LmsProgressService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** What stops unfinished content from reaching students, and what a half-removed module does to their progress. */
class PublishChecksTest extends TestCase
{
    use BuildsLms, RefreshDatabase;

    private User $admin;

    private LearningMaterial $material;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->admin();
        $this->material = $this->material(null, ['status' => 'draft'])->fresh();
        $this->actingAs($this->admin, 'sanctum');
    }

    /** @param array<string, mixed> $input */
    #[DataProvider('unfinishedMaterials')]
    public function test_an_unfinished_material_is_not_published(array $input, string $field): void
    {
        $url = '/api/v1/learning-materials/'.$this->material->id;
        $this->putJson($url, ['status' => 'published', 'expected_revision' => $this->material->revision, ...$input])->assertUnprocessable()->assertJsonValidationErrors($field);
        $this->assertSame('draft', $this->material->fresh()->status);
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function unfinishedMaterials(): array
    {
        return [
            'text without content' => [['content_text' => '   '], 'content_text'],
            'link without address' => [['material_type' => 'external_link'], 'external_url'],
            'link without https' => [['material_type' => 'external_link', 'external_url' => 'http://example.com'], 'external_url'],
            'video without a link' => [['material_type' => 'youtube_video'], 'youtube_url'],
            'document without a checked file' => [['material_type' => 'pdf_document'], 'pdf_upload_id'],
            'required quiz that does not exist' => [['quiz_required' => true], 'quiz_id'],
        ];
    }

    public function test_a_class_waits_for_its_required_quiz_and_assignment(): void
    {
        $this->material->update(['status' => 'published']);
        $lesson = $this->material->lesson->fresh();
        $publish = fn () => $this->putJson('/api/v1/lessons/'.$lesson->id, ['status' => 'published', 'expected_revision' => $lesson->fresh()->revision]);

        $assignment = $this->assignment($this->material, ['is_required' => true, 'status' => 'draft']);
        $publish()->assertUnprocessable()->assertJsonValidationErrors('status');
        $assignment->update(['status' => 'published']);

        $quiz = $this->quiz($this->material, ['placement' => 'end_of_module', 'target_course_id' => $lesson->course_id, 'target_module_id' => $lesson->id, 'is_required' => true, 'is_active' => false]);
        $publish()->assertUnprocessable()->assertJsonValidationErrors('quiz_id');
        $quiz->update(['is_active' => true]);
        $publish()->assertOk();

        $course = $lesson->course->fresh();
        $quiz->questions()->delete();
        $this->putJson('/api/v1/courses/'.$course->id, ['expected_revision' => $course->revision])->assertUnprocessable()->assertJsonValidationErrors('quiz_id');
    }

    public function test_two_modules_or_materials_on_one_position_must_be_sorted_first(): void
    {
        $this->material->update(['status' => 'published']);
        $lesson = $this->material->lesson->fresh();
        $twin = LearningMaterial::factory()->create(['lesson_id' => $lesson->id, 'sort_order' => 0, 'is_required' => false]);
        $this->putJson('/api/v1/lessons/'.$lesson->id, ['status' => 'published', 'expected_revision' => $lesson->revision])->assertUnprocessable()->assertJsonValidationErrors('sort_order');
        $twin->update(['status' => 'archived']);

        Lesson::factory()->create(['course_id' => $lesson->course_id, 'sort_order' => $lesson->sort_order, 'status' => 'draft']);
        $course = $lesson->course->fresh();
        $this->putJson('/api/v1/courses/'.$course->id, ['expected_revision' => $course->revision])->assertUnprocessable()->assertJsonValidationErrors('sort_order');
    }

    public function test_only_instructors_become_instructors_of_a_class(): void
    {
        $url = '/api/v1/admin/lms/courses/'.$this->material->lesson->course_id.'/instructors';
        $student = User::factory()->create();
        $this->putJson($url, ['instructor_id' => $student->id])->assertUnprocessable()->assertJsonValidationErrors('instructor_id');
        $this->putJson($url, ['instructor_id' => null, 'co_instructor_ids' => [$student->id]])->assertUnprocessable()->assertJsonValidationErrors('co_instructor_ids');

        [$main, $helper] = [$this->instructor(), $this->instructor()];
        // The main instructor is not listed twice.
        $this->putJson($url, ['instructor_id' => $main->id, 'co_instructor_ids' => [$main->id, $helper->id, $helper->id]])->assertOk()->assertJsonPath('data.co_instructor_ids', [$helper->id]);
        $this->putJson($url, [])->assertOk()->assertJsonPath('data.instructor_id', null);
        $this->assertFalse($main->canManageCourse($this->material->lesson->course_id));
    }

    public function test_a_required_assignment_still_counts_when_its_module_has_no_material_left(): void
    {
        $student = $this->student();
        $course = $this->material->lesson->course;
        $assignment = $this->assignment($this->material, ['is_required' => true]);
        $progress = fn () => app(LmsProgressService::class)->curriculum($student, $course);

        $open = $progress();
        $this->assertSame([1, 0, false], [$open['progress']['required_units'], $open['progress']['completed_units'], $open['progress']['completed']]);
        $this->assertSame(['assignment', $assignment->id], [$open['next_unit']['kind'], $open['next_unit']['id']]);
        $this->assertTrue($open['assignments'][$assignment->id]['unlocked']);

        $submission = $this->submission($assignment, $student);
        $this->assertSame([50, true], array_values(array_intersect_key($progress()['assignments'][$assignment->id]['progress'], ['percent' => 1, 'pending_review' => 1])));

        $submission->update(['status' => 'graded', 'grade_status' => 'published', 'score' => 80, 'score_percent' => 80, 'is_passed' => true]);
        $this->assertTrue($progress()['progress']['completed']);
    }
}
