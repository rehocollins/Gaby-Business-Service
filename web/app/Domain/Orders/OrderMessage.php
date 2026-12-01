<?php

namespace App\Domain\Orders;

use App\Domain\Payments\Balance;
use App\Support\Money;

/** Textes WhatsApp, toujours tirés de la commande ENREGISTRÉE. L'application n'envoie rien elle-même. */
final class OrderMessage
{
    /**
     * Le récapitulatif que le client envoie à la boutique (docs/commandes.md).
     * Ni adresse de facturation ni second numéro.
     *
     * @param  iterable<object>  $items  lignes de order_items
     */
    public static function fromCustomer(object $order, iterable $items): string
    {
        return self::inFrench(fn () => self::customerSummary($order, $items));
    }

    /** @param  iterable<object>  $items */
    private static function customerSummary(object $order, iterable $items): string
    {
        $lines = ['Bonjour, je souhaite commander chez Gaby Business & Services :'];
        foreach ($items as $item) {
            $label = $item->variant_label === 'Standard' ? '' : " $item->variant_label";
            $lines[] = "- $item->quantity × $item->product_name$label (".Money::fcfa((int) $item->unit_price).') = '.Money::fcfa((int) $item->total);
        }
        if ((int) $order->discount_amount > 0) {
            $lines[] = "Réduction ($order->discount_code) : −".Money::fcfa((int) $order->discount_amount);
        }
        $fee = (int) $order->delivery_fee === 0 ? 'GRATUIT' : Money::fcfa((int) $order->delivery_fee);
        $lines[] = match ($order->fulfillment_method) {
            'delivery' => "Livraison à domicile ($order->city, $order->neighborhood) : $fee",
            'shipping' => "Expédition ($order->city, $order->neighborhood) : $fee",
            default => "Retrait en boutique : $order->pickup_name — gratuit",
        };
        $lines[] = 'Total : '.Money::fcfa((int) $order->total);
        $lines[] = 'Paiement : '.self::paymentChoice($order);
        $lines[] = "Commande n° $order->number";

        return implode("\n", $lines);
    }

    /**
     * L'e-mail d'une nouvelle commande pour la boutique : ce qu'il faut pour rappeler et préparer.
     *
     * @param  iterable<object>  $items  lignes de order_items
     */
    public static function toShop(object $order, iterable $items, string $link): string
    {
        return self::inFrench(fn () => self::shopAlert($order, $items, $link));
    }

    /** Ce que lit la boutique reste en français, quelle que soit la langue choisie par le client. */
    public static function inFrench(callable $text): string
    {
        $locale = app()->getLocale();
        app()->setLocale('fr');
        try {
            return $text();
        } finally {
            app()->setLocale($locale);
        }
    }

    /** @param  iterable<object>  $items */
    private static function shopAlert(object $order, iterable $items, string $link): string
    {
        $lines = [
            "Nouvelle commande n° $order->number".($order->user_id === null ? ' (sans compte : vérifiez avec le client avant de confirmer)' : ''),
            '',
            "Client : $order->first_name $order->last_name",
            "WhatsApp : $order->whatsapp_phone",
        ];
        if ($order->fulfillment_method === 'delivery') {
            $lines[] = "Livraison : $order->neighborhood, $order->city ($order->delivery_zone_name)";
            $lines[] = "Repère : $order->landmark";
        } elseif ($order->fulfillment_method === 'shipping') {
            $lines[] = "EXPÉDITION vers $order->city : $order->neighborhood ($order->delivery_zone_name)";
            $lines[] = 'À payer d’avance, avant l’envoi.';
        } else {
            $lines[] = "Retrait en boutique : $order->pickup_name";
        }
        $lines[] = '';
        foreach ($items as $item) {
            $label = $item->variant_label === 'Standard' ? '' : " $item->variant_label";
            $lines[] = "- $item->quantity × $item->product_name$label = ".Money::fcfa((int) $item->total);
        }
        $lines[] = 'Frais de livraison : '.((int) $order->delivery_fee === 0 ? 'GRATUIT' : Money::fcfa((int) $order->delivery_fee));
        $lines[] = 'Total : '.Money::fcfa((int) $order->total);
        $lines[] = 'Paiement : '.self::paymentChoice($order);
        if ($order->note !== null && $order->note !== '') {
            $lines[] = '';
            $lines[] = 'Note écrite par le client (méfiez-vous des liens qu’elle contiendrait) :';
            $lines[] = $order->note;
        }
        $lines[] = '';
        $lines[] = "Dans l’espace équipe : $link";

        return implode("\n", $lines);
    }

