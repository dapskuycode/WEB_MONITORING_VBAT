<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;

class AssetLinksController extends Controller
{
    /** Digital Asset Links file that lets Android open /verify and /membership/verify links in the app. */
    public function __invoke(): JsonResponse
    {
        $package = (string) config('vbat.app_links.android_package');
        // Google requires upper-case hex pairs separated by colons; anything else would make the whole file invalid.
        $fingerprints = collect((array) config('vbat.app_links.android_sha256'))
            ->map(fn ($value) => strtoupper(trim((string) $value)))
            ->filter(fn (string $value) => preg_match('/^([0-9A-F]{2}:){31}[0-9A-F]{2}$/', $value) === 1)
            ->unique()->values()->all();

        abort_if($package === '' || $fingerprints === [], 404);

        return response()->json([[
            'relation' => ['delegate_permission/common.handle_all_urls'],
            'target' => [
                'namespace' => 'android_app',
                'package_name' => $package,
                'sha256_cert_fingerprints' => $fingerprints,
            ],
        ]]);
    }
}
