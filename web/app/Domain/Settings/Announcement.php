<?php

namespace App\Domain\Settings;

use App\Domain\Catalog\CatalogRefused;
use App\Domain\Staff\Ability;
use App\Domain\Staff\StaffGuard;
use Illuminate\Support\Facades\DB;

/**
 * La petite annonce du propriétaire, dans la bande rouge de la boutique. Texte simple, sur une ligne.
 * La version anglaise est facultative : sans elle, les visiteurs en anglais lisent le français.
 */
final class Announcement
{
    public const MAX_LENGTH = 200;

    private const KEYS = ['fr' => 'announcement_fr', 'en' => 'announcement_en'];

    /** @return array{text: string, lang: string}|null  l'annonce à montrer dans la langue de la page */
    public static function current(): ?array
    {
        $french = self::stored('fr');
        if ($french === '') {
            return null;
        }
        $english = app()->getLocale() === 'en' ? self::stored('en') : '';

        return $english !== '' ? ['text' => $english, 'lang' => 'en'] : ['text' => $french, 'lang' => 'fr'];
    }

    public static function stored(string $locale): string
    {
        return (string) Setting::find(self::KEYS[$locale])?->value;
    }

    /** @param  string  $french  vide : retirer l'annonce (la version anglaise est retirée avec) */
    public function set(int $actorId, string $french, string $english): void
    {
        DB::transaction(function () use ($actorId, $french, $english) {
            StaffGuard::authorize($actorId, Ability::ManageSettings);
            $texts = ['fr' => $this->clean($french, 'announcement'), 'en' => $this->clean($english, 'announcement_en')];
            if ($texts['fr'] === '' && $texts['en'] !== '') {
                throw new CatalogRefused('Écrivez d’abord l’annonce en français.', 'announcement');
            }
            foreach ($texts as $locale => $text) {
                $before = self::stored($locale);
                if ($before !== $text) {
                    Setting::write($actorId, self::KEYS[$locale], $before === '' ? null : $before, $text === '' ? null : $text, 'announcement_changed');
                }
            }
        });
    }

    private function clean(string $text, string $field): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));
        if (mb_strlen($text) > self::MAX_LENGTH) {
            throw new CatalogRefused('Annonce trop longue : 200 caractères au plus.', $field);
        }

        return $text;
    }
}
