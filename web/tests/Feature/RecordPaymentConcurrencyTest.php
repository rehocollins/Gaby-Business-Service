<?php

namespace Tests\Feature;

use App\Domain\Payments\Balance;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\Support\MakesOrders;
use Tests\Support\MakesShopData;
use Tests\Support\RunsWorkers;
use Tests\TestCase;

/** Écritures de paiement réellement simultanées. */
class RecordPaymentConcurrencyTest extends TestCase
{
    use DatabaseMigrations, MakesOrders, MakesShopData, RunsWorkers;

    public function test_the_same_payment_sent_at_once_is_counted_once(): void
    {
        $manager = $this->makeStaff('manager')->id;

        for ($round = 0; $round < 3; $round++) {
            $order = $this->makeOrder();
            $job = $this->pay($manager, $order, 2000, 'meme-demande');

            $this->assertSame(['ALREADY_RECORDED' => 4, 'RECORDED' => 1], $this->race(array_fill(0, 5, $job)));
            $this->assertLedger($order, paid: 2000, entries: 1);
        }
    }

    public function test_different_payments_sent_at_once_are_all_added(): void
    {
        $manager = $this->makeStaff('manager')->id;
        $order = $this->makeOrder();

        $jobs = array_map(fn (int $i) => $this->pay($manager, $order, 1000, "p$i"), range(1, 6));

        $this->assertSame(['RECORDED' => 6], $this->race($jobs));
        $this->assertLedger($order, paid: 6000, entries: 6);
    }

    public function test_simultaneous_refunds_cannot_return_more_than_received(): void
    {
        $manager = $this->makeStaff('manager')->id;

        for ($round = 0; $round < 3; $round++) {
            $order = $this->makeOrder();
            $this->assertSame(['RECORDED' => 1], $this->race([$this->pay($manager, $order, 3000, 'initial')]));

            $outcomes = $this->race(array_map(fn (int $i) => $this->pay($manager, $order, -2000, "r$i"), range(1, 4)));

            $this->assertSame(['RECORDED' => 1, 'REJECTED:refund_exceeds_paid' => 3], $outcomes);
            $this->assertLedger($order, paid: 1000, entries: 2);
        }
    }

    public function test_a_payment_at_the_moment_of_expiry_is_never_lost(): void
    {
        $manager = $this->makeStaff('manager')->id;

        for ($round = 0; $round < 5; $round++) {
            $order = $this->makeOrder();
            DB::table('orders')->where('id', $order)->update(['expires_at' => now()->subMinute()]);

            $outcomes = $this->race([
                $this->pay($manager, $order, 6000, 'limite'),
                ['expire', ['order' => $order]],
            ]);
            $this->assertLedger($order, paid: 6000, entries: 1);

            if ($this->order($order)->status === 'pending') {
                // Le paiement est passé en premier : la commande ne doit pas expirer.
                $this->assertSame(['NOT_EXPIRED' => 1, 'RECORDED' => 1], $outcomes);
                $this->assertSame([8, Balance::SETTLED], [$this->stockOfOrder($order), Balance::state($this->order($order))]);
            } else {
                // L'expiration est passée en premier : l'argent apparaît à rembourser.
                $this->assertSame('cancelled', $this->order($order)->status);
                $this->assertSame(['EXPIRED' => 1, 'RECORDED' => 1], $outcomes);
                $this->assertSame([10, Balance::TO_REFUND], [$this->stockOfOrder($order), Balance::state($this->order($order))]);
            }
        }
    }

    public function test_a_payment_during_a_cancellation_stays_visible_as_a_refund(): void
    {
        $manager = $this->makeStaff('manager')->id;

        for ($round = 0; $round < 3; $round++) {
            $order = $this->makeOrder();

            $outcomes = $this->race([
                $this->pay($manager, $order, 6000, 'pendant'),
                ['cancel', ['actor' => $manager, 'order' => $order]],
            ]);

            $this->assertSame(['CANCELLED' => 1, 'RECORDED' => 1], $outcomes);
            $this->assertLedger($order, paid: 6000, entries: 1);
            $this->assertSame(Balance::TO_REFUND, Balance::state($this->order($order)));
        }
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function pay(int $actor, int $order, int $amount, string $requestId): array
    {
        return ['pay', ['actor' => $actor, 'order' => $order, 'input' => [
            'request_id' => $requestId, 'amount' => $amount, 'method' => 'cash',
        ]]];
    }

    /** Le total de la commande égale toujours la somme de ses écritures. */
    private function assertLedger(int $order, int $paid, int $entries): void
    {
        $this->assertSame($paid, (int) $this->order($order)->amount_paid);
        $this->assertSame($paid, (int) DB::table('payments')->where('order_id', $order)->sum('amount'));
        $this->assertSame($entries, DB::table('payments')->where('order_id', $order)->count());
    }
}
