<?php

namespace App\Domain\Delivery;

use App\Domain\Staff\Ability;
use App\Domain\Staff\AuditLog;
use App\Domain\Staff\StaffGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Zones de livraison, destinations d'expédition et points de retrait. Rien n'est supprimé : une commande garde sa zone,
 * on la masque. Les commandes passées gardent les tarifs figés au moment de la commande.
 */
final class ManageDelivery
{
    private const MAX_AMOUNT = 10_000_000; // garde-fou contre les fautes de frappe (FCFA)

    private const MESSAGES = [
        'required' => 'Le champ « :attribute » est obligatoire.',
        'max' => 'Le champ « :attribute » est trop long ou trop grand.',
        'min' => 'Le champ « :attribute » doit être un nombre entier positif.',
        'integer' => 'Le champ « :attribute » doit être un nombre entier.',
        'unique' => 'Une zone porte déjà ce nom.',
        'string' => 'Saisie non valide.',
    ];

    private const LABELS = [
        'name' => 'nom', 'neighborhoods' => 'quartiers', 'fee' => 'frais de livraison', 'free_above' => 'gratuit à partir de',
        'delay_text' => 'délai annoncé', 'address' => 'adresse', 'preparation_delay' => 'délai de préparation', 'position' => 'ordre',
    ];

    /** Y a-t-il une expédition à proposer ? Les textes de la boutique en dépendent. */
    public static function hasShipping(): bool
    {
        return DB::table('delivery_zones')->where('kind', 'shipping')->where('active', true)->exists();
    }

    /**
     * Zone de Yaoundé, ou destination d'expédition. Le genre est choisi à la création et ne change plus.
     *
     * @param  array<string, mixed>  $input  « id » vide : nouvelle zone
     */
    public function saveZone(int $actorId, ?int $id, array $input): int
    {
        $kind = $id === null ? ($input['kind'] ?? 'local') : DB::table('delivery_zones')->where('id', $id)->value('kind');
        $shipping = $kind === 'shipping';

        return $this->save($actorId, 'delivery_zones', 'delivery_zone', $id, $input, [
            'name' => ['required', 'string', 'max:'.($shipping ? 60 : 120), Rule::unique('delivery_zones', 'name')->ignore($id)],
            'neighborhoods' => [$shipping ? 'nullable' : 'required', 'string', 'max:2000'],
            'fee' => ['required', 'integer', 'min:0', 'max:'.self::MAX_AMOUNT],
            'free_above' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_AMOUNT],
            'delay_text' => ['nullable', 'string', 'max:120'],
        ], fn (array $values) => ['neighborhoods' => (string) $values['neighborhoods']]
            + $values + ['kind' => $shipping ? 'shipping' : 'local', 'any_city' => $shipping && ! empty($input['any_city'])]);
    }

    /** @param  array<string, mixed>  $input  « id » vide : nouveau point */
    public function savePickup(int $actorId, ?int $id, array $input): int
    {
        return $this->save($actorId, 'pickup_locations', 'pickup_location', $id, $input, [
            'name' => ['required', 'string', 'max:120'],
            'address' => ['required', 'string', 'max:255'],
            'preparation_delay' => ['nullable', 'string', 'max:120'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  array<string, list<mixed>>  $rules
     * @param  (callable(array<string, mixed>): array<string, mixed>)|null  $complete  ajoute les valeurs fixées par le serveur
     */
    private function save(int $actorId, string $table, string $subject, ?int $id, array $input, array $rules, ?callable $complete = null): int
    {
        return DB::transaction(function () use ($actorId, $table, $subject, $id, $input, $rules, $complete) {
            StaffGuard::authorize($actorId, Ability::ManageDelivery);
            // Verrou en écriture : CreateOrder lit la zone en verrou partagé et voit l'ancien ou le nouveau tarif, jamais un mélange.
            $before = $id === null ? null : DB::table($table)->where('id', $id)->lockForUpdate()->first();
            abort_if($id !== null && $before === null, 404);

            $data = Validator::make($input, $rules + [
                'position' => ['nullable', 'integer', 'min:0', 'max:100000'],
            ], array_map(fn (string $m) => __($m), self::MESSAGES), array_map(fn (string $m) => __($m), self::LABELS))->validate();
            $values = array_replace(array_fill_keys(array_keys($rules), null), $data);
            $values['position'] = (int) ($values['position'] ?? 0);
            $values['active'] = ! empty($input['active']);
            if ($complete !== null) {
                $values = $complete($values);
            }

            if ($id === null) {
                $id = DB::table($table)->insertGetId($values + ['created_at' => now(), 'updated_at' => now()]);
            } else {
                DB::table($table)->where('id', $id)->update($values + ['updated_at' => now()]);
            }
            AuditLog::record($actorId, $subject.'_saved', $subject, $id,
                $before === null ? null : array_intersect_key((array) $before, $values), $values);

            return $id;
        });
    }
}
