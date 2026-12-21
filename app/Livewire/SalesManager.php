<?php

namespace App\Livewire;

use App\Models\AccessRule;
use App\Models\AccessRuleEmail;
use App\Models\AdminAuditLog;
use App\Models\PaymentPackage;
use App\Models\User;
use App\Services\AccessRuleService;
use App\Services\AuditLogService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

/**
 * Paket penjualan, aturan akses/promo, dan penandaan alumni.
 */
class SalesManager extends Component
{
    use WithFileUploads;
    use WithPagination;

    public const COURSE_TYPES = ['android' => 'Android', 'iphone' => 'iPhone', 'premium' => 'Hardware Solution'];

    #[Url]
    public string $tab = 'packages';

    public ?string $flash = null;

    public bool $showPackageForm = false;

    #[Locked]
    public ?int $packageId = null;

    public string $name = '';

    public string $code = '';

    public string $description = '';

    public string $price = '';

    public string $originalPrice = '';

    /** @var list<string> */
    public array $courseTypes = [];

    public string $accessMode = 'forever';

    public string $accessDays = '365';

    public bool $renewalOnly = false;

    public bool $isActive = true;

    public string $sortOrder = '0';

    public bool $showRuleForm = false;

    #[Locked]
    public ?int $ruleId = null;

    public string $ruleName = '';

    public string $audience = 'all';

    public string $audienceDate = '';

    /** @var list<string> */
    public array $ruleTypes = [];

    public string $benefit = 'free';

    public string $benefitValue = '';

    public string $periodMode = 'fixed';

    public string $startsAt = '';

    public string $endsAt = '';

    public string $durationDays = '30';

    public string $durationFrom = 'registration';

    public bool $offerRenewal = false;

    public bool $ruleActive = false;

    #[Locked]
    public ?int $emailRuleId = null;

    public string $emailText = '';

    public ?TemporaryUploadedFile $emailFile = null;

    public string $confirmAllCount = '';

    /** @var array{matched: list<string>, unmatched: list<string>, invalid: list<string>}|null */
    #[Locked]
    public ?array $emailPreview = null;

    public function boot(): void
    {
        abort_unless((bool) auth()->user()?->isSuperAdmin(), 403);
    }

    public function newPackage(): void
    {
        $this->reset('packageId', 'name', 'code', 'description', 'price', 'originalPrice', 'courseTypes', 'accessMode', 'accessDays', 'renewalOnly', 'isActive', 'sortOrder', 'flash');
        $this->resetValidation();
        $this->showPackageForm = true;
    }

    public function editPackage(int $id): void
    {
        $package = PaymentPackage::findOrFail($id);
        $this->newPackage();
        $this->packageId = $package->id;
        $this->name = $package->name;
        $this->code = $package->code;
        $this->description = $package->description ?? '';
        $this->price = (string) (int) $package->price;
        $this->originalPrice = $package->original_price ? (string) (int) $package->original_price : '';
        $this->courseTypes = $package->courseTypes();
        $days = $package->access_days ?? ($package->subscription_months ? (int) round($package->subscription_months * 365 / 12) : null);
        $this->accessMode = $days ? 'days' : 'forever';
        $this->accessDays = (string) ($days ?? 365);
        $this->renewalOnly = $package->isRenewalOnly();
        $this->isActive = $package->is_active;
        $this->sortOrder = (string) $package->sort_order;
    }

