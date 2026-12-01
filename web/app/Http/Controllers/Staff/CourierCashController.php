<?php

namespace App\Http\Controllers\Staff;

use App\Domain\Delivery\CourierCash;
use App\Domain\Delivery\ValidateCollection;
use App\Domain\Orders\OrderActionRefused;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/** Argent encaissé par les livreurs (propriétaire et gérant). */
class CourierCashController extends StaffController
{
    public function index(CourierCash $cash): Response
    {
        return $this->page('equipe.argent-livreurs', ['pending' => $cash->pending(), 'summary' => $cash->summary()]);
    }

    public function validateOne(Request $request, int $collection, ValidateCollection $validate): RedirectResponse
    {
        try {
            $validate->handle(
                $request->user()->id, $collection, $this->integer($request->input('recu')) ?? -1,
                $this->string($request->input('moyen')), $this->string($request->input('reference')), $this->string($request->input('ecart')),
            );
        } catch (OrderActionRefused $e) {
            abort_if($e->reason === OrderActionRefused::FORBIDDEN, 403);
            abort_if($e->reason === OrderActionRefused::NOT_FOUND, 404);

            return back()->withInput()->withErrors(['commande' => match ($e->reason) {
                OrderActionRefused::DIFFERENCE_NOTE_REQUIRED => __('La somme reçue diffère de la somme déclarée : expliquez l’écart (500 caractères au plus).'),
                default => __('Indiquez la somme réellement reçue (0 si rien).'),
            }]);
        } catch (ValidationException) {
            return back()->withInput()->withErrors(['commande' => __('Choisissez le moyen, et indiquez la référence pour Orange Money et MTN MoMo.')]);
        }

        return back()->with('succes', __('Vérification enregistrée.'));
    }
}
