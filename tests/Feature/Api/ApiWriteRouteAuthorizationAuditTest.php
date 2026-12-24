<?php

namespace Tests\Feature\Api;

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use Tests\TestCase;

/**
 * Static audit of API write routes (BUG-001 follow-up): a new POST/PUT/PATCH/DELETE
 * route under api/v1 fails this test until its authorization is classified here.
 * Entries are keyed "METHOD uri" so a new method on a classified URI is also caught.
 */
class ApiWriteRouteAuthorizationAuditTest extends TestCase
{
    /** Role middleware that guards a route by itself: must include super_admin, other roles only from this set. */
    private const ROLE_GUARD_ROLES = ['super_admin', 'instructor'];

    /** Authenticated routes without an accepted role guard whose authorization lives in code. */
    private const GUARDED_IN_CODE = [
        'POST api/v1/sponsors' => 'SponsorPolicy::create via Gate::authorize — SponsorAuthorizationTest',
        'PUT api/v1/sponsors/{sponsor}' => 'SponsorPolicy::update via Gate::authorize — SponsorAuthorizationTest',
        'DELETE api/v1/sponsors/{sponsor}' => 'SponsorPolicy::delete via Gate::authorize — SponsorAuthorizationTest',
        'POST api/v1/sponsors/{sponsor}/logo' => 'SponsorPolicy::uploadMedia via Gate::authorize — SponsorAuthorizationTest',
        'POST api/v1/sponsors/{sponsor}/co-branding' => 'SponsorPolicy::uploadMedia via Gate::authorize — SponsorAuthorizationTest',
        'POST api/v1/products' => 'sponsor_id resolved from user->sponsor, 403 without sponsor; only super_admin may pick sponsor_id — SponsorProductApiTest',
        'PUT api/v1/products/{product}' => 'authorizeProductMutation (owner sponsor or super_admin) — SponsorProductApiTest, ReviewFindingsTest',
        'DELETE api/v1/products/{product}' => 'authorizeProductMutation (owner sponsor or super_admin) — SponsorProductApiTest',
        'POST api/v1/products/{product}/image' => 'authorizeProductMutation (owner sponsor or super_admin) — SponsorProductApiTest',
        'POST api/v1/products/{product}/best-deal' => 'authorizeProductMutation (owner sponsor or super_admin) — SponsorAdvancedFeaturesTest',
        'DELETE api/v1/products/{product}/best-deal' => 'authorizeProductMutation (owner sponsor or super_admin) — SponsorAdvancedFeaturesTest',
        'POST api/v1/lms/uploads' => 'course_material purpose requires isLmsManager, sponsors rejected; upload owned by token user — LmsDocumentsImportTest, LmsBatch10Test',
        'POST api/v1/lms/materials/{id}/complete' => 'LmsMaterialCompletionService entitlement gate (canAccessMaterial) — LmsMaterialCompletionTest',
        'POST api/v1/lms/materials/{id}/reading' => 'LmsReadingService::authorize entitlement gate, user_id prohibited — LmsDocumentsImportTest',
        'POST api/v1/lms/materials/{id}/playback' => 'PlaybackService::start canAccessMaterial gate, user_id prohibited — PlaybackTest',
        'POST api/v1/lms/materials/{id}/offline-license' => 'LmsOfflineService::issueLicense canAccessMaterial gate — LmsBatch11Test',
        'POST api/v1/lms/quizzes/{id}/attempts' => 'QuizAttemptService::authorize entitlement gate — StudentQuizTest',
        'POST api/v1/lms/courses/{id}/certificate' => 'LmsCredentialService::issue for token user only, completion-gated — LmsAdvancedGradingTest',
        'POST api/v1/lms/offline/licenses/{id}/revoke' => 'LmsOfflineService::revokeLicense owner or super_admin — LmsBatch11Test',
        'POST api/v1/lms/offline/devices/{deviceId}/revoke' => 'LmsOfflineService::revokeDevice own user or super_admin — LmsBatch11Test',
        'POST api/v1/media/access-check' => 'read-only check per material via canAccessMaterial, no state change — LmsAccessMediaTest, LmsAuthoringTest',
        'POST api/v1/membership/activate' => 'disabled: always 409 PURCHASE_VERIFICATION_REQUIRED — LmsAccessMediaTest',
        'POST api/v1/payment/transactions' => 'transaction for token user only, price computed server-side, renewal packages gated by hadAccess — PaymentFlowSecurityTest, ClassSalesTest',
        'POST api/v1/entitlements/courses/{courseId}/kta-certificate' => 'disabled: always 503 CERTIFICATE_ISSUANCE_UNAVAILABLE (EntitlementApiController::issueKtaCertificate) — no dedicated test',
        'POST api/v1/learning-materials/{material}/progress' => 'disabled: always 410 PLAYBACK_SESSION_REQUIRED — ReviewFindingsTest',
        'POST api/v1/quizzes/{id}/start-attempt' => 'disabled: always 410 TRUSTED_ATTEMPT_REQUIRED (QuizApiController::startAttempt) — no dedicated test',
        'POST api/v1/quizzes/{id}/submit-attempt' => 'disabled: always 410 TRUSTED_ATTEMPT_REQUIRED — LmsBoundaryTest',
    ];

