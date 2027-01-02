<?php

namespace App\Services;

use App\Models\AdminAuditLog;
use App\Models\AlumniShop;
use App\Models\Sponsor;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class AccountDeletionService
{
    public function isLastSuperAdmin(User $user): bool
    {
        return $user->isSuperAdmin() && User::where('role', 'super_admin')->count() <= 1;
    }

    /**
     * Delete an account at its owner's request. The row stays, without personal data, because payment
     * transactions and issued certificates point to it. This cannot be undone.
     */
    public function deleteOwnAccount(User $user): void
    {
        DB::transaction(function () use ($user) {
            AdminAuditLog::create([
                'action' => 'account.self_deleted',
                'actor_type' => User::class,
                'actor_id' => $user->id,
                'target_type' => User::class,
                'target_id' => $user->id,
                'before_state' => ['role' => $user->role],
                'after_state' => ['deleted' => true],
                'reason' => 'User requested self-service account deletion',
                'ip_address' => request()->ip(),
                'user_agent' => substr((string) request()->userAgent(), 0, 255),
            ]);

            $this->erase($user);
            $user->delete();
        });
    }

    /** Remove the personal data and keep the row. Also for an account that is already deleted. This cannot be undone. */
    public function erase(User $user): void
    {
        DB::transaction(function () use ($user) {
            $this->eraseRelatedData($user);

            $photo = User::withTrashed()->whereKey($user->id)->lockForUpdate()->value('avatar_url');
            DB::afterCommit(fn () => app(AvatarService::class)->deleteFile($photo));

            $user->forceFill([
                ...array_fill_keys([
                    'email_verified_at', 'two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at', 'remember_token',
                    'birth_date', 'gender', 'province_id', 'city_id', 'district', 'village', 'phone', 'whatsapp', 'address',
                    'instagram', 'facebook', 'tiktok', 'youtube', 'avatar_url', 'notification_preferences',
                ], null),
                'name' => 'Akun Terhapus',
                'email' => $this->erasedEmail($user),
                'password' => Str::random(40),
                'profile_completed' => false,
                'anonymized_at' => now(),
            ])->save();
        });
    }

    public function isErased(User $user): bool
    {
        return $user->email === $this->erasedEmail($user);
    }

    private function erasedEmail(User $user): string
    {
        return "deleted-{$user->id}@invalid";
    }

    private function eraseRelatedData(User $user): void
    {
        $user->tokens()->delete();
        $user->passkeys()->delete();
        $user->oauthProviders()->delete();
        AlumniShop::where('user_id', $user->id)->delete();
        // The alumni list is the admin's data and stays: whoever deletes an account need not own its address. The admin removes an address on request.
        DB::table('sessions')->where('user_id', $user->id)->delete();
        DB::table('password_reset_tokens')->where('email', $user->email)->delete();
        DB::table('password_reset_codes')->where('email', $user->email)->delete();

        if (Schema::hasTable('lms_offline_licenses')) {
            DB::table('lms_offline_licenses')
                ->where('user_id', $user->id)
                ->where('status', 'active')
                ->update(['status' => 'revoked', 'revoked_at' => now(), 'revoke_reason' => 'account_deleted']);
        }
        DB::table('lms_offline_devices')->where('user_id', $user->id)->delete();
        if (Schema::hasTable('lms_device_push_tokens')) {
            DB::table('lms_device_push_tokens')
                ->where('user_id', $user->id)
                ->delete();
        }
        DB::table('lms_notification_dispatches')->where('user_id', $user->id)->update(['device_tokens' => null]);

        foreach (AdminAuditLog::where('target_type', User::class)->where('target_id', $user->id)->get() as $log) {
            foreach (['before_state', 'after_state'] as $state) {
                if (is_array($log->{$state})) {
                    $log->{$state} = Arr::except($log->{$state}, ['name', 'email', 'phone']);
                }
            }
            $log->save();
        }

        // A sponsor profile is company data: only contact details identical to the user's own are personal.
        $own = array_map(mb_strtolower(...), array_filter([$user->email, $user->phone, $user->whatsapp, $user->address]));
        foreach (Sponsor::withTrashed()->where('user_id', $user->id)->get() as $sponsor) {
            foreach (['contact_email', 'phone', 'whatsapp', 'address'] as $column) {
                if (in_array(mb_strtolower((string) $sponsor->{$column}), $own, true)) {
                    $sponsor->{$column} = null;
                }
            }
            $sponsor->saveQuietly();
        }
    }
}
