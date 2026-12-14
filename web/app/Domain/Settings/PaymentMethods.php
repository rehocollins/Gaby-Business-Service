<?php

namespace App\Domain\Settings;

use App\Domain\Catalog\CatalogRefused;
use App\Domain\Staff\Ability;
use App\Domain\Staff\StaffGuard;
use Illuminate\Support\Facades\DB;

/**
 * Les moyens de paiement ANNONCÉS aux clients. Tant que le propriétaire n'a rien enregistré,
 * la boutique les dit « à confirmer ». L'enregistrement des paiements reçus n'est pas limité par ce choix.
 */
final class PaymentMethods
{
    private const KEY = 'payment_methods_shown';

    public const LABELS = ['cash' => 'Espèces', 'orange_money' => 'Orange Money', 'mtn_momo' => 'MTN MoMo', 'saspay' => 'SasPay (paiement en ligne)'];

    /** @return list<string>|null  null : pas encore confirmé par la boutique */
    public static function confirmed(): ?array
    {
        $value = (string) Setting::find(self::KEY)?->value;

        return $value === '' ? null : array_values(array_intersect(array_keys(self::LABELS), explode(',', $value)));
    }

    public static function sentence(): string
    {
        $chosen = self::confirmed();
        $names = array_values(array_intersect_key(self::LABELS, array_flip($chosen ?? array_keys(self::LABELS))));
        $names = array_map(fn (string $name) => __($name), $names);
        $last = array_pop($names);
        $list = $names === [] ? $last : __(':liste ou :dernier', ['liste' => implode(', ', $names), 'dernier' => $last]);

        return $list.($chosen === null ? ' '.__('(moyens à confirmer).') : '.');
    }

    /** @param  array<mixed>  $methods */
    public function set(int $actorId, array $methods): void
    {
        DB::transaction(function () use ($actorId, $methods) {
            StaffGuard::authorize($actorId, Ability::ManageSettings);
            $chosen = array_values(array_intersect(array_keys(self::LABELS), array_filter($methods, 'is_string')));
            if ($chosen === []) {
                throw new CatalogRefused('Cochez au moins un moyen de paiement.', 'methods');
            }
            Setting::write($actorId, self::KEY, Setting::find(self::KEY)?->value, implode(',', $chosen), 'payment_methods_changed');
        });
    }
}
