<?php

namespace Tests\Feature\Admin;

use App\Models\BestDeal;
use App\Models\Sponsor;
use App\Models\SponsorProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class BestDealProgramTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_product_added_after_the_old_program_ended_shows_in_the_app(): void
    {
        $sponsor = Sponsor::factory()->create(['is_active' => true]);
        SponsorProduct::factory()->count(2)->create(['sponsor_id' => $sponsor->id, 'is_active' => true]);
        $chosen = SponsorProduct::factory()->create(['sponsor_id' => $sponsor->id, 'is_active' => true, 'name' => 'Pilihan Admin']);
        BestDeal::create(['title' => 'Program Lama', 'is_active' => true, 'start_at' => now()->subMonths(2), 'end_at' => now()->subMonth()]);

        $this->actingAs(User::factory()->create(['role' => 'super_admin']));
        Livewire::test('admin.best-deal-manager')->call('addProductToDeal', $chosen->id)->assertHasNoErrors();

        $this->assertSame(['Pilihan Admin'], collect($this->getJson('/api/v1/shop/best-deals')->assertOk()->json('data'))->pluck('name')->all());
    }
}
