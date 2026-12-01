<?php

namespace App\Http\Controllers;

use App\Domain\Auth\Identity;
use App\Domain\Cart\CartQuote;
use App\Domain\Orders\CreateOrder;
use App\Domain\Orders\OrderMessage;
use App\Domain\Orders\OrderRejected;
use App\Http\AccountSession;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/** Panier, page de livraison et enregistrement de la commande d'un client. */
class CheckoutController extends Controller
{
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

        return $this->private('shop.checkout', [
            'zones' => $active('delivery_zones'),
            'pickups' => $active('pickup_locations'),
            'customer' => $customer,
            'staffSession' => $provider === Identity::PASSWORD,
            'prefill' => ['contact' => (string) $customer?->email, 'first_name' => $first, 'last_name' => $last],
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
            'fulfillment_method' => ['nullable', 'in:delivery,pickup'],
            'delivery_zone_id' => ['nullable', 'integer'],
            'pickup_location_id' => ['nullable', 'integer'],
        ]);

        return response()->json($this->quotes->for(
            $data['items'],
            $data['fulfillment_method'] ?? null,
            isset($data['delivery_zone_id']) ? (int) $data['delivery_zone_id'] : null,
            isset($data['pickup_location_id']) ? (int) $data['pickup_location_id'] : null,
        ));
    }

    /** Enregistre la commande. L'identifiant du client vient de la session, jamais du navigateur. */
    public function store(Request $request, CreateOrder $createOrder): JsonResponse
    {
        $input = $request->all();
        $rules = $this->itemRules() + CreateOrder::customerRules($input) + [
            'expected_total' => ['required', 'integer', 'min:0'],
            'request_id' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9_\-]+$/'],
        ];
        $rules['items.*.v'][] = 'distinct';
        // Contrôle préalable pour des messages en français. Le service revérifie tout.
        Validator::make($input, $rules, $this->messages(), $this->labels())->validate();

        $input['items'] = array_map(fn (array $i) => ['variant_id' => $i['v'], 'quantity' => $i['q']], $input['items']);

        try {
            $result = $createOrder->handle($request->user()->id, $input);
        } catch (OrderRejected $e) {
            [$field, $message] = match ($e->reason) {
                OrderRejected::PENDING_LIMIT => ['items', 'Vous avez déjà '.config('shop.max_pending_orders').' commandes en attente de confirmation. Attendez notre réponse avant d’en passer une autre.'],
                OrderRejected::ACCOUNT_DISABLED => ['items', 'Ce compte ne peut pas commander. Contactez la boutique.'],
                OrderRejected::DELIVERY_UNAVAILABLE => [$input['fulfillment_method'] === 'delivery' ? 'delivery_zone_id' : 'pickup_location_id', 'Ce choix n’est pas disponible.'],
                default => ['items', 'Le panier ou le total a changé. Vérifiez le récapitulatif.'],
            };

            return response()->json(['errors' => [$field => [$message]]], 422);
        }

        $number = DB::table('orders')->where('id', $result['order_id'])->value('number');
        $request->session()->flash('commande_enregistree', $number);

        return response()->json(['redirect' => route('order.confirmation', $number, false)]);
    }

    /** Récapitulatif d'une commande, visible de son seul client. */
    public function confirmation(Request $request, string $number): Response
    {
        $order = DB::table('orders')->where('number', $number)->where('user_id', $request->user()->id)->first();
        abort_if($order === null, 404);

        $items = DB::table('order_items')->where('order_id', $order->id)->orderBy('id')->get();
        $message = OrderMessage::fromCustomer($order, $items);
        $shop = (string) config('shop.whatsapp_number');

        return $this->private('shop.confirmation', [
            'order' => $order,
            'items' => $items,
            'message' => $message,
            'whatsapp' => $shop === '' ? null : OrderMessage::whatsappLink($shop, $message),
            'justPlaced' => $request->session()->get('commande_enregistree') === $order->number,
        ]);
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
            'required' => 'Ce champ est obligatoire.',
            'required_with' => 'Ce champ est obligatoire.',
            'string' => 'Saisie non valide.',
            'max' => 'Saisie trop longue.',
            'regex' => 'Numéro non valide : au moins 8 chiffres.',
            'in' => 'Ce choix n’est pas disponible.',
            'integer' => 'Valeur non valide.',
            'city.in' => 'La livraison est assurée à Yaoundé uniquement.',
            'delivery_zone_id.required' => 'Choisissez une zone de livraison.',
            'pickup_location_id.required' => 'Choisissez un point de retrait.',
            'items.required' => 'Votre panier est vide.',
        ];
    }

    /** @return array<string, string> */
    private function labels(): array
    {
        return ['contact' => 'contact', 'first_name' => 'prénom', 'last_name' => 'nom'];
    }
}
