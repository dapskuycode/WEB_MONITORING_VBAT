<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, PasskeyAuthenticatable, SoftDeletes, TwoFactorAuthenticatable;

    public const ROLES = [
        'student',
        'technician',
        'instructor',
        'sponsor',
        'super_admin',
    ];

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'birth_date',
        'gender',
        'province_id',
        'city_id',
        'district',
        'village',
        'phone',
        'whatsapp',
        'address',
        'instagram',
        'facebook',
        'tiktok',
        'youtube',
        'avatar_url',
        'notification_preferences',
        'anonymized_at',
        'profile_completed',
    ];

    protected $hidden = [
        'password',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'remember_token',
    ];

    protected static function booted(): void
    {
        // A verified address proves who owns the mailbox (alumni access depends on it), so a new address starts unverified.
        static::updating(function (User $user) {
            if (mb_strtolower((string) $user->email) !== mb_strtolower((string) $user->getOriginal('email'))) {
                $user->email_verified_at = null;
                AccessRuleEmail::where('confirmed_user_id', $user->id)->update(['confirmed_user_id' => null, 'confirmed_by' => null, 'confirmed_at' => null]);
            }
        });
    }

    /** Documents saved on a phone stop opening there; the owner can save them again after signing in. */
    public function revokeOfflineLicenses(): void
    {
        DB::table('lms_offline_licenses')->where('user_id', $this->id)->where('status', 'active')
            ->update(['status' => 'revoked', 'revoked_at' => now(), 'revoke_reason' => 'admin_revoked']);
    }

    /**
     * After a password is set: every other device signs in again, and a reset code or link sent earlier can no longer undo it.
     * Called by each path that sets a password, not by a model event, because a login also rewrites the hash when it rehashes.
     */
    public function signOutEverywhere(?string $keepSessionId = null): void
    {
        $this->tokens()->delete();
        DB::table('sessions')->where('user_id', $this->id)->when($keepSessionId, fn ($query) => $query->where('id', '!=', $keepSessionId))->delete();
        DB::table('password_reset_codes')->where('email', $this->email)->delete();
        DB::table('password_reset_tokens')->where('email', $this->email)->delete();
        // A phone of an earlier holder must stop receiving this account's messages.
        DB::table('lms_device_push_tokens')->where('user_id', $this->id)->delete();
        $this->revokeOfflineLicenses();
        $fill = ['remember_token' => Str::random(60)];
        if (! $this->isStaff()) {
            // App users cannot add these on the web any more; whatever exists came from before and may not be the owner's.
            // Staff keep them: an admin manages those accounts, and two-factor protects the panel.
            $this->passkeys()->delete();
            $fill += ['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null];
        }
        $this->forceFill($fill)->saveQuietly();
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'birth_date' => 'date',
            'notification_preferences' => 'array',
            'anonymized_at' => 'datetime',
            'profile_completed' => 'boolean',
        ];
    }

    public function initials(): string
    {
        $initials = Str::initials($this->name, true);

        return Str::length($initials) > 1
            ? Str::substr($initials, 0, 1).Str::substr($initials, -1)
            : $initials;
    }

    /**
     * The notification switches of the app. Promotions are opt-in.
     *
     * @return array{reminder: bool, transaction: bool, forum: bool, promo: bool}
     */
    public function notificationPreferences(): array
    {
        $saved = $this->notification_preferences ?? [];

        return [
            'reminder' => (bool) ($saved['reminder'] ?? true),
            'transaction' => (bool) ($saved['transaction'] ?? true),
            'forum' => (bool) ($saved['forum'] ?? true),
            'promo' => (bool) ($saved['promo'] ?? false),
        ];
    }

    /** Public address of the profile photo; the column holds a path on the public disk or a full address. */
    public function avatarUrl(): ?string
    {
        return $this->avatar_url === null || str_starts_with($this->avatar_url, 'http') ? $this->avatar_url : asset('storage/'.$this->avatar_url);
    }

    /** Roles that work in the web panel; the others (students, technicians) use the app. */
    public const STAFF_ROLES = ['super_admin', 'instructor', 'sponsor'];

    public function isStaff(): bool
    {
        return in_array($this->role, self::STAFF_ROLES, true);
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === 'super_admin';
    }

    public function isSponsor(): bool
    {
        return $this->role === 'sponsor';
    }

    public function isTechnician(): bool
    {
        return $this->role === 'technician';
    }

    public function isTeknisi(): bool
    {
        return $this->isTechnician();
    }

    public function isInstructor(): bool
    {
        return $this->role === 'instructor';
    }

    public function isLmsManager(): bool
    {
        return $this->isSuperAdmin() || $this->isInstructor();
    }

    /**
     * @return BelongsToMany<Course, $this>
     */
    public function assignedCourses(): BelongsToMany
    {
        return $this->belongsToMany(Course::class, 'lms_course_instructors', 'user_id', 'course_id')
            ->withPivot('assigned_by')
            ->withTimestamps();
    }

    /**
     * @return list<int>
     */
    public function managedCourseIds(): array
    {
        if ($this->isSuperAdmin()) {
            return Course::query()->pluck('id')->map(fn ($id) => (int) $id)->all();
        }
        if (! $this->isInstructor()) {
            return [];
        }
        $primary = Course::query()->where('instructor_id', $this->id)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $co = DB::table('lms_course_instructors')->where('user_id', $this->id)->pluck('course_id')->map(fn ($id) => (int) $id)->all();

        return array_values(array_unique(array_merge($primary, $co)));
    }

    public function canManageCourse(Course|int|null $course): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }
        if (! $this->isInstructor() || $course === null) {
            return false;
        }
        $courseId = $course instanceof Course ? (int) $course->id : (int) $course;
        if ($course instanceof Course && (int) $course->instructor_id === (int) $this->id) {
            return true;
        }

        return Course::query()->whereKey($courseId)->where('instructor_id', $this->id)->exists()
            || DB::table('lms_course_instructors')->where('course_id', $courseId)->where('user_id', $this->id)->exists();
    }

    /**
     * @return HasOne<Sponsor, $this>
     */
    public function sponsor(): HasOne
    {
        return $this->hasOne(Sponsor::class);
    }

    /**
     * @return BelongsTo<Province, $this>
     */
    public function province(): BelongsTo
    {
        return $this->belongsTo(Province::class);
    }

    /**
     * @return BelongsTo<City, $this>
     */
    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    /**
     * @return HasMany<UserWishlist, $this>
     */
    public function wishlists(): HasMany
    {
        return $this->hasMany(UserWishlist::class);
    }

    /**
     * @return HasMany<Entitlement, $this>
     */
    public function entitlements(): HasMany
    {
        return $this->hasMany(Entitlement::class);
    }

    /**
     * @return HasMany<OAuthProvider, $this>
     */
    public function oauthProviders(): HasMany
    {
        return $this->hasMany(OAuthProvider::class);
    }

    /**
     * @return HasOne<Membership, $this>
     */
    public function membership(): HasOne
    {
        return $this->hasOne(Membership::class);
    }

    /**
     * @return HasMany<Certificate, $this>
     */
    public function certificates(): HasMany
    {
        return $this->hasMany(Certificate::class);
    }

    /**
     * @return HasMany<Achievement, $this>
     */
    public function achievements(): HasMany
    {
        return $this->hasMany(Achievement::class);
    }

    /**
     * @return HasMany<Streak, $this>
     */
    public function streaks(): HasMany
    {
        return $this->hasMany(Streak::class);
    }

    public function getAgeAttribute(): ?int
    {
        return $this->birth_date ? Carbon::parse($this->birth_date)->age : null;
    }

    public function isProfileComplete(): bool
    {
        return ! empty($this->name)
            && ! empty($this->birth_date)
            && ! empty($this->gender)
            && ! empty($this->phone)
            && ! empty($this->whatsapp)
            && ! empty($this->address)
            && ! empty($this->province_id)
            && ! empty($this->city_id);
    }
}
