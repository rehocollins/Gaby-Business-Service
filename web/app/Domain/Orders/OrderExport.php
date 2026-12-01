<?php

namespace App\Domain\Orders;

use App\Domain\Payments\Balance;
use App\Domain\Staff\Ability;
use App\Domain\Staff\AuditLog;
use App\Domain\Staff\StaffGuard;
use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Support\Facades\DB;

/** Les commandes en tableau, pour que la boutique en garde une copie. Elle contient des données de clients. */
final class OrderExport
{
    /** Périodes proposées, en jours. null : tout. */
    public const PERIODS = ['30' => 30, '90' => 90, 'tout' => null];

    public const HEADINGS = [
        'Numéro', 'Date', 'État', 'Prénom', 'Nom', 'WhatsApp', '2e numéro', 'Contact', 'Compte client',
        'Réception', 'Zone, destination ou point de retrait', 'Ville', 'Quartier ou agence', 'Point de repère', 'Articles',
        'Sous-total (FCFA)', 'Livraison (FCFA)', 'Total (FCFA)', 'Payé (FCFA)', 'Solde (FCFA)', 'Paiement choisi', 'Note', 'Motif d’annulation',
    ];

    /** Vérifie le droit et inscrit au journal qui a emporté les données. */
    public function authorize(int $actorId, string $period): void
    {
        DB::transaction(function () use ($actorId, $period) {
            StaffGuard::authorize($actorId, Ability::ExportOrders);
            AuditLog::record($actorId, 'orders_exported', 'orders', 0, null, ['period' => $period]);
        });
    }

    /** @return Generator<int, list<int|string>> les lignes, par paquets pour tenir avec beaucoup de commandes */
    public function rows(?int $days): Generator
    {
        $query = DB::table('orders')->when($days !== null, fn ($q) => $q->where('created_at', '>=', now()->subDays($days)));

        foreach ($query->lazyById(200)->chunk(200) as $orders) {
            $items = DB::table('order_items')->whereIn('order_id', $orders->pluck('id'))->orderBy('id')->get()->groupBy('order_id');
            // Le motif écrit par l’équipe est dans l’historique ; la commande ne garde qu’un code.
            $reasons = DB::table('order_events')->whereIn('order_id', $orders->pluck('id'))
                ->where('to_status', OrderStatus::Cancelled->value)->pluck('reason', 'order_id');
            foreach ($orders as $o) {
                yield array_map(self::safeCell(...), [
                    $o->number,
                    CarbonImmutable::parse($o->created_at, 'UTC')->timezone('Africa/Douala')->format('d/m/Y H:i'),
                    OrderStatus::from($o->status)->label($o->fulfillment_method),
                    $o->first_name, $o->last_name, $o->whatsapp_phone, (string) $o->secondary_phone, $o->contact,
                    $o->user_id === null ? 'sans compte' : 'avec compte',
                    ['delivery' => 'Livraison', 'shipping' => 'Expédition', 'pickup' => 'Retrait'][$o->fulfillment_method],
                    (string) ($o->fulfillment_method === 'pickup' ? $o->pickup_name : $o->delivery_zone_name),
                    (string) $o->city, (string) $o->neighborhood, (string) $o->landmark,
                    $items->get($o->id, collect())->map(fn ($i) => "$i->quantity × $i->product_name"
                        .($i->variant_label === 'Standard' ? '' : " ($i->variant_label)")." à $i->unit_price")->implode(' | '),
                    (int) $o->subtotal, (int) $o->delivery_fee, (int) $o->total, (int) $o->amount_paid, Balance::of($o),
                    OrderMessage::paymentChoice($o), (string) $o->note, $o->cancel_reason === OrderCanceller::EXPIRED ? 'Expirée sans confirmation' : (string) $reasons->get($o->id),
                ]);
            }
        }
    }

    /**
     * Un tableur exécute comme une formule un texte commençant par = + - ou @. Les clients écrivent
     * librement leur nom ou leur note : l'apostrophe force le texte.
     */
    public static function safeCell(int|string $value): int|string
    {
        return is_string($value) && preg_match('/\A[\s]*[=+\-@]|\A[\t\r\n]/', $value) === 1 ? "'$value" : $value;
    }
}
