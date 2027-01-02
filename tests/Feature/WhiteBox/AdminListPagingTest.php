<?php

namespace Tests\Feature\WhiteBox;

use App\Livewire\Admin\UserManager;
use App\Livewire\ContentCms;
use App\Livewire\FeedManager;
use App\Livewire\GradeReview;
use App\Livewire\QuizManager;
use App\Models\BestDeal;
use App\Models\Campaign;
use App\Models\Course;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** A search or filter typed on a later page must show its first results, not an empty page. */
class AdminListPagingTest extends TestCase
{
    use BuildsLms, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->admin());
    }

    public function test_user_search_and_role_filter_start_at_the_first_page(): void
    {
        User::factory()->count(12)->create();
        User::factory()->create(['name' => 'Siti Target', 'role' => 'sponsor']);

        Livewire::test(UserManager::class)->call('setPage', 2)->set('search', 'Siti Target')->assertSee('Siti Target');
        Livewire::test(UserManager::class)->call('setPage', 2)->set('roleFilter', 'sponsor')->assertSee('Siti Target');
    }

    public function test_quiz_search_starts_at_the_first_page(): void
    {
        $material = $this->material();
        foreach (range(1, 12) as $i) {
            $this->quiz($material, ['title' => 'Kuis biasa '.$i]);
        }
        $this->quiz($material, ['title' => 'Kuis sasaran', 'sort_order' => -1]);

        Livewire::test(QuizManager::class)->call('setPage', 2)->set('searchTerm', 'sasaran')->assertSee('Kuis sasaran');
    }

    public function test_class_search_and_status_filter_start_at_the_first_page(): void
    {
        Course::factory()->count(12)->create();
        Course::factory()->create(['title' => 'Kelas sasaran', 'status' => 'draft']);

        Livewire::test(ContentCms::class)->call('setPage', 2)->set('search', 'sasaran')->assertSee('Kelas sasaran');
        Livewire::test(ContentCms::class)->call('setPage', 2)->set('statusFilter', 'draft')->assertSee('Kelas sasaran');
    }

    public function test_campaign_filters_start_at_the_first_page(): void
    {
        Campaign::factory()->count(12)->create(['status' => 'draft']);
        $target = Campaign::factory()->create(['title' => 'Kampanye sasaran', 'status' => 'rejected', 'placement_type' => 'popup']);

        foreach (['campaignSearch' => 'sasaran', 'sponsorFilter' => $target->sponsor_id, 'placementFilter' => 'popup', 'statusFilter' => 'rejected'] as $property => $value) {
            Livewire::test(FeedManager::class)->call('setPage', 2)->set($property, $value)->assertSee('Kampanye sasaran');
        }

        BestDeal::create(['title' => 'Program sasaran', 'start_at' => now(), 'end_at' => now()->addDay(), 'is_active' => true, 'selection_type' => 'manual']);
        Livewire::test(FeedManager::class)->call('setPage', 2)->set('activeTab', 'best-deals')->assertSee('Program sasaran');
    }

    public function test_the_review_filter_starts_both_lists_at_the_first_page(): void
    {
        $material = $this->material();
        [$quiz, $assignment, $student] = [$this->quiz($material, ['title' => 'Kuis antrean']), $this->assignment($material, ['title' => 'Tugas antrean']), $this->student()];
        foreach (range(1, 21) as $version) {
            $this->attempt($quiz, $student);
            $this->submission($assignment, $student, ['version' => $version]);
        }
        $student->update(['name' => 'Pemilik Hasil']);
        $this->attempt($quiz, $student, ['grade_status' => 'published', 'score' => 90]);
        $this->submission($assignment, $student, ['version' => 22, 'status' => 'returned', 'grade_status' => 'returned']);

        Livewire::test(GradeReview::class)->call('setPage', 2)->set('filter', 'published')->assertSee('Pemilik Hasil');
        Livewire::test(GradeReview::class)->set('mode', 'submissions')->call('setPage', 2, 'subPage')->set('filter', 'returned')->assertSee('Pemilik Hasil');
    }
}
