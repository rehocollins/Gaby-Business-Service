<?php

namespace App\Http\Controllers\Staff;

use App\Domain\Returns\ProcessReturn;
use App\Domain\Returns\TransferCredit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/** Retours et reports. Le droit est vérifié par chaque service. */
class ReturnController extends StaffController
{
    public function index(Request $request): Response
    {
        abort_if($request->user()->role === 'courier', 403);

        return $this->page('equipe.retours', [
            'returns' => DB::table('returns')->join('orders', 'orders.id', '=', 'returns.order_id')
                ->orderByRaw("CASE returns.status WHEN 'requested' THEN 0 WHEN 'approved' THEN 1 ELSE 2 END")
                ->orderByDesc('returns.id')->limit(100)
                ->get(['returns.*', 'orders.number as order_number', 'orders.first_name', 'orders.last_name']),
        ]);
    }

    public function open(Request $request, int $order, ProcessReturn $returns): RedirectResponse
    {
        $lines = [];
        foreach ((array) $request->input('rendre', []) as $item => $line) {
            $quantity = $this->integer($line['quantite'] ?? null) ?? 0;
            $lines[(int) $item] = ['quantity' => $quantity, 'reason_type' => $this->string($line['raison'] ?? null)];
        }

        return $this->attempt(
            fn () => $returns->open($request->user()->id, $order, $this->string($request->input('request_id')), $this->string($request->input('motif_retour')), $lines),
            'Retour enregistré. Un gérant ou le propriétaire doit l’accepter.',
        );
    }

    public function decide(Request $request, int $return, ProcessReturn $returns): RedirectResponse
    {
        $accept = $request->input('decision') === 'accepter';

        return $this->attempt(
            fn () => $returns->decide($request->user()->id, $return, $accept, $this->string($request->input('note'))),
            $accept ? 'Retour accepté. Annoncez le montant au client avant qu’il rende la marchandise.' : 'Retour refusé.',
        );
    }

    public function receive(Request $request, int $return, ProcessReturn $returns): RedirectResponse
    {
        return $this->attempt(
            fn () => $returns->receive(
                $request->user()->id, $return, array_map($this->string(...), (array) $request->input('etat', [])),
                $this->integer($request->input('frais')) ?? 0, $this->string($request->input('motif_frais')),
            ),
            'Retour reçu : le montant et le stock sont à jour. Aucun remboursement n’est fait automatiquement.',
        );
    }

    public function transfer(Request $request, int $order, TransferCredit $transfer): RedirectResponse
    {
        return $this->attempt(
            fn () => $transfer->handle(
                $request->user()->id, $order, (int) $this->integer($request->input('vers')),
                (int) $this->integer($request->input('montant_report')), $this->string($request->input('request_id')),
            ),
            'Somme reportée sur l’autre commande.',
        );
    }
}
