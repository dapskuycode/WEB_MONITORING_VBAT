<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class Phase4CatalogAndHelpTest extends TestCase
{
    use RefreshDatabase;

    public function test_device_brands_models_and_help_faqs_with_super_admin_rbac(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        $admin = User::factory()->create(['role' => 'super_admin']);

        // Non-super_admin cannot create brands or FAQs
        Sanctum::actingAs($student);
        $this->postJson('/api/v1/admin/device-brands', ['name' => 'Xiaomi'])->assertStatus(403);
        $this->postJson('/api/v1/admin/help/faqs', [
            'question' => 'Bagaimana cara bayar?',
            'answer' => 'Gunakan VA atau QRIS di halaman Checkout.',
        ])->assertStatus(403);

        // Super Admin creates brand + model + FAQ
        Sanctum::actingAs($admin);
        $brandRes = $this->postJson('/api/v1/admin/device-brands', [
            'name' => 'Xiaomi',
            'is_popular' => true,
        ])->assertStatus(201);

        $brandId = $brandRes->json('data.id');

        $this->postJson("/api/v1/admin/device-brands/{$brandId}/models", [
            'series_name' => 'SERI REDMI NOTE',
            'model_name' => 'Redmi Note 13 Pro',
            'has_course' => true,
            'has_sparepart' => true,
            'is_latest' => true,
        ])->assertStatus(201);

        $this->postJson('/api/v1/admin/help/faqs', [
            'category' => 'Pembayaran',
            'question' => 'Apakah mendukung QRIS dan Virtual Account?',
            'answer' => 'Ya, pembayaran mendukung seluruh Virtual Account bank utama dan QRIS.',
        ])->assertStatus(201);

        // Public endpoints serve live data
        $this->getJson('/api/v1/device-brands')
            ->assertOk()
            ->assertJsonPath('data.popular.0.name', 'Xiaomi');

        $this->getJson('/api/v1/device-brands/xiaomi/models?filter=has_course')
            ->assertOk()
            ->assertJsonPath('data.models.0.name', 'Redmi Note 13 Pro');

        $this->getJson('/api/v1/help/faqs')
            ->assertOk()
            ->assertJsonPath('data.0.category', 'Pembayaran');

        $this->getJson('/api/v1/app-config')
            ->assertOk()
            ->assertJsonPath('data.supported_roles', User::ROLES);
    }
}
