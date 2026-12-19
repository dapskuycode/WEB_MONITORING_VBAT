@php
    $card = 'bg-white dark:bg-zinc-900 rounded-[12px] border border-slate-200/80 dark:border-zinc-800 shadow-sm p-6';
    $input = 'w-full rounded-lg border border-slate-200 dark:border-zinc-700 bg-white dark:bg-zinc-800 px-3 py-2 text-sm focus:outline-none focus:border-[#1a68f0]';
    $primary = 'inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-[#1a68f0] hover:bg-blue-700 text-white text-sm font-semibold';
    $secondary = 'inline-flex items-center gap-2 px-4 py-2 rounded-xl border border-slate-300 dark:border-zinc-700 text-sm font-semibold hover:bg-slate-50 dark:hover:bg-zinc-800';
    $link = 'text-[#1a68f0] font-semibold hover:underline';
    $muted = 'text-xs text-slate-500 dark:text-zinc-400';
@endphp
<div class="space-y-6 text-[#212121] dark:text-zinc-100">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-base font-bold">{{ $course?->title ?? 'Kelas baru' }}</h2>
            @if($course)
                <p class="{{ $muted }}">{{ $course->code }} · {{ ['published' => 'Terbit', 'archived' => 'Arsip'][$course->status] ?? 'Draft' }}</p>
            @endif
        </div>
        @if($course)
            <div class="flex flex-wrap gap-2">
                <button type="button" wire:click="$set('tab', 'info')" class="{{ $tab === 'info' ? $primary : $secondary }}">Info</button>
                <button type="button" wire:click="$set('tab', 'participants')" class="{{ $tab === 'participants' ? $primary : $secondary }}">Peserta &amp; Akses</button>
                <button type="button" wire:click="$set('tab', 'publish')" class="{{ $tab === 'publish' ? $primary : $secondary }}">Publikasi</button>
                <a href="{{ route('admin.content', ['course' => $course->id]) }}" class="{{ $secondary }}">Kurikulum &amp; Kuis</a>
            </div>
        @endif
    </div>

    @if($flash)
        <div role="status" class="rounded-lg border border-emerald-200 bg-emerald-50 text-emerald-700 px-4 py-3 text-sm font-semibold">{{ $flash }}</div>
    @endif
    @if($errors->any())
        <div role="alert" class="rounded-lg border border-red-200 bg-red-50 text-red-700 px-4 py-3 text-sm">
            @foreach($errors->all() as $message)<p>{{ $message }}</p>@endforeach
        </div>
    @endif

    @if(! $course || $tab === 'info')
        <form wire:submit="save" class="{{ $card }} space-y-4">
            <div class="grid md:grid-cols-2 gap-4">
                <label class="block text-sm md:col-span-2"><span class="block font-semibold mb-1">Judul</span><input type="text" wire:model="title" class="{{ $input }}"><span class="{{ $muted }}">Boleh diganti kapan saja; slug dan kode tetap.</span></label>
                <label class="block text-sm"><span class="block font-semibold mb-1">Tipe</span>
                    <select wire:model.live="type" class="{{ $input }}">@foreach($typeLabels as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select>
                </label>
                @if($type === 'hardware_solution')
                    <label class="block text-sm"><span class="block font-semibold mb-1">Kelas prasyarat</span>
                        <select wire:model="prerequisiteId" class="{{ $input }}"><option value="">Pilih kelas…</option>@foreach($prerequisites as $option)<option value="{{ $option->id }}">{{ $option->title }}</option>@endforeach</select>
                    </label>
                @endif
                <label class="block text-sm md:col-span-2"><span class="block font-semibold mb-1">Deskripsi</span><textarea wire:model="description" rows="4" class="{{ $input }}"></textarea></label>
                <label class="block text-sm md:col-span-2"><span class="block font-semibold mb-1">Cover (JPG/PNG/WebP, maks 4 MB)</span><input type="file" wire:model="cover" accept=".jpg,.jpeg,.png,.webp" class="text-sm">
                    @if($course?->thumbnail_path)<span class="{{ $muted }} block mt-1">Cover saat ini tersimpan. Unggah berkas baru untuk mengganti.</span>@endif
                </label>
            </div>
            <button type="submit" wire:loading.attr="disabled" class="{{ $primary }}">{{ $course ? 'Simpan info' : 'Buat kelas (Draft)' }}</button>
        </form>
    @elseif($tab === 'participants')
        @if($accessType === null)
            <div class="{{ $card }} text-sm">Kelas gratis terbuka untuk semua pengguna, jadi tidak ada akses yang perlu diberikan.</div>
        @else
            <div class="{{ $card }} space-y-3">
                <h3 class="text-base font-bold">Beri akses</h3>
                <p class="{{ $muted }}">Akses berlaku untuk semua kelas bertipe {{ $typeLabels[$course->type] }}, bukan hanya kelas ini.</p>
                <form wire:submit="grant" class="grid md:grid-cols-4 gap-3 items-end">
                    <label class="block text-sm"><span class="block font-semibold mb-1">Email siswa</span><input type="email" wire:model="grantEmail" class="{{ $input }}"></label>
                    <label class="block text-sm"><span class="block font-semibold mb-1">Sampai (kosong = selamanya)</span><input type="date" wire:model="grantUntil" class="{{ $input }}"></label>
                    <label class="block text-sm"><span class="block font-semibold mb-1">Alasan</span><input type="text" wire:model="grantReason" class="{{ $input }}"></label>
                    <button type="submit" class="{{ $primary }} justify-center">Beri akses</button>
                </form>
            </div>

            @if($rules->isNotEmpty())
                <div class="{{ $card }} text-sm space-y-1">
                    <h3 class="text-base font-bold">Akses dari aturan</h3>
                    <p class="{{ $muted }}">Tombol Cabut tidak membatalkan akses dari aturan. Untuk itu nonaktifkan aturan atau keluarkan emailnya.</p>
                    @foreach($rules as $rule)
                        <p>{{ $rule->name }}: {{ \App\Models\AccessRule::AUDIENCES[$rule->audience] }}{{ $rule->audience === 'emails' ? ' ('.$rule->emails_count.' email)' : '' }}</p>
                    @endforeach
                    <a href="{{ route('admin.sales', ['tab' => 'rules']) }}" class="{{ $link }}">Kelola aturan</a>
                </div>
            @endif

            <div class="{{ $card }} space-y-4">
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead><tr class="text-left text-[11px] uppercase tracking-wider text-slate-500 dark:text-zinc-400 border-b border-slate-200 dark:border-zinc-800"><th class="py-3 pr-4 font-semibold">Siswa</th><th class="py-3 pr-4 font-semibold">Sumber</th><th class="py-3 pr-4 font-semibold">Status</th><th class="py-3 pr-4 font-semibold">Berakhir</th><th class="py-3 pr-4 font-semibold">Alasan</th><th class="py-3 font-semibold text-right">Aksi</th></tr></thead>
                        <tbody>
                            @forelse($participants as $item)
                                <tr wire:key="entitlement-{{ $item->id }}" class="border-b border-slate-100 dark:border-zinc-800">
                                    <td class="py-3 pr-4"><p class="font-semibold">{{ $item->user->name }}</p><p class="{{ $muted }}">{{ $item->user->email }}</p></td>
                                    <td class="py-3 pr-4">{{ \App\Livewire\ClassDetail::SOURCES[$item->source] ?? ($item->source ?: '-') }}{{ $item->package_type === 'bundling' ? ' (bundling)' : '' }}</td>
                                    <td class="py-3 pr-4">
                                        <span class="inline-block rounded-full px-2.5 py-0.5 text-xs font-bold {{ $item->isValid() ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">{{ $item->isValid() ? 'Aktif' : ($item->status === 'revoked' ? 'Dicabut' : 'Tidak aktif') }}</span>
                                    </td>
                                    <td class="py-3 pr-4">{{ $item->expires_at?->format('d/m/Y') ?? 'Selamanya' }}</td>
                                    <td class="py-3 pr-4 {{ $muted }}">{{ $item->note ?? '-' }}</td>
                                    <td class="py-3 text-right"><button type="button" wire:click="editAccess({{ $item->id }})" class="{{ $link }}">Kelola</button></td>
                                </tr>
                                @if($editingEntitlementId === $item->id)
                                    <tr wire:key="edit-{{ $item->id }}" class="bg-slate-50 dark:bg-zinc-800">
                                        <td colspan="6" class="p-3">
                                            <div class="grid md:grid-cols-4 gap-3 items-end">
                                                <label class="block text-sm"><span class="block font-semibold mb-1">Berlaku sampai (kosong = selamanya)</span><input type="date" wire:model="editUntil" class="{{ $input }}"></label>
                                                <label class="block text-sm md:col-span-2"><span class="block font-semibold mb-1">Alasan</span><input type="text" wire:model="editReason" class="{{ $input }}"></label>
                                                <div class="flex gap-2">
                                                    <button type="button" wire:click="extend" class="{{ $primary }}">Perpanjang</button>
                                                    <button type="button" wire:click="revoke" wire:confirm="Cabut akses siswa ini?" class="{{ $secondary }} text-red-600">Cabut</button>
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                @endif
                            @empty
                                <tr><td colspan="6" class="py-10 text-center text-slate-500">Belum ada siswa dengan akses.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                {{ $participants->links() }}
            </div>
        @endif
    @else
        <div class="{{ $card }} space-y-4">
            <h3 class="text-base font-bold">Kesiapan terbit</h3>
            <ul class="space-y-2 text-sm">
                @foreach($checklist as $item)
                    <li class="flex gap-3">
                        <i class="fas {{ $item['ok'] ? 'fa-check-circle text-emerald-700' : ($item['required'] ? 'fa-times-circle text-red-600' : 'fa-exclamation-circle text-amber-700') }} mt-1"></i>
                        <span><span class="font-semibold">{{ $item['label'] }}</span>@unless($item['required']) <span class="{{ $muted }}">(opsional)</span>@endunless
                            @unless($item['ok'])<span class="block {{ $muted }}">{{ $item['hint'] }}</span>@endunless</span>
                    </li>
                @endforeach
            </ul>
            <div class="flex flex-wrap gap-2">
                @if($course->status !== 'published')
                    <button type="button" wire:click="publish" @disabled(! $ready) class="{{ $primary }} disabled:opacity-50 disabled:cursor-not-allowed">Terbitkan</button>
                @endif
                @if($course->status !== 'draft')
                    <button type="button" wire:click="unpublish" class="{{ $secondary }}">Tarik ke Draft</button>
                @endif
                @if($course->status !== 'archived')
                    <button type="button" wire:click="archive" wire:confirm="Arsipkan kelas ini? Siswa tidak bisa membukanya sampai dikembalikan." class="{{ $secondary }}">Arsipkan</button>
                @endif
            </div>
            <p class="{{ $muted }}">Kelas tidak bisa dihapus, hanya diarsipkan, supaya riwayat peserta dan sertifikat tetap ada.</p>
        </div>
    @endif
</div>
