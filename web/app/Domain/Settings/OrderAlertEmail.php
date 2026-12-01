<?php

namespace App\Domain\Settings;

use App\Domain\Catalog\CatalogRefused;
use App\Domain\Staff\Ability;
use App\Domain\Staff\StaffGuard;
use Illuminate\Support\Facades\DB;

/** L'adresse qui reçoit chaque nouvelle commande. Elle reçoit des coordonnées de clients : propriétaire seul. */
final class OrderAlertEmail
{
    private const KEY = 'order_alert_email';

    public static function current(): ?string
    {
        return Setting::find(self::KEY)?->value ?: null;
    }

    /** @param  string  $input  vide : ne plus envoyer d'e-mail */
    public function set(int $actorId, string $input): void
    {
        DB::transaction(function () use ($actorId, $input) {
            StaffGuard::authorize($actorId, Ability::ManageSettings);
            $email = trim($input);
            if ($email !== '' && (mb_strlen($email) > 191 || filter_var($email, FILTER_VALIDATE_EMAIL) === false)) {
                throw new CatalogRefused('Adresse e-mail non valide.', 'email');
            }
            Setting::write($actorId, self::KEY, self::current(), $email === '' ? null : $email, 'order_alert_email_changed');
        });
    }
}
