<?php

namespace App\Domain\Reports;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Ce que les clients demandent, produit par produit. Uniquement des totaux :
 * aucun client n'est identifié.
 *
 * - favoris : clients qui ont gardé le produit (un intérêt, pas un achat) ;
 * - commandées : unités des commandes non annulées ;
 * - livrées : parmi elles, unités des commandes livrées ou retirées. Les retours
 *   ne sont pas encore déduits.
 */
final class ProductDemand
{
    public const PER_PAGE = 30;

    /** valeur de l'adresse => nombre de jours ; null : depuis le début */
    public const PERIODS = ['30' => 30, '90' => 90, 'tout' => null];

    public const SORTS = ['livrees' => 'delivered', 'commandees' => 'ordered', 'favoris' => 'favorites'];

    public function paginate(string $period, string $sort): LengthAwarePaginator
    {
        $days = self::PERIODS[$period] ?? null;
        $since = $days === null ? null : now()->subDays($days);

        $query = DB::table('products')->whereNull('products.deleted_at')
            // Un produit non publié n'apparaît que s'il a été demandé.
            ->where(fn (Builder $q) => $q->where('products.published', true)
                ->orWhereExists($this->favorites($since))->orWhereExists($this->items($since)))
            ->select(['products.id', 'products.name', 'products.published'])
            ->selectSub($this->favorites($since)->selectRaw('count(*)'), 'favorites')
            ->selectSub($this->items($since)->selectRaw('coalesce(sum(order_items.quantity), 0)'), 'ordered')
            ->selectSub($this->items($since)->where('orders.status', 'delivered')->selectRaw('coalesce(sum(order_items.quantity), 0)'), 'delivered');

        // À égalité, les autres signes de demande départagent, puis le nom.
        $first = self::SORTS[$sort] ?? 'delivered';
        foreach (array_unique([$first, 'delivered', 'ordered', 'favorites']) as $column) {
            $query->orderByDesc($column);
        }

        return $query->orderBy('products.name')->orderBy('products.id')->paginate(self::PER_PAGE)->withQueryString();
    }

    /** Des commandes existent-elles ? Sinon, les favoris sont le seul indice. */
    public function hasOrders(): bool
    {
        return DB::table('orders')->where('status', '!=', 'cancelled')->exists();
    }

    private function favorites(?Carbon $since): Builder
    {
        return DB::table('favorites')->whereColumn('favorites.product_id', 'products.id')
            ->when($since, fn (Builder $q) => $q->where('favorites.created_at', '>=', $since));
    }

    private function items(?Carbon $since): Builder
    {
        return DB::table('order_items')->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereColumn('order_items.product_id', 'products.id')->where('orders.status', '!=', 'cancelled')
            ->when($since, fn (Builder $q) => $q->where('orders.created_at', '>=', $since));
    }
}
