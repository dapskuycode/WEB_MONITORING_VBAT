<?php

namespace Tests\Feature\WhiteBox;

use App\Livewire\Admin\UserManager;
use App\Livewire\BulkUpload;
use App\Models\AdminAuditLog;
use App\Models\LearningMaterial;
use App\Models\LmsImport;
use App\Models\LmsUpload;
use App\Models\User;
use App\Services\BulkImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class UserAndImportPageTest extends TestCase
{
    use BuildsLms, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('lms');
        $this->admin = $this->admin();
        $this->actingAs($this->admin);
    }

    public function test_an_admin_creates_an_account_with_a_checked_password_and_an_audit_entry(): void
    {
        $page = Livewire::test(UserManager::class)->call('openCreateModal')->assertSet('showModal', true)->assertSet('role', 'student')
            ->set('name', 'Guru Baru')->set('email', 'Guru.Baru@Example.com')->set('role', 'instructor');
        $page->call('save')->assertHasErrors('password');
        $page->set('password', 'rahasia1')->set('password_confirmation', 'rahasia2')->call('save')->assertHasErrors('password');
        $page->set('password', 'hanyahuruf')->set('password_confirmation', 'hanyahuruf')->call('save')->assertHasErrors('password');
        $page->set('password', 'rahasia1')->set('password_confirmation', 'rahasia1')->set('role', 'owner')->call('save')->assertHasErrors('role');
        $page->set('role', 'instructor')->call('save')->assertHasNoErrors()->assertSet('showModal', false)->assertSet('password', '');

        $user = User::where('email', 'guru.baru@example.com')->sole();
        $this->assertSame(['instructor', null], [$user->role, $user->phone]);
        $this->assertTrue(Hash::check('rahasia1', $user->password));
        $log = AdminAuditLog::where('action', 'user.created')->sole();
        $this->assertSame([$this->admin->id, $user->id], [$log->actor_id, $log->target_id]);
        $this->assertStringNotContainsString('rahasia1', $log->toJson());

        Livewire::test(UserManager::class)->call('openCreateModal')->set('name', 'Dobel')->set('email', 'guru.baru@example.com')->set('password', 'rahasia1')->set('password_confirmation', 'rahasia1')->call('save')->assertHasErrors('email');
    }

    public function test_the_create_form_never_keeps_the_account_that_was_open_before(): void
    {
        $user = User::factory()->create(['name' => 'Lama', 'phone' => '0812']);

        Livewire::test(UserManager::class)->call('openEditModal', $user->id)->assertSet('name', 'Lama')->call('closeModal')->assertSet('selectedUserId', null)
            ->call('openEditModal', $user->id)->call('openCreateModal')->assertSet('selectedUserId', null)->assertSet('name', '')->assertSet('phone', '');
    }

    public function test_a_role_change_ends_the_app_sessions_and_the_own_admin_role_stays(): void
    {
        $user = User::factory()->create();
        $user->createToken('app');

        Livewire::test(UserManager::class)->call('openEditModal', $user->id)->set('role', 'technician')->call('save')->assertHasNoErrors();
        $this->assertSame(['technician', 0], [$user->fresh()->role, $user->tokens()->count()]);

        Livewire::test(UserManager::class)->call('openEditModal', $this->admin->id)->set('role', 'student')->call('save')->assertHasErrors('role');
        $this->assertSame('super_admin', $this->admin->fresh()->role);
    }

    public function test_deleting_an_account_ends_its_sessions_and_leaves_an_audit_entry(): void
    {
        $user = User::factory()->create(['name' => 'Akan Dihapus']);
        $user->createToken('app');

        Livewire::test(UserManager::class)->assertSee('Akan Dihapus')->call('delete', $user->id)->assertDontSee('Akan Dihapus');

        $this->assertSoftDeleted($user);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertSame('Akan Dihapus', AdminAuditLog::where('action', 'user.deleted')->sole()->before_state['name']);
    }

    public function test_someone_who_is_no_admin_cannot_save_or_delete_accounts(): void
    {
        $target = User::factory()->create(['name' => 'Tetap']);
        foreach (['instructor', 'sponsor', 'student'] as $role) {
            Livewire::actingAs(User::factory()->create(['role' => $role]))->test(UserManager::class)->call('openEditModal', $target->id)->set('name', 'Diubah')->call('save')->assertForbidden();
            Livewire::test(UserManager::class)->call('delete', $target->id)->assertForbidden();
        }
        $this->assertSame('Tetap', $target->fresh()->name);
    }

    public function test_the_user_list_finds_by_name_or_address_within_the_chosen_role(): void
    {
        User::factory()->create(['name' => 'Ani Satu', 'email' => 'ani@example.com', 'role' => 'sponsor']);
        User::factory()->create(['name' => 'Budi Dua', 'email' => 'budi@example.com', 'role' => 'student']);

        Livewire::test(UserManager::class)->set('search', 'budi@')->assertSee('Budi Dua')->assertDontSee('Ani Satu')
            ->set('roleFilter', 'sponsor')->assertDontSee('Budi Dua')->set('search', 'Satu')->assertSee('Ani Satu');
    }

    /** @param array<string, string> $change */
    private function csv(LearningMaterial $material, array $change = []): UploadedFile
    {
        $lesson = $material->lesson;
        $row = array_combine(array_slice(BulkImportService::TEMPLATE_COLUMNS, 0, 15), [$lesson->course->code, $lesson->code, $lesson->title, (string) $lesson->sort_order, 'IMP-1', 'Video baru', '5',
            'youtube_video', 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', '', '120', 'TRUE', 'FALSE', '', '']);
        $row = [...$row, ...$change];
        $lines = array_map(fn ($values) => implode(',', array_map(fn ($value) => '"'.$value.'"', $values)), [array_keys($row), array_values($row)]);

        return UploadedFile::fake()->createWithContent('materi.csv', implode("\n", $lines));
    }

    private function coded(): LearningMaterial
    {
        $material = $this->material();
        $material->lesson->course->update(['code' => 'KLS-1']);
        $material->lesson->update(['code' => 'MOD-1', 'title' => 'Modul Satu']);

        return $material->fresh();
    }

    public function test_an_import_is_previewed_applied_once_and_refused_after_the_class_changed(): void
    {
        $material = $this->coded();
        $page = Livewire::test(BulkUpload::class)->call('importData')->assertStatus(422);
        $page = Livewire::test(BulkUpload::class)->set('file', $this->csv($material))->call('previewFile')->assertHasNoErrors();
        $this->assertSame(0, LearningMaterial::where('unit_code', 'IMP-1')->count());
        $stale = Livewire::test(BulkUpload::class)->set('file', $this->csv($material, ['material_code' => 'IMP-2', 'material_order' => '6']))->call('previewFile')->assertHasNoErrors();

        $page->call('importData')->assertHasNoErrors()->assertSet('importResult.imported', 1)->call('importData')->assertSet('importResult.imported', 1);
        $this->assertSame('draft', LearningMaterial::where('unit_code', 'IMP-1')->sole()->status);

        $stale->call('importData')->assertHasErrors('import')->assertSet('importResult', null);
        $this->assertSame(0, LearningMaterial::where('unit_code', 'IMP-2')->count());
    }

    public function test_an_import_with_a_wrong_row_changes_nothing_and_offers_its_error_list(): void
    {
        $material = $this->coded();
        foreach ([['module_code' => 'TIDAK-ADA'], ['module_title' => 'Judul lain'], ['material_code' => $material->unit_code], ['material_order' => (string) $material->sort_order],
            ['youtube_url' => 'https://example.com/x'], ['file_name' => 'modul.pdf'], ['quiz_code' => 'KUIS-1'], ['material_type' => 'pdf', 'file_name' => 'tidak-ada.pdf', 'youtube_url' => '']] as $change) {
            Livewire::test(BulkUpload::class)->set('file', $this->csv($material, $change))->call('previewFile')->assertHasNoErrors()->call('importData')->assertHasErrors('import');
            $import = LmsImport::latest('created_at')->latest('id')->first();
            $this->assertNotSame([], LmsImport::where('status', '!=', 'applied')->get()->last()->errors, json_encode($change));
        }
        $this->assertSame(1, LearningMaterial::count());

        Livewire::test(BulkUpload::class)->set('file', $this->csv($material, ['quiz_code' => 'KUIS-1']))->call('previewFile')->call('downloadErrors')->assertFileDownloaded('laporan-import.xlsx');
        Livewire::test(BulkUpload::class)->call('downloadTemplate')->assertFileDownloaded('template-lms.xlsx');
    }

    public function test_a_formula_or_an_empty_sheet_is_refused_before_the_preview(): void
    {
        $material = $this->coded();
        Livewire::test(BulkUpload::class)->set('file', $this->csv($material, ['material_title' => '=HYPERLINK(1)']))->call('previewFile')->assertHasErrors('file');
        $header = implode(',', array_slice(BulkImportService::TEMPLATE_COLUMNS, 0, 15));
        Livewire::test(BulkUpload::class)->set('file', UploadedFile::fake()->createWithContent('kosong.csv', $header."\n"))->call('previewFile')->assertHasErrors('file');
        Livewire::test(BulkUpload::class)->set('file', UploadedFile::fake()->createWithContent('materi.txt', $header))->call('previewFile')->assertHasErrors('file');
        $this->assertSame(0, LmsImport::count());
    }

    public function test_an_uploaded_pdf_waits_in_quarantine(): void
    {
        $page = Livewire::test(BulkUpload::class)->set('pdf', UploadedFile::fake()->create('modul.docx', 5))->call('uploadPdf')->assertHasErrors('pdf');
        $page->set('pdf', UploadedFile::fake()->createWithContent('modul.pdf', "%PDF-1.4\nisi"))->call('uploadPdf')->assertHasNoErrors()->assertSet('pdf', null);
        $this->assertSame(['quarantine', 'course_material', $this->admin->id], array_values(LmsUpload::sole()->only(['status', 'purpose', 'user_id'])));
    }

    public function test_only_an_admin_opens_the_import_page(): void
    {
        Livewire::actingAs($this->instructor())->test(BulkUpload::class)->assertForbidden();
    }
}
