<?php

namespace App\Livewire;

use App\Models\BestDeal;
use App\Models\Campaign;
use App\Models\FeedConfig;
use App\Models\PlacementConfig;
use App\Models\Sponsor;
use App\Models\SponsorProduct;
use App\Support\CampaignMediaRules;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

class FeedManager extends Component
{
    use WithFileUploads, WithPagination;

    public $activeTab = 'campaigns';

    // Campaign properties
    public $selectedCampaignId = null;

    public $campaignTitle = '';

    public $campaignSponsorId = null;

    public $campaignPlacementType = 'hero_slider';

    public $campaignMediaFile = null;

    public $campaignMediaType = 'image';

    public $campaignTargetUrl = '';

    public $campaignDescription = '';

    public $campaignDailyLimit = 1000;

    public $campaignWeight = 1;

    public $campaignStartDate = '';

    public $campaignEndDate = '';

    public $campaignStatus = 'draft';

    // BestDeal properties
    public $selectedBestDealId = null;

    public $bestDealTitle = '';

    public $bestDealDescription = '';

    public $bestDealBannerFile = null;

    public $bestDealStartAt = '';

    public $bestDealEndAt = '';

    public $bestDealIsActive = true;

    public $bestDealSponsorProductId = null;

    public $bestDealProducts = [];

    /** Placement values read by the /banners/* endpoints (PlacementConfig::placement_type). */
    public const PLACEMENTS = ['hero_slider' => 'Hero Slider', 'horizontal_infeed' => 'Banner Horizontal', 'card_infeed' => 'Card Slider', 'popup' => 'Pop-Up Iklan', 'best_deal' => 'Best Deal'];

    /** Feeds and their banner types as read by FeedService. */
    public const FEEDS = ['home' => 'Beranda', 'shop' => 'Belanja'];

    public const FEED_BANNERS = ['hero_slider' => 'Hero Slider', 'shop_horizontal' => 'Banner Horizontal', 'card_slider' => 'Card Slider', 'popup_modal' => 'Pop-Up Iklan'];

    // PlacementConfig properties
    public $selectedPlacementId = null;

    public $placementType = 'hero_slider';

    public $placementEnabled = true;

    /** Percent on the page, 0-1 in the database. */
    public $placementProbability = 50;

    public int|string $placementMaxSlots = 3;

    public int|string|null $placementInterval = null;

    // FeedConfig properties
    public $selectedFeedId = null;

    public $feedType = 'home';

    public string $feedBannerType = 'hero_slider';

    public $feedEnabled = true;

    public int|string $feedInterval = 8;

    public int|string $feedMaxBanners = 3;

    // Filters
    public $campaignSearch = '';

    public $sponsorFilter = '';

    public $placementFilter = '';

    public $statusFilter = '';

    public function mount()
    {
        $this->resetCampaignForm();
        $this->resetBestDealForm();
        $this->resetPlacementForm();
        $this->resetFeedForm();
    }

    public function render()
    {
        return view('livewire.feed-manager', [
            'campaigns' => $this->getCampaigns(),
            'sponsors' => Sponsor::where('is_active', true)->orderBy('name')->get(),
            'bestDeals' => BestDeal::with('products')->paginate(10),
            'sponsorProducts' => SponsorProduct::where('is_active', true)->get(),
            'placementConfigs' => PlacementConfig::all(),
            'feedConfigs' => FeedConfig::all(),
        ])->layout('layouts.admin', ['title' => 'Feed Beranda', 'pageTitle' => 'Feed Beranda']);
    }

    private function getCampaigns()
    {
        return Campaign::with('sponsor')
            ->when($this->campaignSearch, fn ($q) => $q->where('title', 'like', "%{$this->campaignSearch}%"))
            ->when($this->sponsorFilter, fn ($q) => $q->where('sponsor_id', $this->sponsorFilter))
            ->when($this->placementFilter, fn ($q) => $q->where('placement_type', $this->placementFilter))
            // Campaigns made here are saved as approved; older rows and the sponsor lifecycle say active.
            ->when($this->statusFilter, fn ($q) => $q->whereIn('status', $this->statusFilter === 'active' ? ['active', 'approved'] : [$this->statusFilter]))
            ->orderBy('created_at', 'desc')
            ->paginate(10);
    }

