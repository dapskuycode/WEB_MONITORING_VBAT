<?php

namespace App\Livewire\Admin;

use App\Models\AdminAuditLog;
use App\Models\OfficialStoreProduct;
use App\Models\User;
use App\Support\ProductLinkRules;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

class OfficialStoreManager extends Component
{
    use WithFileUploads, WithPagination;

    public const CATEGORIES = ['E-book', 'Kaos & Apparel', 'Merchandise'];

    public bool $editing = false;

    #[Locked]
    public ?int $productId = null;

    public string $name = '';

    public string $category = 'Merchandise';

    public int|string $price = '';

    public string $badge = 'Resmi';

    public ?string $description = '';

    public ?string $marketplace_url = '';

    public int|string $sort_order = 0;

    /** @var TemporaryUploadedFile|null */
    public $image = null;

    public ?string $flash = null;

    public function boot(): void
    {
        abort_unless((bool) auth()->user()?->isSuperAdmin(), 403);
    }

    public function newProduct(): void
    {
        $this->closeForm();
        $this->editing = true;
    }

    public function edit(int $id): void
    {
        $product = OfficialStoreProduct::findOrFail($id);
        $this->closeForm();
        $this->fill($product->only(['name', 'category', 'badge', 'description', 'marketplace_url', 'sort_order']));
        $this->price = (int) round((float) $product->price);
        $this->productId = $product->id;
        $this->editing = true;
    }

    public function closeForm(): void
    {
        $this->reset(['editing', 'productId', 'name', 'category', 'price', 'badge', 'description', 'marketplace_url', 'sort_order', 'image']);
        $this->resetValidation();
    }

    public function save(): void
    {
        $data = $this->validate([
            'name' => ['required', 'string', 'max:200'],
            'category' => ['required', Rule::in(self::CATEGORIES)],
            'price' => ['required', 'integer', 'min:0', 'max:999999999'],
            'badge' => ['required', 'string', 'max:40'],
            'description' => ['nullable', 'string', 'max:2000'],
            'marketplace_url' => ['required', ...ProductLinkRules::marketplace()],
            'sort_order' => ['required', 'integer', 'min:0'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ], ['marketplace_url.required' => 'Link Shopee atau Tokopedia wajib diisi.']);
        unset($data['image']);

        $product = $this->productId ? OfficialStoreProduct::findOrFail($this->productId) : new OfficialStoreProduct(['is_active' => true]);
        $before = $product->exists ? $product->getAttributes() : null;
        $product->slug ??= $this->uniqueSlug($data['name']);
        // v1 sells through the marketplaces only.
        $product->fill($data + ['fulfillment_type' => 'marketplace']);
        if ($this->image) {
            $path = $this->image->store('official-store', 'public');
            if ($path === false) {
                $this->addError('image', 'Gambar gagal disimpan. Coba lagi.');

                return;
            }
            $product->image_url = Storage::disk('public')->url($path);
        }
        $product->save();

        $this->audit($before ? 'official_store_product.updated' : 'official_store_product.created', $product, $before);
        $this->flash = 'Produk disimpan.';
        $this->closeForm();
    }

    public function toggle(int $id): void
    {
        $product = OfficialStoreProduct::findOrFail($id);
        $before = $product->getAttributes();
        $product->update(['is_active' => ! $product->is_active]);
        $this->audit('official_store_product.updated', $product, $before);
        $this->flash = $product->is_active ? 'Produk ditampilkan.' : 'Produk disembunyikan.';
    }

    public function render(): View
    {
        return view('livewire.admin.official-store-manager', [
            'products' => OfficialStoreProduct::orderBy('sort_order')->orderByDesc('id')->paginate(20),
        ]);
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'produk';
        $slug = $base;
        for ($i = 2; OfficialStoreProduct::where('slug', $slug)->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }

    /** @param  array<string, mixed>|null  $before */
    private function audit(string $action, OfficialStoreProduct $product, ?array $before): void
    {
        AdminAuditLog::create([
            'action' => $action,
            'actor_type' => User::class,
            'actor_id' => auth()->id(),
            'target_type' => OfficialStoreProduct::class,
            'target_id' => $product->id,
            'before_state' => $before,
            'after_state' => $product->getAttributes(),
            'reason' => 'Changed by super_admin in the web panel',
            'ip_address' => request()->ip(),
            'user_agent' => substr((string) request()->userAgent(), 0, 255),
        ]);
    }
}
