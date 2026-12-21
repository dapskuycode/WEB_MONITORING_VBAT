<?php

namespace Tests\Feature\Admin;

use App\Livewire\AnalyticsDashboard;
use App\Models\Course;
use App\Models\LearningMaterial;
use App\Models\Lesson;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class AnalyticsTopCoursesTest extends TestCase
{
    use RefreshDatabase;

    private function material(Course $course): LearningMaterial
    {
        return LearningMaterial::factory()->create(['lesson_id' => Lesson::factory()->create(['course_id' => $course->id])->id]);
    }

    private function watched(User $user, LearningMaterial $material): void
    {
        DB::table('lms_playback_progress')->insert([
            'user_id' => $user->id, 'material_id' => $material->id, 'content_hash' => str_repeat('a', 64),
            'ranges' => '[]', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function read(User $user, LearningMaterial $material): void
    {
        DB::table('lms_reading_progress')->insert([
            'user_id' => $user->id, 'material_id' => $material->id, 'source_hash' => str_repeat('b', 64),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_top_courses_count_the_people_who_started_each_course_and_hide_the_invented_rating(): void
    {
        $busy = Course::factory()->create(['title' => 'Kelas Ramai']);
        $quiet = Course::factory()->create(['title' => 'Kelas Sepi']);
        Course::factory()->create(['title' => 'Kelas Kosong']);
        [$a, $b, $c] = User::factory()->count(3)->create();
        $video = $this->material($busy);
        $pdf = $this->material($busy);

        $this->watched($a, $video);
        $this->watched($b, $video);
        $this->read($b, $pdf);   // the same person in the same course counts once
        $this->read($c, $pdf);
        $this->watched($a, $this->material($quiet));

        $component = Livewire::actingAs(User::factory()->create(['role' => 'super_admin']))->test(AnalyticsDashboard::class);

        $component->assertViewHas('topCourses', function (array $courses) {
            return array_map(fn ($c) => [$c['name'], $c['students']], $courses) === [['Kelas Ramai', 3], ['Kelas Sepi', 1]];
        });
        $component->assertDontSee('★')->assertSee('Kelas Ramai')->assertDontSee('Kelas Kosong');
    }

    public function test_the_table_has_an_empty_state_when_nobody_started_a_course(): void
    {
        Course::factory()->create(['title' => 'Kelas Kosong']);

        Livewire::actingAs(User::factory()->create(['role' => 'super_admin']))->test(AnalyticsDashboard::class)
            ->assertViewHas('topCourses', [])
            ->assertSee('Belum ada peserta yang memulai kelas.');
    }
}