    public function savePackage(): void
    {
        $this->code = $this->code !== '' ? $this->code : Str::slug($this->name);
        $this->validate([
            'name' => 'required|string|max:255',
            'code' => ['required', 'alpha_dash', 'max:100', Rule::unique('payment_packages', 'code')->ignore($this->packageId)],
            'description' => 'nullable|string|max:2000',
            'price' => 'required|integer|min:1000|max:999999999',
            'originalPrice' => 'nullable|integer|gt:price|max:999999999',
            'courseTypes' => 'required|array|min:1',
            'courseTypes.*' => Rule::in(array_keys(self::COURSE_TYPES)),
            'accessMode' => 'required|in:forever,days',
            'accessDays' => 'required_if:accessMode,days|nullable|integer|min:1|max:3650',
            'sortOrder' => 'required|integer|min:0|max:100000',
        ], [
            'originalPrice.gt' => 'Harga coret harus lebih tinggi dari harga jual.',
            'courseTypes.required' => 'Pilih minimal satu kelas.',
        ]);

        $package = $this->packageId ? PaymentPackage::findOrFail($this->packageId) : new PaymentPackage;
        $old = $package->exists ? $package->getAttributes() : null;
        $package->fill([
            'name' => $this->name,
            'code' => $this->code,
            'description' => $this->description ?: null,
            'price' => (int) $this->price,
            'original_price' => $this->originalPrice === '' ? null : (int) $this->originalPrice,
            'entitlements' => ['course_type' => array_values($this->courseTypes)],
            'type' => $this->accessMode === 'days' ? 'subscription' : 'one_time',
            'access_days' => $this->accessMode === 'days' ? (int) $this->accessDays : null,
            'subscription_months' => null,
            'metadata' => array_merge($package->metadata ?? [], ['renewal_only' => $this->renewalOnly]),
            'is_active' => $this->isActive,
            'sort_order' => (int) $this->sortOrder,
        ])->save();
        $this->audit($old ? 'package.updated' : 'package.created', $package, $old);

        $this->showPackageForm = false;
        $this->flash = 'Paket tersimpan. Harga baru berlaku untuk pembelian berikutnya.';
    }

    public function togglePackage(int $id): void
    {
        $package = PaymentPackage::findOrFail($id);
        $old = $package->getAttributes();
        $package->update(['is_active' => ! $package->is_active]);
        $this->audit('package.updated', $package, $old);
    }

    public function deletePackage(int $id): void
    {
        $package = PaymentPackage::withCount('transactions')->findOrFail($id);
        if ($package->transactions_count > 0) {
            $this->flash = 'Paket sudah punya transaksi, jadi tidak bisa dihapus. Nonaktifkan saja.';

            return;
        }
        $this->audit('package.deleted', $package, $package->getAttributes());
        $package->delete();
        $this->flash = 'Paket dihapus.';
    }

    public function newRule(): void
    {
        $this->reset('ruleId', 'ruleName', 'audience', 'audienceDate', 'ruleTypes', 'benefit', 'benefitValue', 'periodMode', 'startsAt', 'endsAt', 'durationDays', 'durationFrom', 'offerRenewal', 'ruleActive', 'flash');
        $this->resetValidation();
        $this->showRuleForm = true;
    }

    public function editRule(int $id): void
    {
        $rule = AccessRule::findOrFail($id);
        $this->newRule();
        $this->ruleId = $rule->id;
        $this->ruleName = $rule->name;
        $this->audience = $rule->audience;
        $this->audienceDate = $rule->audience_date?->format('Y-m-d') ?? '';
        $this->ruleTypes = array_values($rule->course_types ?? []);
        $this->benefit = $rule->benefit;
        $this->benefitValue = (string) ($rule->benefit_value ?? '');
        $this->periodMode = $rule->period_mode;
        $this->startsAt = $rule->starts_at?->format('Y-m-d') ?? '';
        $this->endsAt = $rule->ends_at?->format('Y-m-d') ?? '';
        $this->durationDays = (string) ($rule->duration_days ?? 30);
        $this->durationFrom = $rule->duration_from;
        $this->offerRenewal = $rule->offer_renewal;
        $this->ruleActive = $rule->is_active;
    }

