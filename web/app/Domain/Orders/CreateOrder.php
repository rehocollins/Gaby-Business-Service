<?php

namespace App\Domain\Orders;

use App\Domain\Discounts\Discounts;
use App\Domain\Pages\Pages;
use App\Domain\Pricing\PriceCalculator;
use App\Domain\Stock\Lots;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Crée une commande dans une seule transaction, avec ou sans compte client.
 *
 * L'appelant doit déjà avoir vérifié la session : $userId (client connecté avec
 * Google) et $guestToken (visiteur) ne viennent jamais des données envoyées par le navigateur.
 *
 * Les produits suivis par lot prennent d'abord le lot qui périme le plus tôt (Lots).
 */
final class CreateOrder
{
    public const PHONE_PATTERN = '/^\+?[0-9][0-9 .\-]{7,}$/';

    /**
     * @param  array<string, mixed>  $input
     * @param  string|null  $guestToken  sans compte : secret de 64 caractères gardé dans la session du visiteur
     * @return array{order_id: int, created: bool}
     */
    public function handle(?int $userId, array $input, ?string $guestToken = null): array
    {
        $data = $this->validate($input);

        if ($userId !== null) {
            return $this->save(['user_id' => $userId], $data);
        }
        if ($guestToken === null || strlen($guestToken) !== 64) {
            throw new InvalidArgumentException('Une commande sans compte demande le repère du visiteur.');
        }
        $phone = self::phoneKey($data['whatsapp_phone']);

        // Sans compte, aucune ligne de client à verrouiller : un verrou par numéro tient la limite
        // quand les envois sont simultanés. Il est pris avant la transaction, rendu après sa validation.
        return Cache::lock("commande-invite:$phone", 30)->block(10, fn () => $this->save(
            ['user_id' => null, 'guest_token' => $guestToken, 'guest_phone' => $phone], $data,
        ));
    }

    /** « 6 99 00 00 00 », « +237699000000 » et « 00237 699-000-000 » sont le même numéro. */
    public static function phoneKey(string $phone): string
    {
        return preg_replace('/^(?:00)?237(?=\d{9}$)/', '', preg_replace('/\D/', '', $phone));
    }

