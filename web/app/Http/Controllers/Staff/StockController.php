<?php

namespace App\Http\Controllers\Staff;

use App\Domain\Catalog\AdminCatalog;
use App\Domain\Staff\Ability;
use App\Domain\Staff\Role;
use App\Domain\Stock\AdjustStock;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

class StockController extends StaffController
{
    public function __construct(private AdminCatalog $catalog, private AdjustStock $stock) {}

    public function index(Request $request): Response
    {
        $search = $this->search($request);
        $low = $request->boolean('alerte');

        return $this->page('equipe.stock', ['variants' => $this->catalog->stock($search, $low), 'search' => $search, 'low' => $low]);
    }

    public function show(Request $request, int $variant): Response
    {
        $row = $this->catalog->variant($variant);
        abort_if($row === null, 404);

        return $this->page('equipe.stock-variante', [
            'variant' => $row,
            'movements' => $this->catalog->movements($variant),
            'canAdjust' => Ability::AdjustStock->allows(Role::tryFrom($request->user()->role)),
            // Un identifiant par affichage : renvoyer le même formulaire n'ajuste pas deux fois.
            'requestId' => (string) Str::uuid(),
        ]);
    }

    public function adjust(Request $request, int $variant): RedirectResponse
    {
        return $this->attempt(
            fn () => $this->stock->handle(
                $request->user()->id, $variant, $this->string($request->input('type')),
                $this->integer($request->input('quantity')) ?? -1, $this->string($request->input('request_id')),
                $this->integer($request->input('expected')),
            ),
            'Stock mis à jour.',
        );
    }
}
