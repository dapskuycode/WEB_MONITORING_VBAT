<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class RuleConfig extends Model
{
    use HasFactory;

    /** Settings the application reads: key => [type, config fallback, label]. */
    public const KEYS = [
        'support_whatsapp' => ['whatsapp', 'vbat.whatsapp.support', 'WhatsApp bantuan'],
        'vip_whatsapp' => ['whatsapp', 'vbat.whatsapp.vip', 'WhatsApp VIP (hanya pemilik akses kelas)'],
        'community_whatsapp' => ['whatsapp', 'vbat.whatsapp.community', 'WhatsApp komunitas'],
        'min_app_version' => ['version', 'vbat.min_app_version', 'Versi aplikasi minimum'],
        'popular_searches' => ['list', 'vbat.popular_searches', 'Pencarian populer'],
        'payments_enabled' => ['boolean', 'vbat.features.payments_enabled', 'Pembayaran di aplikasi'],
        'show_transaction_history' => ['boolean', 'vbat.features.show_transaction_history', 'Riwayat transaksi'],
        'wishlist_enabled' => ['boolean', 'vbat.features.wishlist_enabled', 'Wishlist'],
        'follow_enabled' => ['boolean', 'vbat.features.follow_enabled', 'Ikuti toko'],
        'image_search_enabled' => ['boolean', 'vbat.features.image_search_enabled', 'Pencarian gambar'],
        'discussion_enabled' => ['boolean', 'vbat.features.discussion_enabled', 'Diskusi'],
        'language_menu_enabled' => ['boolean', 'vbat.features.language_menu_enabled', 'Menu bahasa'],
        'superadmin_mobile_menu' => ['boolean', 'vbat.features.superadmin_mobile_menu', 'Menu super admin di aplikasi'],
        'google_login_enabled' => ['boolean', 'vbat.google_login_enabled', 'Masuk dengan Google (butuh client ID Google di server)'],
    ];

    protected $fillable = [
        'key',
        'value',
        'data_type',
        'description',
        'effective_from',
        'effective_to',
        'is_active',
    ];

    protected $casts = [
        'effective_from' => 'datetime',
        'effective_to' => 'datetime',
        'is_active' => 'boolean',
    ];

    protected static function booted(): void
    {
        $forget = fn (self $rule) => Cache::forget("rule_config:{$rule->key}");
        static::saved($forget);
        static::deleted($forget);
    }

    /** The value in force now; the default when there is none, or it is blank or invalid. */
    public static function value(string $key, mixed $default = null): mixed
    {
        // The row is cached, not the answer, so effective dates take hold on time.
        $row = Cache::remember("rule_config:{$key}", 60, fn () => self::where('key', $key)->first()?->getAttributes() ?? false);
        if (! $row) {
            return $default;
        }

        $rule = (new self)->newFromBuilder($row);
        if (! $rule->is_active || $rule->effective_from?->isFuture() || $rule->effective_to?->isPast()) {
            return $default;
        }

        return self::parse(self::KEYS[$key][0] ?? $rule->data_type, $row['value']) ?? $default;
    }

    /** A known setting, falling back to its config entry. */
    public static function setting(string $key): mixed
    {
        return self::value($key, config(self::KEYS[$key][1]));
    }

    /** @return mixed null when the text is blank or does not fit the type */
    public static function parse(string $type, ?string $raw): mixed
    {
        $raw = trim((string) $raw);
        if ($raw === '') {
            return null;
        }

        return match ($type) {
            'integer' => is_numeric($raw) ? (int) $raw : null,
            'float' => is_numeric($raw) ? (float) $raw : null,
            'boolean' => filter_var($raw, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE),
            'json' => json_decode($raw, true),
            'list' => self::parseList($raw),
            // International form: country code first, digits only.
            'whatsapp' => preg_match('/^[1-9]\d{8,14}$/', $raw) ? $raw : null,
            'version' => preg_match('/^\d+(\.\d+){0,2}$/', $raw) ? $raw : null,
            default => $raw,
        };
    }

    public function getTypedValue()
    {
        return self::parse((string) $this->data_type, $this->getAttributes()['value'] ?? null);
    }

    /** @return list<string>|null */
    private static function parseList(string $raw): ?array
    {
        $list = json_decode($raw, true);
        $valid = is_array($list) && $list !== [] && array_is_list($list)
            && array_filter($list, fn ($item) => ! is_string($item) || trim($item) === '') === [];

        return $valid ? $list : null;
    }
}
