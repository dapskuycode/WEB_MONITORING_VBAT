<?php

use Livewire\Component;
use Livewire\WithFileUploads;
use App\Models\Campaign;
use App\Models\Sponsor;
use App\Support\CampaignMediaRules;

new class extends Component
{
    use WithFileUploads;

    public $campaigns;
    public $sponsors = [];
    public $statusFilter = 'all';
    public $placementFilter = 'all';
    public $editingLimitId = null;
    public $newLimit = 1000;
    public $newWeight = 1;

    // Form Upload Banner Admin (semua slot: Hero 16:9, Horizontal 3:1, Card 4:5, Pop-Up)
    public bool $showCreateModal = false;
    public string $newTitle = '';
    public $newSponsorId = '';
    public string $newPlacementType = 'hero_slider';
    public string $newMediaType = 'image';
    public $newMediaFile = null;
    public string $newTargetUrl = '';
    public string $newDescription = '';
    public string $newStartDate = '';
    public string $newEndDate = '';
    public int $newDailyLimit = 1000;
    public int $newCampaignWeight = 10;
    public string $feedbackMessage = '';

    public function mount()
    {
        $this->sponsors = Sponsor::where('is_active', true)->orderBy('name')->get();
        $this->loadCampaigns();
    }

    public function loadCampaigns()
    {
        $query = Campaign::with('sponsor')->latest();

        if ($this->statusFilter !== 'all') {
            // Approved campaigns move on to active or paused in their lifecycle; they are still approved ones.
            $query->whereIn('status', $this->statusFilter === 'approved' ? ['approved', 'active', 'paused'] : [$this->statusFilter]);
        }

        if ($this->placementFilter !== 'all') {
            $query->where('placement_type', $this->placementFilter);
        }

        $this->campaigns = $query->get();
    }

    public function setStatusFilter($status)
    {
        $this->statusFilter = $status;
        $this->loadCampaigns();
    }

    public function setPlacementFilter($placement)
    {
        $this->placementFilter = $placement;
        $this->loadCampaigns();
    }

    public function approve($id)
    {
        $c = Campaign::findOrFail($id);
        $payload = ['status' => 'approved'];
        if (\Illuminate\Support\Facades\Schema::hasColumn('campaigns', 'rejection_reason')) {
            $payload['rejection_reason'] = null;
        }
        $c->update($payload);
        $this->loadCampaigns();
    }

    public function reject($id)
    {
        $c = Campaign::findOrFail($id);
        $payload = ['status' => 'rejected'];
        if (\Illuminate\Support\Facades\Schema::hasColumn('campaigns', 'rejection_reason')) {
            $payload['rejection_reason'] = 'Materi visual atau link promosi tidak memenuhi panduan komunitas.';
        }
        $c->update($payload);
        $this->loadCampaigns();
    }

    public function getActiveHeroCountProperty()
    {
        return Campaign::active()->whereIn('placement_type', ['hero_slider', 'hero'])->count();
    }

    public function getActiveHorizontalCountProperty()
    {
        return Campaign::active()->whereIn('placement_type', ['shop_horizontal', 'horizontal', 'horizontal_infeed'])->count();
    }

    public function getActiveCardCountProperty()
    {
        return Campaign::active()->whereIn('placement_type', ['card_slider', 'card', 'card_infeed'])->count();
    }

    public function getActivePopupCountProperty()
    {
        return Campaign::active()->whereIn('placement_type', ['popup_modal', 'popup'])->count();
    }

    public function openCreateModal()
    {
        $this->resetValidation();
        $this->feedbackMessage = '';
        $this->newTitle = '';
        $this->newSponsorId = $this->sponsors->first()?->id ?? '';
        $this->newPlacementType = $this->placementFilter !== 'all' ? $this->placementFilter : 'hero_slider';
        $this->newMediaType = 'image';
        $this->newMediaFile = null;
        $this->newTargetUrl = '';
        $this->newDescription = '';
        $this->newStartDate = now()->toDateString();
        $this->newEndDate = now()->addDays(30)->toDateString();
        $this->newDailyLimit = 1000;
        $this->newCampaignWeight = 10;
        $this->showCreateModal = true;
    }

    public function createBanner()
    {
        $this->validate([
            'newTitle' => 'required|string|max:255',
            'newSponsorId' => 'required|exists:sponsors,id',
            'newPlacementType' => 'required|in:hero_slider,shop_horizontal,card_slider,popup_modal',
            'newMediaType' => 'required|in:image,video',
            'newMediaFile' => CampaignMediaRules::media(true),
            'newTargetUrl' => 'nullable|string|max:500',
            'newDescription' => 'nullable|string|max:1000',
            'newStartDate' => 'nullable|date',
            'newEndDate' => 'nullable|date|after_or_equal:newStartDate',
            'newDailyLimit' => 'required|integer|min:0',
            'newCampaignWeight' => 'required|integer|min:1|max:100',
        ], [
            'newTitle.required' => 'Judul banner wajib diisi.',
            'newSponsorId.required' => 'Pilih mitra sponsor terlebih dahulu.',
            'newMediaFile.required' => 'File gambar/video banner wajib diunggah.',
        ]);

        $path = $this->newMediaFile->store('campaigns', 'public');

        Campaign::create([
            'sponsor_id' => $this->newSponsorId,
            'title' => $this->newTitle,
            'placement_type' => $this->newPlacementType,
            'media_type' => $this->newMediaType,
            'media_path' => $path,
            'target_url' => $this->newTargetUrl ?: null,
            'description' => $this->newDescription ?: null,
            'start_date' => $this->newStartDate ?: null,
            'end_date' => $this->newEndDate ?: null,
            'daily_limit' => $this->newDailyLimit,
            'weight' => $this->newCampaignWeight,
            'status' => 'approved',
        ]);

        $this->showCreateModal = false;
        $this->newMediaFile = null;
        $this->feedbackMessage = 'Banner berhasil diunggah dan langsung tayang di aplikasi.';
        $this->loadCampaigns();
    }

    public function editLimits($id)
    {
        $c = Campaign::findOrFail($id);
        $this->editingLimitId = $c->id;
        $this->newLimit = $c->daily_limit;
        $this->newWeight = $c->weight;
    }

    public function saveLimits()
    {
        if ($this->editingLimitId) {
            $this->validate([
                'newLimit' => 'required|integer|min:0',
                'newWeight' => 'required|integer|min:1|max:100',
            ], [
                'newLimit.required' => 'Limit harian wajib diisi (0 = tanpa batas).',
                'newLimit.integer' => 'Limit harian harus berupa bilangan bulat.',
                'newLimit.min' => 'Limit harian tidak boleh negatif (0 = tanpa batas).',
                'newWeight.required' => 'Bobot wajib diisi.',
                'newWeight.integer' => 'Bobot harus berupa bilangan bulat.',
                'newWeight.min' => 'Bobot minimal 1.',
                'newWeight.max' => 'Bobot maksimal 100.',
            ]);

            $c = Campaign::findOrFail($this->editingLimitId);
            $c->update([
                'daily_limit' => $this->newLimit,
                'weight' => $this->newWeight,
            ]);
            $this->editingLimitId = null;
            $this->loadCampaigns();
        }
    }
};
?>

