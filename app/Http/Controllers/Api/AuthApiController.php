<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\PasswordResetCode;
use App\Services\AccountDeletionService;
use App\Services\SocialLoginService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AuthApiController extends Controller
{
    /**
     * Register a new user and issue a Sanctum token.
     *
     * POST /api/v1/auth/register
     */
    public function register(Request $request): JsonResponse
    {
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:6', 'confirmed'],
        ]);

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'role' => 'student',
            'profile_completed' => false,
        ]);

        $token = $user->createToken('mobile-app')->plainTextToken;

        return response()->json([
            'success' => true,
            'message' => 'Registrasi berhasil',
            'data' => [
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role,
                ],
                'token' => $token,
                'type' => 'Bearer',
            ],
        ], 201);
    }

    /**
     * Issue a Sanctum token for the user.
     *
     * POST /api/v1/auth/login
     */
    public function login(Request $request): JsonResponse
    {
        $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', $request->email)->first();

        if (! $user || ! Hash::check($request->password, $user->password)) {
            throw ValidationException::withMessages([
                'email' => [__('auth.failed')],
            ]);
        }

        return $this->tokenResponse($user);
    }

    /**
     * Sign in or register with a Google ID token, verified here against Google's keys.
     *
     * POST /api/v1/auth/oauth/callback {"provider":"google","id_token":"..."}
     */
    public function oauthCallback(Request $request, SocialLoginService $social): JsonResponse
    {
        if (! $social->googleEnabled()) {
            return response()->json([
                'success' => false,
                'error' => ['code' => 'OAUTH_UNAVAILABLE'],
                'message' => 'Masuk dengan Google belum tersedia. Gunakan email dan kata sandi.',
            ], 503);
        }

        $request->validate([
            'provider' => ['required', 'string', 'in:google'],
            'id_token' => ['required', 'string', 'max:8192'],
        ]);

        $claims = $social->googleClaims($request->string('id_token')->toString());
        if ($claims === null) {
            return response()->json([
                'success' => false,
                'error' => ['code' => 'INVALID_ID_TOKEN'],
                'message' => 'Masuk dengan Google gagal. Coba lagi.',
            ], 401);
        }

        return $this->tokenResponse($social->googleUser($claims));
    }

    private function tokenResponse(User $user): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => [
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role,
                ],
                'token' => $user->createToken('mobile-app')->plainTextToken,
                'type' => 'Bearer',
            ],
        ]);
    }

    /**
     * Revoke current token (logout).
     *
     * POST /api/v1/auth/logout
     */
    public function logout(Request $request): JsonResponse
    {
        $token = $request->user()->currentAccessToken();
        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        return response()->json([
            'success' => true,
            'message' => 'Logged out successfully',
        ]);
    }

    /**
     * Self-service account deletion (App Store & Play Store compliance).
     * Requires current_password, or for an account without one a Google ID token of the linked Google
     * account issued in the last 5 minutes; erases personal data, revokes every session
     * and soft-deletes the account with audit logging.
     *
     * DELETE /api/v1/auth/account
     */
    public function deleteAccount(Request $request, AccountDeletionService $deletion, SocialLoginService $social): JsonResponse
    {
        $user = $request->user();

        if ($user->password === null) {
            $request->validate(['id_token' => ['required', 'string', 'max:8192']]);
            $claims = $social->googleClaims($request->string('id_token')->toString());
            $confirmed = $claims !== null
                && (int) ($claims['iat'] ?? 0) >= now()->subMinutes(5)->getTimestamp()
                && $user->oauthProviders()->where('provider', 'google')->where('provider_id', $claims['sub'])->exists();
            if (! $confirmed) {
                throw ValidationException::withMessages([
                    'id_token' => ['Konfirmasi Google gagal. Pilih akun Google yang terhubung lalu coba lagi.'],
                ]);
            }
        } else {
            $request->validate(['current_password' => ['required', 'string']]);
        }

        if ($user->password !== null && ! Hash::check($request->string('current_password')->toString(), $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Kata sandi saat ini tidak sesuai.',
                'errors' => [
                    'current_password' => ['Kata sandi saat ini tidak sesuai.'],
                ],
            ], 422);
        }

        if ($deletion->isLastSuperAdmin($user)) {
            return response()->json([
                'success' => false,
                'error' => ['code' => 'LAST_SUPER_ADMIN'],
                'message' => 'Tidak dapat menghapus satu-satunya akun Super Admin yang aktif.',
            ], 422);
        }

        $deletion->deleteOwnAccount($user);

        return response()->json([
            'success' => true,
            'message' => 'Akun Anda berhasil dihapus dan seluruh sesi telah dicabut.',
        ]);
    }

    /**
     * Get authenticated user profile.
     *
     * GET /api/v1/auth/me
     */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load(['province', 'city', 'membership']);

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'birth_date' => $user->birth_date?->format('Y-m-d'),
                'gender' => $user->gender,
                'phone' => $user->phone,
                'whatsapp' => $user->whatsapp,
                'address' => $user->address,
                'province_id' => $user->province_id,
                'province' => $user->province?->name,
                'city_id' => $user->city_id,
                'city' => $user->city?->name,
                'district' => $user->district,
                'village' => $user->village,
                'instagram' => $user->instagram,
                'facebook' => $user->facebook,
                'tiktok' => $user->tiktok,
                'youtube' => $user->youtube,
                'avatar_url' => $user->avatarUrl(),
                'profile_completed' => (bool) $user->isProfileComplete(),
                'membership' => $user->membership?->membership_number,
                'is_active_member' => $user->membership?->isActive() ?? false,
                'has_password' => $user->password !== null,
                'created_at' => $user->created_at?->toIso8601String(),
            ],
        ]);
    }

    private const RESET_CODE_MINUTES = 15;

    private const RESET_CODE_MAX_ATTEMPTS = 5;

    private const RESET_CODES_PER_WINDOW = 3;

    /**
     * Email a one-time 6-digit reset code. Same response, and about the same work, whether or not
     * the email exists; past the per-user limit the request is silently dropped (BUG-041).
     *
     * POST /api/v1/auth/forgot-password
     */
    public function forgotPassword(Request $request): JsonResponse
    {
        $request->validate(['email' => ['required', 'string', 'email', 'max:255']]);

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $hash = Hash::make($code); // hashed for unknown emails too, so timing does not tell them apart
        $user = $this->findUserByEmail($request->email);

        // Keyed on the stored user: case or accent variants of one address share the limit.
        if ($user && RateLimiter::hit('password-forgot-user:'.$user->id, self::RESET_CODE_MINUTES * 60) <= self::RESET_CODES_PER_WINDOW) {
            DB::table('password_reset_codes')->upsert(
                [[
                    'email' => $user->email,
                    'code_hash' => $hash,
                    'attempts' => 0,
                    'expires_at' => now()->addMinutes(self::RESET_CODE_MINUTES),
                    'created_at' => now(),
                ]],
                ['email'],
                ['code_hash', 'attempts', 'expires_at', 'created_at'],
            );

            $user->notify(new PasswordResetCode($code));
        }

        return response()->json([
            'success' => true,
            'message' => 'Jika email terdaftar, kode verifikasi telah dikirim ke email tersebut.',
        ]);
    }

    /**
     * Pre-verify a 6-digit password reset code before navigating to the reset password screen.
     * Shares the per-user rate limit and attempt budget with resetPassword; never leaks email existence.
     *
     * POST /api/v1/auth/verify-reset-code
     */
    public function verifyResetCode(Request $request): JsonResponse
    {
        $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'code' => ['required', 'string', 'digits:6'],
        ]);

        $user = $this->findUserByEmail($request->email);
        $codes = fn () => DB::table('password_reset_codes')->where('email', $user?->email);

        $withinCap = $user
            && RateLimiter::hit('password-reset-user:'.$user->id, self::RESET_CODE_MINUTES * 60) <= self::RESET_CODE_MAX_ATTEMPTS;

        $row = $withinCap
            ? $codes()
                ->where('expires_at', '>', now())
                ->where('attempts', '<', self::RESET_CODE_MAX_ATTEMPTS)
                ->first()
            : null;

        if (! $row || ! Hash::check($request->code, $row->code_hash)) {
            if ($row) {
                $codes()->increment('attempts');
            }

            return response()->json([
                'success' => false,
                'message' => 'Kode verifikasi tidak valid atau sudah kedaluwarsa.',
            ], 422);
        }

        // A right code is no guess: counting it would refuse the new password after a few typing errors.
        RateLimiter::decrement('password-reset-user:'.$user->id, self::RESET_CODE_MINUTES * 60);

        return response()->json([
            'success' => true,
            'message' => 'Kode verifikasi valid.',
        ]);
    }

    /**
     * Set a new password with the emailed code. The code is single-use, every check spends one
     * attempt, and guesses are capped per user per 15 minutes across re-requested codes.
     * On success all Sanctum tokens, web sessions and the remember token are invalidated (BUG-041).
     *
     * POST /api/v1/auth/reset-password
     */
    public function resetPassword(Request $request): JsonResponse
    {
        $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'code' => ['required', 'string', 'digits:6'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ]);

        $user = $this->findUserByEmail($request->email);
        $codes = fn () => DB::table('password_reset_codes')->where('email', $user?->email);

        // A new code resets the per-code attempts, so this per-user cap is what bounds guessing.
        $withinCap = $user
            && RateLimiter::hit('password-reset-user:'.$user->id, self::RESET_CODE_MINUTES * 60) <= self::RESET_CODE_MAX_ATTEMPTS;

        // Spend the attempt before checking, atomically, so parallel guesses cannot pass the limit.
        $spent = $withinCap && $codes()
            ->where('attempts', '<', self::RESET_CODE_MAX_ATTEMPTS)
            ->where('expires_at', '>', now())
            ->increment('attempts');

        // delete() === 0 means a parallel request already used this code.
        if (! $spent || ! Hash::check($request->code, $codes()->value('code_hash')) || $codes()->delete() === 0) {
            throw ValidationException::withMessages([
                'code' => ['Kode verifikasi salah atau sudah kedaluwarsa. Minta kode baru.'],
            ]);
        }

        // The code was sent to this address, so using it proves the mailbox.
        $user->forceFill([
            'password' => $request->password,
            'email_verified_at' => $user->email_verified_at ?? now(),
        ]);
        $user->save();
        $user->signOutEverywhere();

        return response()->json([
            'success' => true,
            'message' => 'Password berhasil diubah. Silakan login dengan password baru.',
        ]);
    }

    /** Case-insensitive on every DB driver (SQLite compares case-sensitively by default). */
    private function findUserByEmail(string $email): ?User
    {
        return User::whereRaw('lower(email) = ?', [Str::lower($email)])->first();
    }
}
