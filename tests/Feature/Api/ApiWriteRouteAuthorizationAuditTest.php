<?php

namespace Tests\Feature\Api;

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use Tests\TestCase;

/**
 * Static audit of API write routes (BUG-001 follow-up): a new POST/PUT/PATCH/DELETE
 * route under api/v1 fails this test until its authorization is classified here.
 */
class ApiWriteRouteAuthorizationAuditTest extends TestCase
{
    /** Authenticated routes without role middleware whose authorization lives in code. */
    private const GUARDED_IN_CODE = [
        'api/v1/sponsors' => 'SponsorPolicy::create via Gate::authorize — SponsorAuthorizationTest',
        'api/v1/sponsors/{sponsor}' => 'SponsorPolicy::update/delete via Gate::authorize — SponsorAuthorizationTest',
        'api/v1/sponsors/{sponsor}/logo' => 'SponsorPolicy::update via Gate::authorize — SponsorAuthorizationTest',
        'api/v1/sponsors/{sponsor}/co-branding' => 'SponsorPolicy::update via Gate::authorize — SponsorAuthorizationTest',
        'api/v1/products' => 'sponsor_id resolved from user->sponsor, 403 without sponsor; only super_admin may pick sponsor_id — SponsorProductApiTest',
        'api/v1/products/{product}' => 'authorizeProductMutation (owner sponsor or super_admin) — SponsorProductApiTest, ReviewFindingsTest',
        'api/v1/products/{product}/image' => 'authorizeProductMutation (owner sponsor or super_admin) — SponsorProductApiTest',
        'api/v1/products/{product}/best-deal' => 'authorizeProductMutation (owner sponsor or super_admin) — SponsorAdvancedFeaturesTest',
        'api/v1/lms/uploads' => 'course_material purpose requires isLmsManager, sponsors rejected; upload owned by token user — LmsDocumentsImportTest, LmsBatch10Test',
        'api/v1/lms/materials/{id}/complete' => 'LmsMaterialCompletionService entitlement gate (canAccessMaterial) — LmsMaterialCompletionTest',
        'api/v1/lms/materials/{id}/reading' => 'LmsReadingService::authorize entitlement gate, user_id prohibited — LmsDocumentsImportTest',
        'api/v1/lms/materials/{id}/playback' => 'PlaybackService::start canAccessMaterial gate, user_id prohibited — PlaybackTest',
        'api/v1/lms/materials/{id}/offline-license' => 'LmsOfflineService::issueLicense canAccessMaterial gate — LmsBatch11Test',
        'api/v1/lms/quizzes/{id}/attempts' => 'QuizAttemptService::authorize entitlement gate — StudentQuizTest',
        'api/v1/lms/courses/{id}/certificate' => 'LmsCredentialService::issue for token user only, completion-gated — LmsAdvancedGradingTest',
        'api/v1/lms/offline/licenses/{id}/revoke' => 'LmsOfflineService::revokeLicense owner or super_admin — LmsBatch11Test',
        'api/v1/lms/offline/devices/{deviceId}/revoke' => 'LmsOfflineService::revokeDevice own user or super_admin — LmsBatch11Test',
        'api/v1/media/access-check' => 'read-only check per material via canAccessMaterial, no state change — LmsAccessMediaTest, LmsAuthoringTest',
        'api/v1/membership/activate' => 'disabled: always 409 PURCHASE_VERIFICATION_REQUIRED — LmsAccessMediaTest',
        'api/v1/payment/transactions' => 'disabled: always 503 PURCHASES_UNAVAILABLE — LmsAccessMediaTest',
        'api/v1/entitlements/courses/{courseId}/kta-certificate' => 'disabled: always 503 CERTIFICATE_ISSUANCE_UNAVAILABLE (EntitlementApiController::issueKtaCertificate) — no dedicated test',
        'api/v1/learning-materials/{material}/progress' => 'disabled: always 410 PLAYBACK_SESSION_REQUIRED — ReviewFindingsTest',
        'api/v1/quizzes/{id}/start-attempt' => 'disabled: always 410 TRUSTED_ATTEMPT_REQUIRED (QuizApiController::startAttempt) — no dedicated test',
        'api/v1/quizzes/{id}/submit-attempt' => 'disabled: always 410 TRUSTED_ATTEMPT_REQUIRED — LmsBoundaryTest',
    ];