    /**
     * Le message que l'équipe prépare pour le client, selon l'état de la commande.
     *
     * @param  ?object  $change  le changement pas encore annoncé (ligne de order_events)
     * @param  iterable<object>  $items  lignes de order_items, pour le récapitulatif d'une modification
     */
    public static function toCustomer(object $order, ?object $change = null, iterable $items = []): string
    {
        $balance = Balance::of($order);
        $due = $balance > 0 ? ' Reste à payer : '.Money::fcfa($balance).'.' : '';
        if ($change?->type === 'update') {
            $lines = ["Bonjour $order->first_name, votre commande n° $order->number a été modifiée avec votre accord. Voici le nouveau récapitulatif :"];
            foreach ($items as $item) {
                $label = $item->variant_label === 'Standard' ? '' : " $item->variant_label";
                $lines[] = "- $item->quantity × $item->product_name$label = ".Money::fcfa((int) $item->total);
            }
            $fee = (int) $order->delivery_fee === 0 ? 'GRATUIT' : Money::fcfa((int) $order->delivery_fee);
            $lines[] = match ($order->fulfillment_method) {
                'delivery' => "Livraison ($order->city, $order->neighborhood) : $fee",
                'shipping' => "Expédition ($order->city, $order->neighborhood) : $fee",
                default => "Retrait : $order->pickup_name — gratuit",
            };
            $lines[] = 'Total : '.Money::fcfa((int) $order->total).'.'.$due.($balance < 0 ? ' Somme à vous rembourser : '.Money::fcfa(-$balance).'.' : '');
            $lines[] = '— Gaby Business & Services';

            return implode("\n", $lines);
        }
        if ($change?->type === 'attempt') {
            return "Bonjour $order->first_name, nous n’avons pas pu vous livrer la commande n° $order->number. Quel jour et à quelle heure pouvons-nous repasser ?$due — Gaby Business & Services";
        }
        if ($change?->type === 'schedule' && $order->delivery_date !== null) {
            $day = date('d/m/Y', strtotime($order->delivery_date));

            return "Bonjour $order->first_name, la livraison de votre commande n° $order->number est prévue le $day.$due — Gaby Business & Services";
        }
        if ($change?->type === 'return') {
            $details = (array) json_decode((string) $change->details, true);
            $amount = Money::fcfa((int) ($details['amount'] ?? 0));
            $text = match ($details['status'] ?? '') {
                'approved' => "votre retour pour la commande n° $order->number est accepté. Montant des articles : $amount. Convenons de la façon de nous les rendre.",
                'rejected' => "votre demande de retour pour la commande n° $order->number n’est pas acceptée. Motif : $change->reason.",
                default => "nous avons bien reçu les articles rendus de la commande n° $order->number. Montant retenu : $amount.".($balance < 0 ? ' Somme à vous rembourser : '.Money::fcfa(-$balance).'. Préférez-vous un remboursement ou un échange ?' : ''),
            };

            return "Bonjour $order->first_name, $text — Gaby Business & Services";
        }
        $reason = match (true) {
            $order->cancel_reason === OrderCanceller::EXPIRED => ' Elle n’a pas été confirmée à temps.',
            $change?->to_status === OrderStatus::Cancelled->value && (string) $change->reason !== '' => " Motif : $change->reason.",
            default => '',
        };
        $text = match (OrderStatus::from($order->status)) {
            OrderStatus::Pending => "nous avons bien reçu votre commande n° $order->number.",
            OrderStatus::Confirmed => "votre commande n° $order->number est confirmée. Total : ".Money::fcfa((int) $order->total).".$due",
            OrderStatus::Delivering => $order->fulfillment_method === 'shipping'
                ? "votre commande n° $order->number est expédiée vers $order->city."
                : "votre commande n° $order->number est en livraison.$due",
            OrderStatus::Ready => "votre commande n° $order->number est prête à retirer ($order->pickup_name, $order->pickup_address).$due",
            OrderStatus::Delivered => "merci pour votre commande n° $order->number.$due",
            OrderStatus::Cancelled => "votre commande n° $order->number est annulée.$reason".($balance < 0 ? ' Somme à vous rembourser : '.Money::fcfa(-$balance).'.' : ''),
        };

        return "Bonjour $order->first_name, $text — Gaby Business & Services";
    }

    /** Message préparé pour un client de Yaoundé dont le quartier manque : il le complète lui-même. */
    public static function unlistedNeighborhood(): string
    {
        return __('Bonjour, mon quartier à Yaoundé n’apparaît pas dans les zones de livraison. Mon quartier est : ');
    }

    /** La réception en quelques mots, pour les listes et les récapitulatifs. */
    public static function reception(object $order): string
    {
        return match ($order->fulfillment_method) {
            'delivery' => __('Livraison (:lieu)', ['lieu' => $order->neighborhood]),
            'shipping' => __('Expédition (:lieu)', ['lieu' => "$order->city, $order->neighborhood"]),
            default => __('Retrait : :lieu', ['lieu' => $order->pickup_name]),
        };
    }

    public static function paymentChoice(object $order): string
    {
        return match (true) {
            $order->payment_choice === 'advance' => __('d’avance, après confirmation'),
            $order->fulfillment_method === 'delivery' => __('à la livraison'),
            default => __('au retrait'),
        };
    }

    /** Un lien wa.me demande le numéro avec l'indicatif et sans signes. 9 chiffres : numéro camerounais. */
    public static function whatsappLink(string $phone, string $text): string
    {
        $digits = (string) preg_replace('/\D+/', '', $phone);
        if (! str_starts_with(trim($phone), '+') && preg_match('/\A[26]\d{8}\z/', $digits) === 1) {
            $digits = "237$digits";
        }

        return "https://wa.me/$digits?text=".rawurlencode($text);
    }
}
