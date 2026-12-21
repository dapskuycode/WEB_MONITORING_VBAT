<?php

namespace App\Livewire\Admin;

use App\Models\AdminAuditLog;
use App\Models\HelpFaq;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

class FaqManager extends Component
{
    use WithPagination;

    public bool $editing = false;

    #[Locked]
    public ?int $faqId = null;

    public string $category = 'Umum';

    public string $question = '';

    public string $answer = '';

    public int|string $sort_order = 0;

    public ?string $flash = null;

    public function boot(): void
    {
        abort_unless((bool) auth()->user()?->isSuperAdmin(), 403);
    }

    public function newFaq(): void
    {
        $this->closeForm();
        $this->editing = true;
    }

    public function editFaq(int $id): void
    {
        $faq = HelpFaq::findOrFail($id);
        $this->closeForm();
        $this->fill($faq->only(['category', 'question', 'answer', 'sort_order']));
        $this->faqId = $faq->id;
        $this->editing = true;
    }

    public function closeForm(): void
    {
        $this->reset(['editing', 'faqId', 'category', 'question', 'answer', 'sort_order']);
        $this->resetValidation();
    }

    public function saveFaq(): void
    {
        $data = $this->validate(HelpFaq::rules());
        $data['category'] = $data['category'] ?: 'Umum';

        $faq = $this->faqId ? HelpFaq::findOrFail($this->faqId) : new HelpFaq(['is_active' => true]);
        $action = $faq->exists ? 'help_faq.updated' : 'help_faq.created';
        $before = $faq->exists ? $faq->only(['category', 'question', 'answer', 'sort_order']) : null;
        $faq->fill($data)->save();

        $this->audit($action, $faq, $before);
        $this->flash = 'FAQ disimpan.';
        $this->closeForm();
    }

    public function toggleFaq(int $id): void
    {
        $faq = HelpFaq::findOrFail($id);
        $before = $faq->only(['is_active']);
        $faq->update(['is_active' => ! $faq->is_active]);
        $this->audit('help_faq.updated', $faq, $before);
        $this->flash = $faq->is_active ? 'FAQ diaktifkan.' : 'FAQ dinonaktifkan.';
    }

    public function render(): View
    {
        return view('livewire.admin.faq-manager', [
            'faqs' => HelpFaq::orderBy('sort_order')->orderBy('id')->paginate(20),
        ]);
    }

    /** @param  array<string, mixed>|null  $before */
    private function audit(string $action, HelpFaq $faq, ?array $before): void
    {
        AdminAuditLog::create([
            'action' => $action,
            'actor_type' => User::class,
            'actor_id' => auth()->id(),
            'target_type' => HelpFaq::class,
            'target_id' => $faq->id,
            'before_state' => $before,
            'after_state' => $faq->only(['category', 'question', 'answer', 'sort_order', 'is_active']),
            'reason' => 'Changed by super_admin in the web panel',
            'ip_address' => request()->ip(),
            'user_agent' => substr((string) request()->userAgent(), 0, 255),
        ]);
    }
}
