<?php

namespace Tests\Feature\Sponsor;

use App\Models\Sponsor;
use App\Models\SponsorProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardProductImageTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_dashboard_shows_the_uploaded_photo_of_a_product(): void
    {
        $owner = User::factory()->create(['role' => 'sponsor']);
        $sponsor = Sponsor::factory()->create(['user_id' => $owner->id, 'is_active' => true]);
        SponsorProduct::factory()->create(['sponsor_id' => $sponsor->id, 'image_path' => 'products/foto.jpg']);

        $this->actingAs($owner)->get('/sponsor/dashboard')->assertOk()
            ->assertSee(asset('storage/products/foto.jpg'), false)
            ->assertDontSee('"'.asset('products/foto.jpg').'"', false);
    }
}
