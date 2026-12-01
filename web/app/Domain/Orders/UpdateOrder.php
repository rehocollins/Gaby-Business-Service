<?php

namespace App\Domain\Orders;

use App\Domain\Discounts\Discounts;
use App\Domain\Pricing\PriceCalculator;
use App\Domain\Staff\Role;
use App\Domain\Stock\Lots;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Modifie une commande en attente ou confirmée, avec l'accord du client (docs/commandes.md).
 * Les lignes gardées conservent les conditions de prix figées ; un article ajouté prend le prix
 * du jour. La livraison garde ses conditions tant que la zone et la réception ne changent pas.
 * Tout se fait dans une transaction, stock compris. Le délai d'expiration n'est pas relancé.
 */
final class UpdateOrder
{
    private const EDITABLE = ['pending', 'confirmed'];

    private const SNAPSHOT = [
        'fulfillment_method', 'contact', 'first_name', 'last_name', 'whatsapp_phone', 'secondary_phone', 'note',
        'city', 'neighborhood', 'landmark', 'delivery_zone_name', 'pickup_name', 'payment_choice', 'subtotal', 'discount_code', 'discount_amount', 'delivery_fee', 'total',
    ];

    public function __construct(private readonly CreateOrder $creation) {}

    /** Ce que l'écran de modification renvoie pour refuser une saisie faite sur une version dépassée. */
    public static function version(object $order): string
    {
        return DB::table('order_events')->where('order_id', $order->id)->max('id').'|'.$order->updated_at;
    }

    /**
     * @param  array<string, mixed>  $input  « lines » : quantité par identifiant de variante (0 retire) ; les coordonnées et la réception comme à la commande
     * @param  bool  $preview  calcule sans rien enregistrer
     * @return array{before: array<string, mixed>, after: array<string, mixed>}
     */
    public function handle(int $actorId, int $orderId, array $input, bool $preview = false): array
    {
        try {
            return DB::transaction(function () use ($actorId, $orderId, $input, $preview) {
                $result = $this->apply($actorId, $orderId, $input, $preview);
                if ($preview) {
                    throw new PreviewResult($result); // annule la transaction : rien n'a été écrit
                }

                return $result;
            }, 5);
        } catch (PreviewResult $e) {
            return $e->result;
        } catch (OrderRejected) {
            throw ValidationException::withMessages(['delivery_zone_id' => __('Cette zone ou ce point de retrait n’est plus proposé.')]);
        }
    }

