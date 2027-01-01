<?php

namespace App\Modules\Audit;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Writes one plain-language line for every important action. */
final class Audit
{
    /** @param array<string, array{from: mixed, to: mixed}> $changes */
    public static function record(string $area, string $action, string $summary, ?Model $subject = null, array $changes = [], bool $money = false, ?User $actor = null): AuditEntry
    {
        $actor ??= auth()->user();

        return AuditEntry::create([
            'occurred_at' => now(),
            'actor_id' => $actor?->getKey(),
            'actor_name' => $actor instanceof User ? $actor->name : 'System',
            'area' => $area,
            'action' => $action,
            'summary' => $summary,
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject ? (string) $subject->getKey() : null,
            'changes' => $changes ?: null,
            'is_money' => $money,
            'ip' => request()->ip(),
        ]);
    }

    /**
     * Compare a model before saving.
     *
     * @param  array<string, string>  $labels  attribute => plain label
     * @return array<string, array{from: mixed, to: mixed}>
     */
    public static function diff(Model $model, array $labels): array
    {
        $out = [];
        foreach ($labels as $key => $label) {
            if ($model->isDirty($key)) {
                $out[$label] = ['from' => $model->getOriginal($key), 'to' => $model->getAttribute($key)];
            }
        }

        return $out;
    }
}
