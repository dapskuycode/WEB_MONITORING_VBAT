<?php

// `?:` instead of env() defaults: a key copied blank from .env.example must still fall back.
$flag = static fn (string $key, bool $default): bool => filter_var(in_array(env($key), [null, ''], true) ? $default : env($key), FILTER_VALIDATE_BOOLEAN);

return [
    'public_url' => rtrim((string) (env('VBAT_PUBLIC_URL') ?: env('APP_URL', 'http://localhost')), '/'),

    'whatsapp' => [
        'support' => (string) (env('VBAT_SUPPORT_WHATSAPP') ?: '62811268717'),
        'vip' => (string) (env('VBAT_VIP_WHATSAPP') ?: '62811268717'),
        'community' => (string) (env('VBAT_COMMUNITY_WHATSAPP') ?: '62811268717'),
    ],

    'min_app_version' => (string) (env('VBAT_MIN_APP_VERSION') ?: '1.0.0'),

    // Switch for Google sign-in; it also needs services.google.client_ids.
    'google_login_enabled' => true,

    // Android App Links (/.well-known/assetlinks.json): the release and Play App Signing SHA-256 fingerprints, comma separated.
    // Both values are needed; until then the file answers 404.
    'app_links' => [
        'android_package' => (string) (env('VBAT_ANDROID_PACKAGE') ?: 'id.nawa.vbat.vbat_ponsel'),
        'android_sha256' => array_values(array_filter(array_map('trim', explode(',', (string) env('VBAT_ANDROID_SHA256'))))),
    ],

    'popular_searches' => ['LCD iPhone', 'IC Power', 'Solder Uap', 'Skema Android', 'Baterai Original', 'Multimeter'],

    'features' => [
        'payments_enabled' => $flag('VBAT_FEATURE_PAYMENTS', true),
        'show_transaction_history' => $flag('VBAT_FEATURE_TRANSACTION_HISTORY', true),
        'wishlist_enabled' => $flag('VBAT_FEATURE_WISHLIST', true),
        'follow_enabled' => $flag('VBAT_FEATURE_FOLLOW', false),
        'image_search_enabled' => $flag('VBAT_FEATURE_IMAGE_SEARCH', false),
        'discussion_enabled' => $flag('VBAT_FEATURE_DISCUSSION', false),
        'language_menu_enabled' => $flag('VBAT_FEATURE_LANGUAGE_MENU', false),
        'superadmin_mobile_menu' => $flag('VBAT_FEATURE_SUPERADMIN_MOBILE', false),
    ],
];
