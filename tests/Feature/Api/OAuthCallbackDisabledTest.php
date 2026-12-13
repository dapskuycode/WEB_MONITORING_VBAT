<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OAuthCallbackDisabledTest extends TestCase
{
    use RefreshDatabase;

    public function test_callback_with_existing_email_returns_503_and_issues_no_token(): void
    {
        $victim = User::factory()->create(['role' => 'super_admin']);

        $this->postJson('/api/v1/auth/oauth/callback', [
            'provider' => 'apple',
            'provider_user' => ['id' => 'x-123', 'email' => $victim->email, 'name' => 'Penyerang'],
        ])
            ->assertStatus(503)
            ->assertJsonPath('error.code', 'OAUTH_UNAVAILABLE')
            ->assertJsonPath('message', 'SSO belum tersedia. Gunakan email dan kata sandi.')
            ->assertJsonMissingPath('data.token');

        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertDatabaseCount('oauth_providers', 0);
    }
}
