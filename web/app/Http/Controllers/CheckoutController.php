<?php

namespace App\Http\Controllers;

use App\Domain\Account\Preferences;
use App\Domain\Account\SavedCart;
use App\Domain\Auth\Identity;
use App\Domain\Cart\CartQuote;
use App\Domain\Orders\CreateOrder;
use App\Domain\Orders\NewOrderAlert;
use App\Domain\Orders\OrderMessage;
use App\Domain\Orders\OrderRejected;
use App\Domain\Pages\Pages;
use App\Domain\Settings\PaymentMethods;
use App\Domain\Settings\ShopWhatsapp;
use App\Http\AccountSession;
use App\Http\OrderAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;

/** Panier, page de livraison et enregistrement de la commande, avec ou sans compte. */
class CheckoutController extends Controller
{
    /** Session d'un visiteur : son repère secret, et les commandes qu'il peut relire. */
    private const GUEST_TOKEN = 'invite_repere';

    public function __construct(private CartQuote $quotes) {}

    public function cart(): Response
    {
        return response()->view('shop.cart');
    }

    public function checkout(Request $request): Response
    {
        $active = fn (string $table) => DB::table($table)->where('active', true)->orderBy('position')->orderBy('id')->get();
        $provider = $request->user() ? $request->session()->get(AccountSession::PROVIDER) : null;
        $customer = $provider === Identity::GOOGLE ? $request->user() : null;
        [$first, $last] = array_pad(explode(' ', trim((string) $customer?->name), 2), 2, '');
        $profile = $customer === null ? null : app(Preferences::class)->profile($customer->id);
        if (! $request->user()) {
            $this->guestToken($request); // créé avant l'envoi : deux envois simultanés portent le même
        }

        [$zones, $shippings] = $active('delivery_zones')->partition(fn (object $zone) => $zone->kind === 'local');

        $shop = ShopWhatsapp::current();

        return $this->private('shop.checkout', [
            'neighborhoodHelp' => $shop === null ? null : OrderMessage::whatsappLink($shop, OrderMessage::unlistedNeighborhood()),
            'zones' => $zones->values(),
            'terms' => Pages::published(Pages::TERMS),
            'paymentSentence' => PaymentMethods::sentence(),
            'shippings' => $shippings->values(),
            'pickups' => $active('pickup_locations'),
            'customer' => $customer,
            'staffSession' => $provider === Identity::PASSWORD,
            // Les coordonnées gardées par le client passent avant celles du compte Google.
            'prefill' => $profile === null ? ['contact' => (string) $customer?->email, 'first_name' => $first, 'last_name' => $last] : (array) $profile,
            'savedProfile' => $profile !== null,
        ]);
    }

    /** Après la connexion, le client revient à la page de livraison ; son panier est resté sur l'appareil. */
    public function signIn(Request $request): RedirectResponse
    {
        if (! $request->user()) {
            $request->session()->put('url.intended', route('checkout'));

            return redirect()->route('login');
        }

        return redirect()->route('checkout');
    }

    public function quote(Request $request): JsonResponse
    {
        $data = $request->validate($this->itemRules() + [
            'fulfillment_method' => ['nullable', 'in:delivery,pickup,shipping'],
            'delivery_zone_id' => ['nullable', 'integer'],
            'pickup_location_id' => ['nullable', 'integer'],
            'discount_code' => ['nullable', 'string', 'max:40'],
        ]);

        // Les essais de codes sont comptés à part : on ne les devine pas à la chaîne.
        if (($data['discount_code'] ?? '') !== '' && RateLimiter::tooManyAttempts('essai-code:'.$request->ip(), 30)) {
            return response()->json(['message' => __('Trop d’essais. Patientez une minute.')], 429);
        }
        if (($data['discount_code'] ?? '') !== '') {
            RateLimiter::hit('essai-code:'.$request->ip(), 60);
        }

        return response()->json($this->quotes->for(
            $data['items'],
            $data['fulfillment_method'] ?? null,
            isset($data['delivery_zone_id']) ? (int) $data['delivery_zone_id'] : null,
            isset($data['pickup_location_id']) ? (int) $data['pickup_location_id'] : null,
            (string) ($data['discount_code'] ?? ''),
        ));
    }

    /** Enregistre la commande. L'identifiant du client vient de la session, jamais du navigateur. */
    public function store(Request $request, CreateOrder $createOrder): JsonResponse
    {
        // Les comptes de l'équipe ne commandent pas ; sans compte ou avec Google, c'est permis.
        abort_if($request->user() && $request->session()->get(AccountSession::PROVIDER) !== Identity::GOOGLE, 403);
        $userId = $request->user()?->id;
        $input = $request->all();
        $rules = $this->itemRules() + CreateOrder::customerRules($input) + [
            'expected_total' => ['required', 'integer', 'min:0'],
            'request_id' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9_\-]+$/'],
        ];
        $rules['items.*.v'][] = 'distinct';
        // Contrôle préalable pour des messages en français. Le service revérifie tout.
        Validator::make($input, $rules, $this->messages(), $this->labels())->validate();

        $input['items'] = array_map(fn (array $i) => ['variant_id' => $i['v'], 'quantity' => $i['q']], $input['items']);

        // Sans compte : plafond de commandes créées par adresse Internet. Compté avant la création,
        // pour tenir face à des envois simultanés, puis rendu si rien n'a été créé.
        $limit = $userId === null ? 'commande-invite:'.$request->ip() : null;
        if ($limit !== null && RateLimiter::hit($limit, 3600) > config('shop.guest_orders_per_hour_per_ip')) {
            RateLimiter::decrement($limit, 3600);

            return $this->refused('items', __('Trop de commandes depuis cette connexion Internet. Réessayez dans une heure, ou connectez-vous avec Google.'));
        }

