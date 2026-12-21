<?php

namespace Tests\Feature\Admin;

use App\Livewire\Admin\ContentManager;
use App\Livewire\Admin\FaqManager;
use App\Models\HelpFaq;
use App\Models\LegalContent;
use App\Models\User;
use Database\Seeders\LegalContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class LegalFaqManagerTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'super_admin']);
    }

    public function test_a_new_legal_version_is_served_even_when_its_number_sorts_lower_as_text(): void
    {
        $publish = function (string $version, string $content): void {
            Livewire::actingAs($this->admin())->test(ContentManager::class, ['tab' => 'legal'])
                ->call('newLegal', 'terms')
                ->set('legalVersion', $version)->set('legalContent', $content)
                ->call('saveLegal')->assertHasNoErrors();
        };

        $publish('9.0', 'Ketentuan versi sembilan.');
        $this->travel(1)->minutes();
        $publish('10.0', 'Ketentuan versi sepuluh.');

        $this->getJson('/api/v1/legal/terms')->assertOk()
            ->assertJsonPath('data.version', '10.0')->assertJsonPath('data.content', 'Ketentuan versi sepuluh.');
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'legal_content.published']);

        Livewire::actingAs($this->admin())->test(ContentManager::class, ['tab' => 'legal'])
            ->call('newLegal', 'terms')
            ->assertSet('legalContent', 'Ketentuan versi sepuluh.')
            ->set('legalVersion', '10.0')->set('legalContent', '<b>tebal</b> sekali.')
            ->call('saveLegal')->assertHasErrors('legalVersion')
            ->assertDontSee('<b>tebal</b>', false);
    }

    public function test_faqs_can_be_added_edited_deactivated_and_reordered(): void
    {
        $component = Livewire::actingAs($this->admin())->test(FaqManager::class);
        foreach (['Pertanyaan pertama?', 'Pertanyaan kedua?'] as $order => $question) {
            $component->call('newFaq')->set('question', $question)->set('answer', 'Jawaban yang cukup panjang.')
                ->set('sort_order', $order + 1)->call('saveFaq')->assertHasNoErrors();
        }
        [$first, $second] = HelpFaq::orderBy('id')->get()->all();

        $component->call('editFaq', $second->id)->assertSet('question', 'Pertanyaan kedua?')
            ->set('question', '<i>Sudah diubah?</i>')->set('sort_order', 0)->call('saveFaq')->assertHasNoErrors()
            ->assertDontSee('<i>Sudah diubah?</i>', false);
        $this->getJson('/api/v1/help/faqs')->assertJsonPath('data.0.question', '<i>Sudah diubah?</i>')
            ->assertJsonPath('data.1.id', $first->id);

        $component->call('toggleFaq', $first->id);
        $this->getJson('/api/v1/help/faqs')->assertJsonCount(1, 'data');
        $this->assertDatabaseCount('help_faqs', 2);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'help_faq.updated', 'target_id' => $first->id]);
    }

    public function test_the_seeder_fills_the_app_texts_once_and_never_overwrites_admin_edits(): void
    {
        $this->seed(LegalContentSeeder::class);

        foreach (['terms', 'privacy', 'about'] as $type) {
            $this->getJson("/api/v1/legal/{$type}")->assertOk();
        }
        // No consent text exists in the app; an admin has to write it.
        $this->getJson('/api/v1/legal/consent')->assertNotFound();
        $this->assertStringContainsString('Quantum Tele', $this->getJson('/api/v1/legal/about')->json('data.content'));
        $faqs = HelpFaq::count();
        $this->assertGreaterThan(0, $faqs);

        LegalContent::where('type', 'terms')->update(['content' => 'Diubah admin.']);
        HelpFaq::first()->update(['question' => 'Diubah admin?']);
        $this->seed(LegalContentSeeder::class);

        $this->getJson('/api/v1/legal/terms')->assertJsonPath('data.content', 'Diubah admin.');
        $this->assertSame($faqs, HelpFaq::count());
        $this->assertDatabaseCount('legal_contents', 3);
    }

    public function test_the_seeded_faqs_state_the_real_watch_requirement_and_promise_no_warranty(): void
    {
        $this->seed(LegalContentSeeder::class);
        $texts = HelpFaq::get()->map(fn (HelpFaq $faq) => $faq->question.' '.$faq->answer)->implode("\n");

        $this->assertStringContainsString('minimal 95%', $texts);
        $this->assertStringNotContainsString('70%', $texts);
        $this->assertStringNotContainsStringIgnoringCase('garansi', $texts);
    }

    public function test_only_super_admins_reach_the_pages(): void
    {
        foreach (['/admin/legal' => 'Teks Legal', '/admin/faqs' => 'FAQ Bantuan'] as $url => $title) {
            $this->actingAs(User::factory()->create(['role' => 'instructor']))->get($url)->assertForbidden();
            $this->actingAs($this->admin())->get($url)->assertOk()->assertSee($title);
        }
    }
}
