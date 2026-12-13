<?php

namespace Tests\Feature\Admin;

use App\Models\DiscountEvent;
use App\Models\SponsorProduct;
use App\Models\User;
use App\Services\ProductPricingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DiscountEventPercentageCapTest extends TestCase
{
    use RefreshDatabase;

    private function save(string $type, $value)
    {
        $admin = User::factory()->create(['role' => 'super_admin']);

        return Livewire::actingAs($admin)->test('admin.discount-event-manager')
            ->set('name', 'Promo Uji')
            ->set('discount_type', $type)
            ->set('discount_value', $value)
            ->set('publish_mode', 'instant')
            ->set('end_at', now()->addDays(3)->format('Y-m-d\TH:i'))
            ->call('save');
    }

    public function test_percentage_above_100_is_rejected(): void
    {
        $this->save('percentage', 150)
            ->assertHasErrors(['discount_value' => 'Diskon persentase maksimal 100.']);
        $this->assertSame(0, DiscountEvent::count());
    }

    public function test_percentage_100_is_accepted(): void
    {
        $this->save('percentage', 100)->assertHasNoErrors();
        $this->assertSame(1, DiscountEvent::count());
    }

    public function test_fixed_nominal_has_no_max(): void
    {
        $this->save('fixed_nominal', 150000)->assertHasNoErrors();
        $this->assertSame(1, DiscountEvent::count());
    }

    public function test_legacy_percentage_over_100_never_prices_below_zero(): void
    {
        $event = new DiscountEvent(['discount_type' => 'percentage', 'discount_value' => 150]);

        $this->assertSame(0.0, ProductPricingService::eventPrice(100000, $event)['discount_price']);
        $this->assertSame(75000.0, ProductPricingService::eventPrice(100000, new DiscountEvent(['discount_type' => 'percentage', 'discount_value' => 25]))['discount_price']);
    }
}
