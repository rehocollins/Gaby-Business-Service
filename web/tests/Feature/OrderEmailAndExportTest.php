<?php

namespace Tests\Feature;

use App\Domain\Orders\CancelOrder;
use App\Domain\Orders\ExpireOrders;
use App\Domain\Orders\OrderExport;
use App\Domain\Settings\OrderAlertEmail;
use App\Mail\ShopMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\ActsAsStaff;
use Tests\Support\UsesDemoCatalog;
use Tests\TestCase;

/** E-mail des nouvelles commandes et copie en fichier. Toutes les données sont inventées. */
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

    public function test_the_download_holds_every_order_and_is_logged(): void
    {
        $this->postJson('/commande', $this->order(['first_name' => '=HYPERLINK("http://example.test")', 'note' => 'Ligne 1 ; "citée"']))->assertOk();
        $number = DB::table('orders')->value('number');
        $this->flushSession();
        $this->signInAs($this->staffUser('manager'));

        $this->get('/equipe/commandes')->assertSee('/equipe/commandes/telecharger', false);
        $response = $this->get('/equipe/commandes/telecharger?periode=30')->assertOk()->assertDownload();
        $csv = $response->streamedContent();

        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $lines = array_map(fn (string $l) => str_getcsv($l, ';', '"', ''), preg_split('/\r?\n/', trim(substr($csv, 3))));
        $this->assertSame(OrderExport::HEADINGS, $lines[0]);
        $row = array_combine($lines[0], $lines[1]);
        $this->assertSame([$number, 'En attente de confirmation', 'sans compte', '25000', '25000', 'Ligne 1 ; "citée"'],
            [$row['Numéro'], $row['État'], $row['Compte client'], $row['Total (FCFA)'], $row['Solde (FCFA)'], $row['Note']]);
        $this->assertSame('\'=HYPERLINK("http://example.test")', $row['Prénom']);
        $this->assertStringContainsString('12 × Poivre', $row['Articles']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'orders_exported']);
    }

    public function test_the_period_leaves_older_orders_out(): void
    {
        $this->postJson('/commande', $this->order())->assertOk();
        DB::table('orders')->update(['created_at' => now()->subDays(45)]);

        $this->assertCount(0, iterator_to_array(app(OrderExport::class)->rows(30), false));
        $this->assertCount(1, iterator_to_array(app(OrderExport::class)->rows(90), false));
        $this->assertCount(1, iterator_to_array(app(OrderExport::class)->rows(null), false));
    }

    public function test_the_download_gives_the_written_cancellation_reason(): void
    {
        $this->postJson('/commande', $this->order())->assertOk();
        $this->postJson('/commande', $this->order())->assertOk();
        [$first, $second] = DB::table('orders')->orderBy('id')->pluck('id')->all();
        app(CancelOrder::class)->handle($this->staffUser('owner')->id, $first, 'Demande du client');
        DB::table('orders')->where('id', $second)->update(['expires_at' => now()->subMinute()]);
        app(ExpireOrders::class)->expire($second);

        $reasons = array_column(iterator_to_array(app(OrderExport::class)->rows(null), false), array_search('Motif d’annulation', OrderExport::HEADINGS, true));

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

    #[DataProvider('cells')]
    public function test_text_that_a_spreadsheet_would_run_is_kept_as_text(string $typed, string $written): void
    {
        $this->assertSame($written, OrderExport::safeCell($typed));
    }

    public static function cells(): array
    {
        return [
            ['=1+1', "'=1+1"], ['+237 600 000 000', "'+237 600 000 000"], ['-2', "'-2"], ['@SUM(A1)', "'@SUM(A1)"],
            ['  =1+1', "'  =1+1"], ["\t=1", "'\t=1"], ['Awa', 'Awa'], ['600 00 00 00', '600 00 00 00'], ['a=b', 'a=b'],
        ];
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
