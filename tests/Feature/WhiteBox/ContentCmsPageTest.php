<?php

namespace Tests\Feature\WhiteBox;

use App\Livewire\ContentCms;
use App\Models\Course;
use App\Models\LearningMaterial;
use App\Models\Lesson;
use App\Models\LmsAssignment;
use App\Models\LmsUpload;
use App\Models\User;
use App\Services\LmsAuthoringService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class ContentCmsPageTest extends TestCase
{
    use BuildsLms, RefreshDatabase;

    private User $instructor;

    private LearningMaterial $own;

    private LearningMaterial $other;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('lms');
        Storage::fake('public');
        $this->instructor = $this->instructor();
        $this->own = $this->material($this->instructor);
        $this->other = $this->material($this->instructor());
    }

    private function open(User $user, LearningMaterial $material): Testable
    {
        return Livewire::actingAs($user)->test(ContentCms::class)->call('selectCourse', $material->lesson->course_id)->call('selectLesson', $material->lesson_id);
    }

    public function test_an_instructor_opens_only_own_classes_and_their_parts(): void
    {
        $this->actingAs($this->instructor);
        Livewire::test(ContentCms::class)->assertSee($this->own->lesson->course->title)->assertDontSee($this->other->lesson->course->title)
            ->call('selectCourse', $this->other->lesson->course_id)->assertForbidden();

        $foreign = $this->assignment($this->other);
        foreach ([['selectLesson', $this->other->lesson_id], ['selectMaterial', $this->other->id], ['selectAssignment', $foreign->id]] as [$action, $id]) {
            $this->open($this->instructor, $this->own)->call($action, $id)->assertNotFound();
        }
    }

    public function test_a_cover_is_stored_with_the_class_and_removed_when_saving_fails(): void
    {
        $admin = $this->admin();
        $course = $this->own->lesson->course;
        $page = Livewire::actingAs($admin)->test(ContentCms::class)->call('selectCourse', $course->id)->set('courseCover', UploadedFile::fake()->image('sampul.jpg'));
        $page->call('saveCourse')->assertHasNoErrors();
        $path = $course->fresh()->thumbnail_path;
        $this->assertStringStartsWith('learning/covers/', $path);
        Storage::disk('public')->assertExists($path);

        Livewire::test(ContentCms::class)->call('selectCourse', $course->id)->set('courseTitle', '')->set('courseCover', UploadedFile::fake()->image('lain.jpg'))->call('saveCourse')->assertHasErrors('title');
        $this->assertSame([$path], Storage::disk('public')->allFiles());

        Livewire::test(ContentCms::class)->call('selectCourse', $course->id)->set('courseCover', UploadedFile::fake()->create('sampul.pdf', 10, 'application/pdf'))->call('saveCourse')->assertHasErrors('courseCover');
    }

    public function test_an_admin_sets_the_instructor_and_a_new_class_starts_without_one(): void
    {
        $course = $this->other->lesson->course;
        $helper = $this->instructor();
        $course->coInstructors()->attach($helper->id);

        $page = Livewire::actingAs($this->admin())->test(ContentCms::class)->call('selectCourse', $course->id)->set('courseInstructorId', $this->instructor->id)->call('saveCourse')->assertHasNoErrors();
        $this->assertSame($this->instructor->id, $course->fresh()->instructor_id);
        $this->assertSame([$helper->id], $course->coInstructors()->pluck('users.id')->all());

        $page->call('newCourse')->assertSet('courseInstructorId', null)->set('courseTitle', 'Kelas baru')->call('saveCourse')->assertHasNoErrors();
        $this->assertNull(Course::where('title', 'Kelas baru')->sole()->instructor_id);
    }

    public function test_an_instructor_cannot_hand_over_the_class_or_archive_it_by_hand(): void
    {
        $course = $this->own->lesson->course;
        $helper = $this->instructor();
        Livewire::actingAs($this->instructor)->test(ContentCms::class)->call('selectCourse', $course->id)->set('courseInstructorId', $helper->id)->call('saveCourse')->assertHasNoErrors();
        $this->assertSame($this->instructor->id, $course->fresh()->instructor_id);

        $foreign = $this->other->lesson->course;
        Livewire::test(ContentCms::class)->call('archiveCourse', $foreign->id, $foreign->revision)->assertHasErrors('form');
        $this->assertSame('published', $foreign->fresh()->status);
    }

    public function test_class_module_and_material_are_archived_with_their_current_revision_only(): void
    {
        $page = $this->open($this->instructor, $this->own);
        $material = $this->own->fresh();
        $page->call('archiveMaterial', $material->id, $material->revision + 1)->assertHasErrors('form');
        $this->assertSame('published', $material->fresh()->status);
        $page->call('archiveMaterial', $material->id, $material->revision)->assertHasNoErrors();
        $this->assertSame('archived', $material->fresh()->status);

        $lesson = $this->own->lesson->fresh();
        $page->call('archiveLesson', $lesson->id, $lesson->revision)->assertHasNoErrors()->assertSet('selectedLessonId', null);
        $this->assertSame('archived', $lesson->fresh()->status);

        $course = $lesson->course->fresh();
        $page->call('archiveCourse', $course->id, $course->revision)->assertHasNoErrors()->assertSet('courseStatus', 'archived');
        $this->assertNotNull($course->fresh()->archived_at);
    }

    public function test_modules_and_materials_move_one_place_and_stop_at_the_ends(): void
    {
        $course = $this->own->lesson->course;
        $second = Lesson::factory()->create(['course_id' => $course->id, 'status' => 'published', 'sort_order' => 1]);
        $next = LearningMaterial::factory()->create(['lesson_id' => $this->own->lesson_id, 'sort_order' => 1]);
        $page = $this->open($this->instructor, $this->own);

        $page->call('move', 'materials', $next->id, -1)->assertHasNoErrors();
        $this->assertSame([$next->id, $this->own->id], $this->own->lesson->learningMaterials()->orderBy('sort_order')->pluck('id')->all());
        $page->call('move', 'materials', $next->id, -1)->assertHasNoErrors();
        $this->assertSame([0, 1], [$next->fresh()->sort_order, $this->own->fresh()->sort_order]);

        $page->call('move', 'lessons', $this->own->lesson_id, 1)->assertHasNoErrors();
        $this->assertSame([$second->id, $this->own->lesson_id], $course->lessons()->pluck('id')->all());
        $page->call('move', 'lessons', $this->own->lesson_id, 5)->assertHasErrors('form');
        $page->call('move', 'courses', $course->id, 1)->assertHasErrors('form');
    }

    public function test_three_materials_keep_their_order_when_the_last_one_moves_up_after_an_earlier_move(): void
    {
        $second = LearningMaterial::factory()->create(['lesson_id' => $this->own->lesson_id, 'sort_order' => 1]);
        $third = LearningMaterial::factory()->create(['lesson_id' => $this->own->lesson_id, 'sort_order' => 2]);
        $page = $this->open($this->instructor, $this->own);

        // First move: own, third, second. Second move: third goes to the top, the rest keeps its order.
        $page->call('move', 'materials', $third->id, -1)->assertHasNoErrors()->call('move', 'materials', $third->id, -1)->assertHasNoErrors();

        $this->assertSame([$third->id, $this->own->id, $second->id], LearningMaterial::where('lesson_id', $this->own->lesson_id)->orderBy('sort_order')->pluck('id')->all());
    }

    public function test_an_assignment_is_written_reopened_and_guarded_by_its_revision(): void
    {
        $page = $this->open($this->instructor, $this->own)->set('assignmentTitle', 'Ukur VBAT')->set('assignmentInstructions', 'Ukur dan foto.')->set('assignmentMaxScore', 50)
            ->set('assignmentRequiresText', true)->set('assignmentDueAt', '2027-02-01T10:00')->set('assignmentLateAllowed', true)->set('assignmentLateUntil', '2027-01-31T10:00')
            ->call('saveAssignment')->assertHasErrors('late_until');
        $this->assertSame(0, LmsAssignment::count());

        $page->set('assignmentLateUntil', '2027-02-02T10:00')->set('assignmentStatus', 'published')->call('saveAssignment')->assertHasNoErrors()->assertSet('activeTab', 'assignments');
        $assignment = LmsAssignment::sole();
        $this->assertSame([50.0, '2027-02-01 10:00', 'published'], [(float) $assignment->max_score, $assignment->due_at->format('Y-m-d H:i'), $assignment->status]);
        $this->assertNotNull($assignment->published_at);

        $stale = $this->open($this->instructor, $this->own)->call('selectAssignment', $assignment->id)->assertSet('assignmentTitle', 'Ukur VBAT')->assertSet('assignmentDueAt', '2027-02-01T10:00')->assertSet('assignmentRequiresText', true);
        $page->set('assignmentTitle', 'Ukur VBAT 2')->call('saveAssignment')->assertHasNoErrors();
        $stale->set('assignmentTitle', 'Menimpa')->call('saveAssignment')->assertHasErrors('form');
        $this->assertSame('Ukur VBAT 2', $assignment->fresh()->title);

        $page->call('newAssignment')->assertSet('selectedAssignmentId', null)->assertSet('assignmentTitle', '')->assertSet('assignmentSortOrder', 1);
    }

    public function test_a_pdf_waits_for_its_check_and_only_the_uploader_sees_its_state(): void
    {
        $page = $this->open($this->instructor, $this->own)->set('materialType', 'pdf_document');
        $page->set('materialPdfFile', UploadedFile::fake()->create('a.txt', 1, 'text/plain'))->call('uploadMaterialPdf')->assertHasErrors('materialPdfFile');
        $page->set('materialPdfFile', UploadedFile::fake()->createWithContent('modul.pdf', "%PDF-1.4\nisi"))->call('saveMaterial')->assertHasErrors('materialPdfFile');
        $page->call('uploadMaterialPdf')->assertHasNoErrors()->assertSet('materialPdfFile', null);
        $upload = LmsUpload::sole();
        $this->assertSame(['quarantine', $this->instructor->id], [$upload->status, $upload->user_id]);
        $page->assertSet('materialPdfUploadId', $upload->id)->call('checkMaterialPdf')->assertSet('materialPdfStatus', 'quarantine — awaiting_scan');

        $upload->update(['user_id' => $this->admin()->id]);
        $page->call('checkMaterialPdf')->assertNotFound();
    }

    public function test_an_unexpected_failure_keeps_the_form_and_says_that_nothing_was_saved(): void
    {
        $page = Livewire::actingAs($this->admin())->test(ContentCms::class)->set('courseTitle', 'Tetap ada');
        $this->mock(LmsAuthoringService::class, fn ($mock) => $mock->shouldReceive('saveCourse')->andThrow(new \RuntimeException('disk penuh')));

        $page->call('saveCourse')->assertHasErrors('form')->assertSee('Konten gagal disimpan')->assertDontSee('disk penuh')->assertDontSee('Konten berhasil disimpan')->assertSet('courseTitle', 'Tetap ada');
    }
}
