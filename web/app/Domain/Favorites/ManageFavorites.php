<?php

namespace App\Domain\Favorites;

use App\Domain\Catalog\CatalogReader;
use Illuminate\Support\Facades\DB;

/**
 * Favoris d'un client. L'identifiant du client vient TOUJOURS de la session :
 * chaque requête est limitée à ses propres lignes.
 */
final class ManageFavorites
{
    public function __construct(private readonly CatalogReader $catalog) {}

    /** Faux si le produit n'est pas visible par un client. */
    public function add(int $userId, int $productId): bool
    {
        if (! $this->catalog->isVisible($productId)) {
            return false;
        }
        // Ajouter deux fois, même en même temps, ne crée qu'une ligne.
        DB::table('favorites')->insertOrIgnore(['user_id' => $userId, 'product_id' => $productId]);

        return true;
    }

    public function remove(int $userId, int $productId): void
    {
        DB::table('favorites')->where('user_id', $userId)->where('product_id', $productId)->delete();
    }

    public function any(int $userId): bool
    {
        return DB::table('favorites')->where('user_id', $userId)->exists();
    }

    public function has(int $userId, int $productId): bool
    {
        return DB::table('favorites')->where('user_id', $userId)->where('product_id', $productId)->exists();
    }

    /** @return list<array<string, mixed>> */
    public function suggestions(int $userId, int $limit = 8): array
    {
        $ids = DB::table('favorites')->where('user_id', $userId)->pluck('product_id')->map(fn ($id) => (int) $id)->all();

        return $this->catalog->related($ids, $limit);
    }

    /**
     * Du plus récent au plus ancien. Pour un produit retiré de la vente, seul son
     * numéro est rendu : aucun détail ne doit fuiter.
     *
     * @return array{products: list<array<string, mixed>>, unavailable: list<int>}
     */
    public function list(int $userId): array
    {
        $ids = DB::table('favorites')->where('user_id', $userId)
            ->orderByDesc('created_at')->orderByDesc('product_id')
            ->pluck('product_id')->map(fn ($id) => (int) $id)->all();
        $visible = array_column($this->catalog->byIds($ids), null, 'id');

        return [
            'products' => array_values(array_filter(array_map(fn (int $id) => $visible[$id] ?? null, $ids))),
            'unavailable' => array_values(array_filter($ids, fn (int $id) => ! isset($visible[$id]))),
        ];
    }
}