    /** @return array{before: array<string, mixed>, after: array<string, mixed>} */
    private function apply(int $actorId, int $orderId, array $input, bool $preview): array
    {
        $role = OrderGuard::actorRole($actorId);
        if (! in_array($role, [Role::Owner, Role::Manager], true)) {
            throw new OrderActionRefused(OrderActionRefused::FORBIDDEN);
        }
        $order = OrderGuard::lockOrder($orderId, $actorId, $role);
        if (! in_array($order->status, self::EDITABLE, true)) {
            throw new OrderActionRefused(OrderActionRefused::TRANSITION_NOT_ALLOWED);
        }
        if (($input['version'] ?? null) !== self::version($order)) {
            throw new OrderActionRefused(OrderActionRefused::CHANGED);
        }

        [$data, $wanted, $reason] = $this->validate($input, $preview);
        $old = DB::table('order_items')->where('order_id', $orderId)->orderBy('id')->get()->keyBy('variant_id');
        $before = $this->snapshot($order, $old->values()->all());

        [$lines, $subtotal] = $this->lines($wanted, $old->all());
        $reception = $this->reception($order, $data, $subtotal);
        // La réduction est recalculée avec ses conditions figées ; minimum plus atteint : elle est retirée.
        $terms = $order->discount_terms === null ? null : json_decode($order->discount_terms, true);
        $kept = $terms !== null && $subtotal >= $terms['min_subtotal'];
        $discount = $kept ? Discounts::amount($terms, $subtotal) : 0;
        if ($terms !== null && ! $kept) {
            Discounts::release($order->discount_code_id);
            $reception += ['discount_code_id' => null, 'discount_code' => null, 'discount_terms' => null];
        }
        $total = $subtotal - $discount + $reception['delivery_fee'];
        if (! $preview && (int) ($input['expected_total'] ?? -1) !== $total) {
            throw new OrderActionRefused(OrderActionRefused::TOTAL_CHANGED);
        }

        $now = now();
        $delivery = $data['fulfillment_method'] === 'delivery';
        DB::table('orders')->where('id', $orderId)->update($reception + [
            'fulfillment_method' => $data['fulfillment_method'],
            'contact' => $data['contact'],
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'],
            'whatsapp_phone' => $data['whatsapp_phone'],
            'secondary_phone' => $data['secondary_phone'] ?? null,
            'guest_phone' => $order->user_id === null ? CreateOrder::phoneKey($data['whatsapp_phone']) : null,
            'note' => $data['note'] ?? null,
            'payment_choice' => $data['payment_choice'],
            'courier_id' => $delivery ? $order->courier_id : null,
            'delivery_date' => $delivery ? $order->delivery_date : null,
            'subtotal' => $subtotal,
            'discount_amount' => $discount,
            'total' => $total,
            'updated_at' => $now,
        ]);

        // Suivi par lot : les lignes qui changent rendent leurs unités, puis reprennent les lots les plus proches de leur date.
        $relot = [];
        foreach ($wanted + $old->map(fn () => 0)->all() as $variantId => $quantity) {
            if ((int) ($old[$variantId]->quantity ?? 0) !== $quantity && Lots::tracked((int) $variantId)) {
                $back = isset($old[$variantId]) ? Lots::putBack((int) $old[$variantId]->id) : null;
                $relot[$variantId] = $back ?? (int) ($old[$variantId]->quantity ?? 0);
            }
        }

        foreach ($old as $variantId => $item) {
            if (! isset($lines[$variantId])) {
                DB::table('order_items')->where('id', $item->id)->delete();
            }
        }
        foreach ($lines as $variantId => $line) {
            if ($old->has($variantId)) {
                DB::table('order_items')->where('id', $old[$variantId]->id)->update($line + ['updated_at' => $now]);
            } else {
                DB::table('order_items')->insert($line + ['order_id' => $orderId, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
        foreach ($wanted + $old->map(fn () => 0)->all() as $variantId => $quantity) {
            $delta = ($old[$variantId]->quantity ?? 0) - $quantity; // positif : retour en réserve
            if (isset($relot[$variantId])) {
                // Seul ce qui revient d'un lot encore en vente rentre dans le stock avant d'être repris.
                $delta = $relot[$variantId] - $quantity;
                if ((int) DB::table('product_variants')->where('id', $variantId)->value('stock') + $delta < 0) {
                    throw ValidationException::withMessages(['lines' => __('Les lots en vente ne couvrent pas cette quantité.')]);
                }
                if ($quantity > 0) {
                    Lots::take((int) DB::table('order_items')->where('order_id', $orderId)->where('variant_id', $variantId)->value('id'), (int) $variantId, $quantity);
                }
            }
            if ($delta !== 0) {
                DB::table('product_variants')->where('id', $variantId)->increment('stock', $delta);
                DB::table('stock_movements')->insert([
                    'variant_id' => $variantId, 'delta' => $delta, 'reason' => 'order_update',
                    'order_id' => $orderId, 'user_id' => $actorId, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }

        $after = $this->snapshot(
            DB::table('orders')->find($orderId),
            DB::table('order_items')->where('order_id', $orderId)->orderBy('id')->get()->all(),
        );
        if ($after === $before) {
            throw ValidationException::withMessages(['lines' => __('Vous n’avez rien changé.')]);
        }
        if (! $preview) {
            OrderGuard::record($orderId, $actorId, 'update', reason: $reason, details: ['before' => $before, 'after' => $after]);
        }

        return ['before' => $before, 'after' => $after];
    }

    /** @return array{0: array<string, mixed>, 1: array<int, int>, 2: ?string} saisies, quantités voulues, motif */
    private function validate(array $input, bool $preview): array
    {
        $max = (int) config('shop.max_quantity_per_line');
        $rules = CreateOrder::customerRules($input);
        unset($rules['billing_address']); // la facturation n'est pas modifiée ici
        $rules = array_filter($rules, fn (string $key) => ! str_starts_with($key, 'billing_address.'), ARRAY_FILTER_USE_KEY);

        $data = Validator::make($input, $rules + [
            'lines' => ['required', 'array', 'max:'.config('shop.max_lines_per_order') * 2],
            'lines.*' => ['required', 'integer', 'min:0', "max:$max"],
        ])->validate();

        $wanted = [];
        foreach ($data['lines'] as $variantId => $quantity) {
            if ((int) $quantity > 0) {
                $wanted[(int) $variantId] = (int) $quantity;
            }
        }
        if ($wanted === [] || count($wanted) > config('shop.max_lines_per_order')) {
            throw ValidationException::withMessages(['lines' => __('Gardez au moins un article. Pour tout retirer, annulez la commande.')]);
        }
        ksort($wanted);

        $reason = trim((string) ($input['reason'] ?? ''));
        if (! $preview) {
            if ($reason === '' || mb_strlen($reason) > 1000) {
                throw ValidationException::withMessages(['reason' => __('Indiquez le motif de la modification (1 000 caractères au plus).')]);
            }
            if (empty($input['customer_agreed'])) {
                throw ValidationException::withMessages(['customer_agreed' => __('Confirmez que le client est d’accord.')]);
            }
        }

        return [$data, $wanted, $reason ?: null];
    }

    /**
     * Verrouille les produits puis les variantes, vérifie le stock et calcule les lignes.
     *
     * @param  array<int, int>  $wanted
     * @param  array<int, object>  $old  lignes actuelles par variante
     * @return array{0: array<int, array<string, mixed>>, 1: int}
     */
    private function lines(array $wanted, array $old): array
    {
        $ids = array_values(array_unique([...array_keys($wanted), ...array_keys($old)]));
        $productIds = DB::table('product_variants')->whereIn('id', $ids)->pluck('product_id')->unique()->sort()->values();
        $products = DB::table('products')->whereIn('id', $productIds)->orderBy('id')->sharedLock()->get()->keyBy('id');
        $variants = DB::table('product_variants')->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        // Les lots arrivés à leur date sortent de la vente avant de compter ce qui reste.
        $variants->each(fn (object $v) => $v->stock -= Lots::retireDue((int) $v->id));

        $lines = [];
        $subtotal = 0;
        foreach ($wanted as $variantId => $quantity) {
            $variant = $variants->get($variantId);
            $product = $variant ? $products->get($variant->product_id) : null;
            $kept = $old[$variantId] ?? null;
            if (! $variant || ! $product || ($kept === null && (! $variant->active || ! $product->published || $product->deleted_at !== null))) {
                throw ValidationException::withMessages(['lines' => __('Un article choisi n’est plus en vente.')]);
            }
            // Seules les unités en plus sortent de la réserve : les autres sont déjà mises de côté.
            $extra = $quantity - ($kept->quantity ?? 0);
            if ($extra > (int) $variant->stock) {
                throw ValidationException::withMessages(['lines' => __('Stock insuffisant pour :nom : :n disponibles en plus.', [
                    'nom' => $kept->product_name ?? $product->name, 'n' => (int) $variant->stock,
                ])]);
            }

            // Ligne gardée : conditions figées à la commande. Ligne nouvelle : prix du jour.
            $terms = $kept ?? (object) ['retail_price' => $variant->price, 'wholesale_price' => $variant->wholesale_price, 'min_wholesale_qty' => $variant->min_wholesale_qty];
            $price = PriceCalculator::line(
                (int) $terms->retail_price,
                $terms->wholesale_price === null ? null : (int) $terms->wholesale_price,
                $terms->min_wholesale_qty === null ? null : (int) $terms->min_wholesale_qty,
                $quantity,
            );
            $subtotal += $price['total'];
            $lines[$variantId] = ['quantity' => $quantity, 'unit_price' => $price['unit_price'], 'total' => $price['total']]
                + ($kept !== null ? [] : [
                    'product_id' => $product->id, 'variant_id' => $variantId,
                    'product_name' => $product->name, 'variant_label' => $variant->label,
                    'retail_price' => $variant->price, 'wholesale_price' => $variant->wholesale_price,
                    'min_wholesale_qty' => $variant->min_wholesale_qty,
                ]);
        }

        return [$lines, $subtotal];
    }

    /** @return array<string, mixed> toutes les colonnes de réception, pour effacer celles du mode abandonné */
    private function reception(object $order, array $data, int $subtotal): array
    {
        $method = $data['fulfillment_method'];
        $empty = [
            'country' => null, 'city' => null, 'neighborhood' => null, 'landmark' => null,
            'delivery_zone_id' => null, 'delivery_zone_name' => null, 'delivery_base_fee' => null, 'delivery_free_above' => null, 'delay_text' => null,
            'pickup_location_id' => null, 'pickup_name' => null, 'pickup_address' => null,
        ];

        if ($method === 'pickup') {
            if ($order->fulfillment_method === 'pickup' && (int) $data['pickup_location_id'] === (int) $order->pickup_location_id) {
                return [
                    'pickup_location_id' => $order->pickup_location_id, 'pickup_name' => $order->pickup_name,
                    'pickup_address' => $order->pickup_address, 'delivery_fee' => 0,
                ] + $empty;
            }

            return $this->creation->pickup($data) + $empty;
        }

        if ($order->fulfillment_method === $method && (int) $data['delivery_zone_id'] === (int) $order->delivery_zone_id) {
            $city = $order->city;
            // Destination « autre ville » : la ville saisie peut être corrigée sans changer le tarif.
            if ($method === 'shipping' && trim((string) ($data['destination_city'] ?? '')) !== ''
                && DB::table('delivery_zones')->where('id', $order->delivery_zone_id)->value('any_city')) {
                $city = trim($data['destination_city']);
            }

            return [
                'country' => $order->country, 'city' => $city, 'neighborhood' => $data['neighborhood'],
                'landmark' => $method === 'shipping' ? null : $data['landmark'],
                'delivery_zone_id' => $order->delivery_zone_id, 'delivery_zone_name' => $order->delivery_zone_name,
                'delivery_base_fee' => $order->delivery_base_fee, 'delivery_free_above' => $order->delivery_free_above,
                'delay_text' => $order->delay_text,
                'delivery_fee' => PriceCalculator::deliveryFee(
                    (int) $order->delivery_base_fee,
                    $order->delivery_free_above === null ? null : (int) $order->delivery_free_above,
                    $subtotal,
                ),
            ] + $empty;
        }

        return $this->creation->delivery($data, $subtotal) + $empty;
    }

    /**
     * @param  list<object>  $items
     * @return array<string, mixed>
     */
    private function snapshot(object $order, array $items): array
    {
        $snapshot = [];
        foreach (self::SNAPSHOT as $column) {
            $snapshot[$column] = in_array($column, ['subtotal', 'discount_amount', 'delivery_fee', 'total'], true) ? (int) $order->$column : $order->$column;
        }
        $snapshot['items'] = array_map(fn (object $i) => [
            'name' => $i->product_name, 'variant' => $i->variant_label, 'quantity' => (int) $i->quantity, 'unit_price' => (int) $i->unit_price,
        ], $items);

        return $snapshot;
    }
}
