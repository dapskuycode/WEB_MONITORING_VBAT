<?php

namespace Tests\Feature\Api;

use App\Models\Certificate;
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

    private const TOKEN = '0b6f1c1e-5f0a-4a53-9b43-2f1f6f7d9a10';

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

    /** @param array<string, mixed> $attributes */
    private function certificate(array $attributes = []): Certificate
    {
        return Certificate::create([
            'user_id' => User::factory()->create(['name' => 'Nama Akun'])->id, 'title' => 'Kelulusan Android',
            'certificate_number' => 'VBAT-2026-CERT1', 'verification_token' => self::TOKEN, 'type' => 'course_completion',
            'issued_at' => now(), 'is_public' => true, 'status' => 'valid',
            'identity_snapshot' => ['name' => 'Nama Sertifikat', 'course_title' => 'Kelas Lama'], ...$attributes,
        ]);
    }

    public function test_private_certificates_are_not_found_by_number_or_token(): void
    {
        $certificate = $this->certificate(['is_public' => false]);

        foreach (['VBAT-2026-CERT1', self::TOKEN] as $code) {
            $this->get("/verify/{$code}")->assertNotFound()->assertDontSee('Nama Sertifikat')->assertDontSee('Nama Akun');
        }

        $certificate->update(['is_public' => true]);
        foreach (['VBAT-2026-CERT1', self::TOKEN] as $code) {
            $this->get("/verify/{$code}")->assertOk()->assertSee('Sertifikat Terverifikasi')
                ->assertSee('Nama Sertifikat')->assertSee('Kelas Lama')->assertDontSee('Nama Akun');
        }
    }

    public function test_only_a_public_revoked_certificate_is_shown_as_revoked(): void
    {
        $certificate = $this->certificate(['status' => 'revoked']);
        $this->get('/verify/'.self::TOKEN)->assertOk()->assertSee('Sertifikat Dicabut');

        $certificate->update(['is_public' => false]);
        $this->get('/verify/'.self::TOKEN)->assertNotFound();
    }

    public function test_the_old_verification_link_opens_the_web_page_for_browsers_and_json_for_clients(): void
    {
        $this->certificate();
        $old = '/api/v1/lms/credentials/verify/'.self::TOKEN;

        $browser = 'text/html,application/xhtml+xml,application/xml;q=0.9,image/avif,*/*;q=0.8';
        $this->get($old, ['Accept' => $browser])->assertRedirect('/verify/'.self::TOKEN);
        foreach (['application/json', '*/*', ''] as $accept) {
            $this->get($old, ['Accept' => $accept])->assertOk()->assertJsonPath('data.learner_name', 'Nama Sertifikat');
        }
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
