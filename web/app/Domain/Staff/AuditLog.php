<?php

namespace App\Domain\Staff;

use Illuminate\Support\Facades\DB;

/** À appeler DANS la transaction de l'action : sans journal, pas d'action. */
final class AuditLog
{
    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    public static function record(?int $actorId, string $action, string $subjectType, int $subjectId, ?array $before = null, ?array $after = null): void
    {
        $encode = fn (?array $value) => $value === null ? null : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        DB::table('audit_logs')->insert([
            'user_id' => $actorId, 'action' => $action, 'subject_type' => $subjectType, 'subject_id' => $subjectId,
            'before' => $encode($before), 'after' => $encode($after), 'created_at' => now(),
        ]);
    }
}
