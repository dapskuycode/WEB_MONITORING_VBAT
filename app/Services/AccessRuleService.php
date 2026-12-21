<?php

namespace App\Services;

use App\Models\AccessRule;
use App\Models\PaymentPackage;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;

class AccessRuleService
{
    /** Harga terendah setelah potongan, batas bawah transaksi gateway. */
    public const MINIMUM_PRICE = 1000;

    /**
     * Aturan akses gratis yang sedang berlaku dan paling lama masa aksesnya.
     *
     * @return array{rule: AccessRule, expires_at: ?CarbonInterface}|null
     */
    public function freeAccess(User $user, string $type): ?array
    {
        $best = null;
        foreach ($this->rulesFor($user, $type, ['free']) as $rule) {
            [$start, $end] = $this->window($rule, $user);
            if (! $this->isOpen($start, $end)) {
                continue;
            }
            if ($best === null || $end === null || ($best['expires_at'] !== null && $end->greaterThan($best['expires_at']))) {
                $best = ['rule' => $rule, 'expires_at' => $end];
            }
        }

        return $best;
    }

    /** Akses gratis dari aturan sudah habis dan admin meminta paket perpanjangan ditawarkan. */
    public function renewalDue(User $user, string $type): ?CarbonInterface
    {
        return collect($this->freeEnds($user, $type, renewable: true))->filter(fn (?CarbonInterface $end) => $end !== null && $end->lessThanOrEqualTo(now()))->max();
    }

    /** Alamatnya cocok dengan aturan, tetapi belum terverifikasi: hanya itu yang menahan aksesnya. */
    public function awaitsVerification(User $user, string $type): bool
    {
        if ($user->email_verified_at !== null) {
            return false;
        }
        $verified = (clone $user)->forceFill(['email_verified_at' => now()]); // never saved

        return $this->freeAccess($verified, $type) !== null || $this->renewalDue($verified, $type) !== null;
    }

    /** Pernah atau sedang mendapat akses gratis untuk tipe ini. */
    public function hasStarted(User $user, string $type): bool
    {
        return $this->rulesFor($user, $type, ['free'])->contains(function (AccessRule $rule) use ($user) {
            [$start] = $this->window($rule, $user);

            return $start === null || $start->lessThanOrEqualTo(now());
        });
    }

    /** Akses gratisnya, sedang berjalan atau sudah habis, boleh dilanjutkan dengan paket perpanjangan. */
    public function renewalEligible(User $user, string $type): bool
    {
        return $this->freeEnds($user, $type, renewable: true) !== [];
    }

    /**
     * Akhir masa gratis dari setiap aturan yang pernah dinikmati pengguna ini, atau hanya dari aturan yang menawarkan perpanjangan.
     * Aturan yang pernah aktif tetap dihitung setelah dimatikan; masa gratisnya berakhir paling lambat saat itu.
     *
     * @return list<?CarbonInterface> null berarti tanpa batas akhir
     */
    public function freeEnds(User $user, string $type, bool $renewable = false): array
    {
        $ends = [];
        $rules = $this->rulesFor($user, $type, ['free'], includeSwitchedOff: true);
        foreach ($renewable ? $rules->where('offer_renewal', true) : $rules as $rule) {
            [$start, $end] = $this->window($rule, $user);
            $off = $rule->is_active ? null : ($rule->deactivated_at ?? $rule->updated_at);
            if ($off !== null && ($end === null || $end->greaterThan($off))) {
                $end = $off;
            }
            // Someone who registered after the promo never used it. An address on the list stays an alumnus.
            if ($rule->audience !== 'emails' && $user->created_at !== null && ($start === null || $user->created_at->greaterThan($start))) {
                $start = $user->created_at;
            }
            if ($start === null || ($start->lessThanOrEqualTo(now()) && ($end === null || $end->greaterThan($start)))) {
                $ends[] = $end;
            }
        }

        return $ends;
    }

