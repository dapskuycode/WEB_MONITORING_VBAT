<?php

namespace Tests\Feature\Admin;

use App\Livewire\Admin\ContentManager;
use App\Models\AdminAuditLog;
use App\Models\InfoContent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class InfoManagerTest extends TestCase
{
    use RefreshDatabase;

    private function manager(): Testable
    {
        return Livewire::actingAs(User::factory()->create(['role' => 'super_admin']))->test(ContentManager::class);
    }

    private function write(Testable $manager, string $title = 'Lowongan Teknisi'): Testable
    {
        return $manager->call('newInfo')
            ->set('title', $title)
            ->set('category', 'Lowongan')
            ->set('body', '<script>alert(1)</script> Dicari teknisi.');
    }

    public function test_published_posts_reach_the_app_and_drafts_do_not(): void
    {
        $this->write($this->manager())->call('saveInfo')->assertHasNoErrors();
        $this->write($this->manager(), 'Draf Rahasia')->set('publish_now', false)->call('saveInfo')->assertHasNoErrors();

        $this->getJson('/api/v1/info')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.slug', 'lowongan-teknisi');
        $this->assertDatabaseHas('info_contents', ['title' => 'Draf Rahasia', 'published_at' => null]);
        $this->assertSame(2, AdminAuditLog::where('action', 'info_content.created')->count());
        // Stored HTML is shown as text, never run.
        $this->manager()->assertDontSee('<script>alert(1)</script>', false);
        $this->write($this->manager())->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_editing_loads_the_stored_fields_and_keeps_the_slug_and_publish_time(): void
    {
        $this->write($this->manager())->set('is_premium', true)->call('saveInfo');
        $item = InfoContent::sole();
        $this->travel(1)->days();

        $this->manager()->call('editInfo', $item->id)
            ->assertSet('body', $item->body)
            ->assertSet('is_premium', true)
            ->assertSet('publish_now', true)
            ->set('title', 'Judul Baru')
            ->call('saveInfo')->assertHasNoErrors();

        $updated = $item->fresh();
        $this->assertSame(['Judul Baru', 'lowongan-teknisi'], [$updated->title, $updated->slug]);
        $this->assertTrue($item->published_at->equalTo($updated->published_at));

        $this->manager()->call('editInfo', $item->id)->set('publish_now', false)->call('saveInfo');
        $this->getJson('/api/v1/info')->assertJsonCount(0, 'data');

        $this->manager()->call('deleteInfo', $item->id);
        $this->assertDatabaseCount('info_contents', 0);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'info_content.deleted', 'target_id' => $item->id]);
    }

    public function test_links_must_be_https_and_only_raster_images_up_to_2mb_are_stored(): void
    {
        Storage::fake('public');

        $this->write($this->manager())->set('external_url', 'http://contoh.test')->call('saveInfo')->assertHasErrors('external_url');
        foreach ([UploadedFile::fake()->create('x.svg', 1, 'image/svg+xml'), UploadedFile::fake()->create('big.jpg', 2049, 'image/jpeg')] as $file) {
            $this->write($this->manager())->set('image', $file)->call('saveInfo')->assertHasErrors('image');
        }
        $this->assertDatabaseCount('info_contents', 0);

        $this->write($this->manager())->set('image', UploadedFile::fake()->create('foto saya.jpg', 100, 'image/jpeg'))
            ->call('saveInfo')->assertHasNoErrors();
        $url = InfoContent::sole()->image_url;
        $this->assertStringNotContainsString('foto', $url);
        Storage::disk('public')->assertExists('info/'.basename($url));

        $this->manager()->call('editInfo', InfoContent::sole()->id)->set('remove_image', true)->call('saveInfo');
        $this->assertNull(InfoContent::sole()->image_url);
    }

    public function test_the_old_training_category_is_renamed(): void
    {
        InfoContent::create(['slug' => 'lama', 'title' => 'Lama', 'category' => 'Pelatihan', 'body' => 'Isi lama sekali.', 'published_at' => now()]);

        (require database_path('migrations/2026_12_23_000000_rename_training_info_category.php'))->up();

        $this->getJson('/api/v1/info')->assertJsonPath('data.0.category', 'Upgrade Kelas Offline');
    }

    public function test_only_super_admins_reach_the_page(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'instructor']))->get('/admin/info')->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'super_admin']))->get('/admin/info')
            ->assertOk()->assertSee('Pusat Informasi');
    }
}
