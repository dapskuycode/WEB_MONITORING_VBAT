@php
    $card = 'bg-white dark:bg-zinc-900 rounded-[12px] border border-slate-200/80 dark:border-zinc-800 shadow-sm p-6';
    $input = 'w-full rounded-lg border border-slate-200 dark:border-zinc-700 bg-white dark:bg-zinc-800 px-3 py-2 text-sm focus:outline-none focus:border-[#1a68f0]';
    $primary = 'inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-[#1a68f0] hover:bg-blue-700 text-white text-sm font-semibold';
    $secondary = 'inline-flex items-center gap-2 px-4 py-2 rounded-xl border border-slate-300 dark:border-zinc-700 text-sm font-semibold hover:bg-slate-50 dark:hover:bg-zinc-800';
    $link = 'text-[#1a68f0] font-semibold hover:underline';
    $head = 'text-left text-[11px] uppercase tracking-wider text-slate-500 dark:text-zinc-400 border-b border-slate-200 dark:border-zinc-800';
    $muted = 'text-xs text-slate-500 dark:text-zinc-400';
@endphp
<div class="space-y-6 text-[#212121] dark:text-zinc-100">
    <div class="flex flex-wrap gap-2">
        <button type="button" wire:click="$set('tab', 'packages')" class="{{ $tab === 'packages' ? $primary : $secondary }}">Paket &amp; Harga</button>
        <button type="button" wire:click="$set('tab', 'rules')" class="{{ $tab === 'rules' ? $primary : $secondary }}">Aturan Akses &amp; Promo</button>
    </div>

    @if($flash)
        <div role="status" class="rounded-lg border border-emerald-200 bg-emerald-50 text-emerald-700 px-4 py-3 text-sm font-semibold">{{ $flash }}</div>
    @endif

    @if($errors->any())
        <div role="alert" class="rounded-lg border border-red-200 bg-red-50 text-red-700 px-4 py-3 text-sm">
            @foreach($errors->all() as $message)<p>{{ $message }}</p>@endforeach
        </div>
    @endif

    @if($tab === 'packages')
        @if($showPackageForm)
            <form wire:submit="savePackage" class="{{ $card }} space-y-4">
                <h2 class="text-base font-bold">{{ $packageId ? 'Ubah paket' : 'Paket baru' }}</h2>
                <div class="grid md:grid-cols-2 gap-4">
                    <label class="block text-sm"><span class="block font-semibold mb-1">Nama tampil</span><input type="text" wire:model="name" class="{{ $input }}"></label>
                    <label class="block text-sm"><span class="block font-semibold mb-1">Kode</span><input type="text" wire:model="code" class="{{ $input }}"><span class="{{ $muted }}">Kosongkan agar dibuat dari nama.</span></label>
                    <label class="block text-sm"><span class="block font-semibold mb-1">Harga (Rp)</span><input type="number" min="1000" wire:model="price" class="{{ $input }}"></label>
                    <label class="block text-sm"><span class="block font-semibold mb-1">Harga coret (opsional)</span><input type="number" min="0" wire:model="originalPrice" class="{{ $input }}"></label>
                    <label class="block text-sm"><span class="block font-semibold mb-1">Masa akses</span>
                        <select wire:model.live="accessMode" class="{{ $input }}"><option value="forever">Selamanya</option><option value="days">Dibatasi hari</option></select>
                    </label>
                    @if($accessMode === 'days')
                        <label class="block text-sm"><span class="block font-semibold mb-1">Jumlah hari</span><input type="number" min="1" wire:model="accessDays" class="{{ $input }}"></label>
                    @endif
                    <label class="block text-sm"><span class="block font-semibold mb-1">Urutan tampil</span><input type="number" min="0" wire:model="sortOrder" class="{{ $input }}"></label>
                </div>
                <label class="block text-sm"><span class="block font-semibold mb-1">Deskripsi</span><textarea wire:model="description" rows="2" class="{{ $input }}"></textarea></label>
                <fieldset class="text-sm">
                    <legend class="font-semibold mb-1">Kelas di dalam paket</legend>
                    <div class="flex flex-wrap gap-4">
                        @foreach($typeLabels as $value => $label)
                            <label class="inline-flex items-center gap-2"><input type="checkbox" wire:model="courseTypes" value="{{ $value }}"> {{ $label }}</label>
                        @endforeach
                    </div>
                </fieldset>
                <div class="flex flex-wrap gap-4 text-sm">
                    <label class="inline-flex items-center gap-2"><input type="checkbox" wire:model="isActive"> Aktif (bisa dibeli)</label>
                    <label class="inline-flex items-center gap-2"><input type="checkbox" wire:model="renewalOnly"> Khusus perpanjangan (hanya yang pernah punya akses)</label>
                </div>
                <div class="flex gap-2">
                    <button type="submit" class="{{ $primary }}">Simpan paket</button>
                    <button type="button" wire:click="$set('showPackageForm', false)" class="{{ $secondary }}">Batal</button>
                </div>
            </form>
        @endif

        <div class="{{ $card }} space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <p class="text-sm text-slate-500 dark:text-zinc-400">Perubahan harga hanya berlaku untuk pembelian berikutnya.</p>
                <button type="button" wire:click="newPackage" class="{{ $primary }}"><i class="fas fa-plus"></i> Paket Baru</button>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead><tr class="{{ $head }}"><th class="py-3 pr-4 font-semibold">Paket</th><th class="py-3 pr-4 font-semibold">Harga</th><th class="py-3 pr-4 font-semibold">Kelas</th><th class="py-3 pr-4 font-semibold">Masa akses</th><th class="py-3 pr-4 font-semibold">Status</th><th class="py-3 font-semibold text-right">Aksi</th></tr></thead>
                    <tbody>
                        @forelse($packages as $package)
                            <tr wire:key="package-{{ $package->id }}" class="border-b border-slate-100 dark:border-zinc-800">
                                <td class="py-3 pr-4"><p class="font-semibold">{{ $package->name }}</p><p class="{{ $muted }}">{{ $package->code }}{{ $package->isRenewalOnly() ? ' · khusus perpanjangan' : '' }}</p></td>
                                <td class="py-3 pr-4 whitespace-nowrap">@if($package->original_price)<span class="line-through text-slate-400 mr-1">Rp{{ number_format($package->original_price, 0, ',', '.') }}</span>@endif Rp{{ number_format($package->price, 0, ',', '.') }}</td>
                                <td class="py-3 pr-4">{{ collect($package->courseTypes())->map(fn ($t) => $typeLabels[$t] ?? $t)->join(', ') }}</td>
                                <td class="py-3 pr-4">{{ $package->access_days ? $package->access_days.' hari' : ($package->subscription_months ? $package->subscription_months.' bulan' : 'Selamanya') }}</td>
                                <td class="py-3 pr-4"><span class="inline-block rounded-full px-2.5 py-0.5 text-xs font-bold {{ $package->is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">{{ $package->is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
                                <td class="py-3 text-right whitespace-nowrap">
                                    <button type="button" wire:click="editPackage({{ $package->id }})" class="{{ $link }}">Ubah</button>
                                    <span class="text-slate-300 mx-1">·</span>
                                    <button type="button" wire:click="togglePackage({{ $package->id }})" class="{{ $link }}">{{ $package->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                                    @if($package->transactions_count === 0)
                                        <span class="text-slate-300 mx-1">·</span>
                                        <button type="button" wire:click="deletePackage({{ $package->id }})" wire:confirm="Hapus paket ini?" class="text-red-600 font-semibold hover:underline">Hapus</button>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="py-10 text-center text-slate-500">Belum ada paket.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @else
        @if($showRuleForm)
            <form wire:submit="saveRule" class="{{ $card }} space-y-4">
                <h2 class="text-base font-bold">{{ $ruleId ? 'Ubah aturan' : 'Aturan baru' }}</h2>
                <div class="grid md:grid-cols-2 gap-4">
                    <label class="block text-sm"><span class="block font-semibold mb-1">Nama aturan</span><input type="text" wire:model="ruleName" class="{{ $input }}"></label>
                    <label class="block text-sm"><span class="block font-semibold mb-1">Berlaku untuk</span>
                        <select wire:model.live="audience" class="{{ $input }}">@foreach(\App\Models\AccessRule::AUDIENCES as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select>
                    </label>
                    @if($audience === 'registered_before')
                        <label class="block text-sm"><span class="block font-semibold mb-1">Terdaftar sebelum tanggal</span><input type="date" wire:model="audienceDate" class="{{ $input }}"></label>
                    @endif
                    <label class="block text-sm"><span class="block font-semibold mb-1">Keuntungan</span>
                        <select wire:model.live="benefit" class="{{ $input }}">@foreach(\App\Models\AccessRule::BENEFITS as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select>
                    </label>
                    @if($benefit !== 'free')
                        <label class="block text-sm"><span class="block font-semibold mb-1">Besar potongan</span><input type="number" min="1" wire:model="benefitValue" class="{{ $input }}"><span class="{{ $muted }}">Persen (1–99) atau rupiah, sesuai pilihan.</span></label>
                    @endif
                    <label class="block text-sm"><span class="block font-semibold mb-1">Periode</span>
                        <select wire:model.live="periodMode" class="{{ $input }}"><option value="fixed">Tanggal tetap</option><option value="duration">Durasi sejumlah hari</option></select>
                    </label>
                    <label class="block text-sm"><span class="block font-semibold mb-1">Tanggal mulai</span><input type="date" wire:model="startsAt" class="{{ $input }}"></label>
                    @if($periodMode === 'fixed')
                        <label class="block text-sm"><span class="block font-semibold mb-1">Tanggal selesai</span><input type="date" wire:model="endsAt" class="{{ $input }}"><span class="{{ $muted }}">Kosong berarti tanpa batas akhir.</span></label>
                    @else
                        <label class="block text-sm"><span class="block font-semibold mb-1">Jumlah hari</span><input type="number" min="1" wire:model="durationDays" class="{{ $input }}"></label>
                        <label class="block text-sm"><span class="block font-semibold mb-1">Dihitung sejak</span>
                            <select wire:model="durationFrom" class="{{ $input }}"><option value="registration">Pengguna mendaftar</option><option value="activation">Aturan aktif / email ditambahkan</option></select>
                        </label>
                    @endif
                </div>
                <fieldset class="text-sm">
                    <legend class="font-semibold mb-1">Kelas (tidak dicentang = semua)</legend>
                    <div class="flex flex-wrap gap-4">
                        @foreach($typeLabels as $value => $label)
                            <label class="inline-flex items-center gap-2"><input type="checkbox" wire:model="ruleTypes" value="{{ $value }}"> {{ $label }}</label>
                        @endforeach
                    </div>
                </fieldset>
                <div class="flex flex-wrap gap-4 text-sm">
                    <label class="inline-flex items-center gap-2"><input type="checkbox" wire:model="ruleActive"> Aktif</label>
                    <label class="inline-flex items-center gap-2"><input type="checkbox" wire:model="offerRenewal"> Setelah habis, tawarkan paket perpanjangan</label>
                </div>
                <div class="flex gap-2">
                    <button type="submit" class="{{ $primary }}">Simpan aturan</button>
                    <button type="button" wire:click="$set('showRuleForm', false)" class="{{ $secondary }}">Batal</button>
                </div>
            </form>
        @endif

        @if($emailRule)
            <div class="{{ $card }} space-y-4">
                <div class="flex items-center justify-between gap-3">
                    <h2 class="text-base font-bold">Tandai alumni: {{ $emailRule->name }} ({{ $emailRule->emails_count }} email)</h2>
                    <button type="button" wire:click="closeEmails" class="{{ $secondary }}">Tutup</button>
                </div>
                <label class="block text-sm"><span class="block font-semibold mb-1">Tempel daftar email</span><textarea wire:model="emailText" rows="4" class="{{ $input }}" placeholder="satu email per baris, atau dipisah koma"></textarea></label>
                <label class="block text-sm"><span class="block font-semibold mb-1">atau unggah berkas CSV/TXT</span><input type="file" wire:model="emailFile" accept=".csv,.txt" class="text-sm"></label>
                <button type="button" wire:click="previewEmails" wire:loading.attr="disabled" class="{{ $secondary }}">Pratinjau</button>
                @if($emailPreview)
                    <div class="rounded-lg border border-slate-200 dark:border-zinc-700 p-4 text-sm space-y-2">
                        <p><b>{{ count($emailPreview['matched']) }}</b> cocok dengan akun, <b>{{ count($emailPreview['unmatched']) }}</b> tidak ditemukan, <b>{{ count($emailPreview['invalid']) }}</b> tidak valid.</p>
                        @if($emailPreview['unmatched'])
                            <p class="{{ $muted }}">Belum punya akun (tetap disimpan, berlaku setelah mendaftar dengan email itu dan alamatnya dikonfirmasi): {{ implode(', ', array_slice($emailPreview['unmatched'], 0, 20)) }}{{ count($emailPreview['unmatched']) > 20 ? ', …' : '' }}</p>
                        @endif
                        <button type="button" wire:click="applyEmails" class="{{ $primary }}">Terapkan ke aturan ini</button>
                    </div>
                @endif
                @if($emails->isNotEmpty())
                    <p class="{{ $muted }}">Akses alumni terbuka bila alamat email terbukti milik pemilik akun (kode "Lupa sandi" yang terkirim ke email itu), atau bila Anda mengenali akun tersebut. Nama saja bukan bukti: siapa pun dapat mendaftar memakai nama dan email orang lain, jadi cocokkan nomor HP dan tanggal daftar dengan data alumni Anda.</p>
                    @if($unconfirmedCount > 0)
                        <div class="flex flex-wrap items-end gap-2">
                            <label class="block text-sm"><span class="block font-semibold mb-1">Konfirmasi semua yang belum: ketik jumlahnya ({{ $unconfirmedCount }})</span><input type="text" inputmode="numeric" wire:model="confirmAllCount" class="{{ $input }} w-32"></label>
                            <button type="button" wire:click="confirmAllAccounts(@js($shownUnconfirmedIds))" wire:confirm="Konfirmasi semua akun ini sekaligus? Lakukan hanya bila Anda sudah memeriksa daftarnya dan mengenali semua akun ini sebagai alumni." class="{{ $secondary }}">Konfirmasi semua</button>
                        </div>
                    @endif
                    <ul class="text-sm divide-y divide-slate-100 dark:divide-zinc-800">
                        @foreach($emails as $item)
                            @php
                                // The database join may match a look-alike address; only the exact address counts as this row's account.
                                if ($item->user_id && \App\Services\AccessRuleService::normalisedEmail($item->user_email) !== $item->email) {
                                    $item->user_id = null;
                                }
                                $proven = $item->user_id && $item->email_verified_at;
                                $recognised = $item->user_id && ! $proven && (int) $item->confirmed_user_id === (int) $item->user_id;
                            @endphp
                            <li wire:key="email-{{ $item->id }}" class="flex flex-wrap justify-between gap-3 py-1.5">
                                <span>{{ $item->email }}
                                    <span class="{{ $muted }} block">
                                        @if(! $item->user_id)
                                            Belum punya akun
                                        @else
                                            {{ $proven ? 'Alamat terbukti lewat email' : ($recognised ? 'Dikonfirmasi admin '.$item->confirmed_at?->timezone('Asia/Jakarta')->format('d/m/Y') : 'Alamat belum terbukti') }}
                                            · {{ $item->user_name }} · HP {{ $item->user_phone ?: '-' }} · terdaftar {{ \Illuminate\Support\Carbon::parse($item->registered_at)->timezone('Asia/Jakarta')->format('d/m/Y') }}
                                        @endif
                                    </span>
                                    @if($item->google_conflict_at)
                                        <span class="block text-xs font-semibold text-amber-700">Pemilik akun Google dengan alamat ini mencoba masuk dengan Google pada {{ $item->google_conflict_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} dan ditolak, karena alamatnya dipakai akun yang belum terbukti. Hubungi pemilik alamat sebelum mengonfirmasi; akun tidak pernah digabung.</span>
                                    @endif
                                </span>
                                <span class="whitespace-nowrap">
                                    @if($item->user_id && ! $proven && ! $recognised)
                                        <button type="button" wire:click="confirmAccount({{ $item->user_id }})" wire:confirm="Konfirmasi {{ $item->email }}? Lakukan hanya bila Anda mengenali pemilik akun ini sebagai alumni dari nomor HP atau data lain, bukan dari namanya saja." class="{{ $link }}">Konfirmasi</button>
                                        <span class="text-slate-300 mx-1">·</span>
                                    @endif
                                    <button type="button" wire:click="removeEmail({{ $item->id }})" class="text-red-600 font-semibold hover:underline">Keluarkan</button>
                                </span>
                            </li>
                        @endforeach
                    </ul>
                    {{ $emails->links() }}
                @endif
            </div>
        @endif

        <div class="{{ $card }} space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <p class="text-sm text-slate-500 dark:text-zinc-400">Jika beberapa aturan cocok, yang paling menguntungkan dipakai. Sertifikat dan KTA tetap selamanya.</p>
                <button type="button" wire:click="newRule" class="{{ $primary }}"><i class="fas fa-plus"></i> Aturan Baru</button>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead><tr class="{{ $head }}"><th class="py-3 pr-4 font-semibold">Aturan</th><th class="py-3 pr-4 font-semibold">Untuk</th><th class="py-3 pr-4 font-semibold">Keuntungan</th><th class="py-3 pr-4 font-semibold">Periode</th><th class="py-3 pr-4 font-semibold">Status</th><th class="py-3 font-semibold text-right">Aksi</th></tr></thead>
                    <tbody>
                        @forelse($rules as $rule)
                            <tr wire:key="rule-{{ $rule->id }}" class="border-b border-slate-100 dark:border-zinc-800">
                                <td class="py-3 pr-4"><p class="font-semibold">{{ $rule->name }}</p><p class="{{ $muted }}">{{ $rule->course_types ? collect($rule->course_types)->map(fn ($t) => $typeLabels[$t] ?? $t)->join(', ') : 'Semua kelas' }}</p></td>
                                <td class="py-3 pr-4">{{ \App\Models\AccessRule::AUDIENCES[$rule->audience] ?? $rule->audience }}{{ $rule->audience === 'emails' ? ' ('.$rule->emails_count.')' : ($rule->audience_date ? ' '.$rule->audience_date->format('d/m/Y') : '') }}</td>
                                <td class="py-3 pr-4">{{ $rule->benefit === 'free' ? 'Akses gratis' : ($rule->benefit === 'percent' ? 'Diskon '.$rule->benefit_value.'%' : 'Potongan Rp'.number_format($rule->benefit_value, 0, ',', '.')) }}</td>
                                <td class="py-3 pr-4">{{ $rule->period_mode === 'duration' ? $rule->duration_days.' hari sejak '.($rule->duration_from === 'registration' ? 'daftar' : 'aktif') : (($rule->starts_at?->format('d/m/Y') ?? '…').' – '.($rule->ends_at?->format('d/m/Y') ?? '…')) }}</td>
                                <td class="py-3 pr-4"><span class="inline-block rounded-full px-2.5 py-0.5 text-xs font-bold {{ $rule->is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">{{ $rule->is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
                                <td class="py-3 text-right whitespace-nowrap">
                                    @if($rule->audience === 'emails')
                                        <button type="button" wire:click="manageEmails({{ $rule->id }})" class="{{ $link }}">Tandai alumni</button>
                                        <span class="text-slate-300 mx-1">·</span>
                                    @endif
                                    <button type="button" wire:click="editRule({{ $rule->id }})" class="{{ $link }}">Ubah</button>
                                    <span class="text-slate-300 mx-1">·</span>
                                    <button type="button" wire:click="toggleRule({{ $rule->id }})" class="{{ $link }}">{{ $rule->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                                    <span class="text-slate-300 mx-1">·</span>
                                    <button type="button" wire:click="deleteRule({{ $rule->id }})" wire:confirm="Hapus aturan ini beserta daftar emailnya?" class="text-red-600 font-semibold hover:underline">Hapus</button>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="py-10 text-center text-slate-500">Belum ada aturan.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>
