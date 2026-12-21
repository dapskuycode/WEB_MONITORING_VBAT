<?php

namespace App\Livewire\Admin;

use App\Models\AdminAuditLog;
use App\Models\DeviceBrand;
use App\Models\DeviceModel;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

class DeviceCatalogManager extends Component
{
    use WithFileUploads, WithPagination;

    public bool $editingBrand = false;

    #[Locked]
    public ?int $brandId = null;

    public string $name = '';

    public string $slug = '';

    public int|string $sort_order = 0;

    public bool $is_popular = false;

    /** @var TemporaryUploadedFile|null */
    public $logo = null;

    /** The brand whose models are listed. */
    #[Locked]
    public ?int $openBrandId = null;

    public bool $editingModel = false;

    #[Locked]
    public ?int $modelId = null;

    public string $series_name = '';

    public string $model_name = '';

    public bool $has_course = false;

    public bool $has_sparepart = false;

    public bool $is_latest = false;

    public ?string $flash = null;

    public function boot(): void
    {
        abort_unless((bool) auth()->user()?->isSuperAdmin(), 403);
    }

    public function newBrand(): void
    {
        $this->closeBrand();
        $this->editingBrand = true;
    }

    public function editBrand(int $id): void
    {
        $brand = DeviceBrand::findOrFail($id);
        $this->closeBrand();
        $this->fill($brand->only(['name', 'slug', 'sort_order', 'is_popular']));
        $this->brandId = $brand->id;
        $this->editingBrand = true;
    }

    public function closeBrand(): void
    {
        $this->reset(['editingBrand', 'brandId', 'name', 'slug', 'sort_order', 'is_popular', 'logo']);
        $this->resetValidation();
    }

    public function saveBrand(): void
    {
        $this->slug = Str::slug($this->slug ?: $this->name);
        $data = $this->validate([
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'slug' => ['required', 'string', 'max:120', Rule::unique('device_brands', 'slug')->ignore($this->brandId)],
            'sort_order' => ['required', 'integer', 'min:0'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ], ['slug.unique' => 'Slug ini sudah dipakai brand lain.']);
        unset($data['logo']);

        $brand = $this->brandId ? DeviceBrand::findOrFail($this->brandId) : new DeviceBrand(['is_active' => true]);
        $before = $brand->exists ? $brand->getAttributes() : null;
        $brand->fill($data + ['is_popular' => $this->is_popular]);
        if ($this->logo) {
            $path = $this->logo->store('brands', 'public');
            if ($path === false) {
                $this->addError('logo', 'Gambar gagal disimpan. Coba lagi.');

                return;
            }
            $brand->logo_url = Storage::disk('public')->url($path);
        }
        $brand->save();

        $this->audit($before ? 'device_brand.updated' : 'device_brand.created', $brand, $before);
        $this->flash = 'Brand disimpan.';
        $this->closeBrand();
    }

    public function toggleBrand(int $id): void
    {
        $brand = DeviceBrand::findOrFail($id);
        $before = $brand->getAttributes();
        $brand->update(['is_active' => ! $brand->is_active]);
        $this->audit('device_brand.updated', $brand, $before);
        $this->flash = $brand->is_active ? 'Brand diaktifkan.' : 'Brand dinonaktifkan.';
    }

    public function deleteBrand(int $id): void
    {
        $brand = DeviceBrand::findOrFail($id);
        // The foreign key cascades, so deleting would silently drop the models too.
        if ($brand->models()->exists()) {
            $this->flash = "Brand {$brand->name} masih punya model. Nonaktifkan saja.";

            return;
        }
        $before = $brand->getAttributes();
        $brand->delete();
        $this->audit('device_brand.deleted', $brand, $before);
        $this->flash = 'Brand dihapus.';
        $this->closeBrand();
        if ($this->openBrandId === $id) {
            $this->closeModels();
        }
    }

    public function showModels(int $id): void
    {
        $this->closeModels();
        $this->openBrandId = DeviceBrand::findOrFail($id)->id;
        $this->resetPage('models');
    }

    public function closeModels(): void
    {
        $this->closeModel();
        $this->openBrandId = null;
    }

    public function newModel(): void
    {
        $this->closeModel();
        $this->editingModel = true;
    }

    public function editModel(int $id): void
    {
        $model = $this->openModel($id);
        $this->closeModel();
        $this->fill($model->only(['series_name', 'model_name', 'has_course', 'has_sparepart', 'is_latest']));
        $this->modelId = $model->id;
        $this->editingModel = true;
    }

    public function closeModel(): void
    {
        $this->reset(['editingModel', 'modelId', 'series_name', 'model_name', 'has_course', 'has_sparepart', 'is_latest']);
        $this->resetValidation();
    }

    public function saveModel(): void
    {
        $data = $this->validate([
            'series_name' => ['required', 'string', 'max:100'],
            'model_name' => ['required', 'string', 'max:160'],
        ]);

        $model = $this->modelId
            ? $this->openModel($this->modelId)
            : new DeviceModel(['device_brand_id' => DeviceBrand::findOrFail($this->openBrandId)->id, 'is_active' => true]);
        $before = $model->exists ? $model->getAttributes() : null;
        $model->fill($data + [
            'has_course' => $this->has_course,
            'has_sparepart' => $this->has_sparepart,
            'is_latest' => $this->is_latest,
        ])->save();

        $this->audit($before ? 'device_model.updated' : 'device_model.created', $model, $before);
        $this->flash = 'Model disimpan.';
        $this->closeModel();
    }

    public function toggleModel(int $id): void
    {
        $model = $this->openModel($id);
        $before = $model->getAttributes();
        $model->update(['is_active' => ! $model->is_active]);
        $this->audit('device_model.updated', $model, $before);
        $this->flash = $model->is_active ? 'Model diaktifkan.' : 'Model dinonaktifkan.';
    }

    public function render(): View
    {
        $open = $this->openBrandId ? DeviceBrand::find($this->openBrandId) : null;

        return view('livewire.admin.device-catalog-manager', [
            'brands' => DeviceBrand::withCount('models')->orderBy('sort_order')->orderBy('name')->paginate(20),
            'openBrand' => $open,
            'models' => $open?->models()->orderBy('series_name')->orderBy('model_name')->paginate(20, pageName: 'models'),
        ]);
    }

    private function openModel(int $id): DeviceModel
    {
        return DeviceModel::where('device_brand_id', $this->openBrandId)->findOrFail($id);
    }

    /** @param  array<string, mixed>|null  $before */
    private function audit(string $action, DeviceBrand|DeviceModel $item, ?array $before): void
    {
        AdminAuditLog::create([
            'action' => $action,
            'actor_type' => User::class,
            'actor_id' => auth()->id(),
            'target_type' => $item::class,
            'target_id' => $item->getKey(),
            'before_state' => $before,
            'after_state' => str_ends_with($action, '.deleted') ? null : $item->getAttributes(),
            'reason' => 'Changed by super_admin in the web panel',
            'ip_address' => request()->ip(),
            'user_agent' => substr((string) request()->userAgent(), 0, 255),
        ]);
    }
}
