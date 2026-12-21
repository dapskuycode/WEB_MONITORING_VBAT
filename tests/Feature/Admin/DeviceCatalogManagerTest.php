<?php

namespace Tests\Feature\Admin;

use App\Livewire\Admin\DeviceCatalogManager;
use App\Models\DeviceBrand;
use App\Models\DeviceModel;
use App\Models\User;
use Database\Seeders\DeviceBrandSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class DeviceCatalogManagerTest extends TestCase
{
    use RefreshDatabase;

    private function manager(): Testable
    {
        return Livewire::actingAs(User::factory()->create(['role' => 'super_admin']))->test(DeviceCatalogManager::class);
    }

    public function test_brands_and_models_can_be_added_edited_and_deactivated(): void
    {
        $this->manager()->call('newBrand')->set('name', 'Nokia Lama')->set('is_popular', true)->call('saveBrand')->assertHasNoErrors();
        $brand = DeviceBrand::sole();
        $this->assertSame(['nokia-lama', true, true], [$brand->slug, $brand->is_popular, $brand->is_active]);

        $this->manager()->call('editBrand', $brand->id)->assertSet('name', 'Nokia Lama')
            ->set('name', 'Nokia')->call('saveBrand')->assertHasNoErrors();
        $this->assertSame(['Nokia', 'nokia-lama'], [$brand->fresh()->name, $brand->fresh()->slug]);

        $models = $this->manager()->call('showModels', $brand->id)->call('newModel')
            ->set('series_name', 'Seri G')->set('model_name', 'G42')->set('has_course', true)
            ->call('saveModel')->assertHasNoErrors()->assertSee('G42');
        $model = DeviceModel::sole();
        $this->getJson('/api/v1/device-brands/nokia-lama/models')->assertOk()
            ->assertJsonPath('data.models.0.name', 'G42')->assertJsonPath('data.models.0.has_course', true);

        $models->call('editModel', $model->id)->assertSet('model_name', 'G42')
            ->set('model_name', 'G42 5G')->call('saveModel')->assertHasNoErrors();
        $models->call('toggleModel', $model->id);
        $this->getJson('/api/v1/device-brands/nokia-lama/models')->assertJsonCount(0, 'data.models');

        $this->getJson('/api/v1/device-brands')->assertJsonCount(1, 'data.all');
        $this->manager()->call('toggleBrand', $brand->id);
        $this->getJson('/api/v1/device-brands')->assertJsonCount(0, 'data.all');

        foreach (['device_brand.created', 'device_brand.updated', 'device_model.created', 'device_model.updated'] as $action) {
            $this->assertDatabaseHas('admin_audit_logs', ['action' => $action]);
        }
    }

    public function test_slugs_are_unique_and_a_brand_with_models_cannot_be_deleted(): void
    {
        $brand = DeviceBrand::create(['name' => 'Oppo', 'slug' => 'oppo']);
        $brand->models()->create(['series_name' => 'A', 'model_name' => 'A1']);

        $this->manager()->call('newBrand')->set('name', 'OPPO')->call('saveBrand')->assertHasErrors('slug');
        $this->manager()->call('deleteBrand', $brand->id)->assertSee('masih punya model');
        $this->assertDatabaseCount('device_brands', 1);
        $this->assertDatabaseCount('device_models', 1);

        $empty = DeviceBrand::create(['name' => 'Kosong', 'slug' => 'kosong']);
        $this->manager()->call('deleteBrand', $empty->id);
        $this->assertModelMissing($empty);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'device_brand.deleted', 'target_id' => $empty->id]);
    }

    public function test_logos_are_raster_images_stored_under_a_server_name(): void
    {
        Storage::fake('public');
        $form = fn () => $this->manager()->call('newBrand')->set('name', 'Vivo');

        foreach ([UploadedFile::fake()->create('x.svg', 1, 'image/svg+xml'), UploadedFile::fake()->create('big.png', 2049, 'image/png')] as $file) {
            $form()->set('logo', $file)->call('saveBrand')->assertHasErrors('logo');
        }
        $this->assertDatabaseCount('device_brands', 0);

        $form()->set('logo', UploadedFile::fake()->create('logo saya.png', 10, 'image/png'))->call('saveBrand')->assertHasNoErrors();
        $url = DeviceBrand::sole()->logo_url;
        $this->assertStringNotContainsString('saya', $url);
        Storage::disk('public')->assertExists('brands/'.basename($url));
    }

    public function test_the_seeder_adds_the_app_brands_once_and_keeps_admin_changes(): void
    {
        $this->seed(DeviceBrandSeeder::class);
        DeviceBrand::where('slug', 'apple')->update(['is_active' => false]);
        $this->seed(DeviceBrandSeeder::class);

        $this->assertDatabaseCount('device_brands', 11);
        $this->assertSame(5, DeviceBrand::where('is_popular', true)->count());
        $this->assertFalse(DeviceBrand::where('slug', 'apple')->sole()->is_active);
    }

    public function test_only_super_admin_reaches_the_page(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'super_admin']))->get('/admin/devices')->assertOk()->assertSee('Brand HP');
        $sponsor = User::factory()->create(['role' => 'sponsor']);
        $this->actingAs($sponsor)->get('/admin/devices')->assertForbidden();
        Livewire::actingAs($sponsor)->test(DeviceCatalogManager::class)->assertForbidden();
    }
}
