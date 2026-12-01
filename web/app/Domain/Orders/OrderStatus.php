<?php

namespace App\Domain\Orders;

enum OrderStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Delivering = 'delivering';
    case Ready = 'ready';
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';

    public function label(string $fulfillment = 'delivery'): string
    {
        return match ($this) {
            self::Pending => __('En attente de confirmation'),
            self::Confirmed => __('Confirmée'),
            self::Delivering => $fulfillment === 'shipping' ? __('Expédiée') : __('En livraison'),
            self::Ready => __('Prête à retirer'),
            self::Delivered => __('Livrée'),
            self::Cancelled => __('Annulée'),
        };
    }

    /** Passages autorisés. « fulfillment » vaut delivery, pickup ou shipping. */
    public function canBecome(self $to, string $fulfillment): bool
    {
        return in_array($to, match ($this) {
            self::Pending => [self::Confirmed, self::Cancelled],
            self::Confirmed => [$fulfillment === 'pickup' ? self::Ready : self::Delivering, self::Cancelled],
            self::Delivering, self::Ready => [self::Delivered, self::Cancelled],
            self::Delivered, self::Cancelled => [],
        }, true);
    }
}