    /**
     * @param  array{user_id: int|null, guest_token?: string, guest_phone?: string}  $owner
     * @param  array<string, mixed>  $data
     * @return array{order_id: int, created: bool}
     */
    private function save(array $owner, array $data): array
    {
        $userId = $owner['user_id'];

        return DB::transaction(function () use ($owner, $userId, $data) {
            // 1. Verrou du client : PREMIÈRE lecture de la transaction. Une lecture
            //    ordinaire avant lui contournerait la limite de commandes.
            if ($userId !== null) {
                $user = DB::table('users')->where('id', $userId)->lockForUpdate()->first();
                if ($user === null || $user->disabled_at !== null) {
                    throw new OrderRejected(OrderRejected::ACCOUNT_DISABLED);
                }
            }
            $mine = fn () => $userId !== null
                ? DB::table('orders')->where('user_id', $userId)
                : DB::table('orders')->where('guest_token', $owner['guest_token']);

            // 2. Même demande déjà enregistrée : rien n'est déduit de nouveau.
            $existing = $mine()->where('request_id', $data['request_id'])->value('id');
            if ($existing !== null) {
                return ['order_id' => (int) $existing, 'created' => false];
            }

            // 3. Limite de commandes en attente : par compte, ou par numéro WhatsApp sans compte.
            $pending = $userId !== null ? $mine() : DB::table('orders')->where('guest_phone', $owner['guest_phone']);
            if ($pending->where('status', 'pending')->count() >= config('shop.max_pending_orders')) {
                throw new OrderRejected(OrderRejected::PENDING_LIMIT);
            }

            // Le code est verrouillé AVANT les variantes : deux commandes ne prennent pas la dernière utilisation.
            $codeText = Discounts::normalize((string) ($data['discount_code'] ?? ''));
            $code = $codeText === '' ? null : DB::table('discount_codes')->where('code', $codeText)->lockForUpdate()->first();

            // 4. Articles, prix et stock.
            [$lines, $subtotal] = $this->priceLines($data['items']);

            $discount = 0;
            if ($codeText !== '') {
                $refusal = Discounts::refusal($code, $subtotal, $owner);
                if ($refusal !== null) {
                    throw ValidationException::withMessages(['discount_code' => $refusal]);
                }
                $discount = Discounts::amount(Discounts::terms($code), $subtotal);
            }

            // 5. Réception.
            $reception = $data['fulfillment_method'] === 'pickup'
                ? $this->pickup($data)
                : $this->delivery($data, $subtotal);

            // La livraison gratuite se calcule sur les articles AVANT réduction.
            $total = $subtotal - $discount + $reception['delivery_fee'];
            if ($total !== $data['expected_total']) {
                throw new OrderRejected(OrderRejected::CART_CHANGED, [
                    'problems' => [], 'expected_total' => $data['expected_total'], 'total' => $total,
                ]);
            }

            // Le client accepte la version qu'il a vue. Rien publié : rien à accepter.
            $terms = Pages::currentTermsForOrder();
            if ($terms !== null && $terms !== (int) ($data['terms_version'] ?? 0)) {
                throw new OrderRejected(OrderRejected::TERMS_CHANGED);
            }

            // 6. Enregistrement.
            $now = now();
            $orderId = DB::table('orders')->insertGetId($reception + $owner + [
                'request_id' => $data['request_id'],
                'fulfillment_method' => $data['fulfillment_method'],
                'contact' => $data['contact'],
                'first_name' => $data['first_name'],
                'last_name' => $data['last_name'],
                'whatsapp_phone' => $data['whatsapp_phone'],
                'secondary_phone' => $data['secondary_phone'] ?? null,
                'note' => $data['note'] ?? null,
                'billing_same' => ! isset($data['billing_address']),
                'billing_address' => isset($data['billing_address']) ? json_encode($data['billing_address'], JSON_UNESCAPED_UNICODE) : null,
                'payment_choice' => $data['payment_choice'],
                'terms_version_id' => $terms,
                'subtotal' => $subtotal,
                'discount_code_id' => $code?->id,
                'discount_code' => $code?->code,
                'discount_terms' => $code === null ? null : json_encode(Discounts::terms($code)),
                'discount_amount' => $discount,
                'total' => $total,
                'status' => 'pending',
                'expires_at' => $now->copy()->addHours(config('shop.pending_expiry_hours')),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            DB::table('orders')->where('id', $orderId)->update(['number' => sprintf('GBS-%06d', $orderId)]);

            if ($code !== null) {
                DB::table('discount_codes')->where('id', $code->id)->increment('used_count');
            }

            foreach ($lines as $line) {
                $itemId = DB::table('order_items')->insertGetId($line + ['order_id' => $orderId, 'created_at' => $now, 'updated_at' => $now]);
                if (Lots::tracked((int) $line['variant_id'])) {
                    Lots::take($itemId, (int) $line['variant_id'], (int) $line['quantity']);
                }
                DB::table('product_variants')->where('id', $line['variant_id'])->decrement('stock', $line['quantity']);
                DB::table('stock_movements')->insert([
                    'variant_id' => $line['variant_id'], 'delta' => -$line['quantity'], 'reason' => 'order',
                    'order_id' => $orderId, 'user_id' => $userId, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }

            return ['order_id' => $orderId, 'created' => true];
        }, 5); // rejouée en cas d'interblocage
    }

    /**
     * Verrouille les produits puis les variantes (identifiants croissants), et calcule les lignes.
     *
     * Toutes les lectures décisives sont verrouillantes : elles voient les
     * dernières valeurs validées, même après une attente.
     *
     * @param  list<array{variant_id: int, quantity: int}>  $items
     * @return array{0: list<array<string, mixed>>, 1: int}
     */
    private function priceLines(array $items): array
    {
        $wanted = collect($items)->pluck('quantity', 'variant_id')->sortKeys();

        // Le produit d'une variante ne change jamais : cette lecture simple est sûre.
        $productIds = DB::table('product_variants')->whereIn('id', $wanted->keys())->pluck('product_id')->unique()->sort()->values();
        $products = DB::table('products')->whereIn('id', $productIds)->orderBy('id')->sharedLock()->get()->keyBy('id');
        $variants = DB::table('product_variants')->whereIn('id', $wanted->keys())->orderBy('id')->lockForUpdate()->get()->keyBy('id');

        $lines = [];
        $problems = [];
        $subtotal = 0;

        foreach ($wanted as $variantId => $quantity) {
            $variant = $variants->get($variantId);
            $product = $variant ? $products->get($variant->product_id) : null;

            if (! $variant || ! $product || ! $variant->active || ! $product->published || $product->deleted_at !== null) {
                $problems[] = ['variant_id' => $variantId, 'problem' => 'unavailable'];

                continue;
            }
            // La date des lots est vérifiée ici, même si la tâche quotidienne a du retard.
            $stock = (int) $variant->stock - Lots::retireDue((int) $variantId);
            if ($stock < $quantity) {
                $problems[] = ['variant_id' => $variantId, 'problem' => 'insufficient_stock', 'available' => $stock];

                continue;
            }

            $price = PriceCalculator::line(
                (int) $variant->price,
                $variant->wholesale_price === null ? null : (int) $variant->wholesale_price,
                $variant->min_wholesale_qty === null ? null : (int) $variant->min_wholesale_qty,
                $quantity,
            );
            $subtotal += $price['total'];
            $lines[] = [
                'product_id' => $product->id,
                'variant_id' => $variant->id,
                'product_name' => $product->name,
                'variant_label' => $variant->label,
                'quantity' => $quantity,
                'retail_price' => $variant->price,
                'wholesale_price' => $variant->wholesale_price,
                'min_wholesale_qty' => $variant->min_wholesale_qty,
                'unit_price' => $price['unit_price'],
                'total' => $price['total'],
            ];
        }

        // Aucun article n'est retiré sans l'accord du client : tout ou rien.
        if ($problems !== []) {
            throw new OrderRejected(OrderRejected::CART_CHANGED, ['problems' => $problems]);
        }

        return [$lines, $subtotal];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function delivery(array $data, int $subtotal): array
    {
        $zone = DB::table('delivery_zones')->where('id', $data['delivery_zone_id'])->sharedLock()->first();
        $shipping = $data['fulfillment_method'] === 'shipping';
        // Le genre est vérifié ici : un tarif de Yaoundé ne peut pas servir à une expédition, ni l'inverse.
        if (! $zone || ! $zone->active || $zone->kind !== ($shipping ? 'shipping' : 'local')) {
            throw new OrderRejected(OrderRejected::DELIVERY_UNAVAILABLE);
        }
        $city = config('shop.city');
        if ($shipping) {
            // La ville vient de la destination, sauf pour « Autre ville » où le client l'écrit.
            $city = $zone->any_city ? trim((string) ($data['destination_city'] ?? '')) : mb_substr($zone->name, 0, 60);
            if ($city === '') {
                throw ValidationException::withMessages(['destination_city' => __('Écrivez le nom de votre ville.')]);
            }
        }

        return [
            'country' => config('shop.country'),
            'city' => $city,
            'neighborhood' => $data['neighborhood'],
            'landmark' => $shipping ? null : $data['landmark'],
            'delivery_zone_id' => $zone->id,
            'delivery_zone_name' => $zone->name,
            'delivery_base_fee' => $zone->fee,
            'delivery_free_above' => $zone->free_above,
            'delay_text' => $zone->delay_text,
            'delivery_fee' => PriceCalculator::deliveryFee(
                (int) $zone->fee,
                $zone->free_above === null ? null : (int) $zone->free_above,
                $subtotal,
            ),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function pickup(array $data): array
    {
        $location = DB::table('pickup_locations')->where('id', $data['pickup_location_id'])->sharedLock()->first();
        if (! $location || ! $location->active) {
            throw new OrderRejected(OrderRejected::DELIVERY_UNAVAILABLE);
        }

        return [
            'pickup_location_id' => $location->id,
            'pickup_name' => $location->name,
            'pickup_address' => $location->address,
            'delivery_fee' => 0,
        ];
    }

    /**
     * Les champs non listés (prix, total, statut, identifiant client…) sont ignorés.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function validate(array $input): array
    {
        $data = Validator::make($input, [
            'request_id' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9_\-]+$/'],
            'expected_total' => ['required', 'integer', 'min:0'],
            'terms_version' => ['nullable', 'integer'],
            'discount_code' => ['nullable', 'string', 'max:40'],
            'items' => ['required', 'array', 'list', 'min:1', 'max:'.config('shop.max_lines_per_order')],
            'items.*.variant_id' => ['required', 'integer', 'min:1', 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:'.config('shop.max_quantity_per_line')],
        ] + self::customerRules($input))->validate();

        $data['expected_total'] = (int) $data['expected_total'];
        $data['items'] = array_map(
            fn (array $i) => ['variant_id' => (int) $i['variant_id'], 'quantity' => (int) $i['quantity']],
            $data['items'],
        );

        return $data;
    }

    /**
     * Règles du client et de la réception, partagées avec l'aperçu de la page de livraison.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function customerRules(array $input): array
    {
        $method = $input['fulfillment_method'] ?? null;
        $delivery = $method === 'delivery';
        $shipping = $method === 'shipping';
        $phone = ['string', 'max:32', 'regex:'.self::PHONE_PATTERN];

        return [
            'fulfillment_method' => ['required', Rule::in(['delivery', 'pickup', 'shipping'])],
            // Téléphone ou e-mail, au format contrôlé.
            'contact' => ['required', 'string', 'max:191', function (string $attribute, mixed $value, \Closure $fail) {
                if (! is_string($value) || (! filter_var($value, FILTER_VALIDATE_EMAIL) && ! preg_match(self::PHONE_PATTERN, $value))) {
                    $fail(__('Indiquez un numéro de téléphone ou une adresse e-mail valide.'));
                }
            }],
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'whatsapp_phone' => ['required', ...$phone],
            'secondary_phone' => ['nullable', ...$phone],
            'note' => ['nullable', 'string', 'max:1000'],
            'city' => $delivery ? ['required', Rule::in([config('shop.city')])] : ['exclude'],
            'destination_city' => $shipping ? ['nullable', 'string', 'max:60'] : ['exclude'],
            'neighborhood' => $delivery || $shipping ? ['required', 'string', 'max:120'] : ['exclude'],
            'landmark' => $delivery ? ['required', 'string', 'max:255'] : ['exclude'],
            'delivery_zone_id' => $delivery || $shipping ? ['required', 'integer'] : ['exclude'],
            'pickup_location_id' => $method === 'pickup' ? ['required', 'integer'] : ['exclude'],
            // Expédition : paiement d'avance seulement (décision de la boutique).
            'payment_choice' => ['required', Rule::in($shipping ? ['advance'] : ['on_delivery', 'advance'])],
            'billing_address' => ['nullable', 'array:country,first_name,last_name,address,city,province,postal_code,phone'],
            'billing_address.country' => ['required_with:billing_address', 'string', 'max:60'],
            'billing_address.first_name' => ['required_with:billing_address', 'string', 'max:100'],
            'billing_address.last_name' => ['required_with:billing_address', 'string', 'max:100'],
            'billing_address.address' => ['required_with:billing_address', 'string', 'max:255'],
            'billing_address.city' => ['required_with:billing_address', 'string', 'max:100'],
            'billing_address.province' => ['nullable', 'string', 'max:100'],
            'billing_address.postal_code' => ['nullable', 'string', 'max:20'],
            'billing_address.phone' => ['nullable', ...$phone],
        ];
    }
}
