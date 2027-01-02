<?php

namespace Tests\Feature\WhiteBox;

use App\Models\Course;
use App\Models\LearningBookmark;
use App\Models\LearningMaterial;
use App\Models\Lesson;
use App\Models\Sponsor;
use App\Models\SponsorProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CatalogApiTest extends TestCase
{
    use BuildsLms, RefreshDatabase;

    /** @return list<int> */
    private function ids(string $path): array
    {
        return array_column($this->getJson('/api/v1'.$path)->assertOk()->json('data'), 'id');
    }

    public function test_guests_only_get_published_classes_whatever_status_they_ask_for(): void
    {
        $published = Course::factory()->create();
        $draft = Course::factory()->create(['status' => 'draft']);
        $archived = Course::factory()->archived()->create();

        foreach (['', '?status=draft', '?status=archived', '?status=all'] as $query) {
            $response = $this->getJson('/api/v1/courses'.$query)->assertOk()->assertJsonPath('meta.total', 1);
            $this->assertSame([$published->id], array_column($response->json('data'), 'id'), $query);
        }

        $this->actingAs($this->admin(), 'sanctum');
        $this->assertEqualsCanonicalizing([$published->id, $draft->id], $this->ids('/courses'));
        $this->assertSame([$draft->id], $this->ids('/courses?status=draft'));
        $this->assertSame([$archived->id], $this->ids('/courses?status=archived'));
        $this->assertCount(3, $this->ids('/courses?status=all'));
    }

    public function test_the_class_list_filters_sorts_and_pages(): void
    {
        $b = Course::factory()->create(['title' => 'B Ganti LCD', 'is_featured' => true]);
        $a = Course::factory()->iphone()->create(['title' => 'A Jalur Arus', 'description' => 'Mencari LCD short', 'is_featured' => false]);
        $c = Course::factory()->freeClass()->create(['title' => 'C Pengantar', 'description' => 'Alat kerja', 'is_featured' => false]);
        Lesson::factory()->create(['course_id' => $a->id, 'status' => 'published', 'title' => 'Modul terbit', 'sort_order' => 1]);
        Lesson::factory()->create(['course_id' => $a->id, 'status' => 'draft', 'title' => 'Modul rahasia', 'sort_order' => 2]);

        $this->assertSame([$a->id, $b->id, $c->id], $this->ids('/courses?sort_by=title&sort_dir=asc'));
        $this->assertSame([$a->id], $this->ids('/courses?type=iphone'));
        $this->assertSame([$c->id], $this->ids('/courses?is_free_class=1'));
        $this->assertEqualsCanonicalizing([$a->id, $b->id], $this->ids('/courses?is_free_class=0'));
        $this->assertSame([$b->id], $this->ids('/courses?is_featured=1'));
        $this->assertSame([$a->id, $b->id], $this->ids('/courses?search=LCD&sort_by=title&sort_dir=asc'));
        $this->getJson('/api/v1/courses?sort_by=title&sort_dir=asc&per_page=2&page=2')->assertOk()->assertJsonPath('meta.last_page', 2)->assertJsonPath('data.0.id', $c->id);
        $this->getJson('/api/v1/courses?type=iphone&with_lessons=1')->assertOk()->assertJsonCount(1, 'data.0.lessons')->assertJsonPath('data.0.lessons.0.title', 'Modul terbit');

        foreach (['type=x', 'sort_by=password', 'sort_dir=x', 'per_page=0', 'per_page=101'] as $query) {
            $this->getJson('/api/v1/courses?'.$query)->assertUnprocessable();
        }
    }

    public function test_free_class_search_keeps_to_published_free_classes(): void
    {
        $match = Course::factory()->freeClass()->create(['title' => 'Pengantar Solder']);
        Course::factory()->freeClass()->create(['title' => 'Alat kerja', 'description' => 'Meja']);
        Course::factory()->freeClass()->create(['title' => 'Solder draf', 'status' => 'draft']);
        Course::factory()->create(['title' => 'Solder berbayar']);

        $this->assertSame([$match->id], $this->ids('/courses/free-class?search=solder'));
    }

    #[DataProvider('wildcards')]
    public function test_a_wildcard_is_an_ordinary_character_in_every_public_list(string $text): void
    {
        $this->material();
        Course::factory()->freeClass()->create();
        $sponsor = Sponsor::factory()->create(['is_active' => true]);
        SponsorProduct::factory()->create(['sponsor_id' => $sponsor->id, 'is_active' => true]);

        foreach (['/courses', '/courses/free-class', '/learning-materials', '/sponsors', '/products'] as $path) {
            $this->assertNotSame([], $this->ids($path), $path);
            $this->assertSame([], $this->ids($path.'?search='.urlencode($text)), $path);
        }
    }

    /** @return array<string, array{string}> */
    public static function wildcards(): array
    {
        return ['percent' => ['%'], 'underscore' => ['_'], 'backslash' => ['\\']];
    }

    #[DataProvider('pageSizes')]
    public function test_an_out_of_range_page_size_never_breaks_a_list(int $size): void
    {
        $sponsor = Sponsor::factory()->create(['is_active' => true]);
        SponsorProduct::factory()->create(['sponsor_id' => $sponsor->id, 'is_active' => true]);

        foreach (['/sponsors', '/products', "/sponsors/{$sponsor->id}/storefront", '/feed/home', '/feed/shop'] as $path) {
            $this->assertSame(200, $this->getJson("/api/v1{$path}?per_page={$size}")->status(), $path);
        }
        $this->actingAs($this->admin(), 'sanctum');
        foreach (['/user/notifications', '/admin/notifications', '/admin/audit-logs', '/admin/users', '/admin/info'] as $path) {
            $this->assertSame(200, $this->getJson("/api/v1{$path}?per_page={$size}")->status(), $path);
        }
    }

    /** @return array<string, array{int}> */
    public static function pageSizes(): array
    {
        return ['zero' => [0], 'negative' => [-1], 'huge' => [1000000]];
    }

    public function test_lessons_of_a_class_are_listed_in_order_and_hide_drafts_from_guests(): void
    {
        $course = Course::factory()->create();
        $second = Lesson::factory()->create(['course_id' => $course->id, 'status' => 'published', 'sort_order' => 2]);
        $first = Lesson::factory()->create(['course_id' => $course->id, 'status' => 'published', 'sort_order' => 1]);
        $draft = Lesson::factory()->create(['course_id' => $course->id, 'status' => 'draft', 'sort_order' => 3]);
        $hidden = Lesson::factory()->create(['course_id' => Course::factory()->create(['status' => 'draft'])->id, 'status' => 'published']);

        $this->getJson('/api/v1/lessons')->assertUnprocessable()->assertJsonValidationErrors('course_id');
        $this->assertSame([$first->id, $second->id], $this->ids('/lessons?course_id='.$course->id));
        $this->assertSame([], $this->ids('/lessons?course_id='.$hidden->course_id));
        $this->getJson("/api/v1/lessons?course_id={$course->id}&per_page=1")->assertOk()->assertJsonPath('meta.last_page', 2);

        $this->actingAs($this->admin(), 'sanctum');
        $this->assertSame([$first->id, $second->id, $draft->id], $this->ids('/lessons?course_id='.$course->id));
        $this->assertSame([$hidden->id], $this->ids('/lessons?course_id='.$hidden->course_id));
    }

    public function test_an_instructor_writes_modules_only_in_an_own_class(): void
    {
        $instructor = $this->instructor();
        $own = Course::factory()->create(['instructor_id' => $instructor->id]);
        $other = Course::factory()->create();
        $this->actingAs($instructor, 'sanctum');

        $this->postJson('/api/v1/lessons', ['course_id' => $other->id, 'title' => 'Sisipan'])->assertForbidden();
        $lesson = $this->postJson('/api/v1/lessons', ['course_id' => $own->id, 'title' => 'Modul 1'])->assertCreated()
            ->assertJsonPath('data.status', 'draft')->assertJsonPath('data.course.id', $own->id)->json('data');
        $this->putJson('/api/v1/lessons/'.$lesson['id'], ['title' => 'Modul Satu', 'expected_revision' => $lesson['revision']])->assertOk()->assertJsonPath('data.title', 'Modul Satu');
        $this->putJson('/api/v1/lessons/'.$lesson['id'], ['title' => 'Terlambat', 'expected_revision' => $lesson['revision']])->assertConflict();
        $this->assertDatabaseHas('lessons', ['id' => $lesson['id'], 'title' => 'Modul Satu']);
        $this->assertSame(0, $other->lessons()->count());
    }

    public function test_only_an_admin_with_the_current_revision_archives_a_class(): void
    {
        $instructor = $this->instructor();
        $course = Course::factory()->create(['instructor_id' => $instructor->id]);
        $this->actingAs($instructor, 'sanctum')->postJson("/api/v1/courses/{$course->id}/archive", ['expected_revision' => 1])->assertForbidden();

        $this->actingAs($this->admin(), 'sanctum')->postJson("/api/v1/courses/{$course->id}/archive", ['expected_revision' => 9])->assertConflict();
        $this->assertNull($course->fresh()->archived_at);

        $this->postJson("/api/v1/courses/{$course->id}/archive", ['expected_revision' => 1])->assertOk()->assertJsonPath('data.status', 'archived');
        $this->assertNotNull($course->fresh()->archived_at);
    }

    public function test_a_hardware_class_needs_an_android_or_iphone_class_of_its_own(): void
    {
        $this->actingAs($this->admin(), 'sanctum');
        $input = ['title' => 'Hardware', 'type' => 'hardware_solution'];
        $this->postJson('/api/v1/courses', $input)->assertUnprocessable()->assertJsonValidationErrors('prerequisite_course_id');
        $this->postJson('/api/v1/courses', [...$input, 'prerequisite_course_id' => Course::factory()->freeClass()->create()->id])->assertJsonValidationErrors('prerequisite_course_id');

        $base = Course::factory()->iphone()->create();
        $this->postJson('/api/v1/courses', [...$input, 'prerequisite_course_id' => $base->id])->assertCreated()->assertJsonPath('data.prerequisite_course_id', $base->id);
        $this->postJson('/api/v1/courses', ['title' => 'Android', 'type' => 'android', 'prerequisite_course_id' => $base->id])->assertCreated()->assertJsonPath('data.prerequisite_course_id', null);
    }

    public function test_a_bookmark_goes_on_and_off_for_the_own_account_only(): void
    {
        $course = Course::factory()->create();
        $target = ['bookmarkable_type' => 'course', 'bookmarkable_id' => $course->id];
        $this->postJson('/api/v1/bookmarks/toggle', $target)->assertUnauthorized();

        $this->actingAs(User::factory()->create(), 'sanctum');
        $this->postJson('/api/v1/bookmarks/check', $target)->assertOk()->assertJsonPath('data.bookmarked', false);
        $this->postJson('/api/v1/bookmarks/toggle', $target)->assertCreated()->assertJsonPath('data.bookmarked', true);
        $this->postJson('/api/v1/bookmarks/check', $target)->assertOk()->assertJsonPath('data.bookmarked', true);
        // The same number of another kind is another item.
        $this->postJson('/api/v1/bookmarks/check', [...$target, 'bookmarkable_type' => 'lesson'])->assertOk()->assertJsonPath('data.bookmarked', false);

        $this->actingAs(User::factory()->create(), 'sanctum');
        $this->postJson('/api/v1/bookmarks/check', $target)->assertOk()->assertJsonPath('data.bookmarked', false);
        $this->postJson('/api/v1/bookmarks/toggle', $target)->assertCreated();
        $this->postJson('/api/v1/bookmarks/toggle', $target)->assertOk()->assertJsonPath('data.bookmarked', false);
        $this->assertSame(1, LearningBookmark::count());
    }

    public function test_the_bookmark_list_filters_by_kind(): void
    {
        $material = $this->material();
        $this->actingAs(User::factory()->create(), 'sanctum');
        foreach (['course' => $material->lesson->course_id, 'lesson' => $material->lesson_id, 'learning_material' => $material->id] as $type => $id) {
            $this->postJson('/api/v1/bookmarks/toggle', ['bookmarkable_type' => $type, 'bookmarkable_id' => $id])->assertCreated();
        }

        $this->getJson('/api/v1/bookmarks')->assertOk()->assertJsonCount(3, 'data');
        $this->getJson('/api/v1/bookmarks?bookmarkable_type=learning_material')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.bookmarkable_type', LearningMaterial::class)->assertJsonPath('data.0.bookmarkable.id', $material->id)->assertJsonMissingPath('data.0.bookmarkable.content_text');
        $this->getJson('/api/v1/bookmarks?bookmarkable_type=user')->assertUnprocessable();
    }

    public function test_something_that_does_not_exist_cannot_be_bookmarked_but_an_old_bookmark_can_be_removed(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user, 'sanctum');
        foreach (['course', 'lesson', 'learning_material'] as $type) {
            $this->postJson('/api/v1/bookmarks/toggle', ['bookmarkable_type' => $type, 'bookmarkable_id' => 987654])->assertNotFound();
        }
        $this->assertDatabaseCount('learning_bookmarks', 0);

        LearningBookmark::create(['user_id' => $user->id, 'bookmarkable_type' => Course::class, 'bookmarkable_id' => 987654]);
        $this->postJson('/api/v1/bookmarks/toggle', ['bookmarkable_type' => 'course', 'bookmarkable_id' => 987654])->assertOk()->assertJsonPath('data.bookmarked', false);
    }
}
