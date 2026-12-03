<?php

namespace App\Domain\Orders;

use App\Domain\Staff\Role;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Les commandes vues par l'équipe. Un livreur ne voit que les SIENNES, encore à
 * livrer (docs/administration.md) ; les actions sont revérifiées par chaque service.
 */
final class StaffOrders
{
    public const PER_PAGE = 20;

    public const OPEN = 'a-traiter';

    public const ALL = 'toutes';

    public const TO_INFORM = 'a-prevenir';

    private const OPEN_STATUSES = ['pending', 'confirmed', 'delivering', 'ready'];

    public function paginate(Role $role, int $actorId, string $filter): LengthAwarePaginator
    {
        $query = $this->visible($role, $actorId);
        if ($filter === self::OPEN) {
            $query->whereIn('status', self::OPEN_STATUSES);
        } elseif ($filter === self::TO_INFORM) {
            $query->whereNotNull('to_inform_event_id');
        } elseif ($filter !== self::ALL) {
            $query->where('status', $filter);
        }

        // Le livreur voit sa tournée : par date prévue, les commandes sans date à la fin.
        if ($role === Role::Courier) {
            return $query->orderByRaw('delivery_date IS NULL')->orderBy('delivery_date')->orderBy('id')->paginate(self::PER_PAGE)->withQueryString();
        }

        // Les attentes d'abord, la plus proche de l'expiration en premier ; puis les plus récentes.
        return $query->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
            ->orderByRaw("CASE WHEN status = 'pending' THEN expires_at END")
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)->withQueryString();
    }

    /** @return array<string, int> nombre de commandes visibles par statut */
    public function counts(Role $role, int $actorId): array
    {
        return $this->visible($role, $actorId)->groupBy('status')->selectRaw('status, COUNT(*) AS total')
            ->pluck('total', 'status')->map(fn ($n) => (int) $n)->all();
    }

    /** @return array<string, int> commandes à traiter par zone, dans l'ordre des zones ; '' pour un retrait (sans zone) */
    public function openByZone(Role $role, int $actorId): array
    {
        return $this->visible($role, $actorId)->whereIn('orders.status', self::OPEN_STATUSES)
            ->leftJoin('delivery_zones', 'delivery_zones.id', '=', 'orders.delivery_zone_id')
            ->groupBy('delivery_zones.name', 'delivery_zones.position')->orderBy('delivery_zones.position')
            ->selectRaw('delivery_zones.name AS zone, COUNT(*) AS total')
            ->pluck('total', 'zone')->map(fn ($n) => (int) $n)->all();
    }

    /** @return Collection<int, object> les retours de la commande, avec leurs lignes */
    public function returns(int $orderId): Collection
    {
        $returns = DB::table('returns')->where('order_id', $orderId)->orderBy('id')->get();
        $lines = DB::table('return_items')->join('order_items', 'order_items.id', '=', 'return_items.order_item_id')
            ->whereIn('return_id', $returns->pluck('id'))->orderBy('return_items.id')
            ->get(['return_items.*', 'order_items.product_name', 'order_items.variant_label'])->groupBy('return_id');

        return $returns->each(fn (object $r) => $r->lines = $lines->get($r->id, collect()));
    }

    public function attempts(int $orderId): Collection
    {
        return DB::table('delivery_attempts')->leftJoin('users', 'users.id', '=', 'delivery_attempts.user_id')
            ->where('order_id', $orderId)->orderBy('delivery_attempts.id')->get(['delivery_attempts.*', 'users.name as author']);
    }

    /** @return Collection<int, int> nombre d'échecs de livraison par commande */
    public function failures(array $orderIds): Collection
    {
        return DB::table('delivery_attempts')->whereIn('order_id', $orderIds)->groupBy('order_id')->selectRaw('order_id, COUNT(*) AS total')->pluck('total', 'order_id');
    }

    public function countToInform(Role $role, int $actorId): int
    {
        return $this->visible($role, $actorId)->whereNotNull('to_inform_event_id')->count();
    }

    /** Pour le signal à l'écran : des nombres seulement. @return array{latest: int, pending: int} */
    public function news(): array
    {
        return [
            'latest' => (int) DB::table('orders')->max('id'),
            'pending' => DB::table('orders')->where('status', OrderStatus::Pending->value)->count(),
        ];
    }

    /** @return Collection<int, object> les variantes qu'on peut ajouter à une commande */
    public function sellableVariants(): Collection
    {
        return DB::table('product_variants')->join('products', 'products.id', '=', 'product_variants.product_id')
            ->where('products.published', true)->whereNull('products.deleted_at')->where('product_variants.active', true)->where('product_variants.stock', '>', 0)
            ->orderBy('products.name')->orderBy('product_variants.id')
            ->get(['product_variants.id', 'products.name', 'product_variants.label', 'product_variants.price', 'product_variants.stock']);
    }

    public function find(Role $role, int $actorId, int $orderId): ?object
    {
        return $this->visible($role, $actorId)->where('id', $orderId)->first();
    }

    public function items(int $orderId): Collection
    {
        return DB::table('order_items')->where('order_id', $orderId)->orderBy('id')->get();
    }

    public function events(int $orderId): Collection
    {
        return DB::table('order_events')->leftJoin('users', 'users.id', '=', 'order_events.user_id')
            ->where('order_id', $orderId)->orderBy('order_events.id')
            ->get(['order_events.*', 'users.name as author']);
    }

    public function payments(int $orderId): Collection
    {
        return DB::table('payments')->leftJoin('users', 'users.id', '=', 'payments.user_id')
            ->where('order_id', $orderId)->orderBy('payments.id')
            ->get(['payments.*', 'users.name as author']);
    }

    /** @return Collection<int, object{id: int, name: string}> */
    public function couriers(): Collection
    {
        return DB::table('users')->where('role', Role::Courier->value)->whereNull('disabled_at')->orderBy('name')->get(['id', 'name']);
    }

    private function visible(Role $role, int $actorId): Builder
    {
        $query = DB::table('orders');

        return $role === Role::Courier
            ? $query->where('courier_id', $actorId)->where('fulfillment_method', 'delivery')->whereIn('status', ['confirmed', 'delivering'])
            : $query;
    }
}