    // ===== CAMPAIGN CRUD =====
    public function saveCampaign()
    {
        $this->validate([
            'campaignTitle' => 'required|string|max:255',
            'campaignSponsorId' => 'required|exists:sponsors,id',
            'campaignPlacementType' => 'required|in:hero_slider,shop_horizontal,card_slider,popup_modal,hero,card,horizontal,popup',
            'campaignTargetUrl' => 'nullable|url',
            'campaignMediaFile' => CampaignMediaRules::media(false),
            'campaignDailyLimit' => 'required|integer|min:0',
            'campaignWeight' => 'required|integer|min:1|max:100',
        ], [
            'campaignDailyLimit.required' => 'Limit harian wajib diisi (0 = tanpa batas).',
            'campaignDailyLimit.integer' => 'Limit harian harus berupa bilangan bulat.',
            'campaignDailyLimit.min' => 'Limit harian tidak boleh negatif (0 = tanpa batas).',
            'campaignWeight.required' => 'Bobot wajib diisi.',
            'campaignWeight.integer' => 'Bobot harus berupa bilangan bulat.',
            'campaignWeight.min' => 'Bobot minimal 1.',
            'campaignWeight.max' => 'Bobot maksimal 100.',
        ]);

        $normalizedPlacement = match ($this->campaignPlacementType) {
            'hero' => 'hero_slider',
            'horizontal' => 'shop_horizontal',
            'card' => 'card_slider',
            'popup' => 'popup_modal',
            default => $this->campaignPlacementType,
        };

        $data = [
            'title' => $this->campaignTitle,
            'sponsor_id' => $this->campaignSponsorId,
            'placement_type' => $normalizedPlacement,
            'media_type' => $this->campaignMediaType,
            'target_url' => $this->campaignTargetUrl,
            'description' => $this->campaignDescription,
            'daily_limit' => $this->campaignDailyLimit,
            'weight' => $this->campaignWeight,
            'start_date' => $this->campaignStartDate ?: null,
            'end_date' => $this->campaignEndDate ?: null,
            'status' => $this->campaignStatus,
        ];

        if ($this->campaignMediaFile) {
            $data['media_path'] = $this->campaignMediaFile->store('campaigns', 'public');
        }

        if ($this->selectedCampaignId) {
            $campaign = Campaign::findOrFail($this->selectedCampaignId);
            $campaign->update($data);
        } else {
            $campaign = Campaign::create($data);
        }

        session()->flash('message', $this->selectedCampaignId ? 'Kampanye diperbarui.' : 'Kampanye ditambahkan.');
        $this->resetCampaignForm();
    }

    public function editCampaign($id)
    {
        $campaign = Campaign::findOrFail($id);
        $this->selectedCampaignId = $campaign->id;
        $this->campaignTitle = $campaign->title;
        $this->campaignSponsorId = $campaign->sponsor_id;
        $this->campaignPlacementType = $campaign->placement_type;
        $this->campaignMediaType = $campaign->media_type;
        $this->campaignTargetUrl = $campaign->target_url;
        $this->campaignDescription = $campaign->description;
        $this->campaignDailyLimit = $campaign->daily_limit;
        $this->campaignWeight = $campaign->weight;
        $this->campaignStartDate = $campaign->start_date?->format('Y-m-d');
        $this->campaignEndDate = $campaign->end_date?->format('Y-m-d');
        $this->campaignStatus = $campaign->status;
    }

    public function deleteCampaign($id)
    {
        Campaign::findOrFail($id)->delete();
        session()->flash('message', 'Kampanye dihapus.');
        $this->resetCampaignForm();
    }

