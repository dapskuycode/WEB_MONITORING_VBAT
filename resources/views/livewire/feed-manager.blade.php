<div class="p-6 text-gray-900">
    <div class="mb-6">
        <h1 class="text-2xl font-bold text-gray-900 dark:text-zinc-100">Feed Beranda</h1>
        <p class="text-gray-600 dark:text-zinc-400 mt-1">Atur kampanye, Best Deal, penempatan, dan konfigurasi feed Beranda</p>
    </div>

    @if (session()->has('message'))
        <div class="mb-4 p-4 bg-green-100 border border-green-400 text-green-700 rounded">
            {{ session('message') }}
        </div>
    @endif

    {{-- Tab Navigation --}}
    <div class="border-b border-gray-200 mb-6">
        <nav class="-mb-px flex space-x-8 overflow-x-auto">
            <button wire:click="$set('activeTab', 'campaigns')"
                class="@if($activeTab === 'campaigns') border-blue-500 text-blue-600 @else border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300 @endif whitespace-nowrap py-4 px-1 border-b-2 font-medium">
                Kampanye
            </button>
            <button wire:click="$set('activeTab', 'best-deals')"
                class="@if($activeTab === 'best-deals') border-blue-500 text-blue-600 @else border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300 @endif whitespace-nowrap py-4 px-1 border-b-2 font-medium">
                Best Deal
            </button>
            <button wire:click="$set('activeTab', 'placement')"
                class="@if($activeTab === 'placement') border-blue-500 text-blue-600 @else border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300 @endif whitespace-nowrap py-4 px-1 border-b-2 font-medium">
                Penempatan
            </button>
            <button wire:click="$set('activeTab', 'feed')"
                class="@if($activeTab === 'feed') border-blue-500 text-blue-600 @else border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300 @endif whitespace-nowrap py-4 px-1 border-b-2 font-medium">
                Konfigurasi Feed
            </button>
        </nav>
    </div>

    {{-- Campaigns Tab --}}
    @if($activeTab === 'campaigns')
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            {{-- Campaign Form --}}
            <div class="bg-white p-6 rounded-lg shadow">
                <h2 class="text-lg font-semibold mb-4">{{ $selectedCampaignId ? 'Ubah' : 'Tambah' }} Kampanye</h2>
                <form wire:submit.prevent="saveCampaign" class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700">Judul *</label>
                        <input type="text" wire:model="campaignTitle" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                        @error('campaignTitle') <span class="text-red-600 text-sm">{{ $message }}</span> @enderror
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700">Sponsor *</label>
                        <select wire:model="campaignSponsorId" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                            <option value="">-- Pilih sponsor --</option>
                            @foreach($sponsors as $sponsor)
                                <option value="{{ $sponsor->id }}">{{ $sponsor->name }}</option>
                            @endforeach
                        </select>
                        @error('campaignSponsorId') <span class="text-red-600 text-sm">{{ $message }}</span> @enderror
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700">Jenis penempatan *</label>
                        <select wire:model="campaignPlacementType" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                            <option value="hero_slider">Hero Slider Beranda (16:9 · Slot A)</option>
                            <option value="shop_horizontal">Banner Horizontal Pemisah (3:1 · Slot B)</option>
                            <option value="card_slider">Card Slider Mosaic (4:5 · Slot C)</option>
                            <option value="popup_modal">Pop-Up Iklan Startup</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700">Jenis media</label>
                        <select wire:model="campaignMediaType" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                            <option value="image">Gambar</option>
                            <option value="video">Video</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700">Berkas media</label>
                        <input type="file" wire:model="campaignMediaFile" accept="image/*,video/*" class="mt-1 block w-full">
                        @error('campaignMediaFile') <span class="text-red-600 text-sm">{{ $message }}</span> @enderror
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700">Tautan tujuan</label>
                        <input type="url" wire:model="campaignTargetUrl" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700">Deskripsi</label>
                        <textarea wire:model="campaignDescription" rows="2" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm"></textarea>
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700">Batas harian</label>
                            <input type="number" wire:model="campaignDailyLimit" min="0" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                            @error('campaignDailyLimit') <span class="text-red-600 text-sm">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700">Bobot (prioritas)</label>
                            <input type="number" wire:model="campaignWeight" min="1" max="100" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                            @error('campaignWeight') <span class="text-red-600 text-sm">{{ $message }}</span> @enderror
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700">Tanggal mulai</label>
                            <input type="date" wire:model="campaignStartDate" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700">Tanggal selesai</label>
                            <input type="date" wire:model="campaignEndDate" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                        </div>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700">Status</label>
                        <select wire:model="campaignStatus" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                            <option value="approved">Disetujui (tayang)</option>
                            <option value="pending">Menunggu</option>
                            <option value="draft">Draf</option>
                            <option value="paused">Dijeda</option>
                            <option value="rejected">Ditolak</option>
                        </select>
                    </div>

                    <button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-md hover:bg-blue-700 w-full">
                        {{ $selectedCampaignId ? 'Simpan perubahan' : 'Tambah' }}
                    </button>
                    @if($selectedCampaignId)
                        <button type="button" wire:click="resetCampaignForm" class="px-4 py-2 bg-gray-300 text-gray-700 rounded-md w-full">Batal</button>
                    @endif
                </form>
            </div>

            {{-- Campaign List --}}
            <div class="bg-white p-6 rounded-lg shadow">
                <h2 class="text-lg font-semibold mb-4">Daftar Kampanye</h2>
                <div class="mb-4 space-y-2">
                    <input type="text" wire:model.live="campaignSearch" placeholder="Cari kampanye..." class="block w-full rounded-md border-gray-300 shadow-sm">
                    <select wire:model.live="sponsorFilter" class="block w-full rounded-md border-gray-300 shadow-sm">
                        <option value="">-- Semua sponsor --</option>
                        @foreach($sponsors as $sponsor)
                            <option value="{{ $sponsor->id }}">{{ $sponsor->name }}</option>
                        @endforeach
                    </select>
                    <select wire:model.live="placementFilter" class="block w-full rounded-md border-gray-300 shadow-sm">
                        <option value="">-- Semua penempatan --</option>
                        <option value="hero_slider">Hero Slider (16:9)</option>
                        <option value="shop_horizontal">Banner Horizontal (3:1)</option>
                        <option value="card_slider">Card Slider (4:5)</option>
                        <option value="popup_modal">Pop-Up Iklan</option>
                    </select>
                    <select wire:model.live="statusFilter" class="block w-full rounded-md border-gray-300 shadow-sm">
                        <option value="">-- Semua status --</option>
                        <option value="draft">Draf</option>
                        <option value="active">Aktif</option>
                        <option value="paused">Dijeda</option>
                        <option value="rejected">Ditolak</option>
                    </select>
                </div>
                <div class="space-y-2 max-h-96 overflow-y-auto">
                    @forelse($campaigns as $campaign)
                        <div class="border rounded-lg p-3 hover:bg-gray-50">
                            <div class="flex justify-between items-start">
                                <div class="flex-1">
                                    <h3 class="font-medium">{{ $campaign->title }}</h3>
                                    <p class="text-xs text-gray-600">{{ $campaign->sponsor->name }} • {{ ['hero_slider' => 'Hero Slider', 'shop_horizontal' => 'Banner Horizontal', 'card_slider' => 'Card Slider', 'popup_modal' => 'Pop-Up Iklan'][$campaign->placement_type] ?? $campaign->placement_type }}</p>
                                    <p class="text-xs text-gray-600">{{ $campaign->start_date?->translatedFormat('d M') }} - {{ $campaign->end_date?->translatedFormat('d M') }}</p>
                                    <span class="inline-block px-2 py-1 text-xs rounded mt-1
                                        @if($campaign->status === 'active') bg-green-200 text-green-800
                                        @elseif($campaign->status === 'draft') bg-gray-200 text-gray-800
                                        @elseif($campaign->status === 'rejected') bg-red-200 text-red-800
                                        @else bg-yellow-200 text-yellow-800 @endif">
                                        {{ ['approved' => 'Disetujui', 'active' => 'Aktif', 'pending' => 'Menunggu', 'draft' => 'Draf', 'paused' => 'Dijeda', 'rejected' => 'Ditolak'][$campaign->status] ?? $campaign->status }}
                                    </span>
                                </div>
                                <div class="flex space-x-2 text-xs">
                                    <button wire:click="editCampaign({{ $campaign->id }})" class="text-blue-600 hover:text-blue-800">Ubah</button>
                                    <button wire:click="deleteCampaign({{ $campaign->id }})" onclick="return confirm('Hapus?')" class="text-red-600 hover:text-red-800">Hapus</button>
                                </div>
                            </div>
                        </div>
                    @empty
                        <p class="text-gray-500 text-center py-8">Belum ada kampanye.</p>
                    @endforelse
                </div>
                <div class="mt-4">
                    {{ $campaigns->links() }}
                </div>
            </div>
        </div>
    @endif

    {{-- Best Deals Tab --}}
    @if($activeTab === 'best-deals')
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            {{-- Best Deal Form --}}
            <div class="bg-white p-6 rounded-lg shadow">
                <h2 class="text-lg font-semibold mb-4">{{ $selectedBestDealId ? 'Ubah' : 'Tambah' }} Best Deal</h2>
                <form wire:submit.prevent="saveBestDeal" class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700">Judul *</label>
                        <input type="text" wire:model="bestDealTitle" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                        @error('bestDealTitle') <span class="text-red-600 text-sm">{{ $message }}</span> @enderror
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700">Deskripsi</label>
                        <textarea wire:model="bestDealDescription" rows="2" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm"></textarea>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700">Produk utama</label>
                        <select wire:model="bestDealSponsorProductId" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                            <option value="">-- Pilih produk --</option>
                            @foreach($sponsorProducts as $product)
                                <option value="{{ $product->id }}">{{ $product->name }} ({{ $product->sponsor->name }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700">Gambar banner</label>
                        <input type="file" wire:model="bestDealBannerFile" accept="image/jpeg,image/png,image/webp" class="mt-1 block w-full">
                        @error('bestDealBannerFile') <span class="text-red-500 text-sm">{{ $message }}</span> @enderror
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700">Mulai</label>
                            <input type="datetime-local" wire:model="bestDealStartAt" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700">Selesai</label>
                            <input type="datetime-local" wire:model="bestDealEndAt" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                        </div>
                    </div>
                    <label class="flex items-center">
                        <input type="checkbox" wire:model="bestDealIsActive" class="rounded border-gray-300">
                        <span class="ml-2 text-sm">Aktif</span>
                    </label>
                    <button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-md w-full">
                        {{ $selectedBestDealId ? 'Simpan perubahan' : 'Tambah' }}
                    </button>
                    @if($selectedBestDealId)
                        <button type="button" wire:click="resetBestDealForm" class="px-4 py-2 bg-gray-300 text-gray-700 rounded-md w-full">Batal</button>
                    @endif
                </form>
            </div>

            {{-- Best Deal List --}}
            <div class="bg-white p-6 rounded-lg shadow">
                <h2 class="text-lg font-semibold mb-4">Daftar Best Deal</h2>
                <div class="space-y-2 max-h-96 overflow-y-auto">
                    @forelse($bestDeals as $deal)
                        <div class="border rounded-lg p-3 hover:bg-gray-50">
                            <div class="flex justify-between items-start">
                                <div class="flex-1">
                                    <h3 class="font-medium">{{ $deal->title }}</h3>
                                    <p class="text-xs text-gray-600">{{ $deal->start_at?->translatedFormat('d M H:i') }} - {{ $deal->end_at?->translatedFormat('d M H:i') }}</p>
                                    <p class="text-xs text-gray-600">{{ $deal->products_count ?? 0 }} produk</p>
                                    @if(!$deal->is_active)
                                        <span class="inline-block px-2 py-1 text-xs bg-gray-200 text-gray-700 rounded mt-1">Nonaktif</span>
                                    @endif
                                </div>
                                <div class="flex space-x-2 text-xs">
                                    <button wire:click="editBestDeal({{ $deal->id }})" class="text-blue-600">Ubah</button>
                                    <button wire:click="deleteBestDeal({{ $deal->id }})" onclick="return confirm('Hapus?')" class="text-red-600">Hapus</button>
                                </div>
                            </div>
                        </div>
                    @empty
                        <p class="text-gray-500 text-center py-8">Belum ada Best Deal.</p>
                    @endforelse
                </div>
                <div class="mt-4">
                    {{ $bestDeals->links() }}
                </div>
            </div>
        </div>
    @endif

    {{-- Placement Config Tab --}}
    @if($activeTab === 'placement')
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            {{-- Placement Form --}}
            <div class="bg-white p-6 rounded-lg shadow">
                <h2 class="text-lg font-semibold mb-4">{{ $selectedPlacementId ? 'Ubah' : 'Tambah' }} Penempatan</h2>
                <form wire:submit.prevent="savePlacementConfig" class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700">Jenis *</label>
                        <select wire:model="placementType" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                            <option value="">-- Pilih jenis --</option>
                            <option value="hero">Hero Slider</option>
                            <option value="card">Card Slider</option>
                            <option value="horizontal">Banner Horizontal</option>
                            <option value="popup">Pop-Up Iklan</option>
                        </select>
                        @error('placementType') <span class="text-red-600 text-sm">{{ $message }}</span> @enderror
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700">Probabilitas (%) *</label>
                        <input type="range" wire:model="placementProbability" min="0" max="100" class="w-full">
                        <p class="text-sm text-gray-600 mt-1">{{ $placementProbability }}%</p>
                        @error('placementProbability') <span class="text-red-600 text-sm">{{ $message }}</span> @enderror
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700">Maksimal tayang per hari</label>
                        <input type="number" wire:model="placementMaxDaily" min="0" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                    </div>
                    <label class="flex items-center">
                        <input type="checkbox" wire:model="placementEnabled" class="rounded border-gray-300">
                        <span class="ml-2 text-sm">Aktif</span>
                    </label>
                    <button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-md w-full">Simpan</button>
                    @if($selectedPlacementId)
                        <button type="button" wire:click="resetPlacementForm" class="px-4 py-2 bg-gray-300 text-gray-700 rounded-md w-full">Batal</button>
                    @endif
                </form>
            </div>

            {{-- Placement List --}}
            <div class="bg-white p-6 rounded-lg shadow">
                <h2 class="text-lg font-semibold mb-4">Daftar Penempatan</h2>
                <div class="space-y-2">
                    @forelse($placementConfigs as $config)
                        <div class="border rounded-lg p-3 hover:bg-gray-50">
                            <div class="flex justify-between items-start">
                                <div class="flex-1">
                                    <h3 class="font-medium">{{ ['hero' => 'Hero Slider', 'card' => 'Card Slider', 'horizontal' => 'Banner Horizontal', 'popup' => 'Pop-Up Iklan'][$config->type] ?? $config->type }}</h3>
                                    <p class="text-xs text-gray-600">Probabilitas: {{ $config->probability }}%</p>
                                    @if($config->max_daily_impressions)
                                        <p class="text-xs text-gray-600">Maks. per hari: {{ $config->max_daily_impressions }}</p>
                                    @endif
                                    @if(!$config->enabled)
                                        <span class="inline-block px-2 py-1 text-xs bg-gray-200 text-gray-700 rounded mt-1">Nonaktif</span>
                                    @endif
                                </div>
                                <div class="flex space-x-2 text-xs">
                                    <button wire:click="editPlacementConfig({{ $config->id }})" class="text-blue-600">Ubah</button>
                                    <button wire:click="deletePlacementConfig({{ $config->id }})" onclick="return confirm('Hapus?')" class="text-red-600">Hapus</button>
                                </div>
                            </div>
                        </div>
                    @empty
                        <p class="text-gray-500 text-center py-8">Belum ada konfigurasi penempatan.</p>
                    @endforelse
                </div>
            </div>
        </div>
    @endif

    {{-- Feed Config Tab --}}
    @if($activeTab === 'feed')
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            {{-- Feed Form --}}
            <div class="bg-white p-6 rounded-lg shadow">
                <h2 class="text-lg font-semibold mb-4">{{ $selectedFeedId ? 'Ubah' : 'Tambah' }} Konfigurasi Feed</h2>
                <form wire:submit.prevent="saveFeedConfig" class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700">Jenis feed *</label>
                        <select wire:model="feedType" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                            <option value="">-- Pilih jenis --</option>
                            <option value="partner_feed">Feed Mitra</option>
                            <option value="best_deals">Best Deal</option>
                            <option value="informasi">Informasi</option>
                            <option value="lowongan_kerja">Lowongan Kerja</option>
                            <option value="magang">Magang</option>
                        </select>
                        @error('feedType') <span class="text-red-600 text-sm">{{ $message }}</span> @enderror
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700">Probabilitas (%) *</label>
                        <input type="range" wire:model="feedProbability" min="0" max="100" class="w-full">
                        <p class="text-sm text-gray-600 mt-1">{{ $feedProbability }}%</p>
                        @error('feedProbability') <span class="text-red-600 text-sm">{{ $message }}</span> @enderror
                    </div>
                    <label class="flex items-center">
                        <input type="checkbox" wire:model="feedEnabled" class="rounded border-gray-300">
                        <span class="ml-2 text-sm">Aktif</span>
                    </label>
                    <button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-md w-full">Simpan</button>
                    @if($selectedFeedId)
                        <button type="button" wire:click="resetFeedForm" class="px-4 py-2 bg-gray-300 text-gray-700 rounded-md w-full">Batal</button>
                    @endif
                </form>
            </div>

            {{-- Feed List --}}
            <div class="bg-white p-6 rounded-lg shadow">
                <h2 class="text-lg font-semibold mb-4">Daftar Konfigurasi Feed</h2>
                <div class="space-y-2">
                    @forelse($feedConfigs as $config)
                        <div class="border rounded-lg p-3 hover:bg-gray-50">
                            <div class="flex justify-between items-start">
                                <div class="flex-1">
                                    <h3 class="font-medium">{{ ['partner_feed' => 'Feed Mitra', 'best_deals' => 'Best Deal', 'informasi' => 'Informasi', 'lowongan_kerja' => 'Lowongan Kerja', 'magang' => 'Magang'][$config->feed_type] ?? $config->feed_type }}</h3>
                                    <p class="text-xs text-gray-600">Probabilitas: {{ $config->probability }}%</p>
                                    @if(!$config->enabled)
                                        <span class="inline-block px-2 py-1 text-xs bg-gray-200 text-gray-700 rounded mt-1">Nonaktif</span>
                                    @endif
                                </div>
                                <div class="flex space-x-2 text-xs">
                                    <button wire:click="editFeedConfig({{ $config->id }})" class="text-blue-600">Ubah</button>
                                    <button wire:click="deleteFeedConfig({{ $config->id }})" onclick="return confirm('Hapus?')" class="text-red-600">Hapus</button>
                                </div>
                            </div>
                        </div>
                    @empty
                        <p class="text-gray-500 text-center py-8">Belum ada konfigurasi feed.</p>
                    @endforelse
                </div>
            </div>
        </div>
    @endif
</div>
