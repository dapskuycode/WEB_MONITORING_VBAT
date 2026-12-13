<?php

namespace App\Policies;

use App\Models\Sponsor;
use App\Models\User;

class SponsorPolicy
{
    /** Tier, frequency and ownership fields only an admin may set. */
    public const ADMIN_ONLY_FIELDS = ['user_id', 'slug', 'tier_slug', 'weight', 'is_active', 'start_date', 'end_date'];

    public function create(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function update(User $user, Sponsor $sponsor): bool
    {
        return $user->isSuperAdmin() || ($user->isSponsor() && $sponsor->user_id === $user->id);
    }

    public function delete(User $user, Sponsor $sponsor): bool
    {
        return $user->isSuperAdmin();
    }

    /** Logo and co-branding uploads. */
    public function uploadMedia(User $user, Sponsor $sponsor): bool
    {
        return $this->update($user, $sponsor);
    }
}