        $result = null;
        try {
            $result = $createOrder->handle($userId, $input, $userId === null ? $this->guestToken($request) : null);
        } catch (OrderRejected $e) {
            [$field, $message] = match ($e->reason) {
                OrderRejected::PENDING_LIMIT => ['items', $userId === null
                    ? __(':n commandes avec ce numéro WhatsApp attendent déjà notre confirmation. Attendez notre réponse avant d’en passer une autre.', ['n' => config('shop.max_pending_orders')])
                    : __('Vous avez déjà :n commandes en attente de confirmation. Attendez notre réponse avant d’en passer une autre.', ['n' => config('shop.max_pending_orders')])],
                OrderRejected::ACCOUNT_DISABLED => ['items', __('Ce compte ne peut pas commander. Contactez la boutique.')],
                OrderRejected::DELIVERY_UNAVAILABLE => [$input['fulfillment_method'] === 'pickup' ? 'pickup_location_id' : 'delivery_zone_id', __('Ce choix n’est pas disponible.')],
                OrderRejected::TERMS_CHANGED => ['items', __('Les conditions de vente viennent d’être mises à jour. Rechargez la page, relisez-les, puis validez.')],
                default => ['items', __('Le panier ou le total a changé. Vérifiez le récapitulatif.')],
            };

            return $this->refused($field, $message);
        } finally {
            if ($limit !== null && ! ($result['created'] ?? false)) {
                RateLimiter::decrement($limit, 3600);
            }
        }

        if ($userId !== null && $result['created']) {
            $this->remember($request, $userId);
        }

        if ($result['created']) {
            // Après la réponse : le client n'attend pas l'envoi, et une panne d'e-mail ne le concerne pas.
            defer(fn () => NewOrderAlert::send($result['order_id']));
        }
        $number = DB::table('orders')->where('id', $result['order_id'])->value('number');
        $request->session()->flash('commande_enregistree', $number);
        if ($userId === null) {
            $request->session()->put(OrderAccess::GUEST_ORDERS, OrderAccess::guestOrders($request) + [$number => now()->timestamp]);
        }

        return response()->json(['redirect' => route('order.confirmation', $number, false)]);
    }

    /** Après une commande : coordonnées et accords seulement si les cases sont cochées ; le panier du compte est vidé. */
    private function remember(Request $request, int $userId): void
    {
        $preferences = app(Preferences::class);
        if ($request->boolean('save_profile')) {
            $preferences->saveProfile($userId, $request->all());
        }
        $preferences->give($userId, array_values(array_filter((array) $request->input('offers', []), 'is_string')));
        app(SavedCart::class)->clear($userId);
    }

    /** Récapitulatif d'une commande, visible de son seul client : son compte, ou le navigateur qui a commandé. */
    public function confirmation(Request $request, string $number): Response
    {
        $order = DB::table('orders')->where('number', $number)->first();
        abort_unless($order !== null && OrderAccess::belongsToVisitor($request, $order), 404);

        $items = DB::table('order_items')->where('order_id', $order->id)->orderBy('id')->get();
        $message = OrderMessage::fromCustomer($order, $items);
        $shop = ShopWhatsapp::current();

        return $this->private('shop.confirmation', [
            'order' => $order,
            'items' => $items,
            'message' => $message,
            'whatsapp' => $shop === null ? null : OrderMessage::whatsappLink($shop, $message),
            'payments' => DB::table('payments')->where('order_id', $order->id)->orderBy('id')->get(),
            'justPlaced' => $request->session()->get('commande_enregistree') === $order->number,
        ]);
    }

    private function guestToken(Request $request): string
    {
        return $request->session()->remember(self::GUEST_TOKEN, fn () => bin2hex(random_bytes(32)));
    }

    private function refused(string $field, string $message): JsonResponse
    {
        return response()->json(['errors' => [$field => [$message]]], 422);
    }

    /** Pages avec des informations personnelles : jamais gardées en cache. */
    private function private(string $view, array $data): Response
    {
        return response()->view($view, $data)->header('Cache-Control', 'no-store, private');
    }

    /** @return array<string, list<string>> */
    private function itemRules(): array
    {
        return [
            'items' => ['required', 'array', 'list', 'min:1', 'max:'.config('shop.max_lines_per_order')],
            'items.*.p' => ['required', 'string', 'max:80'],
            'items.*.v' => ['required', 'integer', 'min:1'],
            'items.*.q' => ['required', 'integer', 'min:1', 'max:'.config('shop.max_quantity_per_line')],
        ];
    }

    /** @return array<string, string> */
    private function messages(): array
    {
        return [
            'required' => __('Ce champ est obligatoire.'),
            'required_with' => __('Ce champ est obligatoire.'),
            'string' => __('Saisie non valide.'),
            'max' => __('Saisie trop longue.'),
            'regex' => __('Numéro non valide : au moins 8 chiffres.'),
            'in' => __('Ce choix n’est pas disponible.'),
            'integer' => __('Valeur non valide.'),
            'city.in' => __('La livraison est assurée à Yaoundé uniquement.'),
            'delivery_zone_id.required' => __('Choisissez une zone de livraison.'),
            'pickup_location_id.required' => __('Choisissez un point de retrait.'),
            'items.required' => __('Votre panier est vide.'),
        ];
    }

    /** @return array<string, string> */
    private function labels(): array
    {
        return ['contact' => 'contact', 'first_name' => 'prénom', 'last_name' => 'nom'];
    }
}
