<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;

/** Writes the audit trail (NFR-05). */
class Audit
{
    public static function log(string $action, ?Model $subject, ?string $label = null, ?array $before = null, ?array $after = null, ?int $storeId = null): void
    {
        AuditLog::create([
            'user_id' => auth()->id(),
            'store_id' => $storeId ?? ($subject->store_id ?? null),
            'action' => $action,
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject?->getKey(),
            'subject_label' => $label ?? ($subject->number ?? $subject->name ?? null),
            'before' => $before,
            'after' => $after,
            'ip' => request()?->ip(),
        ]);
    }
}
