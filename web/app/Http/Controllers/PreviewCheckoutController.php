<?php

namespace App\Http\Controllers;

use App\Domain\Cart\CartQuote;
use App\Domain\Orders\CreateOrder;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * APERÇU du panier et de la page de livraison. RIEN n'est enregistré, journalisé
 * ni envoyé : les saisies sont contrôlées puis oubliées.
 */
class PreviewCheckoutController extends Controller
{
    public function __construct(private CartQuote $quotes) {}

    public function cart(): View
    {
        return view('shop.cart');
    }

    public function checkout(): View
    {
        $active = fn (string $table) => DB::table($table)->where('active', true)->orderBy('position')->orderBy('id')->get();

        return view('shop.checkout', ['zones' => $active('delivery_zones'), 'pickups' => $active('pickup_locations')]);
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

    /** Contrôle la saisie avec les règles de la vraie commande, sans rien enregistrer. */
    public function validateOrder(Request $request): JsonResponse
    {
        $input = $request->all();
        $rules = $this->itemRules() + CreateOrder::customerRules($input) + ['expected_total' => ['required', 'integer']];

        $data = Validator::make($input, $rules, $this->messages(), $this->labels())->validate();

        $delivery = $data['fulfillment_method'] === 'delivery';
        $zoneId = $delivery ? (int) $data['delivery_zone_id'] : null;
        $pickupId = $delivery ? null : (int) $data['pickup_location_id'];
        $quote = $this->quotes->for($data['items'], $data['fulfillment_method'], $zoneId, $pickupId);

        if (! $quote['delivery_chosen']) {
            $field = $delivery ? 'delivery_zone_id' : 'pickup_location_id';

            return response()->json(['errors' => [$field => ['Ce choix n’est pas disponible.']]], 422);
        }
        if (! $quote['valid'] || $quote['total_amount'] !== (int) $data['expected_total']) {
            return response()->json(['errors' => ['items' => ['Le panier ou le total a changé. Vérifiez le récapitulatif.']]], 422);
        }

        return response()->json(['message' => $this->whatsappMessage($data, $quote)]);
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

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $quote
     */
    private function whatsappMessage(array $data, array $quote): string
    {
        $lines = ['Bonjour, je souhaite commander chez Gaby Business & Services :'];
        foreach ($quote['lines'] as $line) {
            $lines[] = "- {$line['q']} × {$line['name']} {$line['variant']} ({$line['unit']}) = {$line['total']}";
        }
        $delivery = $data['fulfillment_method'] === 'delivery';
        $lines[] = $delivery
            ? 'Livraison à domicile ('.$quote['zone_name'].', '.$data['neighborhood'].') : '.$quote['delivery']
            : 'Retrait en boutique : '.$quote['pickup_name'].' — gratuit';
        $lines[] = 'Total : '.Money::fcfa($quote['total_amount']);
        $lines[] = 'Paiement : '.($data['payment_choice'] === 'advance' ? 'd’avance, après confirmation' : ($delivery ? 'à la livraison' : 'au retrait'));
        $lines[] = 'Commande : APERÇU (aucun numéro, rien n’est enregistré)';

        return implode("\n", $lines);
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
