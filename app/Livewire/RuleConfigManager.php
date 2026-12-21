<?php

namespace App\Livewire;

use App\Models\AdminAuditLog;
use App\Models\RuleConfig;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * App settings and feature switches. A setting left empty follows the server configuration.
 */
class RuleConfigManager extends Component
{
    #[Locked]
    public ?string $editingKey = null;

    public string $value = '';

    public ?string $flash = null;

    public function boot(): void
    {
        abort_unless((bool) auth()->user()?->isSuperAdmin(), 403);
    }

    public function edit(string $key): void
    {
        abort_unless(isset(RuleConfig::KEYS[$key]), 404);
        $this->resetValidation();
        $this->editingKey = $key;
        $stored = (string) RuleConfig::where('key', $key)->first()?->getAttribute('value');
        $type = RuleConfig::KEYS[$key][0];
        $parsed = RuleConfig::parse($type, $stored);

        $this->value = match (true) {
            $type === 'list' => implode("\n", $parsed ?? []),
            $type === 'boolean' => $parsed === null ? '' : ($parsed ? 'true' : 'false'),
            default => $stored,
        };
    }

    public function closeForm(): void
    {
        $this->reset(['editingKey', 'value']);
        $this->resetValidation();
    }

    public function save(): void
    {
        abort_unless($this->editingKey !== null, 404);
        $type = RuleConfig::KEYS[$this->editingKey][0];
        $this->validate(['value' => ['nullable', 'string', 'max:2000']]);

        $stored = trim($this->value);
        if ($type === 'list' && $stored !== '') {
            $stored = json_encode(array_values(array_filter(array_map('trim', explode("\n", $stored)), fn (string $line) => $line !== '')), JSON_THROW_ON_ERROR);
        }
        if ($stored !== '' && RuleConfig::parse($type, $stored) === null) {
            $this->addError('value', match ($type) {
                'whatsapp' => 'Isi nomor dalam format internasional, hanya angka, contoh 6281234567890.',
                'version' => 'Isi nomor versi, contoh 1.2.0.',
                default => 'Nilai tidak dikenali.',
            });

            return;
        }

        $rule = RuleConfig::firstOrNew(['key' => $this->editingKey]);
        $before = $rule->exists ? $rule->only(['key', 'value']) : null;
        // The page has no schedule fields, so a saved value applies immediately.
        $rule->fill([
            'value' => $stored === '' ? null : $stored,
            'data_type' => match ($type) {
                'boolean' => 'boolean',
                'list' => 'json',
                default => 'string',
            },
            'description' => RuleConfig::KEYS[$this->editingKey][2],
            'is_active' => true,
            'effective_from' => null,
            'effective_to' => null,
        ])->save();

        AdminAuditLog::create([
            'action' => 'rule_config.updated',
            'actor_type' => User::class,
            'actor_id' => auth()->id(),
            'target_type' => RuleConfig::class,
            'target_id' => $rule->id,
            'before_state' => $before,
            'after_state' => $rule->only(['key', 'value']),
            'reason' => 'Changed by super_admin in the web panel',
            'ip_address' => request()->ip(),
            'user_agent' => substr((string) request()->userAgent(), 0, 255),
        ]);

        $this->flash = 'Pengaturan disimpan.';
        $this->closeForm();
    }

    public function render(): View
    {
        $stored = RuleConfig::whereIn('key', array_keys(RuleConfig::KEYS))->get()->keyBy('key');
        $rows = collect(RuleConfig::KEYS)->map(function (array $definition, string $key) use ($stored) {
            $current = RuleConfig::setting($key);

            return [
                'label' => $definition[2],
                'type' => $definition[0],
                'current' => match (true) {
                    is_bool($current) => $current ? 'Aktif' : 'Mati',
                    is_array($current) => implode(', ', $current),
                    default => (string) $current,
                },
                'custom' => RuleConfig::value($key) !== null && $stored->has($key),
            ];
        });

        return view('livewire.rule-config-manager', ['rows' => $rows]);
    }
}
