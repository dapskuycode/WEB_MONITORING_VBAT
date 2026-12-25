<?php

namespace Tests\Feature\Sponsor;

use App\Models\BestDeal;
use App\Models\Campaign;
use App\Models\DiscountEvent;
use App\Models\Sponsor;
use App\Models\SponsorProduct;
use Database\Seeders\SponsorTierSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InactiveSponsorIsHiddenTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_switched_off_sponsor_disappears_from_every_public_list(): void
    {
        $this->seed(SponsorTierSeeder::class);
        $sponsor = Sponsor::factory()->create(['name' => 'Mitra Uji', 'is_active' => true]);
        $product = SponsorProduct::factory()->create(['sponsor_id' => $sponsor->id, 'name' => 'Obeng Uji', 'is_active' => true]);
        foreach (['hero_slider', 'shop_horizontal', 'card_slider', 'popup_modal'] as $type) {
            Campaign::factory()->create(['sponsor_id' => $sponsor->id, 'title' => 'Iklan Uji', 'placement_type' => $type, 'status' => 'approved']);
        }
        $deal = BestDeal::create(['title' => 'Best Deal', 'is_active' => true]);
        $deal->products()->attach($product->id, ['order' => 1]);
        $event = DiscountEvent::create(['name' => 'Promo', 'discount_type' => 'percentage', 'discount_value' => 10, 'start_at' => now()->subHour(), 'end_at' => now()->addDay(), 'is_active' => true]);
        $event->products()->attach($product->id);

        $lists = [
            '/banners/hero' => 'Iklan Uji', '/banners/shop-horizontal' => 'Iklan Uji', '/banners/cards' => 'Iklan Uji', '/banners/popup' => 'Iklan Uji',
            '/shop/products' => 'Obeng Uji', '/shop/best-deals' => 'Obeng Uji', '/placements/best-deal' => 'Obeng Uji',
            '/shop/events' => 'Obeng Uji', '/shop/events/'.$event->id => 'Obeng Uji', '/products' => 'Obeng Uji', '/sponsors/partners' => 'Mitra Uji',
        ];
        foreach ($lists as $uri => $text) {
            $this->assertStringContainsString($text, (string) $this->getJson('/api/v1'.$uri)->assertOk()->getContent(), $uri);
        }
        $this->getJson("/api/v1/sponsors/{$sponsor->id}")->assertOk();

        $sponsor->update(['is_active' => false]);

        foreach ($lists as $uri => $text) {
            $this->assertStringNotContainsString($text, (string) $this->getJson('/api/v1'.$uri)->assertOk()->getContent(), $uri);
        }
        $this->getJson("/api/v1/sponsors/{$sponsor->id}")->assertNotFound();
    }
}
