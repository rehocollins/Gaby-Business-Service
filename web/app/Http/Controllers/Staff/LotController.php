<?php

namespace App\Http\Controllers\Staff;

use App\Domain\Staff\Ability;
use App\Domain\Staff\Role;
use App\Domain\Stock\Lots;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/** Les lots d'un produit : consultation avec le droit de voir le stock, actions avec le droit de l'ajuster. */
class LotController extends StaffController
{
    /** Jours d'avance pour signaler un lot qui approche de sa limite de vente. */
    public const ALERT_DAYS = 14;

    public function __construct(private Lots $lots) {}

    public function show(Request $request, int $product): Response
    {
        $found = DB::table('products')->where('id', $product)->whereNull('deleted_at')->first();
        abort_if($found === null, 404);
        $variants = DB::table('product_variants')->where('product_id', $product)->orderBy('id')->get();

        return $this->page('equipe.lots', [
            'product' => $found,
            'variants' => $variants,
            'lots' => DB::table('stock_lots')->whereIn('variant_id', $variants->pluck('id'))->orderBy('expires_on')->orderBy('id')->get()->groupBy('variant_id'),
            'canAdjust' => Ability::AdjustStock->allows(Role::from($request->user()->role)),
        ]);
    }

    /** Rappel d'un lot : qui l'a reçu. Les coordonnées ne sont montrées qu'à qui peut ajuster le stock. */
    public function recall(Request $request, int $lot): Response
    {
        $found = DB::table('stock_lots')->join('product_variants', 'product_variants.id', '=', 'stock_lots.variant_id')
            ->join('products', 'products.id', '=', 'product_variants.product_id')->where('stock_lots.id', $lot)
            ->first(['stock_lots.*', 'products.name', 'products.id as product_id', 'product_variants.label']);
        abort_if($found === null, 404);
        abort_unless(Ability::AdjustStock->allows(Role::from($request->user()->role)), 403);

        return $this->page('equipe.lot-rappel', ['lot' => $found, 'orders' => $this->lots->orders($lot)]);
    }

    public function enable(Request $request, int $product): RedirectResponse
    {
        $lots = [];
        foreach ((array) $request->input('lots', []) as $variant => $rows) {
            foreach ((array) $rows as $row) {
                $lots[(int) $variant][] = [
                    'lot_number' => $this->string($row['numero'] ?? null), 'expires_on' => $this->string($row['date'] ?? null),
                    'quantity' => $this->integer($row['quantite'] ?? null),
                ];
            }
        }

        return $this->attempt(fn () => $this->lots->enable($request->user()->id, $product, $this->integer($request->input('jours')) ?? 0, $lots), 'Suivi par lot activé.');
    }

    public function settings(Request $request, int $product): RedirectResponse
    {
        if ($request->input('action') === 'arreter') {
            return $this->attempt(fn () => $this->lots->disable($request->user()->id, $product), 'Suivi par lot arrêté.');
        }

        return $this->attempt(fn () => $this->lots->setMinDays($request->user()->id, $product, $this->integer($request->input('jours')) ?? -1), 'Durée minimale enregistrée.');
    }

    public function receive(Request $request, int $variant): RedirectResponse
    {
        return $this->attempt(
            fn () => $this->lots->receive($request->user()->id, $variant, $this->string($request->input('numero')), $this->string($request->input('date')), $this->integer($request->input('quantite')) ?? 0),
            'Entrée enregistrée.',
        );
    }

    public function update(Request $request, int $lot): RedirectResponse
    {
        $action = $request->input('action');
        if ($action === 'compter') {
            return $this->attempt(fn () => $this->lots->count($request->user()->id, $lot, $this->integer($request->input('compte')) ?? -1, (int) $this->integer($request->input('attendu'))), 'Lot corrigé.');
        }
        $block = $action === 'bloquer';

        return $this->attempt(fn () => $this->lots->block($request->user()->id, $lot, $block, $this->string($request->input('motif'))), $block ? 'Lot bloqué : il n’est plus vendu.' : 'Lot débloqué.');
    }
}
