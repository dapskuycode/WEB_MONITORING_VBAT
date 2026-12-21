<?php

namespace Tests\Feature\Api;

use App\Livewire\Admin\PushNotificationManager;
use App\Models\Course;
use App\Models\LearningMaterial;
use App\Models\Lesson;
use App\Models\PushNotification;
use App\Models\Sponsor;
use App\Models\SponsorProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

class MobileContractTest extends TestCase
{
    use RefreshDatabase;

    public function test_wishlist_toggle_matches_the_product_id_and_names_only_exactly(): void
    {
        $pro = SponsorProduct::factory()->create(['name' => 'LCD Infinix Note Pro']);
        $plain = SponsorProduct::factory()->create(['name' => 'LCD Infinix Note']);
        $inactive = SponsorProduct::factory()->create(['is_active' => false]);
        $deleted = SponsorProduct::factory()->create();
        $deleted->delete();
        Sanctum::actingAs(User::factory()->create());

        // The id wins over a name that would match another product.
        $this->postJson('/api/v1/wishlist/toggle', ['product_id' => $plain->id, 'product_name' => $pro->name])
            ->assertOk()->assertJsonPath('product_id', $plain->id);
        foreach ([$inactive->id, $deleted->id, 999999] as $id) {
            $this->postJson('/api/v1/wishlist/toggle', ['product_id' => $id, 'product_name' => $pro->name])
                ->assertUnprocessable()->assertJsonValidationErrors('product_id');
        }

        // Old apps send only the name.
        $this->postJson('/api/v1/wishlist/toggle', ['product_name' => ' LCD Infinix Note Pro '])
            ->assertOk()->assertJsonPath('product_id', $pro->id);
        foreach (['LCD Infinix', 'Infinix Hot 40'] as $partial) {
            $this->postJson('/api/v1/wishlist/toggle', ['product_name' => $partial])->assertNotFound();
        }
        $this->assertDatabaseCount('user_wishlists', 2);
    }

    public function test_the_broadcast_inbox_invents_no_link_and_holds_only_messages_for_everyone(): void
    {
        $send = fn (string $title, array $extra = []) => PushNotification::create(
            $extra + ['title' => $title, 'message' => 'Isi', 'status' => 'sent', 'sent_at' => now()]
        );
        $send('Tanpa tautan');
        $send('Dengan tautan', ['deep_link' => '/shop']);
        $send('Khusus premium', ['target_audience' => 'premium']);
        $send('Khusus sponsor', ['target_audience' => 'sponsor', 'status' => 'pending']);
        $send('Belum dikirim', ['status' => 'pending', 'sent_at' => null]);

        $data = $this->getJson('/api/v1/notifications')->assertOk()->assertJsonCount(2, 'data')->json('data');

        $this->assertSame(['Dengan tautan' => '/shop', 'Tanpa tautan' => null], array_column($data, 'target_url', 'title'));

        Livewire::actingAs(User::factory()->create(['role' => 'super_admin']))->test(PushNotificationManager::class)
            ->set('title', 'Dari panel')->set('message', 'Tanpa tautan')->call('send')->assertHasNoErrors();
        $this->assertNull(PushNotification::where('title', 'Dari panel')->sole()->deep_link);
    }

    public function test_free_classes_carry_what_the_app_shows_without_a_query_per_course(): void
    {
        $course = Course::factory()->freeClass()->create(['thumbnail_path' => 'learning/thumbnails/a.jpg', 'created_at' => now()]);
        $lesson = fn (int $order, string $status = 'published') => Lesson::factory()->create(
            ['course_id' => $course->id, 'sort_order' => $order, 'status' => $status]
        );
        $material = fn (Lesson $in, int $order, int $seconds, string $status = 'published') => LearningMaterial::factory()->youtube()->create(
            ['lesson_id' => $in->id, 'sort_order' => $order, 'duration_seconds' => $seconds, 'status' => $status]
        );
        $draftLesson = $lesson(0, 'draft');
        $second = $lesson(2);
        $first = $lesson(1);
        $material($draftLesson, 1, 1000);
        $material($second, 1, 100);
        $material($first, 1, 500, 'draft');
        $expected = $material($first, 3, 60);
        $material($first, 4, 40);
        $empty = Course::factory()->freeClass()->create(['type' => Course::TYPE_IPHONE, 'thumbnail_path' => null, 'created_at' => now()->subDay()]);

        $queries = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson('/api/v1/courses/free-class')->assertOk();

            return count(DB::getQueryLog());
        };
        $before = $queries();
        Course::factory()->count(3)->freeClass()->create(['created_at' => now()->subWeek()]);
        $this->assertSame($before, $queries());

        $response = $this->getJson('/api/v1/courses/free-class?with_lessons=1')->assertOk()
            ->assertJsonPath('data.0.category', 'Umum')
            ->assertJsonPath('data.0.thumbnail_url', url('storage/learning/thumbnails/a.jpg'))
            ->assertJsonPath('data.0.materials_count', 3)
            ->assertJsonPath('data.0.duration_seconds', 200)
            ->assertJsonPath('data.0.first_material_id', $expected->id)
            ->assertJsonPath('data.1.id', $empty->id)
            ->assertJsonPath('data.1.category', 'iPhone')
            ->assertJsonPath('data.1.thumbnail_url', null)
            ->assertJsonPath('data.1.materials_count', 0)
            ->assertJsonPath('data.1.duration_seconds', 0)
            ->assertJsonPath('data.1.first_material_id', null);
        $this->assertStringNotContainsString('dQw4w9WgXcQ', $response->getContent());
    }

    public function test_search_lists_products_of_active_sponsors_only(): void
    {
        $shown = SponsorProduct::factory()->create(['name' => 'Baterai tampil']);
        SponsorProduct::factory()->create(['name' => 'Baterai sponsor mati', 'sponsor_id' => Sponsor::factory()->create(['is_active' => false])]);

        $this->getJson('/api/v1/search?q=Baterai')->assertOk()
            ->assertJsonCount(1, 'data.products')->assertJsonPath('data.products.0.id', $shown->id);
    }
}
