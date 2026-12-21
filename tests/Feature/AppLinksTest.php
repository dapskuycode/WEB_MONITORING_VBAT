<?php

namespace Tests\Feature;

use Tests\TestCase;

class AppLinksTest extends TestCase
{
    private const FINGERPRINT = 'AA:BB:CC:DD:EE:FF:00:11:22:33:44:55:66:77:88:99:AA:BB:CC:DD:EE:FF:00:11:22:33:44:55:66:77:88:99';

    public function test_it_is_not_found_while_no_fingerprint_is_configured(): void
    {
        config(['vbat.app_links.android_package' => 'id.nawa.vbat.vbat_ponsel', 'vbat.app_links.android_sha256' => []]);

        $this->get('/.well-known/assetlinks.json')->assertNotFound();
    }

    public function test_it_is_not_found_while_no_package_is_configured(): void
    {
        config(['vbat.app_links.android_package' => '', 'vbat.app_links.android_sha256' => [self::FINGERPRINT]]);

        $this->get('/.well-known/assetlinks.json')->assertNotFound();
    }

    public function test_it_lists_the_package_and_every_fingerprint(): void
    {
        $second = strtolower(str_replace('AA', '11', self::FINGERPRINT));
        config([
            'vbat.app_links.android_package' => 'id.nawa.vbat.vbat_ponsel',
            'vbat.app_links.android_sha256' => [self::FINGERPRINT, $second],
        ]);

        $response = $this->get('/.well-known/assetlinks.json')->assertOk()->assertHeader('Content-Type', 'application/json');

        $response->assertExactJson([[
            'relation' => ['delegate_permission/common.handle_all_urls'],
            'target' => [
                'namespace' => 'android_app',
                'package_name' => 'id.nawa.vbat.vbat_ponsel',
                'sha256_cert_fingerprints' => [self::FINGERPRINT, strtoupper($second)],
            ],
        ]]);
    }

    public function test_a_malformed_fingerprint_is_dropped_and_never_published(): void
    {
        config([
            'vbat.app_links.android_package' => 'id.nawa.vbat.vbat_ponsel',
            'vbat.app_links.android_sha256' => ['not-a-fingerprint', self::FINGERPRINT],
        ]);

        $this->get('/.well-known/assetlinks.json')->assertOk()
            ->assertJsonPath('0.target.sha256_cert_fingerprints', [self::FINGERPRINT]);

        config(['vbat.app_links.android_sha256' => ['not-a-fingerprint']]);
        $this->get('/.well-known/assetlinks.json')->assertNotFound();
    }
}
