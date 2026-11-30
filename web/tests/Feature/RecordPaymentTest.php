<?php

namespace Tests\Feature;

use App\Domain\Orders\AssignCourier;
use App\Domain\Orders\CancelOrder;
use App\Domain\Orders\ExpireOrders;
use App\Domain\Orders\OrderActionRefused;
use App\Domain\Orders\OrderStatus;
use App\Domain\Orders\UpdateOrderStatus;
use App\Domain\Payments\Balance;
use App\Domain\Payments\RecordPayment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Support\MakesOrders;
use Tests\Support\MakesShopData;
use Tests\TestCase;

/** Commandes d'essai : 2 × 2 500 + 1 000 de livraison = 6 000 FCFA. */
class RecordPaymentTest extends TestCase
{
    use MakesOrders, MakesShopData, RefreshDatabase;

    private int $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->manager = $this->makeStaff('manager')->id;
    }

    public function test_partial_full_over_and_refund_move_the_balance(): void
    {
        $order = $this->makeOrder();
        $this->assertBalance($order, 6000, Balance::TO_PAY);

        $this->pay($order, 2000);
        $this->assertBalance($order, 4000, Balance::TO_PAY);
        $this->pay($order, 4000);
        $this->assertBalance($order, 0, Balance::SETTLED);
        $this->pay($order, 500);
        $this->assertBalance($order, -500, Balance::TO_REFUND);
        $this->pay($order, -500);
        $this->assertBalance($order, 0, Balance::SETTLED);

        $this->assertSame(6000, (int) $this->order($order)->amount_paid);
        $this->assertSame(6000, (int) DB::table('payments')->where('order_id', $order)->sum('amount'));
        // Chaque écriture garde la situation du moment, pour les reçus.
        $this->assertSame(
            [[2000, 4000], [6000, 0], [6500, -500], [6000, 0]],
            DB::table('payments')->where('order_id', $order)->orderBy('id')->get()
                ->map(fn ($p) => [(int) $p->balance_after_paid, (int) $p->balance_after_due])->all(),
        );
    }

    public function test_the_same_request_is_counted_once(): void
    {
        $order = $this->makeOrder();
        $input = $this->input(2000, ['request_id' => 'double-clic']);

        $first = $this->record($order, $input);
        $second = $this->record($order, $input);

        $this->assertSame([true, false], [$first['recorded'], $second['recorded']]);
        $this->assertSame($first['payment_id'], $second['payment_id']);
        $this->assertSame(2000, (int) $this->order($order)->amount_paid);
    }

    public function test_reusing_a_request_id_with_other_content_is_refused(): void
    {
        $order = $this->makeOrder();
        $input = $this->input(2000, ['request_id' => 'x1', 'method' => 'mtn_momo', 'reference' => 'REF-1']);
        $this->record($order, $input);

        foreach ([['amount' => 3000], ['method' => 'orange_money'], ['reference' => 'REF-2']] as $change) {
            $this->refused(OrderActionRefused::REQUEST_CONFLICT, fn () => $this->record($order, array_merge($input, $change)));
        }
        $this->assertSame(2000, (int) $this->order($order)->amount_paid);
    }

    public function test_the_same_request_id_may_serve_on_two_orders(): void
    {
        $input = $this->input(1000, ['request_id' => 'meme']);

        $this->assertTrue($this->record($this->makeOrder(), $input)['recorded']);
        $this->assertTrue($this->record($this->makeOrder(), $input)['recorded']);
    }

    public function test_a_refund_can_never_exceed_what_was_received(): void
    {
        $order = $this->makeOrder();
        $this->refused(OrderActionRefused::REFUND_EXCEEDS_PAID, fn () => $this->pay($order, -1));

        $this->pay($order, 1000);
        $this->refused(OrderActionRefused::REFUND_EXCEEDS_PAID, fn () => $this->pay($order, -1001));

        $this->assertSame(1000, (int) $this->order($order)->amount_paid);
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_only_the_owner_and_the_manager_may_record(): void
    {
        $order = $this->makeOrder();
        $customer = (int) $this->order($order)->user_id;

        foreach ([$customer, $this->makeStaff('preparer')->id, $this->makeStaff('courier')->id, 999999] as $actor) {
            $this->refused(OrderActionRefused::FORBIDDEN, fn () => app(RecordPayment::class)->handle($actor, $order, $this->input(1000)));
            // Même avec une saisie invalide : le refus de droit passe en premier.
            $this->refused(OrderActionRefused::FORBIDDEN, fn () => app(RecordPayment::class)->handle($actor, $order, []));
        }
        $this->assertTrue(app(RecordPayment::class)->handle($this->makeStaff('owner')->id, $order, $this->input(1000))['recorded']);
    }

    public function test_invalid_entries_are_refused(): void
    {
        $order = $this->makeOrder();
        $cases = [
            'montant nul' => $this->input(0),
            'montant décimal' => $this->input(0, ['amount' => 10.5]),
            'montant démesuré' => $this->input(100_000_001),
            'moyen inconnu' => $this->input(1000, ['method' => 'cheque']),
            'report manuel' => $this->input(1000, ['method' => 'transfer']),
            'Mobile Money sans référence' => $this->input(1000, ['method' => 'orange_money', 'reference' => '']),
            'identifiant invalide' => $this->input(1000, ['request_id' => 'a b']),
        ];

        foreach ($cases as $label => $input) {
            try {
                $this->record($order, $input);
                $this->fail("Accepté à tort : $label");
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_cash_needs_no_reference_and_server_values_are_ignored(): void
    {
        $order = $this->makeOrder();

        $this->record($order, $this->input(1000, [
            'method' => 'cash', 'reference' => null,
            'balance_after_paid' => 999999, 'balance_after_due' => 0, 'user_id' => 1, 'order_id' => 999,
        ]));

        $this->assertDatabaseHas('payments', [
            'order_id' => $order, 'user_id' => $this->manager, 'reference' => null,
            'balance_after_paid' => 1000, 'balance_after_due' => 5000,
        ]);
    }

    public function test_cancelling_a_paid_order_shows_the_money_to_return(): void
    {
        $order = $this->makeOrder();
        $this->pay($order, 6000);

        app(CancelOrder::class)->handle($this->manager, $order, 'essai');
        $this->assertBalance($order, -6000, Balance::TO_REFUND);
        $this->assertSame([$order], Balance::ordersToRefund()->pluck('id')->all());

        $this->pay($order, -6000);
        $this->assertBalance($order, 0, Balance::SETTLED);
        $this->assertSame(0, Balance::ordersToRefund()->count());
    }

    public function test_money_arriving_after_a_cancellation_is_not_lost(): void
    {
        $order = $this->makeOrder();
        $this->travel(49)->hours();
        app(ExpireOrders::class)->handle();

        $this->pay($order, 6000);

        $this->assertBalance($order, -6000, Balance::TO_REFUND);
        $this->assertSame('cancelled', $this->order($order)->status);
        $this->assertSame(10, $this->stockOfOrder($order));
    }

    public function test_a_pending_order_with_money_received_does_not_expire(): void
    {
        $order = $this->makeOrder();
        $this->pay($order, 100);
        $this->travel(30)->days();

        $this->assertSame(['expired' => 0, 'failed' => 0], app(ExpireOrders::class)->handle());
        $this->assertSame('pending', $this->order($order)->status);
    }

    public function test_a_fully_reversed_payment_no_longer_protects_from_expiry(): void
    {
        // Interprétation retenue, à valider : « sans paiement » = montant net nul.
        $order = $this->makeOrder();
        $this->pay($order, 6000);
        $this->pay($order, -6000);
        $this->travel(49)->hours();

        $this->assertSame(['expired' => 1, 'failed' => 0], app(ExpireOrders::class)->handle());
    }

    public function test_delivered_does_not_mean_paid(): void
    {
        $unpaid = $this->makeOrder();
        $paid = $this->makeOrder();
        foreach ([$unpaid, $paid] as $order) {
            $this->deliver($order);
        }
        $this->pay($paid, 6000);

        $this->assertSame([$unpaid], Balance::deliveredWithAmountDue()->pluck('id')->all());
        $this->assertBalance($unpaid, 6000, Balance::TO_PAY);
    }

    public function test_the_sql_lists_agree_with_the_php_rule_when_returns_and_fees_exist(): void
    {
        $returned = $this->makeOrder();
        $this->deliver($returned);
        $this->pay($returned, 6000);
        DB::table('orders')->where('id', $returned)->update(['returned_amount' => 2500]);

        $withFee = $this->makeOrder();
        $this->pay($withFee, 1000);
        app(CancelOrder::class)->handle($this->manager, $withFee, 'essai');
        DB::table('orders')->where('id', $withFee)->update(['cancellation_fee' => 1000]);

        $this->assertBalance($returned, -2500, Balance::TO_REFUND);
        $this->assertBalance($withFee, 0, Balance::SETTLED);
        $this->assertSame([$returned], Balance::ordersToRefund()->pluck('id')->all());
        $this->assertSame(0, Balance::deliveredWithAmountDue()->count());
    }

    public function test_a_failure_in_the_middle_records_nothing(): void
    {
        $order = $this->makeOrder();
        DB::listen(function ($query) {
            if (str_starts_with($query->sql, 'update `orders`')) {
                throw new \RuntimeException('panne simulée');
            }
        });

        try {
            $this->pay($order, 1000);
            $this->fail('La panne aurait dû interrompre l\'enregistrement.');
        } catch (\RuntimeException $e) {
            $this->assertSame('panne simulée', $e->getMessage());
        }

        $this->assertDatabaseCount('payments', 0);
        $this->assertSame(0, (int) $this->order($order)->amount_paid);
    }

    private function deliver(int $order): void
    {
        $move = fn (OrderStatus $to) => app(UpdateOrderStatus::class)->handle($this->manager, $order, $to);
        $move(OrderStatus::Confirmed);
        app(AssignCourier::class)->handle($this->manager, $order, $this->makeStaff('courier')->id);
        $move(OrderStatus::Delivering);
        $move(OrderStatus::Delivered);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function input(int $amount, array $overrides = []): array
    {
        return array_merge([
            'request_id' => (string) Str::uuid(), 'amount' => $amount, 'method' => 'cash', 'reference' => null,
        ], $overrides);
    }

    /** @param array<string, mixed> $input */
    private function record(int $order, array $input): array
    {
        return app(RecordPayment::class)->handle($this->manager, $order, $input);
    }

    private function pay(int $order, int $amount): void
    {
        $this->record($order, $this->input($amount));
    }

    private function assertBalance(int $order, int $balance, string $state): void
    {
        $this->assertSame([$balance, $state], [Balance::of($this->order($order)), Balance::state($this->order($order))]);
    }

    private function refused(string $reason, \Closure $action): void
    {
        try {
            $action();
        } catch (OrderActionRefused $e) {
            $this->assertSame($reason, $e->reason);

            return;
        }
        $this->fail("L'action aurait dû être refusée ($reason).");
    }
}
