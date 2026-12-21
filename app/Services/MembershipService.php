<?php

namespace App\Services;

use App\Models\Membership;
use App\Models\User;
use Illuminate\Support\Str;

class MembershipService
{
    public static function createFromPurchase(User $user, array $purchaseData): Membership
    {
        // One card per user: a timed or inactive card becomes permanent and keeps its number.
        $existing = $user->membership;
        if ($existing) {
            $existing->update(['status' => 'active', 'expires_at' => null]);

            return $existing;
        }

        $kta = Membership::create([
            'user_id' => $user->id,
            'membership_number' => Membership::generateMembershipNumber(),
            'status' => 'active',
            'issued_at' => now(),
            'expires_at' => null, // Permanent per D-013
            'purchase_type' => $purchaseData['purchase_type'] ?? ($purchaseData['tier'] ?? 'Android'),
        ]);

        return $kta;
    }

    private static function generateKTANumber(): string
    {
        // Format: KTA-YYYY-RANDOM-CHECKSUM
        $year = now()->year;
        $random = Str::random(6);
        $base = "KTA-{$year}-{$random}";
        $checksum = substr(md5($base), 0, 2);

        return "{$base}-{$checksum}";
    }

    public static function isMembershipValid(User $user): bool
    {
        $membership = $user->membership;

        if (! $membership) {
            return false;
        }

        return $membership->status === 'active' &&
            ($membership->expires_at === null || $membership->expires_at->isFuture());
    }
}