    public function saveRule(): void
    {
        $this->validate([
            'ruleName' => 'required|string|max:255',
            'audience' => ['required', Rule::in(array_keys(AccessRule::AUDIENCES))],
            'audienceDate' => 'required_if:audience,registered_before|nullable|date',
            'ruleTypes.*' => Rule::in(array_keys(self::COURSE_TYPES)),
            'benefit' => ['required', Rule::in(array_keys(AccessRule::BENEFITS))],
            'benefitValue' => match ($this->benefit) {
                'percent' => 'required|integer|min:1|max:99',
                'amount' => 'required|integer|min:1000',
                default => 'nullable',
            },
            'periodMode' => 'required|in:fixed,duration',
            'startsAt' => 'nullable|date',
            'endsAt' => ['nullable', 'date', ...($this->startsAt !== '' ? ['after_or_equal:startsAt'] : [])],
            'durationDays' => 'required_if:periodMode,duration|nullable|integer|min:1|max:3650',
            'durationFrom' => 'required|in:registration,activation',
        ]);

        $rule = $this->ruleId ? AccessRule::findOrFail($this->ruleId) : new AccessRule;
        $old = $rule->exists ? $rule->getAttributes() : null;
        $fixed = $this->periodMode === 'fixed';
        $rule->fill([
            'name' => $this->ruleName,
            'audience' => $this->audience,
            'audience_date' => $this->audience === 'registered_before' ? $this->audienceDate : null,
            'course_types' => $this->ruleTypes === [] ? null : array_values($this->ruleTypes),
            'benefit' => $this->benefit,
            'benefit_value' => $this->benefit === 'free' ? null : (int) $this->benefitValue,
            'period_mode' => $this->periodMode,
            'starts_at' => $this->startsAt === '' ? null : $this->startsAt.' 00:00:00',
            'ends_at' => $fixed && $this->endsAt !== '' ? $this->endsAt.' 23:59:59' : null,
            'duration_days' => $fixed ? null : (int) $this->durationDays,
            'duration_from' => $this->durationFrom,
            'offer_renewal' => $this->offerRenewal,
            'is_active' => $this->ruleActive,
            'activated_at' => $this->ruleActive ? ($rule->activated_at ?? now()) : $rule->activated_at,
        ])->save();
        $this->audit($old ? 'access_rule.updated' : 'access_rule.created', $rule, $old);

        $this->showRuleForm = false;
        $this->flash = 'Aturan tersimpan.';
    }

    public function toggleRule(int $id): void
    {
        $rule = AccessRule::findOrFail($id);
        $old = $rule->getAttributes();
        $active = ! $rule->is_active;
        $rule->update(['is_active' => $active, 'activated_at' => $active ? ($rule->activated_at ?? now()) : $rule->activated_at]);
        $this->audit('access_rule.updated', $rule, $old);
    }

    public function deleteRule(int $id): void
    {
        $rule = AccessRule::findOrFail($id);
        $this->audit('access_rule.deleted', $rule, $rule->getAttributes());
        $rule->emails()->delete();
        $rule->delete();
        $this->reset('emailRuleId', 'emailText', 'emailFile', 'emailPreview');
        $this->flash = 'Aturan dihapus.';
    }

    public function manageEmails(int $id): void
    {
        $this->reset('emailText', 'emailFile', 'emailPreview', 'flash');
        $this->resetPage('emailPage');
        $this->emailRuleId = AccessRule::where('audience', 'emails')->findOrFail($id)->id;
    }

    public function closeEmails(): void
    {
        $this->reset('emailRuleId', 'emailText', 'emailFile', 'emailPreview');
    }

