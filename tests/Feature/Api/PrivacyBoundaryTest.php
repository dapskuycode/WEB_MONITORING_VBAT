<?php

namespace Tests\Feature\Api;

use App\Models\Course;
use App\Models\LearningMaterial;
use App\Models\Lesson;
use App\Models\Sponsor;
use App\Models\SponsorProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PrivacyBoundaryTest extends TestCase
{
    use RefreshDatabase;

    private const VIDEO = 'https://www.youtube.com/watch?v=dQw4w9WgXcQ';

    /** @param array<string, mixed> $attributes */
    private function material(Course $course, array $attributes = [], string $lessonStatus = 'published'): LearningMaterial
    {
        $lesson = Lesson::factory()->create(['course_id' => $course->id, 'status' => $lessonStatus]);

        return LearningMaterial::factory()->youtube()->create([
            'lesson_id' => $lesson->id, 'status' => 'published',
            'pdf_path' => 'learning/pdfs/rahasia.pdf', 'external_url' => 'https://rahasia.example/materi', ...$attributes,
        ]);
    }

    public function test_home_feed_hides_media_links_of_paid_materials(): void
    {
        $course = Course::factory()->create(['instructor_id' => User::factory()->create(['name' => 'Pak Budi', 'role' => 'instructor'])->id]);
        $paid = $this->material($course, ['thumbnail_path' => 'https://img.youtube.com/vi/dQw4w9WgXcQ/mqdefault.jpg']);

        $response = $this->getJson('/api/v1/feed/home')->assertOk()->assertJsonCount(1, 'data');

        $item = $response->json('data.0');
        $this->assertEqualsCanonicalizing([
            'content_type', 'id', 'course_id', 'title', 'description', 'material_type', 'thumbnail',
            'duration_seconds', 'is_free', 'is_preview', 'instructor_name', 'created_at',
        ], array_keys($item));
        $this->assertSame([$paid->id, $course->id, false, false, 'Pak Budi'],
            [$item['id'], $item['course_id'], $item['is_free'], $item['is_preview'], $item['instructor_name']]);
        $this->assertStringNotContainsString('dQw4w9WgXcQ', $response->getContent());
        $this->assertStringNotContainsString('rahasia', $response->getContent());
    }

    public function test_home_feed_gives_the_video_only_for_previews_and_free_classes(): void
    {
        $preview = $this->material(Course::factory()->create(), ['is_preview' => true]);
        $free = $this->material(Course::factory()->freeClass()->create());

        $response = $this->getJson('/api/v1/feed/home')->assertOk()->assertJsonCount(2, 'data');

        $items = collect($response->json('data'))->keyBy('id');
        $this->assertSame([self::VIDEO, true, false], [$items[$preview->id]['youtube_url'], $items[$preview->id]['is_preview'], $items[$preview->id]['is_free']]);
        $this->assertSame([self::VIDEO, false, true], [$items[$free->id]['youtube_url'], $items[$free->id]['is_preview'], $items[$free->id]['is_free']]);
        $this->assertStringNotContainsString('rahasia', $response->getContent());
    }

    public function test_home_feed_skips_materials_outside_a_published_module_and_course(): void
    {
        $this->material(Course::factory()->freeClass()->create(), ['status' => 'draft']);
        $this->material(Course::factory()->freeClass()->create(), [], 'draft');
        $this->material(Course::factory()->freeClass()->create(['status' => 'draft']));
        $this->material(Course::factory()->freeClass()->create(['archived_at' => now()]));
        $visible = $this->material(Course::factory()->freeClass()->create());

        $this->getJson('/api/v1/feed/home')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $visible->id);
    }

    public function test_feed_products_carry_the_discount_percentage(): void
    {
        $sponsor = Sponsor::factory()->create(['is_active' => true]);
        $cut = SponsorProduct::factory()->create(['sponsor_id' => $sponsor->id, 'is_active' => true, 'price' => 200000, 'discount_price' => 170000]);
        $full = SponsorProduct::factory()->create(['sponsor_id' => $sponsor->id, 'is_active' => true, 'price' => 200000, 'discount_price' => null]);

        foreach (['home', 'shop'] as $feed) {
            $items = collect($this->getJson("/api/v1/feed/{$feed}")->assertOk()->json('data'))->keyBy('id');
            $this->assertSame(15, $items[$cut->id]['discount_percentage']);
            $this->assertSame(0, $items[$full->id]['discount_percentage']);
        }
    }
}
