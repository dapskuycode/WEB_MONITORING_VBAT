<?php

// `?:` instead of env() defaults: a key copied blank from .env.example must still fall back.
return [
    'public_url' => rtrim((string) (env('VBAT_PUBLIC_URL') ?: env('APP_URL', 'http://localhost')), '/'),

    'whatsapp' => [
        'support' => (string) (env('VBAT_SUPPORT_WHATSAPP') ?: '62811268717'),
        'vip' => (string) (env('VBAT_VIP_WHATSAPP') ?: '62811268717'),
        'community' => (string) (env('VBAT_COMMUNITY_WHATSAPP') ?: '62811268717'),
    ],

    'min_app_version' => (string) (env('VBAT_MIN_APP_VERSION') ?: '1.0.0'),

    'features' => [
        'payments_enabled' => filter_var(env('VBAT_FEATURE_PAYMENTS', true), FILTER_VALIDATE_BOOLEAN),
        'show_transaction_history' => filter_var(env('VBAT_FEATURE_TRANSACTION_HISTORY', true), FILTER_VALIDATE_BOOLEAN),
        'wishlist_enabled' => filter_var(env('VBAT_FEATURE_WISHLIST', true), FILTER_VALIDATE_BOOLEAN),
        'follow_enabled' => filter_var(env('VBAT_FEATURE_FOLLOW', false), FILTER_VALIDATE_BOOLEAN),
        'image_search_enabled' => filter_var(env('VBAT_FEATURE_IMAGE_SEARCH', false), FILTER_VALIDATE_BOOLEAN),
        'discussion_enabled' => filter_var(env('VBAT_FEATURE_DISCUSSION', false), FILTER_VALIDATE_BOOLEAN),
        'language_menu_enabled' => filter_var(env('VBAT_FEATURE_LANGUAGE_MENU', false), FILTER_VALIDATE_BOOLEAN),
        'superadmin_mobile_menu' => filter_var(env('VBAT_FEATURE_SUPERADMIN_MOBILE', false), FILTER_VALIDATE_BOOLEAN),
    ],
];
