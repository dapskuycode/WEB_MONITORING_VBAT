<?php

namespace App\Livewire\Admin;

use App\Http\Requests\Admin\StoreInfoContentRequest;
use App\Models\AdminAuditLog;
use App\Models\InfoContent;
use App\Models\LegalContent;
use App\Models\User;
use App\Services\LmsNotificationService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

/**
 * Info center posts and, on the legal tab, versioned legal texts.
 */
class ContentManager extends Component
{
    use WithFileUploads;
    use WithPagination;

    public const LEGAL_TYPES = ['terms' => 'Syarat & Ketentuan', 'privacy' => 'Kebijakan Privasi', 'about' => 'Tentang', 'consent' => 'Persetujuan'];

    #[Locked]
    public string $tab = 'info';

    public ?string $legalType = null;

    public string $legalVersion = '';

    public string $legalContent = '';

    public bool $editing = false;

    #[Locked]
    public ?int $infoId = null;

    public string $title = '';

    public string $category = 'Pengumuman';

    public string $body = '';

    public bool $is_premium = false;

    public ?string $whatsapp_number = null;

    public ?string $cta_label = null;

    public ?string $external_url = null;

    public bool $is_featured_popup = false;

    public bool $publish_now = true;

    public bool $send_notification = false;

    /** @var TemporaryUploadedFile|null */
    public $image = null;

    public ?string $image_url = null;

    public bool $remove_image = false;

    public ?string $flash = null;

    public function boot(): void
    {
        abort_unless((bool) auth()->user()?->isSuperAdmin(), 403);
    }

    public function mount(string $tab = 'info'): void
    {
        $this->tab = $tab;
    }

    /** A published version is never edited: a change is a new version, starting from the current text. */
    public function newLegal(string $type): void
    {
        abort_unless(isset(self::LEGAL_TYPES[$type]), 404);
        $this->closeLegal();
        $this->legalType = $type;
        $this->legalContent = LegalContent::getLatest($type)->content ?? '';
    }

    public function closeLegal(): void
    {
        $this->reset(['legalType', 'legalVersion', 'legalContent']);
        $this->resetValidation();
    }

    public function saveLegal(): void
    {
        $this->validate([
            'legalType' => ['required', Rule::in(array_keys(self::LEGAL_TYPES))],
            'legalVersion' => ['required', 'string', 'max:20', Rule::unique('legal_contents', 'version')->where('type', $this->legalType)],
            'legalContent' => ['required', 'string', 'min:10', 'max:20000'],
        ], ['legalVersion.unique' => 'Nomor versi ini sudah dipakai.']);

        $legal = LegalContent::create([
            'type' => $this->legalType,
            'version' => $this->legalVersion,
            'content' => $this->legalContent,
            'published_at' => now(),
        ]);
        $this->audit('legal_content.published', $legal, null, $legal->only(['type', 'version', 'content']));
        $this->flash = 'Versi baru terbit di aplikasi.';
        $this->closeLegal();
    }

    public function newInfo(): void
    {
        $this->closeForm();
        $this->editing = true;
    }

    public function editInfo(int $id): void
    {
        $item = InfoContent::findOrFail($id);
        $this->closeForm();
        $this->fill($item->only(['title', 'category', 'body', 'is_premium', 'whatsapp_number', 'cta_label', 'external_url', 'is_featured_popup', 'image_url']));
        $this->infoId = $item->id;
        $this->publish_now = $item->published_at !== null;
        $this->editing = true;
    }

    public function closeForm(): void
    {
        $this->reset(['editing', 'infoId', 'title', 'category', 'body', 'is_premium', 'whatsapp_number', 'cta_label', 'external_url', 'is_featured_popup', 'publish_now', 'send_notification', 'image', 'image_url', 'remove_image']);
        $this->resetValidation();
    }

    public function saveInfo(): void
    {
        $rules = StoreInfoContentRequest::baseRules();
        unset($rules['image_url']); // the panel uploads a file instead
        $data = $this->validate(
            [...$rules, 'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048']],
            (new StoreInfoContentRequest)->messages(),
        );

        $item = $this->infoId ? InfoContent::findOrFail($this->infoId) : new InfoContent(['created_by' => auth()->id()]);
        $before = $item->exists ? $this->snapshot($item) : null;

        $item->slug ??= InfoContent::uniqueSlug($data['title']);
        $item->fill([
            'title' => $data['title'],
            'category' => $data['category'],
            'body' => $data['body'],
            'is_premium' => $this->is_premium,
            'whatsapp_number' => $this->whatsapp_number ?: null,
            'cta_label' => $this->cta_label ?: null,
            'external_url' => $this->external_url ?: null,
            'is_featured_popup' => $this->is_featured_popup,
            'published_at' => $this->publish_now ? ($item->published_at ?? now()) : null,
        ]);
        if ($this->image) {
            $path = $this->image->store('info', 'public');
            if ($path === false) {
                $this->addError('image', 'Gambar gagal disimpan. Coba lagi.');

                return;
            }
            $item->image_url = Storage::disk('public')->url($path);
        } elseif ($this->remove_image) {
            $item->image_url = null;
        }
        $item->save();

        $this->audit($before ? 'info_content.updated' : 'info_content.created', $item, $before, $this->snapshot($item));
        $this->flash = $this->publish_now ? 'Informasi terbit di aplikasi.' : 'Informasi disimpan sebagai draf.';
        if ($this->publish_now && $this->send_notification) {
            app(LmsNotificationService::class)->notifyUsers(User::whereIn('role', ['student', 'technician']), "info:{$item->id}", 'info_published', $item->title,
                "Ada informasi baru di kategori {$item->category}. Buka aplikasi VBAT untuk membacanya.", "/info/{$item->slug}", $item->id);
            $this->flash .= ' Notifikasi sedang dikirim.';
        }
        $this->closeForm();
    }

    public function deleteInfo(int $id): void
    {
        $item = InfoContent::findOrFail($id);
        $item->delete();
        $this->audit('info_content.deleted', $item, $this->snapshot($item), null);
        $this->flash = 'Informasi dihapus.';
        $this->closeForm();
    }

    public function render(): View
    {
        if ($this->tab === 'legal') {
            return view('livewire.admin.legal-manager', [
                'types' => self::LEGAL_TYPES,
                'current' => collect(self::LEGAL_TYPES)->map(fn ($name, $type) => LegalContent::getLatest($type)),
                'versions' => LegalContent::latest('published_at')->latest('id')->paginate(10),
            ]);
        }

        return view('livewire.admin.content-manager', [
            'categories' => StoreInfoContentRequest::CATEGORIES,
            'items' => InfoContent::latest('id')->paginate(10),
        ]);
    }

    /** @return array<string, mixed> */
    private function snapshot(InfoContent $item): array
    {
        return $item->only(['slug', 'title', 'category', 'body', 'is_premium', 'external_url', 'is_featured_popup', 'published_at']);
    }

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    private function audit(string $action, InfoContent|LegalContent $item, ?array $before, ?array $after): void
    {
        AdminAuditLog::create([
            'action' => $action,
            'actor_type' => User::class,
            'actor_id' => auth()->id(),
            'target_type' => $item::class,
            'target_id' => $item->id,
            'before_state' => $before,
            'after_state' => $after,
            'reason' => 'Changed by super_admin in the web panel',
            'ip_address' => request()->ip(),
            'user_agent' => substr((string) request()->userAgent(), 0, 255),
        ]);
    }
}