    public function resetCampaignForm()
    {
        $this->selectedCampaignId = null;
        $this->campaignTitle = '';
        $this->campaignSponsorId = null;
        $this->campaignPlacementType = 'hero_slider';
        $this->campaignMediaFile = null;
        $this->campaignMediaType = 'image';
        $this->campaignTargetUrl = '';
        $this->campaignDescription = '';
        $this->campaignDailyLimit = 1000;
        $this->campaignWeight = 1;
        $this->campaignStartDate = '';
        $this->campaignEndDate = '';
        $this->campaignStatus = 'approved';
    }

    // ===== BEST DEAL CRUD =====
    public function saveBestDeal()
    {
        $this->validate([
            'bestDealTitle' => 'required|string|max:255',
            'bestDealSponsorProductId' => 'nullable|exists:sponsor_products,id',
            // BUG-026: banner hanya gambar aman (tanpa SVG/HTML); nullable agar banner lama tetap saat edit.
            'bestDealBannerFile' => CampaignMediaRules::thumbnail(),
        ], [
            'bestDealBannerFile.image' => CampaignMediaRules::MESSAGES['thumbnailFile.image'],
            'bestDealBannerFile.mimes' => CampaignMediaRules::MESSAGES['thumbnailFile.mimes'],
            'bestDealBannerFile.mimetypes' => CampaignMediaRules::MESSAGES['thumbnailFile.mimetypes'],
        ]);

        $data = [
            'title' => $this->bestDealTitle,
            'description' => $this->bestDealDescription,
            'start_at' => $this->bestDealStartAt ?: null,
            'end_at' => $this->bestDealEndAt ?: null,
            'is_active' => $this->bestDealIsActive,
            'sponsor_product_id' => $this->bestDealSponsorProductId,
            'selected_by' => auth()->id(),
            'selection_type' => 'admin',
        ];

        if ($this->bestDealBannerFile) {
            $data['banner_path'] = $this->bestDealBannerFile->store('best-deals', 'public');
        }

        if ($this->selectedBestDealId) {
            $bestDeal = BestDeal::findOrFail($this->selectedBestDealId);
            $bestDeal->update($data);
        } else {
            $bestDeal = BestDeal::create($data);
        }

        // Sync products
        if (! empty($this->bestDealProducts)) {
            $bestDeal->products()->sync($this->bestDealProducts);
        }

        session()->flash('message', $this->selectedBestDealId ? 'Best Deal diperbarui.' : 'Best Deal ditambahkan.');
        $this->resetBestDealForm();
    }

    public function editBestDeal($id)
    {
        $deal = BestDeal::with('products')->findOrFail($id);
        $this->selectedBestDealId = $deal->id;
        $this->bestDealTitle = $deal->title;
        $this->bestDealDescription = $deal->description;
        $this->bestDealStartAt = $deal->start_at?->format('Y-m-d H:i');
        $this->bestDealEndAt = $deal->end_at?->format('Y-m-d H:i');
        $this->bestDealIsActive = $deal->is_active;
        $this->bestDealSponsorProductId = $deal->sponsor_product_id;
        $this->bestDealProducts = $deal->products->pluck('id')->toArray();
    }

    public function deleteBestDeal($id)
    {
        BestDeal::findOrFail($id)->delete();
        session()->flash('message', 'Best Deal dihapus.');
        $this->resetBestDealForm();
    }

    public function resetBestDealForm()
    {
        $this->selectedBestDealId = null;
        $this->bestDealTitle = '';
        $this->bestDealDescription = '';
        $this->bestDealBannerFile = null;
        $this->bestDealStartAt = '';
        $this->bestDealEndAt = '';
        $this->bestDealIsActive = true;
        $this->bestDealSponsorProductId = null;
        $this->bestDealProducts = [];
    }

