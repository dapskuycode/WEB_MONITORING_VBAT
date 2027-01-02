<?php

namespace Tests\Feature\WhiteBox;

use App\Models\AccessRule;
use App\Models\Course;
use App\Models\Entitlement;
use App\Models\PaymentPackage;
use App\Models\User;
use App\Services\AccessRuleService;
use App\Services\EntitlementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Basis paths of AccessRuleService::freeAccess and EntitlementService::accessForType. See docs/testing/white-box.md. */
class AccessPathsTest extends TestCase
{
    use BuildsLms, RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-20 10:00:00');
        $this->user = User::factory()->create(['created_at' => '2026-12-10 08:00:00']);
    }

    /** @param array<string, mixed> $attributes */
    private function rule(array $attributes = []): AccessRule
    {
        return AccessRule::create(['name' => 'Aturan', 'audience' => 'all', 'benefit' => 'free', 'period_mode' => 'fixed', 'starts_at' => '2026-12-01 00:00:00',
            'ends_at' => '2026-12-31 00:00:00', 'is_active' => true, 'activated_at' => '2026-12-01 00:00:00', 'offer_renewal' => false, ...$attributes]);
    }

    /** @param list<array<string, mixed>> $rules */
    #[DataProvider('ruleSets')]
    public function test_free_access_takes_the_longest_open_rule(array $rules, string|false|null $end): void
    {
        foreach ($rules as $rule) {
            $this->rule($rule);
        }

        $free = app(AccessRuleService::class)->freeAccess($this->user, 'android');

        $this->assertSame($end, $free === null ? false : $free['expires_at']?->format('Y-m-d'));
    }

    /** @return array<string, array{list<array<string, mixed>>, string|false|null}> false: no access, null: without end */
    public static function ruleSets(): array
    {
        $forever = ['ends_at' => null];
        $long = ['ends_at' => '2027-02-01 00:00:00'];

        return [
            'F1 no rule' => [[], false],
            'F2 not started' => [[['starts_at' => '2026-12-20 10:00:01']], false],
            'F2 ends this second' => [[['ends_at' => '2026-12-20 10:00:00']], false],
            'F3 one open rule' => [[['starts_at' => '2026-12-20 10:00:00']], '2026-12-31'],
            'F4 the second has no end' => [[[], $forever], null],
            'F5 the first has no end' => [[$forever, $long], null],
            'F6 the second is longer' => [[[], $long], '2027-02-01'],
            'F7 the second is shorter' => [[$long, []], '2027-02-01'],
            'other class' => [[['course_types' => ['iphone']]], false],
            'switched off' => [[['is_active' => false]], false],
            'discount rule' => [[['benefit' => 'percent', 'benefit_value' => 50]], false],
        ];
    }

    /** @param array<string, mixed> $rule */
    #[DataProvider('audiences')]
    public function test_free_access_reaches_only_the_audience_of_the_rule(array $rule, bool $open): void
    {
        $this->rule($rule);

        $this->assertSame($open, app(AccessRuleService::class)->freeAccess($this->user, 'android') !== null);
    }

    /** @return array<string, array{array<string, mixed>, bool}> the user registered on 10 December 2026 at 08:00 */
    public static function audiences(): array
    {
        return [
            'registered before the day' => [['audience' => 'registered_before', 'audience_date' => '2026-12-11'], true],
            'registered on the day itself' => [['audience' => 'registered_before', 'audience_date' => '2026-12-10'], false],
            'without a date' => [['audience' => 'registered_before', 'audience_date' => null], false],
            'new users since the start' => [['audience' => 'new_users', 'starts_at' => '2026-12-10 08:00:00'], true],
            'registered a second too early' => [['audience' => 'new_users', 'starts_at' => '2026-12-10 08:00:01'], false],
            'unknown audience' => [['audience' => 'nobody'], false],
        ];
    }

    public function test_free_days_of_an_alumnus_count_from_the_day_the_address_was_added(): void
    {
        $rule = $this->rule(['audience' => 'emails', 'period_mode' => 'duration', 'duration_from' => 'activation', 'duration_days' => 30, 'starts_at' => null, 'ends_at' => null]);
        $rule->emails()->create(['email' => $this->user->email, 'created_at' => '2026-12-15 00:00:00']);

        $this->assertSame('2027-01-14', app(AccessRuleService::class)->freeAccess($this->user, 'android')['expires_at']->format('Y-m-d'));
        $this->assertNull(app(AccessRuleService::class)->freeAccess(User::factory()->create(), 'android'));
    }

    public function test_a_discount_never_goes_below_the_minimum_nor_above_the_base_price(): void
    {
        $price = function (int $base, array $rule): int {
            AccessRule::query()->delete();
            $this->rule($rule);
            $package = new PaymentPackage(['price' => $base, 'entitlements' => ['course_type' => ['android']]]);

            return app(AccessRuleService::class)->bestPrice($this->user, $package)['price'];
        };

        $this->assertSame(74999, $price(99999, ['benefit' => 'percent', 'benefit_value' => 25]));
        $this->assertSame(1000, $price(50000, ['benefit' => 'percent', 'benefit_value' => 100]));
        $this->assertSame(1000, $price(50000, ['benefit' => 'amount', 'benefit_value' => 60000]));
        $this->assertSame(500, $price(500, ['benefit' => 'amount', 'benefit_value' => 100]));
        $this->assertSame(50000, $price(50000, ['benefit' => 'amount', 'benefit_value' => 5000, 'course_types' => ['iphone']]));
    }

    /**
     * @param  list<array<string, mixed>>  $grants
     * @param  list<array<string, mixed>>  $rules
     */
    #[DataProvider('decisions')]
    public function test_the_access_decision_of_every_state(array $grants, array $rules, bool $access, string $state, string $reason, ?string $end, string $type = 'android'): void
    {
        foreach ($grants as $grant) {
            Entitlement::create(['user_id' => $this->user->id, 'package_type' => 'android', 'status' => 'active', 'starts_at' => '2026-12-01 00:00:00', ...$grant]);
        }
        foreach ($rules as $rule) {
            $this->rule($rule);
        }

        $result = app(EntitlementService::class)->accessForType($this->user, $type);

        $this->assertSame([$access, $state, $reason, $end], [$result['has_access'], $result['state'], $result['reason'], $result['expires_at'] === null ? null : substr($result['expires_at'], 0, 10)]);
    }

    /** @return array<string, array<int, mixed>> */
    public static function decisions(): array
    {
        $ended = ['expires_at' => '2026-12-20 10:00:00'];
        $timed = ['expires_at' => '2027-01-10 00:00:00'];

        return [
            'E1 free class' => [[], [], true, 'accessible', 'free_class', null, 'free_class'],
            'E2 hardware asked directly' => [[[]], [], false, 'locked_prerequisite', 'prerequisite_unavailable', null, 'hardware_solution'],
            'E3 unknown kind' => [[[]], [], false, 'locked_entitlement', 'unsupported_course_type', null, 'workshop'],
            'E4 permanent' => [[[], $timed], [], true, 'accessible', 'active_entitlement', null],
            'E5 timed, the longest counts' => [[$timed, ['expires_at' => '2027-03-01 00:00:00', 'package_type' => 'bundling']], [], true, 'accessible', 'active_entitlement', '2027-03-01'],
            'E6 revoked' => [[['status' => 'revoked']], [], false, 'revoked', 'revoked', null],
            'E7 ended by date' => [[$ended], [], false, 'expired', 'expired', '2026-12-20'],
            'E7 ended by status' => [[['status' => 'expired', 'expires_at' => '2026-12-15 00:00:00']], [], false, 'expired', 'expired', '2026-12-15'],
            'E7 ended by status without a date' => [[['status' => 'expired']], [], false, 'expired', 'expired', null],
            'E8 not started' => [[['starts_at' => '2026-12-21 00:00:00']], [], false, 'not_started', 'not_started', null],
            'E8 not started, with an end date' => [[['starts_at' => '2026-12-21 00:00:00', ...$timed]], [], false, 'not_started', 'not_started', '2027-01-10'],
            'E9 nothing' => [[], [], false, 'locked_entitlement', 'locked_entitlement', null],
            'E9 another class only' => [[['package_type' => 'iphone']], [], false, 'locked_entitlement', 'locked_entitlement', null],
            'E10 free rule without a purchase' => [[], [[]], true, 'accessible', 'access_rule', '2026-12-31'],
            'E10 free rule after a refund' => [[['status' => 'revoked']], [[]], true, 'accessible', 'access_rule', '2026-12-31'],
            'E11 free rule longer than the purchase' => [[$timed], [['ends_at' => '2027-02-01 00:00:00']], true, 'accessible', 'access_rule', '2027-02-01'],
            'E11 free rule without an end' => [[$timed], [['ends_at' => null]], true, 'accessible', 'access_rule', null],
            'E12 purchase longer than the free rule' => [[$timed], [[]], true, 'accessible', 'active_entitlement', '2027-01-10'],
            'E12 permanent purchase' => [[[]], [[]], true, 'accessible', 'active_entitlement', null],
            'E13 ended free rule with renewal' => [[], [['ends_at' => '2026-12-18 00:00:00', 'offer_renewal' => true]], false, 'expired', 'expired', '2026-12-18'],
            'E13 a later ended purchase names the date' => [[$ended], [['ends_at' => '2026-12-18 00:00:00', 'offer_renewal' => true]], false, 'expired', 'expired', '2026-12-20'],
            'E13 an earlier ended purchase does not' => [[['expires_at' => '2026-12-15 00:00:00']], [['ends_at' => '2026-12-18 00:00:00', 'offer_renewal' => true]], false, 'expired', 'expired', '2026-12-18'],
        ];
    }

    public function test_an_unverified_address_is_named_as_the_reason(): void
    {
        $this->user->forceFill(['email_verified_at' => null])->save();
        $this->rule(['audience' => 'emails'])->emails()->create(['email' => $this->user->email, 'created_at' => now()]);

        $this->assertSame(['locked_entitlement', 'email_unverified'], array_values(array_intersect_key(app(EntitlementService::class)->accessForType($this->user, 'android'), ['state' => 1, 'reason' => 1])));
    }

    public function test_an_unpublished_class_is_closed_even_for_an_owner(): void
    {
        Entitlement::create(['user_id' => $this->user->id, 'package_type' => 'android', 'status' => 'active']);
        $service = app(EntitlementService::class);

        $this->assertTrue($service->canAccessCourse($this->user, Course::factory()->create()));
        $this->assertSame('course_unpublished', $service->courseAccess($this->user, Course::factory()->create(['status' => 'draft']))['reason']);
        $this->assertSame('course_unpublished', $service->courseAccess($this->user, Course::factory()->create(['archived_at' => now()]))['reason']);
        $this->assertSame('prerequisite_unavailable', $service->courseAccess($this->user, Course::factory()->hardwareSolution()->create())['reason']);
    }

    public function test_an_admin_grant_is_limited_to_real_packages_and_a_revoke_touches_one_package(): void
    {
        $service = app(EntitlementService::class);
        $service->grantCourseAccess($this->user, 'android', '2027-01-01 00:00:00', 'admin');
        $service->grantCourseAccess($this->user, 'iphone');

        $this->assertSame(1, $service->revokeCourseAccess($this->user, 'android'));
        $this->assertSame([false, true], [$service->accessForType($this->user, 'android')['has_access'], $service->accessForType($this->user, 'iphone')['has_access']]);
        $this->expectException(\InvalidArgumentException::class);
        $service->grantCourseAccess($this->user, 'hardware_solution');
    }
}
