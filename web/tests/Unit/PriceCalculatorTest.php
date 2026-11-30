<?php

namespace Tests\Unit;

use App\Domain\Pricing\PriceCalculator;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PriceCalculatorTest extends TestCase
{
    /** Exemples de la documentation : détail 2 500, gros 2 000 dès 12 unités. */
    public static function lines(): array
    {
        return [
            '5 unités au détail' => [5, 2500, 12500, 0],
            'juste sous le seuil' => [11, 2500, 27500, 0],
            'au seuil' => [12, 2000, 24000, 6000],
            'au-dessus du seuil' => [13, 2000, 26000, 6500],
        ];
    }

    #[DataProvider('lines')]
    public function test_wholesale_price_applies_from_the_threshold(int $quantity, int $unit, int $total, int $savings): void
    {
        $this->assertSame(
            ['unit_price' => $unit, 'total' => $total, 'savings' => $savings],
            PriceCalculator::line(2500, 2000, 12, $quantity),
        );
    }

    public function test_without_wholesale_price_the_retail_price_applies(): void
    {
        $this->assertSame(2500, PriceCalculator::line(2500, null, null, 100)['unit_price']);
    }

    public function test_a_wholesale_price_above_retail_never_raises_the_price(): void
    {
        $this->assertSame(2500, PriceCalculator::line(2500, 9000, 2, 5)['unit_price']);
    }

    public function test_zero_quantity_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        PriceCalculator::line(2500, null, null, 0);
    }

    public function test_delivery_is_free_from_the_threshold_only(): void
    {
        $this->assertSame(1000, PriceCalculator::deliveryFee(1000, 20000, 19999));
        $this->assertSame(0, PriceCalculator::deliveryFee(1000, 20000, 20000));
        $this->assertSame(1000, PriceCalculator::deliveryFee(1000, null, 1_000_000));
    }
}
