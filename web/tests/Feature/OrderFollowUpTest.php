<?php

namespace Tests\Feature;

use App\Domain\Orders\CancelOrder;
use App\Domain\Orders\ExpireOrders;
use App\Domain\Orders\ExpiryReminder;
use App\Domain\Orders\OrderMessage;
use App\Domain\Orders\OrderStatus;
use App\Domain\Orders\UpdateOrder;
use App\Domain\Orders\UpdateOrderStatus;
use App\Domain\Settings\OrderAlertEmail;
use App\Mail\ShopMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\Support\ActsAsStaff;
use Tests\Support\MakesOrders;
use Tests\Support\MakesShopData;
use Tests\TestCase;

/** Suivi des commandes : client à prévenir, modification, rappel avant annulation, signal d'une nouvelle commande. */
class OrderFollowUpTest extends TestCase
{
    use ActsAsStaff, MakesOrders, MakesShopData, RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->owner = $this->staffUser('owner');
    }

    public function test_each_change_waits_to_be_told_to_the_customer_until_someone_says_so(): void
    {
        $id = $this->makeOrder();
        $this->assertNull($this->order($id)->to_inform_event_id); // la commande du client lui-même

        app(UpdateOrderStatus::class)->handle($this->owner->id, $id, OrderStatus::Confirmed);
        $change = (int) $this->order($id)->to_inform_event_id;
        $this->signInAs($this->staffUser('preparer'));
        $this->get("/equipe/commandes/$id")->assertSee('Marquer comme prévenu');
        $this->get('/equipe/commandes?etat=a-prevenir')->assertSee($this->order($id)->number)->assertSee('Client à prévenir');

        // Un changement plus récent que celui affiché reste à annoncer.
        $this->post("/equipe/commandes/$id/prevenu", ['changement' => $change - 1])->assertSessionHasErrors(['commande']);
        $this->post("/equipe/commandes/$id/prevenu", ['changement' => $change])->assertSessionHas('succes');
        $this->post("/equipe/commandes/$id/prevenu", ['changement' => $change])->assertSessionHas('succes'); // double appui

        $this->assertNull($this->order($id)->to_inform_event_id);
        $this->assertSame(1, DB::table('order_events')->where('type', 'informed')->count());
        $this->get("/equipe/commandes/$id")->assertDontSee('Marquer comme prévenu')->assertSee('Client prévenu');
        $this->get('/equipe/commandes?etat=a-prevenir')->assertDontSee($this->order($id)->number);
    }

    public function test_a_courier_cannot_mark_and_a_delivery_done_needs_no_message(): void
    {
        $id = $this->makeOrder(fulfillment: 'pickup');
        $status = app(UpdateOrderStatus::class);
        $status->handle($this->owner->id, $id, OrderStatus::Confirmed);
        $status->handle($this->owner->id, $id, OrderStatus::Ready);
        $this->signInAs($this->staffUser('courier'));
        $this->post("/equipe/commandes/$id/prevenu", ['changement' => $this->order($id)->to_inform_event_id])->assertForbidden();

        $status->handle($this->owner->id, $id, OrderStatus::Delivered);
        $this->assertNull($this->order($id)->to_inform_event_id);
    }

    public function test_the_prepared_message_says_why_an_order_was_cancelled(): void
    {
        [$byStaff, $expired] = [$this->makeOrder(), $this->makeOrder()];
        app(CancelOrder::class)->handle($this->owner->id, $byStaff, 'Article abîmé inventé');
        DB::table('orders')->where('id', $expired)->update(['expires_at' => now()->subMinute()]);
        app(ExpireOrders::class)->expire($expired);

        $message = fn (int $id) => OrderMessage::toCustomer($this->order($id), DB::table('order_events')->find($this->order($id)->to_inform_event_id));

        $this->assertStringContainsString('Motif : Article abîmé inventé.', $message($byStaff));
        $this->assertStringContainsString('n’a pas été confirmée à temps', str_replace("'", '’', $message($expired)));
    }

    public function test_kept_lines_keep_their_frozen_prices_and_the_stock_follows(): void
    {
        $variant = $this->makeVariant(['stock' => 30, 'price' => 2500, 'wholesale_price' => 2000, 'min_wholesale_qty' => 12]);
        $id = $this->makeOrder(2, $variant);
        $expires = $this->order($id)->expires_at;
        // La boutique change ses prix après la commande.
        DB::table('product_variants')->where('id', $variant)->update(['price' => 9000, 'wholesale_price' => 8000]);

        $result = $this->modify($id, [$variant => 12]);

        $this->assertSame(24000, $result['after']['subtotal']); // gros figé à 2 000 dès 12
        $order = $this->order($id);
        $this->assertSame([24000, 25000], [(int) $order->subtotal, (int) $order->total]);
        $this->assertSame($expires, $order->expires_at);
        $this->assertSame(18, (int) DB::table('product_variants')->where('id', $variant)->value('stock'));
        $this->assertDatabaseHas('stock_movements', ['order_id' => $id, 'reason' => 'order_update', 'delta' => -10, 'user_id' => $this->owner->id]);
        $event = DB::table('order_events')->where('type', 'update')->sole();
        $this->assertSame((int) $order->to_inform_event_id, (int) $event->id);
        $this->assertSame('Demande du client inventée', $event->reason);
        $this->assertSame([6000, 25000], [json_decode($event->details, true)['before']['total'], json_decode($event->details, true)['after']['total']]);
        $this->assertStringContainsString('12 × Poivre', OrderMessage::toCustomer($order, $event, DB::table('order_items')->where('order_id', $id)->get()));

        // Retour sous le seuil : prix de détail figé, stock rendu.
        $this->modify($id, [$variant => 3]);
        $this->assertSame(8500, (int) $this->order($id)->total);
        $this->assertSame(27, (int) DB::table('product_variants')->where('id', $variant)->value('stock'));
    }

    public function test_replacing_an_item_takes_todays_price_and_a_later_cancellation_restores_everything(): void
    {
        $first = $this->makeVariant(['stock' => 10]);
        $second = $this->makeVariant(['stock' => 5, 'price' => 4000, 'wholesale_price' => null, 'min_wholesale_qty' => null]);
        $id = $this->makeOrder(2, $first);

        $this->modify($id, [$first => 0, $second => 2]);

        $this->assertSame(9000, (int) $this->order($id)->total);
        $this->assertSame([$second], DB::table('order_items')->where('order_id', $id)->pluck('variant_id')->all());
        $this->assertSame([10, 3], [$this->stock($first), $this->stock($second)]);

        app(CancelOrder::class)->handle($this->owner->id, $id, 'Annulation inventée');
        $this->assertSame([10, 5], [$this->stock($first), $this->stock($second)]);
    }

    public function test_the_delivery_keeps_its_terms_until_the_zone_or_the_method_changes(): void
    {
        $variant = $this->makeVariant(['stock' => 20]);
        $id = $this->makeOrder(2, $variant);
        $zone = (int) $this->order($id)->delivery_zone_id;
        DB::table('delivery_zones')->where('id', $zone)->update(['fee' => 7000]);

        $this->modify($id, [$variant => 3]);
        $this->assertSame(1000, (int) $this->order($id)->delivery_fee);

        $other = $this->makeZone(['fee' => 1500, 'free_above' => 7000]);
        $this->modify($id, [$variant => 3], ['delivery_zone_id' => $other]);
        $this->assertSame([0, 7500], [(int) $this->order($id)->delivery_fee, (int) $this->order($id)->total]);

        $point = DB::table('pickup_locations')->insertGetId(['name' => 'Point inventé', 'address' => 'Adresse inventée']);
        DB::table('orders')->where('id', $id)->update(['courier_id' => $this->staffUser('courier')->id]);
        $this->modify($id, [$variant => 3], ['fulfillment_method' => 'pickup', 'pickup_location_id' => $point]);
        $order = $this->order($id);
        $this->assertSame(['pickup', 'Point inventé', null, null, null, 7500], [$order->fulfillment_method, $order->pickup_name, $order->delivery_zone_id, $order->neighborhood, $order->courier_id, (int) $order->total]);
    }

    public function test_a_preview_writes_nothing(): void
    {
        $variant = $this->makeVariant(['stock' => 10]);
        $id = $this->makeOrder(2, $variant);
        $before = (array) $this->order($id);
        $events = DB::table('order_events')->count();

        $result = app(UpdateOrder::class)->handle($this->owner->id, $id, $this->input($id, [$variant => 5]), preview: true);

        $this->assertSame(13500, $result['after']['total']);
        $this->assertSame($before, (array) $this->order($id));
        $this->assertSame([8, $events], [$this->stock($variant), DB::table('order_events')->count()]);
    }

    public function test_wrong_or_outdated_changes_are_refused_and_change_nothing(): void
    {
        $variant = $this->makeVariant(['stock' => 5]);
        $hidden = $this->makeVariant(['stock' => 5], ['published' => false]);
        $id = $this->makeOrder(2, $variant);
        $this->signInAs($this->owner);
        $url = "/equipe/commandes/$id/modifier";
        $good = fn (array $changes = []) => array_merge($this->input($id, [$variant => 3]), ['action' => 'enregistrer', 'expected_total' => 8500], $changes);

        foreach ([
            'lines' => ['lines' => [$variant => 6]],               // 4 de plus, 3 en réserve
            'reason' => ['reason' => '  '],
            'customer_agreed' => ['customer_agreed' => null],
            'commande' => ['expected_total' => 8000],
            'whatsapp_phone' => ['whatsapp_phone' => 'abc'],
        ] as $field => $change) {
            $this->post($url, $good($change))->assertRedirect($url)->assertSessionHasErrors([$field]);
        }
        $this->post($url, $good(['lines' => [$variant => 0]]))->assertSessionHasErrors(['lines']);
        $this->post($url, $good(['lines' => [$variant => 2, $hidden => 1], 'expected_total' => 8500]))->assertSessionHasErrors(['lines']);
        $this->post($url, $good(['lines' => [$variant => 2], 'expected_total' => 6000]))->assertSessionHasErrors(['lines' => 'Vous n’avez rien changé.']);
        $this->assertSame([3, 6000], [$this->stock($variant), (int) $this->order($id)->total]);

        $sent = $good();
        $this->post($url, $sent)->assertRedirect("/equipe/commandes/$id")->assertSessionHas('succes');
        $this->post($url, $sent)->assertSessionHasErrors(['commande']); // double envoi : version dépassée
        $this->assertSame([2, 1], [$this->stock($variant), DB::table('order_events')->where('type', 'update')->count()]);

        DB::table('orders')->where('id', $id)->update(['status' => 'delivering']);
        $this->get($url)->assertRedirect("/equipe/commandes/$id");
        $this->post($url, $good())->assertRedirect("/equipe/commandes/$id")->assertSessionHasErrors(['commande']);
    }

    public function test_only_the_owner_and_the_manager_can_edit(): void
    {
        $variant = $this->makeVariant(['stock' => 10]);
        $id = $this->makeOrder(2, $variant);
        foreach (['preparer', 'courier'] as $role) {
            $this->signInAs($this->staffUser($role));
            $this->get("/equipe/commandes/$id/modifier")->assertForbidden();
            $this->post("/equipe/commandes/$id/modifier", $this->input($id, [$variant => 1]))->assertForbidden();
            $this->get("/equipe/commandes/$id")->assertDontSee('Modifier la commande');
        }
        $this->assertSame(8, $this->stock($variant));
    }

    public function test_the_edit_screen_shows_the_new_total_before_saving(): void
    {
        $variant = $this->makeVariant(['stock' => 10]);
        $added = $this->makeVariant(['stock' => 10, 'price' => 1000, 'wholesale_price' => null, 'min_wholesale_qty' => null]);
        $id = $this->makeOrder(2, $variant);
        $this->signInAs($this->staffUser('manager'));

        $this->get("/equipe/commandes/$id/modifier")->assertOk()->assertSee('Voir le nouveau total')->assertDontSee('Enregistrer la modification');

        $form = $this->input($id, [$variant => 2]) + ['add_variant' => [(string) $added, ''], 'add_quantity' => ['3', ''], 'action' => 'calculer'];
        $this->post("/equipe/commandes/$id/modifier", $form)->assertOk()
            ->assertSee('Nouveau total (rien n’est encore enregistré)')->assertSee('name="expected_total" value="9000"', false);
        $this->assertSame(6000, (int) $this->order($id)->total);
    }

    public function test_the_reminder_goes_once_to_the_shop_without_customer_details(): void
    {
        Mail::fake();
        config(['mail.default' => 'smtp', 'app.url' => 'https://boutique.example.test']);
        app(OrderAlertEmail::class)->set($this->owner->id, 'commandes@example.test');
        [$soon, $later, $paid, $confirmed] = [$this->makeOrder(), $this->makeOrder(), $this->makeOrder(), $this->makeOrder()];
        DB::table('orders')->whereIn('id', [$soon, $paid, $confirmed])->update(['expires_at' => now()->addHours(11)]);
        DB::table('orders')->where('id', $paid)->update(['amount_paid' => 100]);
        DB::table('orders')->where('id', $confirmed)->update(['status' => 'confirmed']);

        $this->assertSame(['sent' => 1, 'failed' => 0], app(ExpiryReminder::class)->handle());
        $this->assertSame(['sent' => 0, 'failed' => 0], app(ExpiryReminder::class)->handle());

        Mail::assertSentCount(1);
        Mail::assertSent(ShopMail::class, function (ShopMail $mail) use ($soon) {
            $text = $mail->render();

            return $mail->hasTo('commandes@example.test') && str_contains($text, $this->order($soon)->number)
                && str_contains($text, "https://boutique.example.test/equipe/commandes/$soon")
                && ! str_contains($text, 'Essai') && ! str_contains($text, '000 000') && ! str_contains($text, 'Quartier');
        });
        $this->assertNull($this->order($later)->reminded_at);
        $this->artisan('orders:remind')->assertSuccessful();
    }

    public function test_a_reminder_that_could_not_leave_is_tried_again(): void
    {
        config(['mail.default' => 'smtp']);
        app(OrderAlertEmail::class)->set($this->owner->id, 'commandes@example.test');
        $id = $this->makeOrder();
        DB::table('orders')->where('id', $id)->update(['expires_at' => now()->addHours(3)]);

        config(['mail.default' => 'log']); // aucun envoi réel : rien n'est marqué
        $this->assertSame(['sent' => 0, 'failed' => 0], app(ExpiryReminder::class)->handle());
        $this->assertNull($this->order($id)->reminded_at);

        config(['mail.default' => 'smtp']);
        Mail::shouldReceive('to')->once()->andThrow(new RuntimeException('serveur injoignable'));
        $this->assertSame(['sent' => 0, 'failed' => 1], app(ExpiryReminder::class)->handle());
        $this->assertNull($this->order($id)->reminded_at);
    }

    public function test_the_news_signal_gives_numbers_only_and_does_not_keep_a_forgotten_screen_signed_in(): void
    {
        $id = $this->makeOrder();
        $this->getJson('/equipe/commandes/nouvelles')->assertUnauthorized();
        $this->signInAs($this->staffUser('courier'));
        $this->getJson('/equipe/commandes/nouvelles')->assertForbidden();

        $this->signInAs($this->staffUser('preparer'));
        $this->getJson('/equipe/commandes/nouvelles')->assertOk()->assertExactJson(['latest' => $id, 'pending' => 1]);
        $this->get('/equipe')->assertSee('data-derniere="'.$id.'"', false);

        $this->travel(110)->minutes();
        $this->getJson('/equipe/commandes/nouvelles')->assertOk();
        $this->travel(15)->minutes();
        $this->getJson('/equipe/commandes/nouvelles')->assertUnauthorized();
    }

    private function stock(int $variant): int
    {
        return (int) DB::table('product_variants')->where('id', $variant)->value('stock');
    }

    /**
     * La saisie de l'écran de modification, reprise de la commande telle qu'elle est.
     *
     * @param  array<int, int>  $lines
     * @return array<string, mixed>
     */
    private function input(int $id, array $lines, array $changes = []): array
    {
        $o = $this->order($id);

        return array_merge([
            'version' => UpdateOrder::version($o), 'lines' => $lines, 'reason' => 'Demande du client inventée', 'customer_agreed' => '1',
            'fulfillment_method' => $o->fulfillment_method, 'delivery_zone_id' => $o->delivery_zone_id, 'pickup_location_id' => $o->pickup_location_id,
            'city' => 'Yaoundé', 'neighborhood' => $o->neighborhood, 'landmark' => $o->landmark,
            'contact' => $o->contact, 'first_name' => $o->first_name, 'last_name' => $o->last_name,
            'whatsapp_phone' => $o->whatsapp_phone, 'secondary_phone' => $o->secondary_phone, 'note' => $o->note, 'payment_choice' => $o->payment_choice,
        ], $changes);
    }

    /** Applique comme l'écran : calcul d'abord, puis enregistrement avec le total vu. */
    private function modify(int $id, array $lines, array $changes = []): array
    {
        $service = app(UpdateOrder::class);
        $input = $this->input($id, $lines, $changes);
        $total = $service->handle($this->owner->id, $id, $input, preview: true)['after']['total'];

        return $service->handle($this->owner->id, $id, $input + ['expected_total' => $total]);
    }
}