    /**
     * Harga paling menguntungkan bagi pengguna. Diskon hanya berlaku jika aturan mencakup seluruh isi paket.
     *
     * @return array{price: int, rule: ?AccessRule}
     */
    public function bestPrice(User $user, PaymentPackage $package): array
    {
        $base = (int) $package->price;
        $best = ['price' => $base, 'rule' => null];
        $types = $package->courseTypes();
        if ($types === []) {
            return $best;
        }

        foreach ($this->rulesFor($user, $types[0], ['percent', 'amount']) as $rule) {
            [$start, $end] = $this->window($rule, $user);
            if (! $this->isOpen($start, $end) || array_filter($types, fn ($type) => ! $rule->covers($type)) !== []) {
                continue;
            }
            $price = $rule->benefit === 'percent'
                ? (int) round($base * (100 - $rule->benefit_value) / 100)
                : $base - $rule->benefit_value;
            $price = min($base, max(self::MINIMUM_PRICE, $price));
            if ($price < $best['price']) {
                $best = ['price' => $price, 'rule' => $rule];
            }
        }

        return $best;
    }

    /**
     * @param  list<string>  $benefits
     * @return Collection<int, AccessRule>
     */
    private function rulesFor(User $user, string $type, array $benefits, bool $includeSwitchedOff = false): Collection
    {
        return AccessRule::whereIn('benefit', $benefits)
            ->where(fn ($query) => $query->where('is_active', true)->when($includeSwitchedOff, fn ($query) => $query->orWhereNotNull('activated_at')))
            ->get()
            ->filter(fn (AccessRule $rule) => $rule->covers($type) && $this->matchesAudience($rule, $user))
            ->values();
    }

    /** The form an alumni list stores: trimmed and lowercase. */
    public static function normalisedEmail(?string $email): string
    {
        return mb_strtolower(trim((string) $email));
    }

    private function matchesAudience(AccessRule $rule, User $user): bool
    {
        return match ($rule->audience) {
            'all' => true,
            'new_users' => $user->created_at !== null
                && $user->created_at->greaterThanOrEqualTo($rule->starts_at ?? $rule->activated_at ?? $rule->created_at),
            'registered_before' => $user->created_at !== null && $rule->audience_date !== null
                && $user->created_at->lessThan($rule->audience_date->copy()->startOfDay()),
            // Anyone can register someone else's address: it counts once the mailbox is proven, or an admin recognised exactly this account.
            // Compared again in PHP: a database collation that ignores accents would match a look-alike address.
            'emails' => $rule->emails()->where('email', $address = self::normalisedEmail($user->email))
                ->when($user->email_verified_at === null, fn ($query) => $query->where('confirmed_user_id', $user->id))
                ->pluck('email')->contains(fn (string $listed) => $listed === $address),
            default => false,
        };
    }

    /**
     * @return array{0: ?CarbonInterface, 1: ?CarbonInterface}
     */
    private function window(AccessRule $rule, User $user): array
    {
        if ($rule->period_mode !== 'duration') {
            return [$rule->starts_at, $rule->ends_at];
        }

        $start = $user->created_at ?? now();
        if ($rule->duration_from === 'activation') {
            $added = $rule->audience === 'emails'
                ? $rule->emails()->where('email', mb_strtolower($user->email))->first()?->created_at
                : null;
            foreach ([$rule->activated_at, $added] as $moment) {
                if ($moment !== null && $moment->greaterThan($start)) {
                    $start = $moment;
                }
            }
        }

        if ($rule->starts_at !== null && $rule->starts_at->greaterThan($start)) {
            $start = $rule->starts_at;
        }

        return [$start, $start->copy()->addDays((int) $rule->duration_days)];
    }

    private function isOpen(?CarbonInterface $start, ?CarbonInterface $end): bool
    {
        return ($start === null || $start->lessThanOrEqualTo(now())) && ($end === null || $end->greaterThan(now()));
    }
}
