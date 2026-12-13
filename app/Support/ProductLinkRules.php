<?php

namespace App\Support;

use Closure;

/**
 * Aturan tautan produk sponsor (BUG-040): link marketplace hanya https ke shopee.co.id/tokopedia.com
 * (termasuk subdomain), gambar hanya path storage internal atau URL https. Dipakai API dan Livewire.
 */
final class ProductLinkRules
{
    public const MARKETPLACE_DOMAINS = ['shopee.co.id', 'tokopedia.com'];

    public static function isMarketplaceUrl(string $url): bool
    {
        if (! self::isPlainHttpsUrl($url)) {
            return false;
        }

        $host = strtolower(parse_url($url, PHP_URL_HOST));
        foreach (self::MARKETPLACE_DOMAINS as $domain) {
            if ($host === $domain || str_ends_with($host, '.'.$domain)) {
                return true;
            }
        }

        return false;
    }

    /** Relative storage path (e.g. sponsor/products/a.png) or an https URL. */
    public static function isImageSource(string $value): bool
    {
        if (preg_match('#^[A-Za-z0-9_\-][A-Za-z0-9_\-./]*$#', $value) && ! str_contains($value, '..')) {
            return true;
        }

        return self::isPlainHttpsUrl($value);
    }

    public static function marketplace(): array
    {
        return ['nullable', 'string', 'max:500', function (string $attribute, mixed $value, Closure $fail) {
            if (! self::isMarketplaceUrl((string) $value)) {
                $fail('Link harus diawali https:// dan berasal dari shopee.co.id atau tokopedia.com.');
            }
        }];
    }

    public static function image(): array
    {
        return ['nullable', 'string', 'max:500', function (string $attribute, mixed $value, Closure $fail) {
            if (! self::isImageSource((string) $value)) {
                $fail('Gambar harus berupa file unggahan atau URL yang diawali https://.');
            }
        }];
    }

    /** https with a host; no credentials, backslashes or whitespace that browsers and parse_url read differently. */
    private static function isPlainHttpsUrl(string $url): bool
    {
        if (preg_match('/[\s\\\\]/', $url) || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }

        $parts = parse_url($url);

        return strtolower($parts['scheme'] ?? '') === 'https'
            && ! empty($parts['host'])
            && ! isset($parts['user'])
            && ! isset($parts['pass']);
    }
}