    /** Authenticated routes that only act on the caller's own data (identity from token). */
    private const SELF_SCOPED = [
        'POST api/v1/auth/logout' => 'deletes the current access token only — AuthApiTest',
        'DELETE api/v1/auth/account' => 'deletes request->user() only, requires current_password or, without a password, a fresh Google ID token of the linked account — Phase3FeaturesSecurityTest, GoogleLoginTest',
        'POST api/v1/user/demographics' => 'updates request->user() only — AdminHierarchyAndGenderSanitationTest, LmsBoundaryTest',
        'PUT api/v1/user/notification-preferences' => 'updates request->user() only — Phase3FeaturesSecurityTest',
        'POST api/v1/user/avatar' => 'photo of request->user() only — AvatarUploadTest',
        'DELETE api/v1/user/avatar' => 'photo of request->user() only — AvatarUploadTest',
        'PUT api/v1/user/alumni-shop' => 'shop keyed by token user id, public only after super_admin moderation — Phase3FeaturesSecurityTest',
        'POST api/v1/user/notifications/{id}/read' => 'markAsRead scoped to user id — NotificationApiTest',
        'POST api/v1/user/notifications/read-all' => 'markAllAsRead scoped to user id — NotificationApiTest',
        'POST api/v1/wishlist/toggle' => 'identity from token, payload user_id ignored — WishlistTrackerIdentityTest',
        'POST api/v1/bookmarks/toggle' => 'bookmarks keyed by auth()->id() — LmsBoundaryTest',
        'POST api/v1/bookmarks/check' => 'read-only lookup keyed by auth()->id() — LmsBoundaryTest',
        'PUT api/v1/lms/assignments/{id}/draft' => 'LmsAssignmentService::saveDraft for token student only, managers/sponsors 403 — LmsBatch10Test',
        'POST api/v1/lms/assignments/{id}/submit' => 'LmsAssignmentService::submit for token student only, user_id prohibited — LmsBatch10Test',
        'POST api/v1/lms/attempts/{id}/answers' => 'QuizAttemptService::mutate loads attempt where user_id = token user — StudentQuizTest',
        'POST api/v1/lms/attempts/{id}/submit' => 'QuizAttemptService::mutate loads attempt where user_id = token user — StudentQuizTest',
        'POST api/v1/lms/reading/{id}/events' => 'reading session where user_id = token user — LmsDocumentsImportTest',
        'POST api/v1/lms/playback/{session}/events' => 'playback session where user_id = token user — PlaybackTest',
        'POST api/v1/lms/credentials/{id}/visibility' => 'certificate where user_id = token user — LmsAdvancedGradingTest',
        'POST api/v1/lms/offline/licenses/{id}/renew' => 'license must belong to token user and device — LmsBatch11Test',
        'POST api/v1/lms/offline/sync' => 'events written for token user licenses only — LmsBatch11Test',
        'POST api/v1/lms/notifications/push-token' => 'registers device token for token user — LmsBatch11Test',
        'POST api/v1/lms/notifications/push-token/revoke' => 'revokes device token of token user — LmsBatch11Test',
        'POST api/v1/lms/notifications/resolve-deep-link' => 'resolves link for token user, no state change — LmsBatch11Test',
        'POST api/v1/placements/impression' => 'append-only telemetry: campaign log with user_id = auth()->id() — PlacementApiTest',
        'POST api/v1/placements/click' => 'append-only telemetry: campaign log with user_id = auth()->id() — PlacementApiTest',
    ];