<div class="space-y-6 text-[#212121] dark:text-zinc-100">
    @if ($feedbackMessage)
        <div class="p-3.5 rounded-xl bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-900/60 text-xs font-semibold text-emerald-700 dark:text-emerald-300 flex items-center justify-between">
            <span>{{ $feedbackMessage }}</span>
            <button wire:click="$set('feedbackMessage', '')" class="text-emerald-600 hover:text-emerald-800 ml-3">&times;</button>
        </div>
    @endif

    <!-- Filter Bar: Slot Indicators (Left) + Filter Dropdowns & Upload CTA (Right) -->
    <div class="p-3.5 sm:p-4 bg-white dark:bg-zinc-900 rounded-[12px] border border-slate-200/80 dark:border-zinc-800 flex flex-col lg:flex-row lg:items-center justify-between gap-3.5 shadow-sm">
        <!-- Left: Slot Indicators -->
        <div class="flex flex-wrap items-center gap-2">
            <!-- Slot A: Hero -->
            <div class="flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg bg-blue-50 dark:bg-blue-950/40 border border-blue-200 dark:border-blue-900/60 text-xs font-bold text-blue-700 dark:text-blue-400">
                <i class="fas fa-images"></i>
                <span>Hero (A): {{ $this->activeHeroCount }}/6</span>
            </div>

            <!-- Slot B: Horizontal -->
            <div class="flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg bg-indigo-50 dark:bg-indigo-950/40 border border-indigo-200 dark:border-indigo-900/60 text-xs font-bold text-indigo-700 dark:text-indigo-400">
                <i class="fas fa-arrows-alt-h"></i>
                <span>Horizontal (B): {{ $this->activeHorizontalCount }}/6</span>
            </div>

            <!-- Slot C: Card -->
            <div class="flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-900/60 text-xs font-bold text-emerald-700 dark:text-emerald-400">
                <i class="fas fa-th-large"></i>
                <span>Card (C): {{ $this->activeCardCount }}/10</span>
            </div>

            <!-- Pop Up Aktif -->
            <div class="flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg bg-orange-50 dark:bg-orange-950/40 border border-orange-200 dark:border-orange-900/60 text-xs font-bold text-orange-700 dark:text-orange-400">
                <i class="fas fa-window-maximize"></i>
                <span>Pop Up: {{ $this->activePopupCount }}</span>
            </div>
        </div>

        <!-- Right: Filter Dropdowns + Upload Banner Button -->
        <div class="flex flex-wrap items-center gap-2.5 shrink-0">
            <button wire:click="openCreateModal" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg bg-[#1a68f0] hover:bg-blue-700 text-white text-xs sm:text-sm font-bold shadow-sm transition cursor-pointer">
                <i class="fas fa-cloud-upload-alt"></i>
                <span>Upload Banner</span>
            </button>
            <!-- Placement Filter Dropdown -->
            <div class="relative">
                <select wire:model.live="placementFilter" class="appearance-none px-3.5 py-2 pr-8 rounded-lg border border-slate-200 dark:border-zinc-700 bg-white dark:bg-zinc-800 text-xs sm:text-sm font-semibold text-[#212121] dark:text-zinc-100 hover:border-slate-300 dark:hover:border-zinc-600 focus:outline-none focus:ring-2 focus:ring-[#1a68f0]/20 focus:border-[#1a68f0] transition cursor-pointer">
                    <option value="all">Semua Penempatan</option>
                    <option value="hero_slider">Hero Slide (16:9)</option>
                    <option value="shop_horizontal">Horizontal Slider</option>
                    <option value="card_slider">Card Slider</option>
                    <option value="popup_modal">Pop Up Iklan</option>
                </select>
                <svg class="absolute right-2.5 top-1/2 -translate-y-1/2 w-4 h-4 text-slate-400 dark:text-zinc-500 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m19.5 8.25-7.5 7.5-7.5-7.5"/></svg>
            </div>

            <!-- Status Filter Dropdown -->
            <div class="relative">
                <select wire:model.live="statusFilter" class="appearance-none px-3.5 py-2 pr-8 rounded-lg border border-slate-200 dark:border-zinc-700 bg-white dark:bg-zinc-800 text-xs sm:text-sm font-semibold text-[#212121] dark:text-zinc-100 hover:border-slate-300 dark:hover:border-zinc-600 focus:outline-none focus:ring-2 focus:ring-[#1a68f0]/20 focus:border-[#1a68f0] transition cursor-pointer">
                    <option value="all">Semua Status</option>
                    <option value="pending">Menunggu (Pending)</option>
                    <option value="approved">Disetujui</option>
                    <option value="rejected">Ditolak</option>
                </select>
                <svg class="absolute right-2.5 top-1/2 -translate-y-1/2 w-4 h-4 text-slate-400 dark:text-zinc-500 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m19.5 8.25-7.5 7.5-7.5-7.5"/></svg>
            </div>
        </div>
    </div>

    <!-- Data Table: Clean Borderless -->
    <div class="bg-white dark:bg-zinc-900 rounded-[12px] border border-slate-200/80 dark:border-zinc-800 overflow-hidden shadow-sm">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[650px]">
                <thead>
                    <tr class="bg-[#F4F6F8] dark:bg-zinc-800/60 border-b border-slate-200/80 dark:border-zinc-800">
                        <th class="px-5 py-3.5 text-left text-xs font-bold text-[#212121] dark:text-zinc-200 uppercase tracking-wider">Banner Preview</th>
                        <th class="px-5 py-3.5 text-left text-xs font-bold text-[#212121] dark:text-zinc-200 uppercase tracking-wider">Detail Kampanye</th>
                        <th class="px-5 py-3.5 text-left text-xs font-bold text-[#212121] dark:text-zinc-200 uppercase tracking-wider">Penempatan</th>
                        <th class="px-5 py-3.5 text-left text-xs font-bold text-[#212121] dark:text-zinc-200 uppercase tracking-wider">Status</th>
                        <th class="px-5 py-3.5 text-center text-xs font-bold text-[#212121] dark:text-zinc-200 uppercase tracking-wider">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-zinc-800">
                    @forelse ($campaigns as $camp)
                        @php
                            $mediaUrl = $camp->media_path;
                            if ($mediaUrl && !str_starts_with($mediaUrl, 'http')) {
                                $mediaUrl = str_starts_with($mediaUrl, 'assets/') ? asset($mediaUrl) : asset('storage/' . $mediaUrl);
                            }
                            $isVideo = $camp->media_type === 'video' || str_ends_with(strtolower($mediaUrl ?? ''), '.mp4');
                            
                            $placementLabel = match($camp->placement_type) {
                                'hero_slider', 'hero' => 'Hero Slide · Slot A (16:9)',
                                'shop_horizontal', 'horizontal', 'horizontal_infeed' => 'Horizontal Slider · Slot B (3:1)',
                                'card_slider', 'card', 'card_infeed' => 'Card Slider · Slot C (4:5)',
                                'popup_modal', 'popup' => 'Pop Up Iklan',
                                default => $camp->placement_type,
                            };
                        @endphp
                        <tr class="hover:bg-slate-50/50 dark:hover:bg-zinc-800/40 transition">
                            <!-- Column 1: Banner Preview -->
                            <td class="px-5 py-4">
                                <div class="w-24 h-14 rounded-lg overflow-hidden bg-slate-100 dark:bg-zinc-800 border border-slate-200 dark:border-zinc-700/60 flex items-center justify-center">
                                    @if ($isVideo)
                                        <video src="{{ $mediaUrl }}" class="w-full h-full object-cover" muted></video>
                                    @elseif ($mediaUrl)
                                        <img src="{{ $mediaUrl }}" alt="{{ $camp->title }}" class="w-full h-full object-cover">
                                    @else
                                        <svg class="w-6 h-6 text-slate-300 dark:text-zinc-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                    @endif
                                </div>
                            </td>

                            <!-- Column 2: Detail Kampanye -->
                            <td class="px-5 py-4">
                                <div class="max-w-xs">
                                    <p class="text-sm font-bold text-[#212121] dark:text-zinc-100 leading-snug">{{ $camp->title }}</p>
                                    <p class="text-xs text-[#828282] dark:text-zinc-400 mt-0.5">{{ $camp->sponsor?->name ?? 'N/A' }}</p>
                                </div>
                            </td>

                            <!-- Column 3: Penempatan -->
                            <td class="px-5 py-4">
                                <p class="text-sm font-medium text-[#212121] dark:text-zinc-200">{{ $placementLabel }}</p>
                                <p class="text-xs text-[#828282] dark:text-zinc-400 mt-0.5">{{ $camp->created_at->format('d/m/Y') }}</p>
                            </td>

                            <!-- Column 4: Status Icon -->
                            <td class="px-5 py-4">
                                @if ($camp->status === 'pending')
                                    <div class="flex items-center gap-1.5">
                                        <svg class="w-4 h-4 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                        <span class="text-xs font-semibold text-amber-600 dark:text-amber-400">Pending</span>
                                    </div>
                                @elseif ($camp->status === 'approved')
                                    <div class="flex items-center gap-1.5">
                                        <svg class="w-4 h-4 text-emerald-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                        <span class="text-xs font-semibold text-emerald-600 dark:text-emerald-400">Disetujui</span>
                                    </div>
                                @else
                                    <div class="flex items-center gap-1.5">
                                        <svg class="w-4 h-4 text-rose-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 14l-2-2m0 0l-2-2m2 2l2-2m-2 2l-2 2m8-8a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                        <span class="text-xs font-semibold text-rose-600 dark:text-rose-400">Ditolak</span>
                                    </div>
                                @endif
                            </td>

                            <!-- Column 5: Action Buttons -->
                            <td class="px-5 py-4">
                                <div class="flex items-center justify-center gap-2">
                                    @if ($camp->status !== 'approved')
                                        <button wire:click="approve({{ $camp->id }})" class="px-3 py-1.5 rounded-lg text-xs font-semibold bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-400 border border-emerald-200 dark:border-emerald-900/60 hover:bg-emerald-100 dark:hover:bg-emerald-900/50 transition">
                                            Setujui
                                        </button>
                                    @endif
                                    @if ($camp->status !== 'rejected')
                                        <button wire:click="reject({{ $camp->id }})" class="px-3 py-1.5 rounded-lg text-xs font-semibold bg-rose-50 dark:bg-rose-950/40 text-rose-700 dark:text-rose-400 border border-rose-200 dark:border-rose-900/60 hover:bg-rose-100 dark:hover:bg-rose-900/50 transition">
                                            Tolak
                                        </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-5 py-12 text-center text-[#828282] dark:text-zinc-500 text-sm">
                                Belum ada kampanye dengan filter yang dipilih.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Modal Upload Banner Admin -->
    @if ($showCreateModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 dark:bg-black/75 p-4 backdrop-blur-sm overflow-y-auto">
            <div class="bg-white dark:bg-[#242424] border border-[#E0E0E0] dark:border-[#3F3F46] rounded-2xl w-full max-w-lg p-6 shadow-2xl space-y-4 text-[#212121] dark:text-[#F3F4F6] my-auto">
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-[#3F3F46] pb-3">
                    <div>
                        <h3 class="text-base font-bold">Upload Banner Baru</h3>
                        <p class="text-xs text-[#828282] dark:text-zinc-400">Banner yang diunggah Admin otomatis disetujui & tampil melalui API.</p>
                    </div>
                    <button wire:click="$set('showCreateModal', false)" class="text-slate-400 hover:text-slate-600 text-lg leading-none">&times;</button>
                </div>

                <form wire:submit.prevent="createBanner" class="space-y-3.5">
                    <div>
                        <label class="block text-xs font-bold mb-1">Judul Banner *</label>
                        <input type="text" wire:model="newTitle" placeholder="Contoh: Promo Spesial Sparepart Original" class="w-full px-3 py-2 text-sm rounded-lg border border-slate-200 dark:border-[#3F3F46] bg-white dark:bg-[#333338] focus:outline-none focus:border-[#1a68f0]">
                        @error('newTitle') <span class="text-[11px] text-rose-500 mt-1 block">{{ $message }}</span> @enderror
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-bold mb-1">Mitra Sponsor *</label>
                            <select wire:model="newSponsorId" class="w-full px-3 py-2 text-sm rounded-lg border border-slate-200 dark:border-[#3F3F46] bg-white dark:bg-[#333338] focus:outline-none focus:border-[#1a68f0]">
                                <option value="">-- Pilih Sponsor --</option>
                                @foreach ($sponsors as $sp)
                                    <option value="{{ $sp->id }}">{{ $sp->name }}</option>
                                @endforeach
                            </select>
                            @error('newSponsorId') <span class="text-[11px] text-rose-500 mt-1 block">{{ $message }}</span> @enderror
                        </div>

                        <div>
                            <label class="block text-xs font-bold mb-1">Penempatan Slot *</label>
                            <select wire:model="newPlacementType" class="w-full px-3 py-2 text-sm rounded-lg border border-slate-200 dark:border-[#3F3F46] bg-white dark:bg-[#333338] focus:outline-none focus:border-[#1a68f0]">
                                <option value="hero_slider">Hero Slider · Slot A (16:9)</option>
                                <option value="shop_horizontal">Horizontal Pemisah · Slot B (3:1)</option>
                                <option value="card_slider">Card Slider Mosaic · Slot C (4:5)</option>
                                <option value="popup_modal">Pop-Up Iklan Startup</option>
                            </select>
                            @error('newPlacementType') <span class="text-[11px] text-rose-500 mt-1 block">{{ $message }}</span> @enderror
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-bold mb-1">Tipe Media</label>
                            <select wire:model="newMediaType" class="w-full px-3 py-2 text-sm rounded-lg border border-slate-200 dark:border-[#3F3F46] bg-white dark:bg-[#333338] focus:outline-none focus:border-[#1a68f0]">
                                <option value="image">Gambar (JPG / PNG / WEBP)</option>
                                <option value="video">Video (MP4)</option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-xs font-bold mb-1">Unggah File Media *</label>
                            <input type="file" wire:model="newMediaFile" accept="image/*,video/mp4" class="w-full text-xs text-slate-600 dark:text-zinc-300 file:mr-2 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-blue-50 file:text-blue-700 hover:file:bg-blue-100">
                            @error('newMediaFile') <span class="text-[11px] text-rose-500 mt-1 block">{{ $message }}</span> @enderror
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold mb-1">URL Tujuan (Opsional — https:// atau vbat://)</label>
                        <input type="text" wire:model="newTargetUrl" placeholder="https://shopee.co.id/... atau vbat://sponsor/1" class="w-full px-3 py-2 text-sm rounded-lg border border-slate-200 dark:border-[#3F3F46] bg-white dark:bg-[#333338] focus:outline-none focus:border-[#1a68f0]">
                        @error('newTargetUrl') <span class="text-[11px] text-rose-500 mt-1 block">{{ $message }}</span> @enderror
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-bold mb-1">Mulai Tayang</label>
                            <input type="date" wire:model="newStartDate" class="w-full px-3 py-2 text-sm rounded-lg border border-slate-200 dark:border-[#3F3F46] bg-white dark:bg-[#333338]">
                        </div>
                        <div>
                            <label class="block text-xs font-bold mb-1">Berakhir</label>
                            <input type="date" wire:model="newEndDate" class="w-full px-3 py-2 text-sm rounded-lg border border-slate-200 dark:border-[#3F3F46] bg-white dark:bg-[#333338]">
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-bold mb-1">Limit Harian (0 = tanpa batas)</label>
                            <input type="number" wire:model="newDailyLimit" min="0" class="w-full px-3 py-2 text-sm rounded-lg border border-slate-200 dark:border-[#3F3F46] bg-white dark:bg-[#333338]">
                        </div>
                        <div>
                            <label class="block text-xs font-bold mb-1">Prioritas / Bobot (1–100)</label>
                            <input type="number" wire:model="newCampaignWeight" min="1" max="100" class="w-full px-3 py-2 text-sm rounded-lg border border-slate-200 dark:border-[#3F3F46] bg-white dark:bg-[#333338]">
                        </div>
                    </div>

                    <div class="flex justify-end gap-2 pt-3 border-t border-slate-100 dark:border-[#3F3F46]">
                        <button type="button" wire:click="$set('showCreateModal', false)" class="px-3.5 py-2 text-xs font-semibold rounded-lg bg-slate-100 dark:bg-[#333338] text-[#828282] dark:text-[#9CA3AF] hover:bg-slate-200 transition-colors">Batal</button>
                        <button type="submit" wire:loading.attr="disabled" class="px-4 py-2 text-xs font-bold rounded-lg bg-[#1a68f0] hover:bg-blue-700 text-white shadow-sm transition-colors">
                            <span wire:loading.remove wire:target="createBanner">Simpan & Tayangkan</span>
                            <span wire:loading wire:target="createBanner">Mengunggah...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    <!-- Modal Edit Limit & Bobot -->
    @if ($editingLimitId)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 dark:bg-black/70 p-4 backdrop-blur-sm">
            <div class="bg-white dark:bg-[#242424] border border-[#E0E0E0] dark:border-[#3F3F46] rounded-2xl w-full max-w-sm p-6 shadow-2xl space-y-4 text-[#212121] dark:text-[#F3F4F6]">
                <h3 class="text-base font-bold text-[#212121] dark:text-[#F3F4F6]">Atur Kuota & Frekuensi Tayang</h3>
                <div class="space-y-3">
                    <div>
                        <label class="block text-xs font-bold text-[#212121] dark:text-[#F3F4F6] mb-1">Limit Tayangan Per Hari</label>
                        <input type="number" wire:model="newLimit" class="w-full px-3 py-2 text-sm rounded-lg border border-slate-200 dark:border-[#3F3F46] bg-white dark:bg-[#333338] text-[#212121] dark:text-[#F3F4F6] focus:outline-none focus:border-[#1a68f0]">
                        @error('newLimit') <span class="text-[11px] text-rose-500 mt-1 block font-medium">{{ $message }}</span> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-[#212121] dark:text-[#F3F4F6] mb-1">Bobot Rotasi Iklan (1 - 100)</label>
                        <input type="number" wire:model="newWeight" class="w-full px-3 py-2 text-sm rounded-lg border border-slate-200 dark:border-[#3F3F46] bg-white dark:bg-[#333338] text-[#212121] dark:text-[#F3F4F6] focus:outline-none focus:border-[#1a68f0]">
                        @error('newWeight') <span class="text-[11px] text-rose-500 mt-1 block font-medium">{{ $message }}</span> @enderror
                    </div>
                </div>
                <div class="flex justify-end gap-2 pt-3 border-t border-slate-100 dark:border-[#3F3F46]">
                    <button wire:click="$set('editingLimitId', null)" class="px-3.5 py-1.5 text-xs font-semibold rounded-lg bg-slate-100 dark:bg-[#333338] text-[#828282] dark:text-[#9CA3AF] hover:bg-slate-200 dark:hover:bg-[#3F3F46] transition-colors">Batal</button>
                    <button wire:click="saveLimits" class="px-4 py-1.5 text-xs font-bold rounded-lg bg-[#1a68f0] hover:bg-blue-700 text-white shadow-sm transition-colors">Simpan</button>
                </div>
            </div>
        </div>
    @endif
</div>
