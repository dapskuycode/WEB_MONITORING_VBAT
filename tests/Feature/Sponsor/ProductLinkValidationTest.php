<?php

namespace Tests\Feature\Sponsor;

use App\Models\Sponsor;
use App\Models\SponsorProduct;
use App\Models\User;
use Database\Seeders\SponsorTierSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** BUG-040: link marketplace hanya https ke shopee.co.id/tokopedia.com; gambar hanya path internal atau https. */
class ProductLinkValidationTest extends TestCase
{
    use RefreshDatabase;

    private Sponsor $sponsor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SponsorTierSeeder::class);
        $user = User::factory()->create(['role' => 'sponsor']);
        $this->sponsor = Sponsor::factory()->create(['user_id' => $user->id, 'tier' => 'diamond']);
    }

    private const CHANNELS = ['sponsor-products', 'admin product-manager', 'api store', 'api update'];

    public static function badMarketplaceLinks(): array
    {
        $links = [
            'other domain' => 'https://situs-lain.example/',
            'http scheme' => 'http://shopee.co.id/product/1',
            'javascript' => 'javascript:alert(1)',
            'custom app scheme' => 'intent://shopee.co.id/#Intent;end',
            'userinfo trick' => 'https://shopee.co.id@evil.example/',
            'backslash trick' => 'https://evil.example\\@shopee.co.id/',
            'lookalike suffix' => 'https://evilshopee.co.id/',
        ];

        $cases = [];
        foreach (self::CHANNELS as $channel) {
            foreach ($links as $label => $url) {
                $cases["{$channel} {$label}"] = [$channel, 'shopee_url', $url];
            }
        }
        $cases['api store tokopedia http'] = ['api store', 'tokopedia_url', 'http://tokopedia.com/x'];

        return $cases;
    }

    public static function goodMarketplaceLinks(): array
    {
        $cases = [];
        foreach (self::CHANNELS as $channel) {
            foreach ([
                'shopee' => ['shopee_url', 'https://shopee.co.id/product/1'],
                'www tokopedia' => ['tokopedia_url', 'https://www.tokopedia.com/toko/item'],
                'subdomain' => ['tokopedia_url', 'https://shop.tokopedia.com/item'],
            ] as $label => [$field, $url]) {
                $cases["{$channel} {$label}"] = [$channel, $field, $url];
            }
        }

        return $cases;
    }

    public static function badImages(): array
    {
        $cases = [];
        foreach (self::CHANNELS as $channel) {
            foreach ([
                'http' => 'http://cdn.example/a.png',
                'javascript' => 'javascript:alert(1)',
                'data uri' => 'data:image/png;base64,AAAA',
                'traversal' => '../../.env',
                'protocol relative' => '//evil.example/a.png',
            ] as $label => $value) {
                $cases["{$channel} {$label}"] = [$channel, $value];
            }
        }

        return $cases;
    }

    public static function goodImages(): array
    {
        $cases = [];
        foreach (self::CHANNELS as $channel) {
            foreach (['https' => 'https://cdn.example/a.png', 'storage path' => 'sponsor/products/a.png'] as $label => $value) {
                $cases["{$channel} {$label}"] = [$channel, $value];
            }
        }

        return $cases;
    }

    /** Submits a product through one channel; returns true when it was rejected on $field. */
    private function submit(string $channel, array $fields, string $field): bool
    {
        $fields = ['name' => 'LCD Uji', 'price' => 100000] + $fields;
        $imageKey = str_starts_with($channel, 'api') ? 'image_path' : 'image_url';
        if (array_key_exists('image', $fields)) {
            $fields[$imageKey] = $fields['image'];
            unset($fields['image']);
            $field = $imageKey;
        }

        if ($channel === 'api store') {
            $response = $this->actingAs($this->sponsor->user)->postJson('/api/v1/products', $fields);

            return $response->status() === 422 && array_key_exists($field, $response->json('errors') ?? []);
        }

        if ($channel === 'api update') {
            $product = SponsorProduct::factory()->create(['sponsor_id' => $this->sponsor->id, 'discount_price' => null]);
            $response = $this->actingAs($this->sponsor->user)->putJson("/api/v1/products/{$product->id}", $fields);

            return $response->status() === 422 && array_key_exists($field, $response->json('errors') ?? []);
        }

        $admin = $channel === 'admin product-manager';
        $this->actingAs($admin ? User::factory()->create(['role' => 'super_admin']) : $this->sponsor->user);
        $component = Livewire::test($admin ? 'admin.product-manager' : 'sponsor.sponsor-products');
        if ($admin) {
            $component->set('sponsor_id', $this->sponsor->id);
        }
        foreach ($fields as $key => $value) {
            $component->set($key, $value);
        }
        $component->call('save');

        return $component->errors()->has($field);
    }

    #[DataProvider('badMarketplaceLinks')]
    public function test_marketplace_link_rejected(string $channel, string $field, string $url): void
    {
        $this->assertTrue($this->submit($channel, [$field => $url], $field));
        $this->assertSame(0, SponsorProduct::where($field, $url)->count());
    }

    #[DataProvider('goodMarketplaceLinks')]
    public function test_marketplace_link_accepted(string $channel, string $field, string $url): void
    {
        $this->assertFalse($this->submit($channel, [$field => $url], $field));
        $this->assertSame(1, SponsorProduct::where($field, $url)->count());
    }

    #[DataProvider('badImages')]
    public function test_image_rejected(string $channel, string $value): void
    {
        $this->assertTrue($this->submit($channel, ['image' => $value, 'shopee_url' => 'https://shopee.co.id/p'], 'image'));
        $this->assertSame(0, SponsorProduct::where('image_path', $value)->count());
    }

    #[DataProvider('goodImages')]
    public function test_image_accepted(string $channel, string $value): void
    {
        $this->assertFalse($this->submit($channel, ['image' => $value, 'shopee_url' => 'https://shopee.co.id/p'], 'image'));
        $this->assertSame(1, SponsorProduct::where('image_path', $value)->count());
    }
}
