<?php

namespace Tests\Feature\Api;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class HealthEndpointLeakTest extends TestCase
{
    public function test_database_failure_does_not_expose_exception_text(): void
    {
        config([
            'database.connections.broken' => [
                'driver' => 'sqlite',
                'database' => base_path('missing-dir/SECRET-DB-HOST-xyz.sqlite'),
                'foreign_key_constraints' => false,
            ],
            'database.default' => 'broken',
        ]);

        $response = $this->getJson('/api/v1/health');

        $response->assertStatus(503)
            ->assertJsonPath('success', false)
            ->assertJsonPath('data.status', 'degraded')
            ->assertJsonPath('data.checks.database.status', 'error')
            ->assertJsonMissingPath('data.checks.database.error');
        $this->assertStringNotContainsString('SECRET-DB-HOST-xyz', $response->getContent());
    }

    public function test_storage_failure_does_not_expose_exception_text(): void
    {
        Storage::shouldReceive('disk')->andThrow(new \RuntimeException('SECRET-STORAGE-xyz'));

        $response = $this->getJson('/api/v1/health');

        $response->assertOk()
            ->assertJsonPath('data.checks.storage.status', 'error')
            ->assertJsonPath('data.checks.storage.public_disk_writable', false)
            ->assertJsonMissingPath('data.checks.storage.error');
        $this->assertStringNotContainsString('SECRET-STORAGE-xyz', $response->getContent());
    }

    public function test_cache_failure_does_not_expose_exception_text(): void
    {
        Cache::shouldReceive('put')->andThrow(new \RuntimeException('SECRET-CACHE-xyz'));

        $response = $this->getJson('/api/v1/health');

        $response->assertOk()
            ->assertJsonPath('data.checks.cache.status', 'error')
            ->assertJsonMissingPath('data.checks.cache.error');
        $this->assertStringNotContainsString('SECRET-CACHE-xyz', $response->getContent());
    }

    public function test_healthy_response_unchanged(): void
    {
        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'ok');
    }
}
