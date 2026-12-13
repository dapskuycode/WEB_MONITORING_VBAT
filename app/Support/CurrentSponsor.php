<?php

namespace App\Support;

use App\Models\Sponsor;
use App\Models\User;

/**
 * Satu-satunya cara portal sponsor menentukan sponsor yang sedang dikelola (BUG-007).
 * Tidak pernah memakai Sponsor::first() atau pencarian nama sebagai fallback.
 */
final class CurrentSponsor
{
    public static function resolve(?User $user, int|string|null $requestedSponsorId = null): ?Sponsor
    {
        if ($user?->isSponsor()) {
            return $user->sponsor;
        }

        if ($user?->isSuperAdmin() && is_numeric($requestedSponsorId)) {
            return Sponsor::find((int) $requestedSponsorId);
        }

        return null;
    }
}