    /** Authenticated routes that only act on the caller's own data (identity from token). */
    private const SELF_SCOPED = [
        'api/v1/auth/logout' => 'deletes the current access token only — AuthApiTest',
        'api/v1/user/demographics' => 'updates request->user() only — AdminHierarchyAndGenderSanitationTest, LmsBoundaryTest',
        'api/v1/user/notifications/{id}/read' => 'markAsRead scoped to user id — NotificationApiTest',
        'api/v1/user/notifications/read-all' => 'markAllAsRead scoped to user id — NotificationApiTest',
        'api/v1/wishlist/toggle' => 'identity from token, payload user_id ignored — WishlistTrackerIdentityTest',
        'api/v1/bookmarks/toggle' => 'bookmarks keyed by auth()->id() — LmsBoundaryTest',
        'api/v1/bookmarks/check' => 'read-only lookup keyed by auth()->id() — LmsBoundaryTest',
        'api/v1/lms/assignments/{id}/draft' => 'LmsAssignmentService::saveDraft for token student only, managers/sponsors 403 — LmsBatch10Test',
        'api/v1/lms/assignments/{id}/submit' => 'LmsAssignmentService::submit for token student only, user_id prohibited — LmsBatch10Test',
        'api/v1/lms/attempts/{id}/answers' => 'QuizAttemptService::mutate loads attempt where user_id = token user — StudentQuizTest',
        'api/v1/lms/attempts/{id}/submit' => 'QuizAttemptService::mutate loads attempt where user_id = token user — StudentQuizTest',
        'api/v1/lms/reading/{id}/events' => 'reading session where user_id = token user — LmsDocumentsImportTest',
        'api/v1/lms/playback/{session}/events' => 'playback session where user_id = token user — PlaybackTest',
        'api/v1/lms/credentials/{id}/visibility' => 'certificate where user_id = token user — LmsAdvancedGradingTest',
        'api/v1/lms/offline/licenses/{id}/renew' => 'license must belong to token user and device — LmsBatch11Test',
        'api/v1/lms/offline/sync' => 'events written for token user licenses only — LmsBatch11Test',
        'api/v1/lms/notifications/push-token' => 'registers device token for token user — LmsBatch11Test',
        'api/v1/lms/notifications/push-token/revoke' => 'revokes device token of token user — LmsBatch11Test',
        'api/v1/lms/notifications/resolve-deep-link' => 'resolves link for token user, no state change — LmsBatch11Test',
        'api/v1/placements/impression' => 'appends campaign log with user_id = auth()->id() — PlacementApiTest',
        'api/v1/placements/click' => 'appends campaign log with user_id = auth()->id() — PlacementApiTest',
    ];

    /** Routes without auth:sanctum that are legitimately public. */
    private const PUBLIC_WRITE = [
        'api/v1/auth/register' => 'public sign-up (AuthApiController::register) — no dedicated API test',
        'api/v1/auth/login' => 'public login, throttle:10,1 — AuthApiTest',
        'api/v1/auth/oauth/callback' => 'disabled: always 503 OAUTH_UNAVAILABLE until provider token verification exists — LmsBoundaryTest',
        'api/v1/track' => 'anonymous interaction log, identity only from token — WishlistTrackerIdentityTest',
        'api/v1/events' => 'anonymous analytics batch, actor only from Auth::id() — AnalyticsApiTest',
        'api/v1/webhooks/midtrans' => 'payment webhook, rejects invalid Midtrans signature_key — no dedicated test',
    ];

    public function test_every_authenticated_write_route_is_classified(): void
    {
        $classified = self::GUARDED_IN_CODE + self::SELF_SCOPED;
        $unclassified = [];

        foreach ($this->writeRoutes(authenticated: true) as $label => $route) {
            $hasRole = collect($route->gatherMiddleware())->contains(fn ($m) => is_string($m) && str_starts_with($m, 'role:'));
            if (! $hasRole && ! array_key_exists($route->uri(), $classified)) {
                $unclassified[] = $label;
            }
        }

        $this->assertSame([], $unclassified, 'Unclassified authenticated write routes (add role middleware or classify with a proving test): '.implode(', ', $unclassified));
    }

    public function test_every_public_write_route_is_classified(): void
    {
        $unclassified = [];

        foreach ($this->writeRoutes(authenticated: false) as $label => $route) {
            if (! array_key_exists($route->uri(), self::PUBLIC_WRITE)) {
                $unclassified[] = $label;
            }
        }

        $this->assertSame([], $unclassified, 'Unguarded public write routes: '.implode(', ', $unclassified));
    }

    public function test_classification_lists_have_no_stale_entries(): void
    {
        $authUris = collect($this->writeRoutes(authenticated: true))->map->uri()->all();
        $publicUris = collect($this->writeRoutes(authenticated: false))->map->uri()->all();

        $stale = array_merge(
            array_diff(array_keys(self::GUARDED_IN_CODE + self::SELF_SCOPED), $authUris),
            array_diff(array_keys(self::PUBLIC_WRITE), $publicUris),
        );

        $this->assertSame([], array_values($stale), 'Stale classification entries: '.implode(', ', $stale));
    }

    /** @return array<string, Route> keyed by "METHODS uri" */
    private function writeRoutes(bool $authenticated): array
    {
        $routes = [];

        foreach (RouteFacade::getRoutes() as $route) {
            $methods = array_intersect($route->methods(), ['POST', 'PUT', 'PATCH', 'DELETE']);
            if ($methods === [] || ! str_starts_with($route->uri(), 'api/v1/')) {
                continue;
            }
            if (in_array('auth:sanctum', $route->gatherMiddleware(), true) === $authenticated) {
                $routes[implode('|', $methods).' '.$route->uri()] = $route;
            }
        }

        return $routes;
    }
}
