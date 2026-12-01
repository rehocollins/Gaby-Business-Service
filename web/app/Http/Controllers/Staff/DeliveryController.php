<?php

namespace App\Http\Controllers\Staff;

use App\Domain\Delivery\ManageDelivery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/** Zones de livraison et points de retrait (propriétaire et gérant). */
class DeliveryController extends StaffController
{
    public function __construct(private ManageDelivery $delivery) {}

    public function index(): Response
    {
        $list = fn (string $table) => DB::table($table)->orderByDesc('active')->orderBy('position')->orderBy('id')->get();

        return $this->page('equipe.livraison', ['zones' => $list('delivery_zones'), 'pickups' => $list('pickup_locations')]);
    }

    public function zone(Request $request, ?int $zone = null): RedirectResponse
    {
        $input = $request->all();
        // « 1 000 » est accepté ; une saisie illisible vaut -1, que les règles refusent.
        foreach (['fee', 'free_above', 'position'] as $field) {
            $input[$field] = $this->integer($request->input($field));
        }
        $this->delivery->saveZone($request->user()->id, $zone, $input);

        return redirect()->route('staff.delivery')->with('succes', $request->input('kind') === 'shipping' ? 'Destination enregistrée.' : 'Zone enregistrée.');
    }

    public function pickup(Request $request, ?int $pickup = null): RedirectResponse
    {
        $input = ['position' => $this->integer($request->input('position'))] + $request->all();
        $this->delivery->savePickup($request->user()->id, $pickup, $input);

        return redirect()->route('staff.delivery')->with('succes', 'Point de retrait enregistré.');
    }
}
