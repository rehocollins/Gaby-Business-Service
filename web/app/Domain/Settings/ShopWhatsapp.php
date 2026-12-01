<?php

namespace App\Domain\Settings;

use App\Domain\Catalog\CatalogRefused;
use App\Domain\Staff\Ability;
use App\Domain\Staff\StaffGuard;
use Illuminate\Support\Facades\DB;

/**
 * Le numéro WhatsApp de la boutique : c'est là que les clients envoient leur commande.
 * La base fait foi ; SHOP_WHATSAPP_NUMBER (.env) sert tant que rien n'a été enregistré.
 */
final class ShopWhatsapp
{
    private const KEY = 'whatsapp_number';

    private const INVALID = 'Numéro non reconnu. Écrivez les 9 chiffres d’un numéro camerounais, ou un numéro étranger commençant par + et l’indicatif du pays.';

    public static function current(): ?string
    {
        $saved = Setting::find(self::KEY);
        $number = (string) ($saved === null ? config('shop.whatsapp_number') : $saved->value);

        return $number === '' ? null : $number;
    }

    /** @param  string  $input  vide : retirer le numéro (le bouton WhatsApp disparaît) */
    public function set(int $actorId, string $input): void
    {
        DB::transaction(function () use ($actorId, $input) {
            StaffGuard::authorize($actorId, Ability::ManageSettings);
            $number = trim($input) === '' ? null : self::normalize($input);
            Setting::write($actorId, self::KEY, self::current(), $number, 'whatsapp_number_changed');
        });
    }

    /**
     * Toujours enregistré avec « + » et l'indicatif, pour que le lien wa.me ne devine rien.
     * « 6XX XX XX XX », « 237 6XX… », « 00237 6XX… » et « +237 6XX… » donnent le même résultat.
     */
    public static function normalize(string $input): string
    {
        $text = (string) preg_replace('/[\s.\-()\x{00A0}\x{202F}]+/u', '', $input);
        if (preg_match('/\A(?:(?:\+|00)?237)?([26]\d{8})\z/', $text, $cameroon) === 1) {
            return "+237$cameroon[1]";
        }
        // Étranger : indicatif obligatoire. Un numéro en +237 mal formé est refusé, pas accepté comme étranger.
        if (preg_match('/\A(?:\+|00)(?!237)([1-9]\d{9,14})\z/', $text, $other) === 1) {
            return "+$other[1]";
        }

        throw new CatalogRefused(self::INVALID, 'numero');
    }
}
