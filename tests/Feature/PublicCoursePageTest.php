<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\LearningMaterial;
use App\Models\Lesson;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicCoursePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_published_course_shows_outline_and_store_links_without_content(): void
    {
        config(['services.vbat_app.play_store_url' => 'https://play.google.com/store/apps/details?id=id.vbat.test', 'services.vbat_app.app_store_url' => null]);
        $course = Course::factory()->create(['title' => 'Kelas <Android>', 'description' => 'Dasar servis.']);
        $lesson = Lesson::factory()->create(['course_id' => $course->id, 'title' => 'Modul Terbit', 'status' => 'published']);
        Lesson::factory()->create(['course_id' => $course->id, 'title' => 'Modul Draf', 'status' => 'draft']);
        LearningMaterial::factory()->create(['lesson_id' => $lesson->id, 'title' => 'Materi Rahasia', 'status' => 'published',
            'youtube_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'pdf_path' => 'learning/rahasia.pdf']);

        $response = $this->get("/courses/{$course->id}")->assertOk()
            ->assertSee('Kelas <Android>')->assertDontSee('Kelas <Android>', false)
            ->assertSee('Dasar servis.')->assertSee('Android')->assertSee('Modul Terbit')
            ->assertSee('Play Store')->assertDontSee('App Store')
            ->assertDontSee('Modul Draf')->assertDontSee('Materi Rahasia');

        foreach (['youtube', 'youtu.be', '.pdf'] as $needle) {
            $this->assertStringNotContainsStringIgnoringCase($needle, $response->getContent());
        }
    }

    public function test_draft_archived_and_unknown_courses_are_not_found(): void
    {
        $draft = Course::factory()->create(['status' => 'draft']);
        $archived = Course::factory()->archived()->create();
        $retired = Course::factory()->create(['archived_at' => now()]);

        foreach ([$draft->id, $archived->id, $retired->id, 999999, 'abc'] as $id) {
            $this->get("/courses/{$id}")->assertNotFound();
        }
    }
}
