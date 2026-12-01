<?php

namespace App\Domain\Account;

use Illuminate\Support\Facades\DB;

/**
 * Le panier d'un client connecté, retrouvé sur ses appareils. Il ne garde que des articles et
 * des quantités : les prix sont toujours recalculés.
 */
final class SavedCart
{
    private const MAX_LINES = 50;

    /**
     * Fusion à la connexion : pour un même article, la PLUS GRANDE des deux quantités, dans la
     * limite du stock. La répéter ne gonfle donc rien.
     *
     * @param  list<array{v: int, q: int}>  $device
     * @return list<array{p: string, v: int, q: int}>
     */
    public function merge(int $userId, array $device): array
    {
        return DB::transaction(function () use ($userId, $device) {
            DB::table('users')->where('id', $userId)->lockForUpdate()->first();
            $quantities = DB::table('cart_items')->where('user_id', $userId)->pluck('quantity', 'variant_id')->all();
            foreach ($device as $line) {
                $quantities[$line['v']] = max((int) ($quantities[$line['v']] ?? 0), $line['q']);
            }
            $this->write($userId, $quantities);

            return $this->items($userId);
        });
    }

    /** Le panier tel qu'il est sur l'appareil, après un changement. @param  list<array{v: int, q: int}>  $device */
    public function replace(int $userId, array $device): void
    {
        DB::transaction(function () use ($userId, $device) {
            DB::table('users')->where('id', $userId)->lockForUpdate()->first();
            $this->write($userId, array_column($device, 'q', 'v'));
        });
    }

    /** @return list<array{p: string, v: int, q: int}> */
    public function items(int $userId): array
    {
        return DB::table('cart_items')->join('product_variants', 'product_variants.id', '=', 'cart_items.variant_id')
            ->join('products', 'products.id', '=', 'product_variants.product_id')
            ->where('user_id', $userId)->orderBy('cart_items.id')
            ->get(['products.slug', 'cart_items.variant_id', 'cart_items.quantity'])
            ->map(fn ($i) => ['p' => $i->slug, 'v' => (int) $i->variant_id, 'q' => (int) $i->quantity])->all();
    }

    public function clear(int $userId): void
    {
        DB::table('cart_items')->where('user_id', $userId)->delete();
    }

    /** @param  array<int, int>  $quantities */
    private function write(int $userId, array $quantities): void
    {
        $stock = DB::table('product_variants')->whereIn('id', array_keys($quantities))->pluck('stock', 'id');
        $rows = [];
        foreach ($quantities as $variant => $quantity) {
            // Un article inconnu est oublié ; en rupture, il reste (la page du panier le signale).
            if (! $stock->has($variant) || $quantity < 1) {
                continue;
            }
            $rows[] = ['user_id' => $userId, 'variant_id' => $variant, 'quantity' => min($quantity, (int) config('shop.max_quantity_per_line'), max(1, (int) $stock[$variant]))];
        }
        DB::table('cart_items')->where('user_id', $userId)->delete();
        DB::table('cart_items')->insert(array_slice($rows, 0, self::MAX_LINES));
    }
}
