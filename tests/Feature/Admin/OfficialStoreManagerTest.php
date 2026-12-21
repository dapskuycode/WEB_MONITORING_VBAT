<?php

namespace Tests\Feature\Admin;

use App\Livewire\Admin\OfficialStoreManager;
use App\Models\OfficialStoreProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class OfficialStoreManagerTest extends TestCase
{
    use RefreshDatabase;

    private const URL = 'https://shopee.co.id/vbat/kaos';

    private function manager(): Testable
    {
        return Livewire::actingAs(User::factory()->create(['role' => 'super_admin']))->test(OfficialStoreManager::class);
    }

    private function form(): Testable
    {
        return $this->manager()->call('newProduct')->set('name', 'Kaos VBAT')->set('category', 'Kaos & Apparel')
            ->set('price', 95000)->set('marketplace_url', self::URL);
    }

    public function test_only_https_shopee_or_tokopedia_links_are_accepted(): void
    {
        foreach (['', 'http://shopee.co.id/x', 'https://shopee.co.id.jahat.test/x', 'https://bukalapak.com/x', 'javascript:alert(1)'] as $url) {
            $this->form()->set('marketplace_url', $url)->call('save')->assertHasErrors('marketplace_url');
        }
        $this->assertDatabaseCount('official_store_products', 0);
    }

    public function test_a_saved_product_reaches_the_app_and_can_be_edited_and_hidden(): void
    {
        $this->form()->call('save')->assertHasNoErrors();
        $this->getJson('/api/v1/shop/official-store')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.slug', 'kaos-vbat')
            ->assertJsonPath('data.0.price', 95000)
            ->assertJsonPath('data.0.fulfillment_type', 'marketplace')
            ->assertJsonPath('data.0.marketplace_url', self::URL);
        $this->form()->call('save')->assertHasNoErrors();
        $this->assertSame(['kaos-vbat', 'kaos-vbat-2'], OfficialStoreProduct::orderBy('id')->pluck('slug')->all());

        $product = OfficialStoreProduct::orderBy('id')->first();
        $this->manager()->call('edit', $product->id)->assertSet('marketplace_url', self::URL)
            ->set('name', 'Kaos Baru')->call('save')->assertHasNoErrors();
        $this->assertSame(['Kaos Baru', 'kaos-vbat'], [$product->fresh()->name, $product->fresh()->slug]);

        $this->manager()->call('toggle', $product->id);
        $this->getJson('/api/v1/shop/official-store')->assertJsonCount(1, 'data');
        foreach (['official_store_product.created', 'official_store_product.updated'] as $action) {
            $this->assertDatabaseHas('admin_audit_logs', ['action' => $action, 'target_id' => $product->id]);
        }
    }

    public function test_images_are_raster_files_stored_under_a_server_name(): void
    {
        Storage::fake('public');

        foreach ([UploadedFile::fake()->create('x.svg', 1, 'image/svg+xml'), UploadedFile::fake()->create('big.jpg', 2049, 'image/jpeg')] as $file) {
            $this->form()->set('image', $file)->call('save')->assertHasErrors('image');
        }
        $this->form()->set('image', UploadedFile::fake()->create('foto saya.jpg', 100, 'image/jpeg'))->call('save')->assertHasNoErrors();

        $url = OfficialStoreProduct::sole()->image_url;
        $this->assertStringNotContainsString('foto', $url);
        Storage::disk('public')->assertExists('official-store/'.basename($url));
    }

    public function test_only_super_admin_reaches_the_page(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'super_admin']))->get('/admin/official-store')->assertOk()->assertSee('Toko Resmi');
        $sponsor = User::factory()->create(['role' => 'sponsor']);
        $this->actingAs($sponsor)->get('/admin/official-store')->assertForbidden();
        Livewire::actingAs($sponsor)->test(OfficialStoreManager::class)->assertForbidden();
    }
}