    public function previewEmails(): void
    {
        $this->validate(['emailFile' => 'nullable|file|mimes:csv,txt|max:1024', 'emailText' => 'nullable|string|max:200000']);
        $source = $this->emailText;
        if ($this->emailFile) {
            $source .= "\n".file_get_contents($this->emailFile->getRealPath());
        }

        $valid = [];
        $invalid = [];
        foreach (preg_split('/[\s,;]+/', str_replace(["\xEF\xBB\xBF", '"'], ['', ' '], $source), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $token) {
            $email = mb_strtolower($token);
            if (Validator::make(['email' => $email], ['email' => 'required|email:filter|max:255'])->passes()) {
                $valid[$email] = true;
            } elseif (str_contains($email, '@')) {
                $invalid[$email] = true;
            }
        }
        $valid = array_keys($valid);
        if ($valid === []) {
            $this->addError('emailText', 'Tidak ada alamat email yang valid.');
            $this->emailPreview = null;

            return;
        }

        $matched = collect($valid)->chunk(500)
            ->flatMap(fn ($chunk) => User::whereIn('email', $chunk->all())->pluck('email'))
            ->map(fn ($email) => mb_strtolower($email))->all();
        $this->emailPreview = [
            'matched' => array_values(array_intersect($valid, $matched)),
            'unmatched' => array_values(array_diff($valid, $matched)),
            'invalid' => array_keys($invalid),
        ];
    }

    public function applyEmails(): void
    {
        $rule = AccessRule::where('audience', 'emails')->findOrFail($this->emailRuleId);
        if (! $this->emailPreview) {
            return;
        }
        $rows = array_map(fn (string $email) => ['access_rule_id' => $rule->id, 'email' => $email, 'created_at' => now()],
            [...$this->emailPreview['matched'], ...$this->emailPreview['unmatched']]);
        $added = 0;
        foreach (array_chunk($rows, 500) as $chunk) {
            $added += $rule->emails()->getQuery()->insertOrIgnore($chunk);
        }
        $this->audit('access_rule.emails_added', $rule, null);
        $this->reset('emailText', 'emailFile', 'emailPreview');
        $this->flash = "{$added} email ditambahkan ke aturan \"{$rule->name}\".";
    }

    public function removeEmail(int $id): void
    {
        $rule = AccessRule::findOrFail($this->emailRuleId);
        $rule->emails()->whereKey($id)->delete();
        $this->audit('access_rule.email_removed', $rule, null);
    }

    public function confirmAccount(int $userId): void
    {
        $this->confirm($this->unconfirmed(AccessRule::findOrFail($this->emailRuleId))->filter(fn (AccessRuleEmail $row) => (int) $row->getAttribute('user_id') === $userId));
    }

    /**
     * Confirms exactly the accounts the admin saw on the page, and only when the admin also typed how many they are.
     *
     * @param  list<int|string>  $shownIds  ids of the unconfirmed accounts shown when the page was rendered
     */
    public function confirmAllAccounts(array $shownIds = []): void
    {
        $this->resetErrorBag('confirmAllCount');
        $rows = $this->unconfirmed(AccessRule::findOrFail($this->emailRuleId));
        $current = $rows->map(fn (AccessRuleEmail $row) => (int) $row->getAttribute('user_id'))->sort()->values()->all();
        $shown = collect($shownIds)->map(fn ($id) => (int) $id)->sort()->values()->all();
        if ($current !== $shown) {
            $this->confirmAllCount = '';
            $this->addError('confirmAllCount', 'Daftar akun berubah, atau tidak semua akun tampil di halaman ini. Periksa daftarnya lagi, lalu ketik ulang jumlahnya.');

            return;
        }
        if ($this->confirmAllCount !== (string) count($shown)) {
            $this->addError('confirmAllCount', 'Ketik jumlah akun yang tampil dan sudah Anda periksa: '.count($shown).'.');

            return;
        }
        $this->confirm($rows);
        $this->confirmAllCount = '';
    }

    public function render(): View
    {
        $emailRule = $this->emailRuleId ? AccessRule::withCount('emails')->find($this->emailRuleId) : null;

        return view('livewire.sales-manager', [
            'packages' => PaymentPackage::withCount('transactions')->orderBy('sort_order')->orderBy('id')->get(),
            'rules' => AccessRule::withCount('emails')->orderByDesc('is_active')->orderByDesc('id')->get(),
            'emailRule' => $emailRule,
            'emails' => $emails = $emailRule ? $this->emailList($emailRule) : null,
            'shownUnconfirmedIds' => $emails ? $this->shownUnconfirmedIds($emails) : [],
            'unconfirmedCount' => $emailRule ? $this->unconfirmed($emailRule)->count() : 0,
            'typeLabels' => self::COURSE_TYPES,
        ]);
    }

    /**
     * Rows of the rule whose account has neither a proven address nor this admin's recognition. The join narrows the
     * search; the address is compared again in PHP, because a collation that ignores accents matches look-alikes.
     *
     * @return Collection<int, AccessRuleEmail> each row with the user_id of its account
     */
    private function unconfirmed(AccessRule $rule): Collection
    {
        return $rule->emails()->join('users', fn ($join) => $join->on(DB::raw('lower(trim(users.email))'), '=', 'access_rule_emails.email')->whereNull('users.deleted_at'))
            ->whereNull('users.email_verified_at')
            ->where(fn ($query) => $query->whereNull('access_rule_emails.confirmed_user_id')->orWhereColumn('access_rule_emails.confirmed_user_id', '!=', 'users.id'))
            ->select('access_rule_emails.*', 'users.id as user_id', 'users.email as user_email')
            ->get()
            ->filter(fn (AccessRuleEmail $row) => AccessRuleService::normalisedEmail($row->getAttribute('user_email')) === $row->email)
            ->values();
    }

    /**
     * Addresses with their account, those that need a decision first.
     *
     * @return LengthAwarePaginator<int, AccessRuleEmail>
     */
    private function emailList(AccessRule $rule): LengthAwarePaginator
    {
        return $rule->emails()
            ->leftJoin('users', fn ($join) => $join->on(DB::raw('lower(trim(users.email))'), '=', 'access_rule_emails.email')->whereNull('users.deleted_at'))
            ->select('access_rule_emails.*', 'users.id as user_id', 'users.email as user_email', 'users.name as user_name', 'users.phone as user_phone', 'users.created_at as registered_at', 'users.email_verified_at')
            ->orderByRaw('case when access_rule_emails.google_conflict_at is not null then 0 when users.id is not null and users.email_verified_at is null and (access_rule_emails.confirmed_user_id is null or access_rule_emails.confirmed_user_id <> users.id) then 1 else 2 end')
            ->orderByDesc('access_rule_emails.id')
            ->paginate(50, pageName: 'emailPage');
    }

    /**
     * @param  LengthAwarePaginator<int, AccessRuleEmail>  $page
     * @return list<int>
     */
    private function shownUnconfirmedIds(LengthAwarePaginator $page): array
    {
        return array_values(collect($page->items())
            ->filter(fn (AccessRuleEmail $row) => $row->getAttribute('user_id') !== null && $row->getAttribute('email_verified_at') === null
                && AccessRuleService::normalisedEmail($row->getAttribute('user_email')) === $row->email
                && (int) $row->confirmed_user_id !== (int) $row->getAttribute('user_id'))
            ->map(fn (AccessRuleEmail $row) => (int) $row->getAttribute('user_id'))
            ->all());
    }

    /** @param Collection<int, AccessRuleEmail> $rows rows of unconfirmed(), each with the user_id of its account */
    private function confirm(Collection $rows): void
    {
        $now = now();
        DB::transaction(function () use ($rows, $now) {
            foreach ($rows as $row) {
                AccessRuleEmail::whereKey($row->id)->update(['confirmed_user_id' => $row->getAttribute('user_id'), 'confirmed_by' => auth()->id(), 'confirmed_at' => $now]);
                AdminAuditLog::create([
                    'action' => 'alumni.account_confirmed',
                    'actor_type' => User::class,
                    'actor_id' => auth()->id(),
                    'target_type' => User::class,
                    'target_id' => $row->getAttribute('user_id'),
                    'before_state' => null,
                    'after_state' => ['access_rule_id' => $this->emailRuleId, 'access_rule_email_id' => $row->id, 'confirmed_at' => $now->toIso8601String()],
                    'reason' => 'Admin mengenali pemilik akun; alamat email belum terbukti',
                    'ip_address' => request()->ip(),
                    'user_agent' => substr((string) request()->userAgent(), 0, 255),
                ]);
            }
        });
        $this->flash = "{$rows->count()} akun dikonfirmasi.";
    }

    /**
     * @param  array<string, mixed>|null  $old
     */
    private function audit(string $action, PaymentPackage|AccessRule $model, ?array $old): void
    {
        app(AuditLogService::class)->log('admin', auth()->user()?->id, $action, $model, null, $old, $model->getAttributes());
    }
}
