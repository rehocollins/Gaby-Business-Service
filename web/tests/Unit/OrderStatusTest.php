<?php

namespace Tests\Unit;

use App\Domain\Orders\OrderStatus;
use PHPUnit\Framework\TestCase;

class OrderStatusTest extends TestCase
{
    /** Vérifie les 72 combinaisons : tout ce qui n'est pas listé est interdit. */
    public function test_only_the_documented_transitions_are_allowed(): void
    {
        $common = [
            'pending>confirmed', 'pending>cancelled', 'confirmed>cancelled',
            'delivering>delivered', 'delivering>cancelled', 'ready>delivered', 'ready>cancelled',
        ];
        $expected = [
            'delivery' => [...$common, 'confirmed>delivering'],
            'pickup' => [...$common, 'confirmed>ready'],
        ];

        foreach ($expected as $fulfillment => $allowed) {
            $actual = [];
            foreach (OrderStatus::cases() as $from) {
                foreach (OrderStatus::cases() as $to) {
                    if ($from->canBecome($to, $fulfillment)) {
                        $actual[] = "$from->value>$to->value";
                    }
                }
            }
            $this->assertEqualsCanonicalizing($allowed, $actual, $fulfillment);
        }
    }
}
