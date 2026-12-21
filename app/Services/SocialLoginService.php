<?php

namespace App\Services;

use App\Models\AccessRuleEmail;
use App\Models\OAuthProvider;
use App\Models\RuleConfig;
use App\Models\User;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Google sign-in from an ID token the app obtained. Only claims verified here are trusted; nothing
 * about the identity is read from the request body (BUG-024).
 */
class SocialLoginService
{
    private const GOOGLE_KEYS_URL = 'https://www.googleapis.com/oauth2/v3/certs';

    private const GOOGLE_ISSUERS = ['accounts.google.com', 'https://accounts.google.com'];

    /** Staff accounts keep to e-mail and password, where two-factor and admin checks apply. */
    private const GOOGLE_ROLES = ['student', 'technician'];

    public function googleEnabled(): bool
    {
        return config('services.google.client_ids') !== [] && RuleConfig::setting('google_login_enabled');
    }

    /**
     * The claims of a valid Google ID token issued to one of our clients for a verified address, or null.
     *
     * @return array<string, mixed>|null
     *
     * @throws HttpResponseException 503 when Google's keys cannot be fetched
     */
    public function googleClaims(string $idToken): ?array
    {
        $keys = JWK::parseKeySet($this->googleKeys(), 'RS256');
        try {
            $claims = (array) JWT::decode($idToken, $keys); // checks signature, exp, nbf and iat
        } catch (\UnexpectedValueException|\DomainException|\InvalidArgumentException) {
            return null;
        }

        $valid = in_array($claims['iss'] ?? null, self::GOOGLE_ISSUERS, true)
            && in_array($claims['aud'] ?? null, config('services.google.client_ids'), true)
            && in_array($claims['email_verified'] ?? null, [true, 'true'], true)
            && is_string($claims['sub'] ?? null) && is_string($claims['email'] ?? null);

        return $valid ? $claims : null;
    }

    /**
     * The account for verified Google claims: the linked one, a verified account with the same address, or a new student.
     *
     * @param  array<string, mixed>  $claims
     *
     * @throws HttpResponseException 403 or 409 when the account may not sign in this way
     */
    public function googleUser(array $claims): User
    {
        try {
            try {
                return DB::transaction(fn () => $this->findOrCreate($claims));
            } catch (UniqueConstraintViolationException) {
                // A parallel first sign-in created the account or link a moment ago: this attempt now finds it.
                return DB::transaction(fn () => $this->findOrCreate($claims));
            }
        } catch (HttpResponseException $refused) {
            $this->flagAlumniConflict((string) $claims['email']);

            throw $refused;
        }
    }

    /** The owner of an address on an alumni list was refused because an account with an unproven address holds it: an admin must decide. */
    private function flagAlumniConflict(string $email): void
    {
        $holder = User::whereRaw('lower(email) = ?', [Str::lower($email)])->whereNull('email_verified_at')->exists();
        if ($holder) {
            AccessRuleEmail::where('email', Str::lower($email))->update(['google_conflict_at' => now()]);
        }
    }

    /** @param array<string, mixed> $claims */
    private function findOrCreate(array $claims): User
    {
        $link = OAuthProvider::where('provider', 'google')->where('provider_id', $claims['sub'])->first();
        if ($link) {
            // A soft-deleted owner resolves to null and stays deleted.
            return $this->allowed($link->user);
        }

        $email = (string) $claims['email'];
        $user = User::withTrashed()->whereRaw('lower(email) = ?', [Str::lower($email)])->first();

        if ($user === null) {
            $user = User::forceCreate([
                'name' => Str::limit(trim((string) ($claims['name'] ?? '')) ?: Str::before($email, '@'), 255, ''),
                'email' => $email,
                'email_verified_at' => now(), // Google proved the mailbox
                'password' => null,
                'role' => 'student',
                'profile_completed' => false,
            ]);
        } else {
            $this->allowed($user->trashed() ? null : $user);
            // Whoever registered the address first may not own it; and a Google-held address can be stale outside Gmail and Workspace.
            if ($user->email_verified_at === null || ! $this->googleOwnsAddress($claims) || $user->oauthProviders()->where('provider', 'google')->exists()) {
                $this->fail(409, 'ACCOUNT_LINK_REQUIRED', 'Email ini sudah terdaftar. Masuk dengan email dan kata sandi.');
            }
        }

        $user->oauthProviders()->create(['provider' => 'google', 'provider_id' => $claims['sub'], 'provider_email' => $email]);

        return $user;
    }

    private function allowed(?User $user): User
    {
        if ($user === null) {
            $this->fail(403, 'GOOGLE_SIGN_IN_NOT_ALLOWED', 'Akun ini sudah dihapus. Hubungi CS untuk bantuan.');
        }
        if (! in_array($user->role, self::GOOGLE_ROLES, true)) {
            $this->fail(403, 'GOOGLE_SIGN_IN_NOT_ALLOWED', 'Akun ini masuk dengan email dan kata sandi.');
        }

        return $user;
    }

    /** @param array<string, mixed> $claims */
    private function googleOwnsAddress(array $claims): bool
    {
        return str_ends_with(Str::lower((string) $claims['email']), '@gmail.com') || ! empty($claims['hd']);
    }

    /** @return array<string, mixed> */
    private function googleKeys(): array
    {
        $keys = Cache::get('google-id-token-keys');
        if (is_array($keys)) {
            return $keys;
        }

        try {
            $response = Http::timeout(5)->get(self::GOOGLE_KEYS_URL)->throw();
        } catch (ConnectionException|RequestException) {
            $this->fail(503, 'OAUTH_UNAVAILABLE', 'Google sedang tidak dapat dihubungi. Coba lagi nanti.');
        }
        $keys = $response->json();
        if (! is_array($keys['keys'] ?? null) || $keys['keys'] === []) {
            $this->fail(503, 'OAUTH_UNAVAILABLE', 'Google sedang tidak dapat dihubungi. Coba lagi nanti.');
        }

        // Google rotates keys and says in Cache-Control how long these stay valid.
        preg_match('/max-age=(\d+)/', (string) $response->header('Cache-Control'), $age);
        Cache::put('google-id-token-keys', $keys, (int) ($age[1] ?? 3600));

        return $keys;
    }

    private function fail(int $status, string $code, string $message): never
    {
        throw new HttpResponseException(response()->json(['success' => false, 'error' => ['code' => $code], 'message' => $message], $status));
    }
}
