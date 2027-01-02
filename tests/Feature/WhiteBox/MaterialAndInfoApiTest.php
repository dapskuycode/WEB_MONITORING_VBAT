<?php

namespace Tests\Feature\WhiteBox;

use App\Models\AdminAuditLog;
use App\Models\Badge;
use App\Models\InfoContent;
use App\Models\LearningMaterial;
use App\Models\LearningMaterialView;
use App\Models\LmsImport;
use App\Models\Sponsor;
use App\Models\SponsorProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MaterialAndInfoApiTest extends TestCase
{
    use BuildsLms, RefreshDatabase;

    /** The app sends a token, not a session. */
    private function token(User $user): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('app')->plainTextToken);
    }

    public function test_a_paid_material_opens_for_its_buyer_only_and_never_carries_the_source(): void
    {
        $material = $this->material();
        $url = '/api/v1/learning-materials/'.$material->id;

        $this->getJson($url)->assertUnauthorized();
        $this->token($this->student('iphone'))->getJson($url)->assertForbidden();
        $this->token($this->student())->getJson($url)->assertOk()->assertJsonPath('data.access_tier', 'premium')->assertJsonMissingPath('data.content_text');
    }

    public function test_a_free_class_material_opens_for_everyone(): void
    {
        $material = $this->material();
        $material->lesson->course->update(['type' => 'free_class']);
        $url = '/api/v1/learning-materials/'.$material->id;

        $this->getJson($url)->assertOk()->assertJsonPath('data.access_tier', 'public');
        $this->token(User::factory()->create())->getJson($url)->assertOk()->assertJsonPath('data.access_tier', 'free');
        $material->update(['status' => 'draft']);
        $this->getJson($url)->assertNotFound();
    }

    public function test_the_material_list_filters_by_module_and_duty(): void
    {
        $material = $this->material(null, ['is_required' => true]);
        $optional = LearningMaterial::factory()->create(['lesson_id' => $material->lesson_id, 'is_required' => false, 'sort_order' => 1]);
        $this->material();

        $ids = fn (string $query) => array_column($this->getJson('/api/v1/learning-materials'.$query)->assertOk()->json('data'), 'id');
        $this->assertSame([$material->id, $optional->id], $ids('?lesson_id='.$material->lesson_id));
        $this->assertSame([$optional->id], $ids("?lesson_id={$material->lesson_id}&is_required=0"));
        $this->getJson('/api/v1/learning-materials?lesson_id=999999')->assertUnprocessable();
    }

    public function test_material_figures_are_for_the_instructor_of_the_class(): void
    {
        $instructor = $this->instructor();
        $material = $this->material($instructor);
        foreach ([[0, null], [50, null], [100, now()]] as [$percent, $completed]) {
            LearningMaterialView::create(['learning_material_id' => $material->id, 'user_id' => User::factory()->create()->id, 'progress_percent' => $percent, 'viewed_at' => now(), 'completed_at' => $completed]);
        }
        $url = "/api/v1/learning-materials/{$material->id}/analytics";

        $this->actingAs($instructor, 'sanctum')->getJson($url)->assertOk()->assertJsonPath('data.total_views', 3)->assertJsonPath('data.completed_count', 1)->assertJsonPath('data.completion_rate', 33.33)->assertJsonPath('data.average_progress', 50);
        $this->getJson("/api/v1/learning-materials/{$this->material($instructor)->id}/analytics")->assertOk()->assertJsonPath('data.completion_rate', 0);
        $this->actingAs($this->instructor(), 'sanctum')->getJson($url)->assertForbidden();
    }

    public function test_a_failed_thumbnail_save_leaves_no_file_behind(): void
    {
        Storage::fake('public');
        $instructor = $this->instructor();
        $material = $this->material($instructor, ['status' => 'draft'])->fresh();
        $url = "/api/v1/learning-materials/{$material->id}/thumbnail";
        $this->actingAs($instructor, 'sanctum');

        $this->postJson($url, ['thumbnail' => UploadedFile::fake()->image('a.jpg'), 'expected_revision' => $material->revision + 1])->assertConflict();
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->postJson($url, ['thumbnail' => UploadedFile::fake()->image('a.jpg'), 'expected_revision' => $material->revision])->assertOk();
        $this->assertSame([$material->fresh()->thumbnail_path], Storage::disk('public')->allFiles());
    }

    public function test_the_video_check_reports_a_wrong_link_and_an_unreachable_video(): void
    {
        $this->actingAs($this->admin(), 'sanctum');
        $url = '/api/v1/learning-materials/validate-youtube';
        Http::fake(['*' => Http::response(null, 404)]);

        $this->postJson($url, ['youtube_url' => 'bukan-alamat'])->assertUnprocessable();
        $this->postJson($url, ['youtube_url' => 'https://example.com/watch?v=dQw4w9WgXcQ'])->assertUnprocessable()->assertJsonPath('success', false);
        $this->postJson($url, ['youtube_url' => 'https://youtu.be/dQw4w9WgXcQ'])->assertOk()->assertJsonPath('data.video_id', 'dQw4w9WgXcQ')->assertJsonPath('data.is_accessible', false)->assertJsonPath('data.embed_verified', false);
    }

    public function test_an_import_preview_is_visible_to_its_maker_only(): void
    {
        $maker = $this->admin();
        $import = LmsImport::create(['id' => (string) Str::uuid(), 'user_id' => $maker->id, 'file_hash' => 'h', 'rows' => [], 'snapshot' => [], 'expires_at' => now()->addMinute(),
            'errors' => [['row' => 2, 'title' => 'T', 'field' => 'f', 'message' => 'm', 'suggestion' => 's'], ['row' => 2, 'title' => 'T', 'field' => 'g', 'message' => 'm', 'suggestion' => 's']]]);

        $this->actingAs($maker, 'sanctum')->getJson('/api/v1/lms/imports/'.$import->id)->assertOk()->assertJsonPath('data.total_rows', 1)->assertJsonPath('data.is_valid', false);
        $this->actingAs($this->admin(), 'sanctum')->getJson('/api/v1/lms/imports/'.$import->id)->assertNotFound();
    }

    public function test_an_info_post_is_changed_with_an_audit_entry_and_keeps_its_address_and_date(): void
    {
        $this->actingAs($this->admin(), 'sanctum');
        $old = $this->postJson('/api/v1/admin/info', ['title' => 'Libur Natal', 'category' => 'Pengumuman', 'body' => 'Kantor tutup.', 'is_premium' => true])->assertCreated()->json('data');
        $this->travel(1)->hours();

        $new = $this->putJson('/api/v1/admin/info/'.$old['id'], ['title' => 'Libur Tahun Baru', 'category' => 'Pengumuman', 'body' => 'Kantor tutup dua hari.'])->assertOk()->json('data');

        $this->assertSame(['Libur Tahun Baru', true, $old['slug'], $old['published_at']], [$new['title'], $new['is_premium'], $new['slug'], $new['published_at']]);
        $log = AdminAuditLog::where('action', 'info_content.updated')->sole();
        $this->assertSame(['Libur Natal', 'Libur Tahun Baru'], [$log->before_state['title'], $log->after_state['title']]);
        $this->getJson('/api/v1/admin/info')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.title', 'Libur Tahun Baru');
        $this->putJson('/api/v1/admin/info/999999', ['title' => 'Tidak ada', 'category' => 'Pengumuman', 'body' => 'Isi pengumuman.'])->assertNotFound();
        $this->actingAs($this->instructor(), 'sanctum')->putJson('/api/v1/admin/info/'.$old['id'], ['title' => 'x'])->assertForbidden();
        $this->assertSame(1, InfoContent::count());
    }

    /** @param array<string, mixed> $sponsor */
    #[DataProvider('sponsorPictures')]
    public function test_the_showcase_gives_each_picture_as_a_usable_address(array $sponsor, string $logo): void
    {
        $shown = Sponsor::factory()->create(['is_active' => true, 'tier' => 'gold', 'weight' => 5, ...$sponsor]);
        Sponsor::factory()->create(['is_active' => false, 'name' => 'Tidak aktif']);
        SponsorProduct::factory()->create(['sponsor_id' => $shown->id, 'is_active' => true, 'image_path' => null]);
        SponsorProduct::factory()->create(['sponsor_id' => $shown->id, 'is_active' => false]);

        $data = $this->getJson('/api/v1/sponsors/showcase')->assertOk()->assertJsonCount(1, 'data')->assertJsonCount(1, 'data.0.products')->json('data.0');

        $this->assertSame($logo, str_starts_with($logo, '/') ? parse_url($data['logo'], PHP_URL_PATH) : $data['logo']);
        $this->assertSame(['GOLD', '', $data['logo']], [$data['tier'], $data['products'][0]['image'], $data['products'][0]['partner_logo']]);
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function sponsorPictures(): array
    {
        return [
            'none' => [['logo_path' => null], ''],
            'stored' => [['logo_path' => 'sponsors/logos/a.png'], '/storage/sponsors/logos/a.png'],
            'full address' => [['logo_path' => 'https://cdn.example.com/a.png'], 'https://cdn.example.com/a.png'],
        ];
    }

    public function test_the_badge_list_is_public(): void
    {
        $before = count($this->getJson('/api/v1/badges')->assertOk()->json('data'));
        Badge::create(['code' => 'wb-1', 'name' => 'Rajin', 'description' => 'Belajar tiap hari', 'xp_reward' => 10]);

        $badges = $this->getJson('/api/v1/badges')->assertOk()->json('data');
        $this->assertCount($before + 1, $badges);
        $this->assertSame(['Rajin', 10], array_values(array_intersect_key(collect($badges)->firstWhere('code', 'wb-1'), ['name' => 1, 'xp_reward' => 1])));
    }
}
