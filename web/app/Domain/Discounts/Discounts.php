<?php

namespace App\Domain\Discounts;

use App\Domain\Catalog\CatalogRefused;
use App\Domain\Staff\Ability;
use App\Domain\Staff\AuditLog;
use App\Domain\Staff\StaffGuard;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Codes de réduction (docs/commandes.md) : sur les articles seulement, jamais la livraison, cumulables
 * avec le prix de gros. Un pourcentage est arrondi au franc inférieur.
 */
final class Discounts
{
    public const TYPES = ['fixed' => 'Montant fixe (FCFA)', 'percent' => 'Pourcentage'];

    public static function normalize(string $code): string
    {
        return mb_strtoupper(trim($code));
    }

    /** @param  array{type: string, value: int}  $terms */
    public static function amount(array $terms, int $subtotal): int
    {
        return min($subtotal, $terms['type'] === 'percent' ? intdiv($subtotal * (int) $terms['value'], 100) : (int) $terms['value']);
    }

    /**
     * Le code est-il utilisable maintenant ? Appelé avec la ligne verrouillée au moment de commander.
     *
     * @param  ?array{user_id: ?int, guest_phone?: ?string}  $customer  inconnu pour une simple estimation
     * @return ?string le motif du refus ; null : utilisable
     */
    public static function refusal(?object $code, int $subtotal, ?array $customer = null): ?string
    {
        $today = now('Africa/Douala')->format('Y-m-d');
        if ($code === null || ! $code->active || ($code->starts_on !== null && $today < $code->starts_on) || ($code->ends_on !== null && $today > $code->ends_on)) {
            return __('Ce code n’est pas valable.');
        }
        if ($code->max_uses !== null && $code->used_count >= $code->max_uses) {
            return __('Ce code a atteint son nombre d’utilisations.');
        }
        if ($subtotal < $code->min_subtotal) {
            return __('Ce code demande au moins :montant d’articles.', ['montant' => number_format($code->min_subtotal, 0, ',', ' ').' FCFA']);
        }
        if ($customer !== null && $code->max_uses_per_customer !== null) {
            $mine = DB::table('orders')->where('discount_code_id', $code->id)->where('status', '!=', 'cancelled')
                ->where(fn ($q) => $customer['user_id'] !== null ? $q->where('user_id', $customer['user_id']) : $q->where('guest_phone', $customer['guest_phone'] ?? ''))
                ->count();
            if ($mine >= $code->max_uses_per_customer) {
                return __('Vous avez déjà utilisé ce code.');
            }
        }

        return null;
    }

    /** @return array{type: string, value: int, min_subtotal: int} ce que la commande garde du code */
    public static function terms(object $code): array
    {
        return ['type' => $code->type, 'value' => (int) $code->value, 'min_subtotal' => (int) $code->min_subtotal];
    }

    /** Rend une utilisation (annulation, expiration, ou réduction retirée d'une commande). */
    public static function release(?int $codeId): void
    {
        if ($codeId !== null) {
            DB::table('discount_codes')->where('id', $codeId)->where('used_count', '>', 0)->decrement('used_count');
        }
    }

    /** @param  array<string, mixed>  $input */
    public function create(int $actorId, array $input): void
    {
        DB::transaction(function () use ($actorId, $input) {
            StaffGuard::authorize($actorId, Ability::ManageCatalog);
            $code = self::normalize((string) $input['code']);
            if (preg_match('/\A[A-Z0-9\-]{3,40}\z/', $code) !== 1) {
                throw new CatalogRefused('Code : 3 à 40 lettres, chiffres ou tirets, sans espace.', 'code');
            }
            $type = (string) $input['type'];
            $value = $input['value'] ?? -1;
            if (! isset(self::TYPES[$type]) || $value < 1 || $value > ($type === 'percent' ? 90 : 10_000_000)) {
                throw new CatalogRefused('Valeur : de 1 à 90 pour un pourcentage, ou un montant en FCFA.', 'value');
            }
            $numbers = [];
            foreach (['min_subtotal', 'max_uses', 'max_uses_per_customer'] as $field) {
                $number = $input[$field] ?? null;
                if ($number !== null && ($number < ($field === 'min_subtotal' ? 0 : 1) || $number > 100_000_000)) {
                    throw new CatalogRefused('Un nombre est invalide.', $field);
                }
                $numbers[$field] = $number;
            }
            $dates = [];
            foreach (['starts_on', 'ends_on'] as $field) {
                $date = trim((string) ($input[$field] ?? ''));
                $parsed = $date === '' ? null : \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
                if ($date !== '' && (! $parsed || $parsed->format('Y-m-d') !== $date)) {
                    throw new CatalogRefused('Date non valide.', $field);
                }
                $dates[$field] = $date === '' ? null : $date;
            }
            if ($dates['starts_on'] !== null && $dates['ends_on'] !== null && $dates['ends_on'] < $dates['starts_on']) {
                throw new CatalogRefused('La date de fin doit venir après la date de début.', 'ends_on');
            }
            try {
                $id = DB::table('discount_codes')->insertGetId(
                    ['code' => $code, 'type' => $type, 'value' => $value, 'min_subtotal' => $numbers['min_subtotal'] ?? 0,
                        'max_uses' => $numbers['max_uses'], 'max_uses_per_customer' => $numbers['max_uses_per_customer'],
                        'created_at' => now(), 'updated_at' => now()] + $dates,
                );
            } catch (UniqueConstraintViolationException) {
                throw new CatalogRefused('Ce code existe déjà.', 'code');
            }
            AuditLog::record($actorId, 'discount_created', 'discount', $id, null, ['code' => $code, 'type' => $type, 'value' => $value]);
        });
    }

    public function setActive(int $actorId, int $codeId, bool $active): void
    {
        DB::transaction(function () use ($actorId, $codeId, $active) {
            StaffGuard::authorize($actorId, Ability::ManageCatalog);
            if (DB::table('discount_codes')->where('id', $codeId)->update(['active' => $active, 'updated_at' => now()]) > 0) {
                AuditLog::record($actorId, $active ? 'discount_enabled' : 'discount_disabled', 'discount', $codeId);
            }
        });
    }
}
