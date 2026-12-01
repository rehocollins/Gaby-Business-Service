<?php

namespace App\Http\Controllers;

use App\Domain\Auth\Identity;
use App\Domain\Orders\CustomerOrders;
use App\Domain\Orders\OrderMessage;
use App\Domain\Reviews\Reviews;
use App\Domain\Settings\ShopWhatsapp;
use App\Http\AccountSession;
use App\Http\OrderAccess;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/** Le détail d'une commande pour son client, et les reçus. Aucun lien public : chaque page revérifie qui demande. */
class DocumentController extends Controller
{
    public function order(Request $request, string $number, CustomerOrders $orders): Response
    {
        $order = DB::table('orders')->where('number', $number)->first();
        abort_unless($order !== null && OrderAccess::belongsToVisitor($request, $order), 404);
        $shop = ShopWhatsapp::current();

        // Donner un avis : compte Google, commande livrée.
        $reviewer = $order->status === 'delivered' && $order->user_id !== null;

        return $this->private('shop.commande-detail', $orders->detail($order) + [
            'reviews' => $reviewer ? app(Reviews::class)->mine($order->user_id) : null,
            'order' => $order,
            'whatsapp' => $shop === null ? null : OrderMessage::whatsappLink($shop, __('Bonjour, j’ai une question sur ma commande n° :numero.', ['numero' => $order->number])),
        ]);
    }

    public function receipt(Request $request, int $payment): Response
    {
        $found = DB::table('payments')->find($payment);
        $order = $found === null ? null : DB::table('orders')->find($found->order_id);
        // Même réponse pour un reçu inexistant et pour celui d'une autre personne.
        abort_unless($order !== null && (OrderAccess::belongsToVisitor($request, $order) || $this->isCashStaff($request)), 404);

        return $this->private('shop.recu', ['payment' => $found, 'order' => $order]);
    }

    private function isCashStaff(Request $request): bool
    {
        return $request->user() !== null && $request->session()->get(AccountSession::PROVIDER) === Identity::PASSWORD
            && in_array($request->user()->role, ['owner', 'manager'], true);
    }

    private function private(string $view, array $data): Response
    {
        return response()->view($view, $data)->header('Cache-Control', 'no-store, private');
    }
}
