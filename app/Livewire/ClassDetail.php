<?php

namespace App\Livewire;

use App\Models\AccessRule;
use App\Models\Course;
use App\Models\Entitlement;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\ClassReadinessService;
use App\Services\LmsAuthoringService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Detail satu kelas: info, peserta & akses, dan publikasi.
 */
class ClassDetail extends Component
{
    use WithFileUploads;
    use WithPagination;

    public const SOURCES = ['purchase' => 'Beli', 'admin' => 'Diberi admin', 'subscription' => 'Langganan'];

    #[Locked]
    public ?int $courseId = null;

    #[Locked]
    public int $revision = 1;

    #[Url]
    public string $tab = 'info';

    public ?string $flash = null;

    public string $title = '';

    public string $type = Course::TYPE_ANDROID;

    public string $description = '';

    public ?int $prerequisiteId = null;

    public ?TemporaryUploadedFile $cover = null;

    public string $grantEmail = '';

    public string $grantUntil = '';

    public string $grantReason = '';

    #[Locked]
    public ?int $editingEntitlementId = null;

    public string $editUntil = '';

    public string $editReason = '';

    public function boot(): void
    {
        abort_unless((bool) auth()->user()?->isSuperAdmin(), 403);
    }

    public function mount(?int $courseId = null): void
    {
        if ($courseId !== null) {
            $this->courseId = $courseId;
            $this->loadCourse();
        }
    }

