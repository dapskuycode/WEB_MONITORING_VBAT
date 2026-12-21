<?php

namespace App\Livewire\Admin;

use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Read-only view over both audit tables. Secrets are masked before anything reaches the page.
 */
class AuditLogViewer extends Component
{
    use WithPagination;

    private const HIDDEN = '[disembunyikan]';

    /** A field with such a name holds a secret. A bare "key" is a setting name, so it stays. */
    private const SECRET_FIELD = '/password|secret|token|signature|credential|authorization|cookie|recovery_codes|otp|api_?key|_key|key_|privatekey/i';

    public string $search = '';

    public string $source = '';

    public function boot(): void
    {
        abort_unless((bool) auth()->user()?->isSuperAdmin(), 403);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'source'], true)) {
            $this->resetPage();
        }
    }

    public function render(): View
    {
        $admin = DB::table('admin_audit_logs')->select('id', 'actor_type', 'actor_id', 'action', 'target_type', 'target_id', 'before_state as before_data', 'after_state as after_data', 'reason', 'ip_address', 'created_at')
            ->selectRaw("'admin' as source");
        $system = DB::table('audit_logs')->select('id', 'actor_type', 'actor_id', 'action', 'auditable_type as target_type', 'auditable_id as target_id', 'old_values as before_data', 'new_values as after_data')
            ->selectRaw('null as reason')->addSelect('ip_address', 'created_at')
            ->selectRaw("'system' as source");

        $this->applySearch($admin, 'target_type');
        $this->applySearch($system, 'auditable_type');

        $query = match ($this->source) {
            'admin' => $admin,
            'system' => $system,
            default => $admin->unionAll($system),
        };
        $logs = $query->orderByDesc('created_at')->orderByDesc('id')->paginate(25);

        $rows = collect($logs->items());
        // A sponsor's actor_id is not a user id.
        $names = User::withTrashed()->whereKey($rows->where('actor_type', '!=', 'sponsor')->pluck('actor_id')->filter()->unique())->pluck('name', 'id');

        return view('livewire.admin.audit-log-viewer', [
            'logs' => $logs,
            'rows' => $rows->map(fn (\stdClass $row) => [
                'key' => "{$row->source}-{$row->id}",
                'time' => Carbon::parse($row->created_at, config('app.timezone'))->timezone('Asia/Jakarta')->translatedFormat('d M Y H:i:s'),
                'source' => $row->source === 'admin' ? 'Panel admin' : 'Sistem',
                'actor' => $row->actor_type === 'sponsor'
                    ? "Sponsor #{$row->actor_id}"
                    : ($names[$row->actor_id] ?? ($row->actor_id ? "#{$row->actor_id}" : 'Sistem')),
                'action' => $row->action,
                'target' => class_basename($row->target_type).' #'.$row->target_id,
                'reason' => $row->reason,
                'ip' => $row->ip_address,
                'before' => $this->readable($row->before_data),
                'after' => $this->readable($row->after_data),
            ]),
        ]);
    }

    private function applySearch(Builder $query, string $targetColumn): void
    {
        $query->when($this->search !== '', fn (Builder $q) => $q->where(fn (Builder $q) => $q
            ->where('action', 'like', "%{$this->search}%")
            ->orWhere($targetColumn, 'like', "%{$this->search}%")));
    }

    private function readable(?string $json): ?string
    {
        $data = $this->mask(json_decode((string) $json, true));

        return $data === null || $data === [] ? null : (json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: null);
    }

    private function mask(mixed $value): mixed
    {
        if (is_array($value)) {
            foreach ($value as $key => $item) {
                $value[$key] = $item !== null && preg_match(self::SECRET_FIELD, (string) $key) ? self::HIDDEN : $this->mask($item);
            }

            return $value;
        }
        if (! is_string($value)) {
            return $value;
        }
        // Raw model attributes keep JSON columns as text, which can hide nested secrets.
        $nested = json_decode($value, true);
        if (is_array($nested)) {
            return $this->mask($nested);
        }

        return preg_replace('/((?:token|signature|key|password|secret)=)[^&\s"]+/i', '$1'.self::HIDDEN, $value);
    }
}
