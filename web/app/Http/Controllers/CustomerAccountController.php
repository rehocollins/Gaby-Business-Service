<?php

namespace App\Http\Controllers;

use App\Domain\Account\DeleteAccount;
use App\Domain\Account\Preferences;
use App\Domain\Account\SavedCart;
use App\Domain\Catalog\CatalogRefused;
use App\Http\AccountSession;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/** L'espace d'un client connecté avec Google. Le compte vient toujours de la session. */
class CustomerAccountController extends Controller
{
    /** Le panier du compte a déjà été réuni avec celui de cet appareil pendant cette session. */
    public const CART_MERGED = 'panier_fusionne';

    /** La suppression demande une connexion toute récente : un téléphone resté connecté ne suffit pas. */
    private const FRESH_MINUTES = 15;

    public function cart(Request $request, SavedCart $cart): JsonResponse
    {
        return response()->json(['items' => $cart->items($request->user()->id)])->header('Cache-Control', 'no-store, private');
    }

    public function saveCart(Request $request, SavedCart $cart): JsonResponse
    {
        $data = $request->validate([
            'mode' => ['required', 'in:merge,replace'],
            'items' => ['present', 'array', 'list', 'max:'.config('shop.max_lines_per_order')],
            'items.*.v' => ['required', 'integer', 'min:1'],
            'items.*.q' => ['required', 'integer', 'min:1', 'max:'.config('shop.max_quantity_per_line')],
        ]);
        $lines = array_map(fn (array $i) => ['v' => (int) $i['v'], 'q' => (int) $i['q']], $data['items']);

        if ($data['mode'] === 'merge') {
            $items = $cart->merge($request->user()->id, $lines);
            $request->session()->put(self::CART_MERGED, true);
        } else {
            $cart->replace($request->user()->id, $lines);
            $items = $cart->items($request->user()->id);
        }

        return response()->json(['items' => $items])->header('Cache-Control', 'no-store, private');
    }

    public function profile(Request $request, Preferences $preferences): RedirectResponse
    {
        $preferences->saveProfile($request->user()->id, $request->only(['contact', 'first_name', 'last_name', 'whatsapp_phone', 'secondary_phone', 'neighborhood', 'landmark']));

        return redirect()->route('account')->with('succes', __('Coordonnées enregistrées.'));
    }

    public function deleteProfile(Request $request, Preferences $preferences): RedirectResponse
    {
        $preferences->deleteProfile($request->user()->id);

        return redirect()->route('account')->with('succes', __('Coordonnées effacées.'));
    }

    public function consents(Request $request, Preferences $preferences): RedirectResponse
    {
        $preferences->set($request->user()->id, array_values(array_filter((array) $request->input('offres', []), 'is_string')));

        return redirect()->route('account')->with('succes', __('Vos accords sont à jour.'));
    }

    public function destroy(Request $request, DeleteAccount $delete): RedirectResponse
    {
        if ((int) $request->session()->get(AccountSession::STARTED_AT, 0) < now()->subMinutes(self::FRESH_MINUTES)->timestamp) {
            return redirect()->route('account')->withErrors(['delete' => __('Par sécurité, déconnectez-vous, reconnectez-vous, puis supprimez votre compte dans les :n minutes.', ['n' => self::FRESH_MINUTES])]);
        }
        Validator::make($request->all(), ['confirmation' => ['required', 'in:SUPPRIMER,supprimer,DELETE,delete']], ['confirmation.*' => __('Écrivez SUPPRIMER pour confirmer.')])
            ->validateWithBag('default');
        try {
            $delete->handle($request->user()->id);
        } catch (CatalogRefused $e) {
            return redirect()->route('account')->withErrors(['delete' => __($e->getMessage())]);
        }
        AccountSession::end($request);

        return redirect()->route('home')->with('succes', __('Votre compte a été supprimé.'));
    }
}
