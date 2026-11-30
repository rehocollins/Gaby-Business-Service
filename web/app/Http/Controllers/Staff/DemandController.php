<?php

namespace App\Http\Controllers\Staff;

use App\Domain\Reports\ProductDemand;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class DemandController extends StaffController
{
    public function __invoke(Request $request, ProductDemand $demand): Response
    {
        $period = $this->string($request->query('periode'));
        $period = array_key_exists($period, ProductDemand::PERIODS) ? $period : '30';
        $hasOrders = $demand->hasOrders();
        $sort = $this->string($request->query('tri'));
        $sort = array_key_exists($sort, ProductDemand::SORTS) ? $sort : ($hasOrders ? 'livrees' : 'favoris');

        return $this->page('equipe.demande', [
            'products' => $demand->paginate($period, $sort), 'period' => $period, 'sort' => $sort, 'hasOrders' => $hasOrders,
        ]);
    }
}
