<?php

namespace Tests\Feature;

use App\Domain\Orders\CancelOrder;
use App\Domain\Orders\ExpireOrders;
use App\Domain\Orders\OrderExport;
use App\Domain\Orders\OrderMessage;
use App\Domain\Orders\OrderPdf;
use App\Domain\Settings\OrderAlertEmail;
use App\Mail\ShopMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Support\ActsAsStaff;
use Tests\Support\UsesDemoCatalog;
use Tests\TestCase;

/** E-mail des nouvelles commandes et relevé en PDF. Toutes les données sont inventées. */
class OrderEmailAndExportTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase, UsesDemoCatalog;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seedDemoCatalog();
        config(['mail.default' => 'smtp']);
    }

    public function test_a_new_order_is_emailed_once_to_the_saved_address(): void
    {
        Mail::fake();
        config(['app.url' => 'https://boutique.example.test']);
        $this->saveAddress();
        $input = $this->order(['note' => 'Appelez avant & merci']);

        $this->withHeader('Host', 'faux-site.example.test')->postJson('/commande', $input)->assertOk();
        $this->postJson('/commande', $input)->assertOk(); // double envoi : pas de second e-mail

        $order = DB::table('orders')->sole();
        Mail::assertSentCount(1);
        Mail::assertSent(ShopMail::class, function (ShopMail $mail) use ($order) {
            $text = $mail->render();

            return $mail->hasTo('commandes@example.test') && str_contains($mail->titre, $order->number)
                && str_contains($text, 'sans compte') && str_contains($text, '12 × Poivre')
                && str_contains($text, 'Appelez avant & merci')
                && str_contains($text, "https://boutique.example.test/equipe/commandes/$order->id")
                && ! str_contains($text, 'faux-site') && ! str_contains($text, '000 000 001'); // ni second numéro
        });
    }

    public function test_nothing_is_sent_without_an_address_or_without_a_real_mail_server(): void
    {
        Mail::fake();
        $this->postJson('/commande', $this->order())->assertOk();

        $this->saveAddress();
        config(['mail.default' => 'log']);
        $this->postJson('/commande', $this->order())->assertOk();

        Mail::assertNothingSent();
    }

    public function test_a_mail_failure_never_loses_the_order(): void
    {
        $this->saveAddress();
        Mail::shouldReceive('to')->once()->andThrow(new RuntimeException('serveur injoignable'));

        $this->postJson('/commande', $this->order())->assertOk()->assertJsonStructure(['redirect']);

        $this->assertSame(1, DB::table('orders')->count());
    }

    public function test_the_owner_sets_the_address_and_sends_a_trial_only_to_it(): void
    {
        Mail::fake();
        $this->signInAs($this->staffUser('owner'));

        $this->put('/equipe/reglages/email', ['email' => 'commandes@example.test'])->assertSessionHasErrors(['confirm_email']);
        $this->put('/equipe/reglages/email', ['email' => 'pas-une-adresse', 'confirm_email' => '1'])->assertSessionHasErrors(['email']);
        $this->put('/equipe/reglages/email', ['email' => "a@example.test\r\nBcc: b@example.test", 'confirm_email' => '1'])->assertSessionHasErrors(['email']);
        $this->post('/equipe/reglages/email/essai')->assertSessionHasErrors(['email' => 'Enregistrez d’abord une adresse.']);

        $this->put('/equipe/reglages/email', ['email' => ' commandes@example.test ', 'confirm_email' => '1'])->assertSessionHas('succes');
        $this->assertSame('commandes@example.test', OrderAlertEmail::current());
        $this->post('/equipe/reglages/email/essai', ['email' => 'quelquun@example.test'])->assertSessionHas('succes');
        Mail::assertSent(ShopMail::class, fn (ShopMail $m) => $m->hasTo('commandes@example.test') && ! $m->hasTo('quelquun@example.test'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'order_alert_email_changed']);

        config(['mail.default' => 'log']);
        $this->get('/equipe/reglages')->assertSee('rien n’arrivera dans votre boîte')->assertDontSee('e-mail d’essai</button>', false);
    }

    public function test_only_the_owner_changes_the_address(): void
    {
        foreach (['manager', 'preparer', 'courier'] as $role) {
            $this->signInAs($this->staffUser($role));
            $this->put('/equipe/reglages/email', ['email' => 'intrus@example.test', 'confirm_email' => '1'])->assertForbidden();
            $this->post('/equipe/reglages/email/essai')->assertForbidden();
        }
        $this->assertNull(OrderAlertEmail::current());
    }

    public function test_the_download_is_a_private_pdf_and_is_logged(): void
    {
        $this->postJson('/commande', $this->order())->assertOk();
        $this->flushSession();
        $this->signInAs($this->staffUser('manager'));

        $this->get('/equipe/commandes')->assertSee('/equipe/commandes/telecharger', false)->assertSee('Télécharger en PDF');
        $response = $this->get('/equipe/commandes/telecharger?periode=30')->assertOk()->assertDownload();

        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('.pdf', $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertStringStartsWith('%PDF-', $response->getContent());
        // Fabriquer le PDF ne pose aucune limite de durée là où il n'y en avait pas.
        $this->assertSame('0', ini_get('max_execution_time'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'orders_exported']);
    }

    public function test_the_report_has_a_header_the_orders_their_dates_and_totals_in_french(): void
    {
        $this->travelTo('2026-12-01 10:15:00'); // UTC : 11:15 au Cameroun
        $this->postJson('/commande', $this->order(['first_name' => '<img src="http://example.test/x.png">', 'note' => 'Appelez avant & merci']))->assertOk();
        $number = DB::table('orders')->value('number');
        app(CancelOrder::class)->handle($this->staffUser('owner')->id, DB::table('orders')->value('id'), 'Demande du client');
        $this->postJson('/commande', $this->order())->assertOk();

        app()->setLocale('en'); // le document reste en français
        $export = app(OrderExport::class);
        $html = OrderMessage::inFrench(fn () => OrderPdf::html($export->report() + ['period' => 'Toutes les commandes']));
        app()->setLocale('fr');

        foreach (['data:image/jpeg;base64,', 'Relevé des commandes', 'Toutes les commandes', 'Mardi 1er décembre 2026 · 2 commandes', $number,
            'passée le 01/12/2026 à 11:15', 'Annulée le 01/12/2026 à 11:15', 'Motif d’annulation : Demande du client', 'En attente de confirmation',
            'à confirmer avant le 03/12/2026 à 11:15', 'Poivre', 'Appelez avant &amp; merci', 'dont 1 annulée'] as $expected) {
            $this->assertStringContainsString($expected, $html);
        }
        // Ce qu’un client tape reste du texte : le relevé ne charge rien.
        $this->assertStringNotContainsString('<img src="http', $html);
        $this->assertStringContainsString('&lt;img src=', $html);
        // La commande annulée ne compte ni dans le montant, ni dans le reste à encaisser.
        $this->assertSame(['count' => 2, 'cancelled' => 1, 'amount' => 25000, 'paid' => 0, 'due' => 25000, 'refund' => 0], $export->report()['totals']);
    }

    public function test_the_period_and_the_dates_leave_other_orders_out(): void
    {
        $this->travelTo('2026-12-01 10:00:00');
        $this->postJson('/commande', $this->order())->assertOk();
        // 23:30 UTC le 14 octobre : déjà le 15 octobre au Cameroun.
        DB::table('orders')->update(['created_at' => '2026-10-14 23:30:00']);
        $export = app(OrderExport::class);
        $count = function (string $period, ?string $first = null, ?string $last = null) use ($export) {
            ['from' => $from, 'to' => $to] = $export->bounds($period, $first, $last);

            return $export->count($from, $to);
        };

        $this->assertSame([0, 1, 1], [$count('30'), $count('90'), $count('tout')]);
        $this->assertSame(1, $count('30', '2026-10-15', '2026-10-15'));
        $this->assertSame(0, $count('tout', '2026-10-14', '2026-10-14'));
        $this->assertSame(0, $count('tout', '2026-10-16'));
        $this->assertSame(1, $count('tout', null, '2026-10-15'));
        $this->assertSame('Du 01/10/2026 au 31/10/2026', $export->bounds('tout', '2026-10-01', '2026-10-31')['label']);
    }

    public function test_wrong_dates_and_too_many_orders_are_refused_without_a_file(): void
    {
        $this->postJson('/commande', $this->order())->assertOk();
        $this->flushSession();
        $this->signInAs($this->staffUser('owner'));

        $this->get('/equipe/commandes/telecharger?du=hier')->assertRedirect('/equipe/commandes')->assertSessionHasErrors(['du']);
        $this->get('/equipe/commandes/telecharger?du=2026-12-02&au=2026-12-01')->assertSessionHasErrors(['au']);
        $this->get('/equipe/commandes/telecharger?au=2026-13-40')->assertSessionHasErrors(['au']);

        $model = (array) DB::table('orders')->first();
        unset($model['id']);
        foreach (array_chunk(range(1, OrderExport::MAX_ORDERS), 50) as $chunk) {
            DB::table('orders')->insert(array_map(fn (int $i) => ['number' => "ESSAI-$i", 'request_id' => "essai-$i"] + $model, $chunk));
        }
        $this->get('/equipe/commandes/telecharger')->assertRedirect('/equipe/commandes')->assertSessionHasErrors(['du']);

        $this->assertDatabaseMissing('audit_logs', ['action' => 'orders_exported']);
    }

    public function test_the_report_gives_the_cancellation_reason(): void
    {
        $this->postJson('/commande', $this->order())->assertOk();
        $this->postJson('/commande', $this->order())->assertOk();
        [$first, $second] = DB::table('orders')->orderBy('id')->pluck('id')->all();
        app(CancelOrder::class)->handle($this->staffUser('owner')->id, $first, 'Demande du client');
        DB::table('orders')->where('id', $second)->update(['expires_at' => now()->subMinute()]);
        app(ExpireOrders::class)->expire($second);

        $reasons = array_column(app(OrderExport::class)->report()['orders'], 'cancelReason');

        $this->assertSame(['Demande du client', 'Expirée sans confirmation'], $reasons);
    }

    public function test_preparers_couriers_and_visitors_cannot_download(): void
    {
        $this->get('/equipe/commandes/telecharger')->assertRedirect('/equipe/connexion');
        foreach (['preparer', 'courier'] as $role) {
            $this->signInAs($this->staffUser($role));
            $this->get('/equipe/commandes')->assertDontSee('/equipe/commandes/telecharger', false);
            $this->get('/equipe/commandes/telecharger')->assertForbidden();
        }
        $this->assertDatabaseMissing('audit_logs', ['action' => 'orders_exported']);
    }

    private function saveAddress(): void
    {
        app(OrderAlertEmail::class)->set($this->staffUser('owner')->id, 'commandes@example.test');
    }

    /** @return array<string, mixed> */
    private function order(array $changes = []): array
    {
        return $changes + [
            'request_id' => (string) Str::uuid(),
            'items' => [['p' => 'poivre-de-penja', 'v' => $this->variantId('poivre-de-penja', '100 g'), 'q' => 12]],
            'fulfillment_method' => 'delivery', 'delivery_zone_id' => $this->zoneId('A'), 'expected_total' => 25000,
            'contact' => 'essai@example.test', 'first_name' => 'Prénom', 'last_name' => 'Inventé',
            'whatsapp_phone' => '+000 000 000 000', 'secondary_phone' => '+000 000 001', 'city' => 'Yaoundé',
            'neighborhood' => 'Quartier inventé', 'landmark' => 'Repère inventé', 'payment_choice' => 'on_delivery',
        ];
    }
}
