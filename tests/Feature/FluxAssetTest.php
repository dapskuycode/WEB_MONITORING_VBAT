<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** nginx serves public/flux before the package route, so an old copy there breaks file pickers, modals and password fields. */
class FluxAssetTest extends TestCase
{
    #[DataProvider('scripts')]
    public function test_the_served_flux_script_is_the_installed_version(string $file): void
    {
        $this->assertFileEquals(base_path('vendor/livewire/flux/dist/flux-lite.min.js'), public_path('flux/'.$file));
    }

    /** @return list<array{string}> */
    public static function scripts(): array
    {
        return [['flux.min.js'], ['flux.js']];
    }
}