    public function save(LmsAuthoringService $service): void
    {
        $this->validate(['cover' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:4096']);
        $creating = $this->courseId === null;
        $course = $creating ? null : $this->course();
        $path = $course?->thumbnail_path;
        if ($this->cover) {
            $path = $this->cover->store('learning/covers', 'public');
        }

        $saved = $this->attempt(fn () => $service->saveCourse([
            'title' => $this->title, 'type' => $this->type, 'description' => $this->description,
            'prerequisite_course_id' => $this->prerequisiteId, 'status' => $course->status ?? 'draft',
            'thumbnail_path' => $path, 'expected_revision' => $this->revision,
        ], $this->courseId));
        if (! $saved) {
            if ($this->cover && $path) {
                Storage::disk('public')->delete($path);
            }

            return;
        }
        $this->cover = null;

        if ($creating) {
            $this->redirectRoute('admin.classes.show', ['course' => $saved->id], navigate: true);

            return;
        }
        $this->loadCourse();
        $this->flash = 'Info kelas tersimpan.';
    }

    public function publish(LmsAuthoringService $service, ClassReadinessService $readiness): void
    {
        if (! $readiness->isReady($readiness->checklist($this->course()))) {
            $this->addError('publish', 'Lengkapi semua poin wajib sebelum menerbitkan.');

            return;
        }
        $this->changeStatus($service, 'published', 'Kelas diterbitkan.');
    }

    public function unpublish(LmsAuthoringService $service): void
    {
        $this->changeStatus($service, 'draft', 'Kelas ditarik ke Draft.');
    }

    public function archive(LmsAuthoringService $service): void
    {
        if ($this->attempt(fn () => $service->archive($this->course(), $this->revision))) {
            $this->loadCourse();
            $this->flash = 'Kelas diarsipkan.';
        }
    }

    public function grant(AuditLogService $audit): void
    {
        $type = $this->accessType();
        abort_if($type === null, 422);
        $this->validate([
            'grantEmail' => 'required|email',
            'grantUntil' => 'nullable|date|after_or_equal:today',
            'grantReason' => 'required|string|min:3|max:500',
        ], ['grantReason.required' => 'Alasan wajib diisi.']);
        $user = User::where('email', mb_strtolower(trim($this->grantEmail)))->first();
        if (! $user) {
            $this->addError('grantEmail', 'Tidak ada akun dengan email ini.');

            return;
        }

        DB::transaction(function () use ($user, $type, $audit) {
            $entitlement = Entitlement::create([
                'user_id' => $user->id, 'package_type' => $type, 'status' => Entitlement::STATUS_ACTIVE,
                'starts_at' => now(), 'expires_at' => $this->endOfDay($this->grantUntil),
                'source' => 'admin', 'note' => $this->grantReason,
            ]);
            $granted = $entitlement->getAttributes();
            if ($type !== Entitlement::PACKAGE_PREMIUM) {
                // Hardware Solution also needs premium, for the same period as the class.
                $premium = $entitlement->replicate()->fill([
                    'package_type' => Entitlement::PACKAGE_PREMIUM,
                    'transaction_reference' => $this->pairReference($entitlement),
                ]);
                $premium->save();
                $granted['premium_entitlement_id'] = $premium->id;
            }
            $audit->log('admin', auth()->user()?->id, 'entitlement.granted', $entitlement, null, null, $granted);
        });
        $this->reset('grantEmail', 'grantUntil', 'grantReason');
        $this->flash = 'Akses diberikan ke '.$user->email.'.';
    }

    public function editAccess(int $id): void
    {
        $entitlement = $this->entitlement($id);
        $this->editingEntitlementId = $entitlement->id;
        $this->editUntil = $entitlement->expires_at?->format('Y-m-d') ?? '';
        $this->editReason = '';
        $this->resetValidation();
    }

    public function extend(AuditLogService $audit): void
    {
        $this->validate(['editUntil' => 'nullable|date|after_or_equal:today', 'editReason' => 'required|string|min:3|max:500'], ['editReason.required' => 'Alasan wajib diisi.']);
        $this->changeAccess($audit, 'entitlement.extended', [
            'expires_at' => $this->endOfDay($this->editUntil), 'status' => Entitlement::STATUS_ACTIVE,
        ], 'Masa akses diperbarui.');
    }

    public function revoke(AuditLogService $audit): void
    {
        $this->validate(['editReason' => 'required|string|min:3|max:500'], ['editReason.required' => 'Alasan wajib diisi.']);
        $this->changeAccess($audit, 'entitlement.revoked', ['status' => Entitlement::STATUS_REVOKED], 'Akses dicabut.');
    }

    public function render(ClassReadinessService $readiness): View
    {
        $course = $this->courseId ? $this->course() : null;
        $type = $this->accessType();
        $participants = null;
        $rules = collect();
        if ($course && $this->tab === 'participants' && $type !== null) {
            $participants = Entitlement::with('user:id,name,email')
                ->whereHas('user')
                ->whereIn('package_type', $this->grantedBy($type))
                ->latest('id')->paginate(10);
            $rules = AccessRule::withCount('emails')->where('is_active', true)->where('benefit', 'free')->get()
                ->filter(fn (AccessRule $rule) => $rule->covers($type))->values();
        }
        $checklist = $course && $this->tab === 'publish' ? $readiness->checklist($course) : [];

        return view('livewire.class-detail', [
            'course' => $course,
            'participants' => $participants,
            'rules' => $rules,
            'accessType' => $type,
            'checklist' => $checklist,
            'ready' => $checklist !== [] && $readiness->isReady($checklist),
            'prerequisites' => Course::whereIn('type', ['android', 'iphone'])->where('status', '!=', 'archived')->orderBy('title')->get(['id', 'title']),
            'typeLabels' => ['android' => 'Android', 'iphone' => 'iPhone', 'free_class' => 'Free Class', 'hardware_solution' => 'Hardware Solution'],
        ]);
    }

    private function course(): Course
    {
        return Course::findOrFail($this->courseId);
    }

    private function loadCourse(): void
    {
        $course = $this->course();
        $this->revision = $course->revision;
        $this->title = $course->title;
        $this->type = $course->type;
        $this->description = $course->description ?? '';
        $this->prerequisiteId = $course->prerequisite_course_id;
    }

    private function changeStatus(LmsAuthoringService $service, string $status, string $message): void
    {
        $course = $this->course();
        $saved = $this->attempt(fn () => $service->saveCourse([
            'title' => $course->title, 'type' => $course->type, 'description' => $course->description,
            'prerequisite_course_id' => $course->prerequisite_course_id, 'thumbnail_path' => $course->thumbnail_path,
            'status' => $status, 'expected_revision' => $this->revision,
        ], $course->id));
        if ($saved) {
            $this->loadCourse();
            $this->flash = $message;
        }
    }

    /** Tampilkan penolakan layanan sebagai pesan di halaman. */
    private function attempt(callable $action): ?Course
    {
        $this->resetErrorBag();
        $this->flash = null;
        try {
            return $action();
        } catch (ValidationException $e) {
            $this->addError('publish', collect($e->errors())->flatten()->join(' '));
        } catch (HttpException $e) {
            if ($e->getStatusCode() !== 409) {
                throw $e;
            }
            $this->loadCourse();
            $this->addError('publish', 'Kelas baru saja diubah di tempat lain. Periksa lalu simpan lagi.');
        }

        return null;
    }

    /** Tipe akses yang membuka kelas ini; kelas gratis tidak butuh akses. */
    private function accessType(): ?string
    {
        $type = $this->courseId ? $this->course()->type : null;

        return match ($type) {
            Course::TYPE_ANDROID, Course::TYPE_IPHONE => $type,
            Course::TYPE_HARDWARE_SOLUTION => Entitlement::PACKAGE_PREMIUM,
            default => null,
        };
    }

    /**
     * @return list<string>
     */
    private function grantedBy(string $type): array
    {
        return $type === Entitlement::PACKAGE_PREMIUM ? [$type] : [$type, Entitlement::PACKAGE_BUNDLING];
    }

    private function entitlement(int $id): Entitlement
    {
        $type = $this->accessType();
        abort_if($type === null, 404);

        return Entitlement::whereIn('package_type', $this->grantedBy($type))->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function changeAccess(AuditLogService $audit, string $action, array $changes, string $message): void
    {
        abort_if($this->editingEntitlementId === null, 422);
        DB::transaction(function () use ($audit, $action, $changes) {
            $entitlement = $this->entitlement($this->editingEntitlementId);
            $old = $entitlement->getAttributes();
            $changes['note'] = $this->editReason;
            $entitlement->update($changes);
            $new = $entitlement->getAttributes();
            $premium = Entitlement::where('user_id', $entitlement->user_id)->where('package_type', Entitlement::PACKAGE_PREMIUM)
                ->whereKeyNot($entitlement->id)
                ->where('transaction_reference', $entitlement->transaction_reference ?? $this->pairReference($entitlement))->first();
            // One purchase can hold two classes on one premium row, so it is only ever extended, never cut or revoked.
            $purchased = $entitlement->transaction_reference !== null;
            if ($premium && ! ($purchased && $action === 'entitlement.revoked')) {
                if ($purchased && ($premium->expires_at === null || ($entitlement->expires_at !== null && $premium->expires_at->greaterThan($entitlement->expires_at)))) {
                    $changes['expires_at'] = $premium->expires_at;
                }
                $premium->update($changes);
                $new['premium_entitlement_id'] = $premium->id;
            }
            $audit->log('admin', auth()->user()?->id, $action, $entitlement, null, $old, $new);
        });
        $this->reset('editingEntitlementId', 'editUntil', 'editReason');
        $this->flash = $message;
    }

    /** Links a premium row to the manual class grant it was created with; purchases use Midtrans order ids. */
    private function pairReference(Entitlement $class): string
    {
        return 'admin-grant:'.$class->id;
    }

    private function endOfDay(string $date): ?string
    {
        return $date === '' ? null : $date.' 23:59:59';
    }
}
