<?php

namespace Tests\Feature\Api;

use App\Models\AccessRule;
use App\Models\OAuthProvider;
use App\Models\User;
use App\Services\AccountDeletionService;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use OpenSSLAsymmetricKey;
use Tests\TestCase;

class GoogleLoginTest extends TestCase
{
    use RefreshDatabase;

    private const CLIENT_ID = 'web-client.apps.googleusercontent.com';

    private const CERTS = 'www.googleapis.com/oauth2/v3/certs';

    private static ?OpenSSLAsymmetricKey $key = null;

    private bool $googleDown = false;

    protected function setUp(): void
    {
        parent::setUp();
        self::$key ??= self::newKey();
        config(['services.google.client_ids' => [self::CLIENT_ID, 'android-client.apps.googleusercontent.com']]);
        Http::preventStrayRequests();
        Http::fake([self::CERTS => fn () => $this->googleDown
            ? Http::failedConnection()
            : Http::response(['keys' => [self::jwk(self::$key)]], 200, ['Cache-Control' => 'public, max-age=21600'])]);
    }

    /** A key made for the test; Windows PHP needs the bundled OpenSSL config to create one. */
    private static function newKey(): OpenSSLAsymmetricKey
    {
        $conf = dirname(PHP_BINARY).'/extras/ssl/openssl.cnf';

        return openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA] + (is_file($conf) ? ['config' => $conf] : []));
    }

    private static function jwk(OpenSSLAsymmetricKey $key): array
    {
        $rsa = openssl_pkey_get_details($key)['rsa'];
        $b64 = fn (string $bytes) => rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');

        return ['kty' => 'RSA', 'alg' => 'RS256', 'use' => 'sig', 'kid' => 'test-key', 'n' => $b64($rsa['n']), 'e' => $b64($rsa['e'])];
    }

    private function token(array $claims = [], ?OpenSSLAsymmetricKey $key = null): string
    {
        return JWT::encode([
            'iss' => 'https://accounts.google.com',
            'aud' => self::CLIENT_ID,
            'azp' => 'android-client.apps.googleusercontent.com',
            'sub' => '1001',
            'email' => 'budi@gmail.com',
            'email_verified' => true,
            'name' => 'Budi Santoso',
            'iat' => time(),
            'exp' => time() + 3600,
            ...$claims,
        ], $key ?? self::$key, 'RS256', 'test-key');
    }

    private function signIn(string $token, array $extra = [])
    {
        return $this->postJson('/api/v1/auth/oauth/callback', ['provider' => 'google', 'id_token' => $token, ...$extra]);
    }

    public function test_without_a_client_id_the_endpoint_is_unavailable_and_issues_nothing(): void
    {
        config(['services.google.client_ids' => []]);
        $victim = User::factory()->create(['role' => 'super_admin']);

        $this->signIn($this->token())->assertStatus(503)->assertJsonPath('error.code', 'OAUTH_UNAVAILABLE');
        // The BUG-024 payload: a client-supplied identity.
        $this->postJson('/api/v1/auth/oauth/callback', ['provider' => 'apple', 'provider_user' => ['id' => 'x-123', 'email' => $victim->email]])
            ->assertStatus(503)->assertJsonMissingPath('data.token');

        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertDatabaseCount('oauth_providers', 0);
        Http::assertNothingSent();
    }

    public function test_a_new_google_user_becomes_a_verified_student_without_a_password(): void
    {
        $response = $this->signIn($this->token(), ['email' => 'penyerang@gmail.com', 'role' => 'super_admin'])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.email', 'budi@gmail.com')
            ->assertJsonPath('data.user.name', 'Budi Santoso')
            ->assertJsonPath('data.user.role', 'student')
            ->assertJsonPath('data.type', 'Bearer');

        $user = User::sole();
        $this->assertNotNull($user->email_verified_at);
        $this->assertNull($user->password);
        $this->assertSame('1001', $user->oauthProviders()->sole()->provider_id);

        $this->withToken($response->json('data.token'))->getJson('/api/v1/auth/me')
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.has_password', false);
        // No password means no password sign-in either.
        $this->postJson('/api/v1/auth/login', ['email' => 'budi@gmail.com', 'password' => ''])->assertStatus(422);
    }

    public function test_tokens_that_are_not_for_this_app_expired_or_unproven_are_rejected(): void
    {
        $tokens = [
            'other app' => $this->token(['aud' => 'someone-else.apps.googleusercontent.com']),
            'expired' => $this->token(['iat' => time() - 7200, 'exp' => time() - 3600]),
            'unverified email' => $this->token(['email_verified' => false]),
            'other issuer' => $this->token(['iss' => 'https://evil.example']),
            'other key' => $this->token([], self::newKey()),
            'not a token' => 'abc.def.ghi',
        ];

        foreach ($tokens as $case => $token) {
            $this->signIn($token)->assertStatus(401)->assertJsonPath('error.code', 'INVALID_ID_TOKEN');
        }
        $this->postJson('/api/v1/auth/oauth/callback', ['provider' => 'facebook', 'id_token' => $this->token()])->assertStatus(422);

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_google_keys_are_fetched_once_and_cached(): void
    {
        $this->signIn($this->token())->assertOk();
        $this->signIn($this->token())->assertOk();

        Http::assertSentCount(1);
    }

    public function test_google_being_unreachable_is_503_not_401(): void
    {
        $this->googleDown = true;

        $this->signIn($this->token())->assertStatus(503)->assertJsonPath('error.code', 'OAUTH_UNAVAILABLE');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_an_unverified_account_with_the_same_address_is_not_taken_over(): void
    {
        // Someone registered the victim's address first, with a password of their own.
        $squatter = User::factory()->unverified()->create(['email' => 'budi@gmail.com']);

        $this->signIn($this->token())->assertStatus(409)->assertJsonPath('error.code', 'ACCOUNT_LINK_REQUIRED')->assertJsonMissingPath('data.token');

        $this->assertDatabaseCount('oauth_providers', 0);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertNull($squatter->fresh()->email_verified_at);
    }

    public function test_a_verified_account_is_linked_but_never_one_only_an_admin_recognised(): void
    {
        $verified = User::factory()->create(['email' => 'budi@gmail.com']);
        $this->signIn($this->token())->assertOk()->assertJsonPath('data.user.id', $verified->id);
        $this->assertTrue(Hash::check('password', $verified->fresh()->password), 'the password keeps working');

        // An admin recognising an alumnus is not proof of the mailbox, so Google never joins the owner into that account.
        $alumnus = User::factory()->unverified()->create(['email' => 'alumni@gmail.com']);
        AccessRule::create(['name' => 'Alumni', 'audience' => 'emails', 'benefit' => 'free', 'period_mode' => 'fixed', 'is_active' => true])
            ->emails()->create(['email' => 'alumni@gmail.com', 'created_at' => now(), 'confirmed_user_id' => $alumnus->id, 'confirmed_at' => now()]);
        $this->signIn($this->token(['sub' => '2002', 'email' => 'Alumni@gmail.com']))->assertStatus(409)->assertJsonPath('error.code', 'ACCOUNT_LINK_REQUIRED');

        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('oauth_providers', 1);
    }

    public function test_an_address_google_is_not_authoritative_for_is_not_linked(): void
    {
        // Google checked a non-Gmail address once, at sign-up; the domain may have changed hands since.
        $user = User::factory()->create(['email' => 'budi@yahoo.co.id']);
        $this->signIn($this->token(['email' => 'budi@yahoo.co.id']))->assertStatus(409)->assertJsonPath('error.code', 'ACCOUNT_LINK_REQUIRED');

        // A Workspace account (hd claim) is managed by Google for its domain.
        $staff = User::factory()->create(['email' => 'budi@bengkel.id']);
        $this->signIn($this->token(['sub' => '2002', 'email' => 'budi@bengkel.id', 'hd' => 'bengkel.id']))->assertOk()->assertJsonPath('data.user.id', $staff->id);

        $this->assertSame(0, $user->oauthProviders()->count());
    }

    public function test_the_same_google_account_keeps_its_account_when_its_email_changes(): void
    {
        $first = $this->signIn($this->token())->assertOk()->json('data.user.id');

        $this->signIn($this->token(['email' => 'budi.baru@gmail.com']))
            ->assertOk()
            ->assertJsonPath('data.user.id', $first)
            ->assertJsonPath('data.user.email', 'budi@gmail.com');

        $this->assertDatabaseCount('users', 1);
    }

    public function test_deleted_accounts_are_not_revived(): void
    {
        $old = $this->signIn($this->token())->assertOk()->json('data.user.id');
        app(AccountDeletionService::class)->deleteOwnAccount(User::find($old));

        // Self-deleted: the address and the link are gone, so the person starts over.
        $new = $this->signIn($this->token())->assertOk()->json('data.user.id');
        $this->assertNotSame($old, $new);
        $this->assertTrue(User::withTrashed()->find($old)->trashed());

        // Deleted by an admin: the account keeps its address and link and stays deleted.
        User::find($new)->delete();
        $this->signIn($this->token())->assertStatus(403)->assertJsonPath('error.code', 'GOOGLE_SIGN_IN_NOT_ALLOWED');
        $this->signIn($this->token(['sub' => '3003']))->assertStatus(403);
        $this->assertTrue(User::withTrashed()->find($new)->trashed());
        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    public function test_staff_accounts_cannot_sign_in_with_google(): void
    {
        foreach (['super_admin', 'sponsor', 'instructor'] as $i => $role) {
            User::factory()->create(['role' => $role, 'email' => "staf{$i}@gmail.com"]);
            $this->signIn($this->token(['sub' => "90{$i}", 'email' => "staf{$i}@gmail.com"]))
                ->assertStatus(403)->assertJsonPath('error.code', 'GOOGLE_SIGN_IN_NOT_ALLOWED');
        }

        // A linked student promoted later loses Google sign-in too.
        $id = $this->signIn($this->token())->assertOk()->json('data.user.id');
        User::find($id)->forceFill(['role' => 'instructor'])->save();
        $this->signIn($this->token())->assertStatus(403);

        $this->assertDatabaseCount('oauth_providers', 1);
        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    public function test_a_parallel_first_sign_in_ends_with_one_account(): void
    {
        $raced = false;
        // The other request inserts the same address just before this one does.
        User::creating(function (User $user) use (&$raced) {
            if (! $raced) {
                $raced = true;
                DB::table('users')->insert(['name' => 'Budi', 'email' => $user->email, 'role' => 'student', 'created_at' => now(), 'updated_at' => now()]);
            }
        });

        $this->signIn($this->token())->assertOk();

        $this->assertTrue($raced);
        $this->assertSame(1, User::where('email', 'budi@gmail.com')->count());
        $this->assertDatabaseCount('oauth_providers', 1);
    }

    public function test_an_account_without_password_is_deleted_with_a_fresh_google_confirmation(): void
    {
        $token = $this->signIn($this->token())->json('data.token');
        $user = User::sole();
        $delete = fn (array $body) => $this->withToken($token)->deleteJson('/api/v1/auth/account', $body);

        $delete([])->assertStatus(422)->assertJsonValidationErrors('id_token');
        $delete(['id_token' => $this->token(['iat' => time() - 360])])->assertStatus(422)->assertJsonValidationErrors('id_token');
        $delete(['id_token' => $this->token(['sub' => '9999', 'email' => 'lain@gmail.com'])])->assertStatus(422);
        $delete(['id_token' => $this->token(['aud' => 'someone-else'])])->assertStatus(422);
        $delete(['current_password' => 'password'])->assertStatus(422);
        $this->assertFalse($user->fresh()->trashed());

        $delete(['id_token' => $this->token()])->assertOk();
        $this->assertTrue(User::withTrashed()->find($user->id)->trashed());
        $this->assertDatabaseCount('oauth_providers', 0);
    }

    public function test_an_account_with_a_password_still_needs_the_password_to_be_deleted(): void
    {
        $user = User::factory()->create(['email' => 'budi@gmail.com']);
        $token = $this->signIn($this->token())->json('data.token');

        $this->withToken($token)->getJson('/api/v1/auth/me')->assertJsonPath('data.has_password', true);
        $this->withToken($token)->deleteJson('/api/v1/auth/account', ['id_token' => $this->token()])->assertStatus(422)->assertJsonValidationErrors('current_password');
        $this->assertFalse($user->fresh()->trashed());
        $this->assertSame(1, OAuthProvider::count());
    }
}