    /** Routes without auth:sanctum that are legitimately public. */
    private const PUBLIC_WRITE = [
        'POST api/v1/auth/register' => 'public sign-up (AuthApiController::register), always role student, unverified email — AuthApiTest',
        'POST api/v1/auth/login' => 'public login, throttle:10,1 — AuthApiTest',
        'POST api/v1/auth/forgot-password' => 'public, throttle:password-forgot, same response for unknown email (BUG-041) — PasswordResetCodeTest',
        'POST api/v1/auth/verify-reset-code' => 'public, throttle:password-reset, shares the per-user attempt cap with reset-password, same 422 for unknown email — Phase2SecurityAndIntegrationTest',
        'POST api/v1/auth/reset-password' => 'public, throttle:password-reset, hashed single-use code with 5 attempts (BUG-041) — PasswordResetCodeTest',
        'POST api/v1/auth/oauth/callback' => 'public sign-in: identity only from a Google ID token verified against Google keys and our client ids; 503 without client ids — GoogleLoginTest, LmsBoundaryTest',
        'POST api/v1/track' => 'anonymous interaction log, identity only from token — WishlistTrackerIdentityTest',
        'POST api/v1/events' => 'anonymous analytics batch, actor only from Auth::id() — AnalyticsApiTest',
        'POST api/v1/webhooks/midtrans' => 'payment webhook, rejects invalid Midtrans signature_key; MIDTRANS_SERVER_KEY is enforced, fails closed when unset (BUG-029) — MidtransWebhookSignatureTest',
    ];

    public function test_every_authenticated_write_route_is_classified(): void
    {
        $unclassified = $this->unclassifiedAuthenticatedRoutes();

        $this->assertSame([], $unclassified, 'Unclassified authenticated write routes (add super_admin role middleware or classify with a proving test): '.implode(', ', $unclassified));
    }

    public function test_every_public_write_route_is_classified(): void
    {
        $unclassified = array_values(array_diff(array_keys($this->writeRoutes(authenticated: false)), array_keys(self::PUBLIC_WRITE)));

        $this->assertSame([], $unclassified, 'Unguarded public write routes: '.implode(', ', $unclassified));
    }

    public function test_classification_lists_have_no_stale_entries(): void
    {
        $auth = $this->writeRoutes(authenticated: true);
        $stale = [];

        foreach (array_keys(self::GUARDED_IN_CODE + self::SELF_SCOPED) as $key) {
            if (! isset($auth[$key])) {
                $stale[] = "$key (no longer an authenticated write route)";
            } elseif ($this->hasAcceptedRoleGuard($auth[$key])) {
                $stale[] = "$key (now role-guarded, remove the entry)";
            }
        }
        foreach (array_diff(array_keys(self::PUBLIC_WRITE), array_keys($this->writeRoutes(authenticated: false))) as $key) {
            $stale[] = "$key (no longer a public write route)";
        }

        $this->assertSame([], $stale, 'Stale classification entries: '.implode(', ', $stale));
    }

    public function test_audit_catches_new_method_on_classified_uri_and_non_admin_role_guard(): void
    {
        RouteFacade::patch('api/v1/sponsors/{sponsor}', fn () => null)->middleware('auth:sanctum');
        RouteFacade::post('api/v1/audit-probe', fn () => null)->middleware(['auth:sanctum', 'role:sponsor']);
        RouteFacade::post('api/v1/audit-probe-admin', fn () => null)->middleware(['auth:sanctum', 'role:super_admin,sponsor']);

        $this->assertSame([
            'PATCH api/v1/sponsors/{sponsor}',
            'POST api/v1/audit-probe',
            'POST api/v1/audit-probe-admin',
        ], $this->unclassifiedAuthenticatedRoutes());
    }

    /** @return list<string> */
    private function unclassifiedAuthenticatedRoutes(): array
    {
        $classified = self::GUARDED_IN_CODE + self::SELF_SCOPED;
        $unclassified = [];

        foreach ($this->writeRoutes(authenticated: true) as $key => $route) {
            if (! $this->hasAcceptedRoleGuard($route) && ! array_key_exists($key, $classified)) {
                $unclassified[] = $key;
            }
        }

        return $unclassified;
    }

    private function hasAcceptedRoleGuard(Route $route): bool
    {
        foreach ($route->gatherMiddleware() as $middleware) {
            if (is_string($middleware) && str_starts_with($middleware, 'role:')) {
                $roles = explode(',', substr($middleware, 5));
                if (in_array('super_admin', $roles, true) && array_diff($roles, self::ROLE_GUARD_ROLES) === []) {
                    return true;
                }
            }
        }

        return false;
    }

    /** @return array<string, Route> keyed by "METHOD uri", one key per write method */
    private function writeRoutes(bool $authenticated): array
    {
        $routes = [];

        foreach (RouteFacade::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/v1/')
                || in_array('auth:sanctum', $route->gatherMiddleware(), true) !== $authenticated) {
                continue;
            }
            foreach (array_intersect($route->methods(), ['POST', 'PUT', 'PATCH', 'DELETE']) as $method) {
                $routes[$method.' '.$route->uri()] = $route;
            }
        }

        return $routes;
    }
}