    // ===== PLACEMENT CONFIG CRUD =====
    public function savePlacementConfig()
    {
        $this->validate([
            'placementType' => ['required', 'string', 'in:'.implode(',', array_keys(self::PLACEMENTS))],
            'placementProbability' => 'required|integer|min:0|max:100',
            'placementMaxSlots' => 'required|integer|min:1|max:20',
            'placementInterval' => 'nullable|integer|min:1|max:100',
        ], attributes: ['placementMaxSlots' => 'jumlah iklan', 'placementInterval' => 'frekuensi']);

        // One general row per placement (tier_id null), the row the banner endpoints read.
        $config = $this->selectedPlacementId
            ? PlacementConfig::whereKey($this->selectedPlacementId)->firstOrFail()
            : PlacementConfig::firstOrNew(['placement_type' => $this->placementType, 'tier_id' => null]);
        $config->fill([
            'placement_type' => $this->placementType,
            'is_active' => (bool) $this->placementEnabled,
            'target_probability' => $this->placementProbability / 100,
            'max_slots' => (int) $this->placementMaxSlots,
            'insertion_interval' => $this->placementInterval === null || $this->placementInterval === '' ? null : (int) $this->placementInterval,
        ])->save();

        session()->flash('message', 'Penempatan disimpan.');
        $this->resetPlacementForm();
    }

    public function editPlacementConfig($id)
    {
        $config = PlacementConfig::whereKey($id)->firstOrFail();
        $this->selectedPlacementId = $config->id;
        $this->placementType = $config->placement_type;
        $this->placementEnabled = $config->is_active;
        $this->placementProbability = (int) round($config->target_probability * 100);
        $this->placementMaxSlots = $config->max_slots;
        $this->placementInterval = $config->insertion_interval;
    }

    public function deletePlacementConfig($id)
    {
        PlacementConfig::findOrFail($id)->delete();
        session()->flash('message', 'Penempatan dihapus.');
        $this->resetPlacementForm();
    }

    public function resetPlacementForm()
    {
        $this->resetValidation();
        $this->selectedPlacementId = null;
        $this->placementType = 'hero_slider';
        $this->placementEnabled = true;
        $this->placementProbability = 50;
        $this->placementMaxSlots = 3;
        $this->placementInterval = null;
    }

    // ===== FEED CONFIG CRUD =====
    public function saveFeedConfig()
    {
        $this->validate([
            'feedType' => ['required', 'string', 'in:'.implode(',', array_keys(self::FEEDS))],
            'feedBannerType' => ['required', 'string', 'in:'.implode(',', array_keys(self::FEED_BANNERS))],
            'feedInterval' => 'required|integer|min:1|max:100',
            'feedMaxBanners' => 'required|integer|min:0|max:20',
        ], attributes: ['feedInterval' => 'frekuensi', 'feedMaxBanners' => 'jumlah banner']);

        $config = $this->selectedFeedId
            ? FeedConfig::whereKey($this->selectedFeedId)->firstOrFail()
            : FeedConfig::firstOrNew(['feed_type' => $this->feedType, 'banner_type' => $this->feedBannerType]);
        $config->fill([
            'feed_type' => $this->feedType,
            'banner_type' => $this->feedBannerType,
            'is_active' => (bool) $this->feedEnabled,
            'insertion_interval' => (int) $this->feedInterval,
            'max_banners' => (int) $this->feedMaxBanners,
        ])->save();

        session()->flash('message', 'Konfigurasi feed disimpan.');
        $this->resetFeedForm();
    }

    public function editFeedConfig($id)
    {
        $config = FeedConfig::whereKey($id)->firstOrFail();
        $this->selectedFeedId = $config->id;
        $this->feedType = $config->feed_type;
        $this->feedBannerType = $config->banner_type;
        $this->feedEnabled = $config->is_active;
        $this->feedInterval = $config->insertion_interval;
        $this->feedMaxBanners = $config->max_banners ?? ($config->metadata['max_banners'] ?? 5);
    }

    public function deleteFeedConfig($id)
    {
        FeedConfig::findOrFail($id)->delete();
        session()->flash('message', 'Konfigurasi feed dihapus.');
        $this->resetFeedForm();
    }

    public function resetFeedForm()
    {
        $this->resetValidation();
        $this->selectedFeedId = null;
        $this->feedType = 'home';
        $this->feedBannerType = 'hero_slider';
        $this->feedEnabled = true;
        $this->feedInterval = 8;
        $this->feedMaxBanners = 3;
    }
}
