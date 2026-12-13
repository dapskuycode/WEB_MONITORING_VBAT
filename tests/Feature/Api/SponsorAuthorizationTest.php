<?php

namespace Tests\Feature\Api;

use App\Models\Sponsor;
use App\Models\SponsorTier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SponsorAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected User $student;

    protected User $sponsorUser;

    protected User $admin;

    protected Sponsor $a;

    protected Sponsor $b;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\SponsorTierSeeder::class);

        $this->student = User::factory()->create(['role' => 'student']);
        $this->sponsorUser = User::factory()->create(['role' => 'sponsor']);
        $this->admin = User::factory()->create(['role' => 'super_admin']);
        $otherSponsorUser = User::factory()->create(['role' => 'sponsor']);

        $gold = SponsorTier::where('slug', 'gold')->first();
        $diamond = SponsorTier::where('slug', 'diamond')->first();

        $this->a = Sponsor::factory()->create([
            'user_id' => $this->sponsorUser->id,
            'tier_id' => $gold->id,
            'tier' => 'gold',
            'weight' => 10,
        ]);
        $this->b = Sponsor::factory()->create([
            'user_id' => $otherSponsorUser->id,
            'tier_id' => $diamond->id,
            'tier' => 'diamond',
            'logo_path' => 'sponsors/logos/b.png',
        ]);
    }

    public function test_student_cannot_create_update_delete_sponsor(): void
    {
        Sanctum::actingAs($this->student);
        $this->postJson('/api/v1/sponsors', ['name' => 'X', 'slug' => 'x', 'tier_slug' => 'diamond'])->assertForbidden();
        $this->putJson("/api/v1/sponsors/{$this->b->id}", ['name' => 'Hacked'])->assertForbidden();
        $this->deleteJson("/api/v1/sponsors/{$this->b->id}")->assertForbidden();
        $this->assertDatabaseMissing('sponsors', ['slug' => 'x']);
        $this->assertSame($this->b->name, $this->b->fresh()->name);
        $this->assertNull($this->b->fresh()->deleted_at);
    }

    public function test_sponsor_can_update_own_profile(): void
    {
        Sanctum::actingAs($this->sponsorUser);
        $this->putJson("/api/v1/sponsors/{$this->a->id}", ['description' => 'baru'])->assertOk();
        $this->assertSame('baru', $this->a->fresh()->description);
    }

    public function test_sponsor_cannot_update_other_sponsor(): void
    {
        Sanctum::actingAs($this->sponsorUser);
        $this->putJson("/api/v1/sponsors/{$this->b->id}", ['name' => 'Hacked'])->assertForbidden();
        $this->assertSame($this->b->name, $this->b->fresh()->name);
    }

    public function test_sponsor_cannot_change_tier_or_frequency_fields(): void
    {
        Sanctum::actingAs($this->sponsorUser);
        foreach (['tier_slug' => 'diamond', 'weight' => 99, 'is_active' => false, 'user_id' => $this->student->id] as $f => $v) {
            $this->putJson("/api/v1/sponsors/{$this->a->id}", [$f => $v])->assertUnprocessable()->assertJsonValidationErrors($f);
        }
        $this->assertSame('gold', $this->a->fresh()->tier);
    }

    public function test_sponsor_cannot_null_admin_only_fields(): void
    {
        // 'prohibited' lets empty values through, so null must not reach the model either.
        Sanctum::actingAs($this->sponsorUser);
        $this->putJson("/api/v1/sponsors/{$this->a->id}", ['user_id' => null, 'end_date' => null, 'description' => 'baru'])->assertOk();
        $fresh = $this->a->fresh();
        $this->assertSame($this->sponsorUser->id, $fresh->user_id);
        $this->assertNotNull($fresh->end_date);
        $this->assertSame('baru', $fresh->description);
    }

    public function test_admin_can_create_update_delete_with_tier(): void
    {
        Sanctum::actingAs($this->admin);
        $id = $this->postJson('/api/v1/sponsors', ['name' => 'X', 'slug' => 'x', 'tier_slug' => 'diamond'])
            ->assertCreated()->json('data.id');
        $this->assertSame('diamond', Sponsor::find($id)->tier);

        $this->putJson("/api/v1/sponsors/{$this->a->id}", ['tier_slug' => 'diamond'])->assertOk();
        $this->assertSame('diamond', $this->a->fresh()->tier);

        $this->deleteJson("/api/v1/sponsors/{$this->b->id}")->assertOk();
        $this->assertSoftDeleted('sponsors', ['id' => $this->b->id]);
    }
}
