<?php

namespace App\Domain\Settings;

use App\Domain\Staff\AuditLog;
use Illuminate\Support\Facades\DB;

/** La table des réglages. Les droits sont vérifiés par chaque réglage, avant d'écrire. */
final class Setting
{
    /** @return object{value: string|null}|null  null : rien n'a jamais été enregistré */
    public static function find(string $key): ?object
    {
        return DB::table('settings')->where('key', $key)->first();
    }

    /**
     * À appeler DANS la transaction de l'action. Ancienne et nouvelle valeur vont au journal :
     * un détournement des commandes doit pouvoir être retracé.
     */
    public static function write(int $actorId, string $key, ?string $before, ?string $value, string $action): void
    {
        DB::table('settings')->upsert(
            [['key' => $key, 'value' => $value, 'created_at' => now(), 'updated_at' => now()]],
            ['key'], ['value', 'updated_at'],
        );
        AuditLog::record($actorId, $action, 'setting', 0, ['value' => $before], ['value' => $value]);
    }
}
