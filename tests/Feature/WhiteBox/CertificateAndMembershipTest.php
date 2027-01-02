<?php

namespace Tests\Feature\WhiteBox;

use App\Models\Certificate;
use App\Models\Membership;
use App\Models\User;
use App\Services\MembershipService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CertificateAndMembershipTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-20 10:00:00');
        $this->owner = User::factory()->create(['name' => 'Budi Santoso']);
    }

    /** @param array<string, mixed> $attributes */
    private function certificate(array $attributes = []): Certificate
    {
        static $number = 0;

        return Certificate::create(['user_id' => $this->owner->id, 'title' => 'Kelulusan Android', 'certificate_number' => 'VBAT-WB-'.++$number,
            'type' => 'course_completion', 'issued_at' => now(), 'status' => 'valid', 'is_public' => false, ...$attributes]);
    }

    /** @param array<string, mixed> $attributes */
    private function card(array $attributes = []): Membership
    {
        return Membership::create(['user_id' => $this->owner->id, 'membership_number' => 'KTA-WB-1', 'status' => 'active', 'purchase_type' => 'android', 'issued_at' => now(), ...$attributes]);
    }

    public function test_the_list_holds_only_own_certificates_newest_first_with_their_real_validity(): void
    {
        $valid = $this->certificate(['issued_at' => now()->subDay(), 'expires_at' => now()->addSecond()]);
        $revoked = $this->certificate(['status' => 'revoked', 'revoked_at' => now(), 'issued_at' => now()->subDays(2)]);
        $expired = $this->certificate(['issued_at' => now()->subDays(3), 'expires_at' => now()]);
        $this->certificate(['user_id' => User::factory()->create()->id]);

        $data = $this->actingAs($this->owner, 'sanctum')->getJson('/api/v1/certificates')->assertOk()->json('data');

        $this->assertSame([$valid->id => true, $revoked->id => false, $expired->id => false], array_column($data, 'is_valid', 'id'));
    }

    public function test_an_account_without_certificates_gets_an_empty_list(): void
    {
        $this->actingAs($this->owner, 'sanctum')->getJson('/api/v1/certificates')->assertOk()->assertExactJson(['success' => true, 'data' => []]);
    }

    public function test_a_certificate_opens_for_its_owner_only(): void
    {
        $certificate = $this->certificate(['status' => 'revoked', 'is_public' => true]);

        $this->getJson('/api/v1/certificates/'.$certificate->id)->assertUnauthorized();
        $this->actingAs($this->owner, 'sanctum')->getJson('/api/v1/certificates/'.$certificate->id)->assertOk()
            ->assertJsonPath('data.certificate_number', $certificate->certificate_number)->assertJsonPath('data.is_valid', false)->assertJsonPath('data.expires_at', null);
        $this->actingAs(User::factory()->create(), 'sanctum')->getJson('/api/v1/certificates/'.$certificate->id)->assertForbidden()->assertJsonMissingPath('data');
        $this->getJson('/api/v1/certificates/999999')->assertNotFound();
    }

    public function test_the_member_sees_the_own_card_with_its_real_state(): void
    {
        $this->actingAs($this->owner, 'sanctum')->getJson('/api/v1/membership')->assertNotFound()->assertJsonPath('data', null);

        $card = $this->card();
        $this->owner->unsetRelation('membership');
        $this->getJson('/api/v1/membership')->assertOk()->assertJsonPath('data.membership_number', 'KTA-WB-1')->assertJsonPath('data.is_permanent', true)->assertJsonPath('data.is_active', true);

        $card->update(['expires_at' => now()]);
        $this->owner->unsetRelation('membership');
        $this->getJson('/api/v1/membership')->assertOk()->assertJsonPath('data.is_permanent', false)->assertJsonPath('data.is_active', false);
    }

    public function test_a_suspended_or_ended_card_is_not_active_in_the_public_check(): void
    {
        $card = $this->card(['status' => 'suspended']);
        $this->getJson('/api/v1/membership/verify/KTA-WB-1')->assertOk()->assertJsonPath('data.is_active', false)->assertJsonPath('data.user_name', 'Budi S.');

        $card->update(['status' => 'active', 'expires_at' => now()->subSecond()]);
        $this->getJson('/api/v1/membership/verify/KTA-WB-1')->assertOk()->assertJsonPath('data.is_active', false);
    }

    public function test_a_purchase_makes_one_permanent_card_and_names_the_package(): void
    {
        $card = MembershipService::createFromPurchase($this->owner, ['purchase_type' => 'iphone']);
        $this->assertSame(['active', 'iphone', null], [$card->status, $card->purchase_type, $card->expires_at]);

        $card->update(['expires_at' => now()->subDay()]);
        $again = MembershipService::createFromPurchase($this->owner->fresh(), ['purchase_type' => 'android']);

        $this->assertSame($card->membership_number, $again->membership_number);
        $this->assertNull($again->fresh()->expires_at);
        $this->assertDatabaseCount('memberships', 1);
    }
}
