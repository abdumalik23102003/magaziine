<?php

namespace App\Services\Reporting;

use App\Models\AuditLog;
use App\Models\User;
use App\Support\Qa;
use Illuminate\Database\Eloquent\Model;

class AuditLogger
{
    /**
     * Aktor yo'q bo'lsa (seeder, console) actor_id bo'sh qoladi. Sezgir maydonlar yozilmaydi.
     * QA (test rejimi) paytida new_values ga haqiqiy admin ID si _via_admin sifatida qo'shiladi.
     */
    public function record(string $action, ?Model $subject = null, ?array $old = null, ?array $new = null, ?User $actor = null): AuditLog
    {
        $actor ??= auth()->user();

        $new = $this->clean($new);
        $via = Qa::adminId();

        if ($via !== null && $via !== (int) $actor?->getKey()) {
            $new = array_merge($new ?? [], ['_via_admin' => $via]);
        }

        return AuditLog::query()->create([
            'actor_id' => $actor?->getKey(),
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'old_values' => $this->clean($old),
            'new_values' => $new,
            'ip' => app()->runningInConsole() ? null : request()->ip(),
        ]);
    }

    private function clean(?array $values): ?array
    {
        if ($values === null) {
            return null;
        }

        $masked = (array) config('audit.masked', []);

        $kept = array_filter(
            $values,
            fn ($key) => ! collect($masked)->contains(fn ($needle) => str_contains(strtolower((string) $key), strtolower($needle))),
            ARRAY_FILTER_USE_KEY,
        );

        return $kept === [] ? null : $kept;
    }
}
