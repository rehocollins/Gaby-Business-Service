<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Aperçu du panier et de la livraison. Poivre 100 g (variante 1) : 2 500 FCFA,
 * 2 000 dès 12 unités, 60 en stock. Zone 1 : 1 000 FCFA, gratuite dès 50 000.
 */
class PreviewCheckoutTest extends TestCase
{
    private int $queries = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        DB::listen(fn () => $this->queries++);
    }

    protected function tearDown(): void
    {
        // L'aperçu ne doit jamais lire ni écrire en base.
        $this->assertSame(0, $this->queries);
        parent::tearDown();
    }

    public function test_pages_render_with_unchecked_consents_and_a_locked_city(): void
    {
        $this->get('/panier')->assertOk()->assertSee('Votre panier est vide');
        $html = $this->get('/commande')->assertOk()->assertSee('APERÇU')->assertSee('Zone A (exemple)')->getContent();

        foreach (['offres_email', 'offres_whatsapp', 'sauvegarder'] as $box) {
            preg_match('/<input type="checkbox" name="'.$box.'"[^>]*>/', $html, $m);
            $this->assertNotEmpty($m, $box);
            $this->assertStringNotContainsString('checked', $m[0], $box);
        }
        $this->assertMatchesRegularExpression('/name="city"[^>]*value="Yaoundé"[^>]*readonly/', $html);
    }

    public function test_the_server_applies_wholesale_prices_and_ignores_prices_sent_by_the_browser(): void
    {
        $this->quote([$this->item(q: 11)])->assertJson(['valid' => true, 'total_amount' => 27500, 'savings' => null]);
        $this->quote([['p' => 'poivre-de-penja', 'v' => 1, 'q' => 12, 'price' => 1, 'total' => 1]])
            ->assertJson(['total_amount' => 24000, 'count' => 12]);
    }

    public function test_variants_do_not_add_up_for_wholesale_but_repeated_lines_do(): void
    {
        // 6 + 6 unités de variantes différentes : pas de prix de gros sur la première (seuil 12).
        $this->quote([$this->item(v: 1, q: 6), $this->item(v: 2, q: 5)])->assertJson(['total_amount' => 15000 + 27500]);
        $this->quote([$this->item(q: 6), $this->item(q: 6)])->assertJson(['total_amount' => 24000]);
    }

    public function test_delivery_fees_free_threshold_and_pickup(): void
    {
        $one = [$this->item(q: 1)];

        $this->quote($one)->assertJson(['delivery_chosen' => false, 'delivery' => 'Choisissez une zone', 'total_amount' => 2500]);
        $this->quote($one, ['fulfillment_method' => 'delivery', 'delivery_zone_id' => 1])->assertJson(['total_amount' => 3500]);
        $this->quote([$this->item(q: 25)], ['fulfillment_method' => 'delivery', 'delivery_zone_id' => 1])
            ->assertJson(['delivery' => 'GRATUIT', 'total_amount' => 50000]);
        $this->quote($one, ['fulfillment_method' => 'pickup', 'pickup_location_id' => 1])
            ->assertJson(['delivery_chosen' => true, 'total_amount' => 2500]);
        $this->quote($one, ['fulfillment_method' => 'delivery', 'delivery_zone_id' => 99])->assertJson(['delivery_chosen' => false]);
    }

    public function test_problem_lines_are_reported_and_never_silently_changed(): void
    {
        $response = $this->quote([$this->item(q: 61), $this->item(v: 3, q: 1), ['p' => 'inconnu', 'v' => 1, 'q' => 1]]);

        $response->assertJson(['valid' => false, 'total_amount' => 0]);
        $this->assertSame([61, 1, 1], array_column($response->json('lines'), 'q'));
        $this->assertStringContainsString('Seulement 60', $response->json('lines.0.problem'));
        $this->assertStringContainsString('Rupture', $response->json('lines.1.problem'));
        $this->assertStringContainsString('plus disponible', $response->json('lines.2.problem'));
    }

    public function test_malformed_carts_are_refused(): void
    {
        foreach ([[], [$this->item(q: 0)], [$this->item(q: -1)], [$this->item(q: 1001)], [['p' => 'x']], array_fill(0, 51, $this->item())] as $items) {
            $this->quote($items)->assertStatus(422);
        }
    }

    public function test_a_valid_delivery_shows_the_whatsapp_message_without_creating_anything(): void
    {
        $response = $this->postJson('/commande/apercu', $this->order());

        $response->assertOk();
        $message = $response->json('message');
        $this->assertStringContainsString('12 × Poivre de Penja (exemple) 100 g', $message);
        $this->assertStringContainsString('Livraison à domicile (Yaoundé — Zone A (exemple), Quartier inventé)', $message);
        $this->assertStringContainsString('Paiement : à la livraison', $message);
        $this->assertStringContainsString('APERÇU', $message);
        // Ni adresse de facturation ni second numéro dans le message.
        $this->assertStringNotContainsString('000 000 001', $message);
    }

    public function test_pickup_needs_no_address(): void
    {
        $input = array_merge($this->order(), [
            'fulfillment_method' => 'pickup', 'pickup_location_id' => 1, 'expected_total' => 24000,
            'city' => null, 'neighborhood' => null, 'landmark' => null, 'delivery_zone_id' => null,
        ]);

        $this->postJson('/commande/apercu', $input)->assertOk()->assertSee('Retrait en boutique', false);
    }

    public function test_missing_and_invalid_fields_are_reported_in_french(): void
    {
        $response = $this->postJson('/commande/apercu', ['items' => [$this->item()], 'fulfillment_method' => 'delivery', 'expected_total' => 0]);

        $response->assertStatus(422)->assertJsonValidationErrors([
            'contact', 'first_name', 'last_name', 'whatsapp_phone', 'city', 'neighborhood', 'landmark', 'delivery_zone_id', 'payment_choice',
        ]);
        $this->assertSame('Ce champ est obligatoire.', $response->json('errors.first_name.0'));

        $this->postJson('/commande/apercu', array_merge($this->order(), ['city' => 'Douala']))
            ->assertJsonValidationErrors(['city' => 'La livraison est assurée à Yaoundé uniquement.']);
        $this->postJson('/commande/apercu', array_merge($this->order(), ['contact' => 'abc']))
            ->assertJsonValidationErrors(['contact' => 'Indiquez un numéro de téléphone ou une adresse e-mail valide.']);
        $this->postJson('/commande/apercu', array_merge($this->order(), ['whatsapp_phone' => '12']))
            ->assertJsonValidationErrors(['whatsapp_phone']);
    }

    public function test_a_different_billing_address_must_be_complete(): void
    {
        $this->postJson('/commande/apercu', array_merge($this->order(), ['billing_address' => ['country' => 'France']]))
            ->assertJsonValidationErrors(['billing_address.first_name', 'billing_address.address', 'billing_address.city']);
    }

    public function test_a_changed_total_or_unavailable_choice_is_refused(): void
    {
        $this->postJson('/commande/apercu', array_merge($this->order(), ['expected_total' => 1]))
            ->assertStatus(422)->assertJsonValidationErrors(['items']);
        $this->postJson('/commande/apercu', array_merge($this->order(), ['delivery_zone_id' => 99]))
            ->assertStatus(422)->assertJsonValidationErrors(['delivery_zone_id']);
    }

    public function test_everything_is_hidden_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->get('/panier')->assertNotFound();
        $this->get('/commande')->assertNotFound();
        // Sans jeton CSRF, l'envoi est refusé d'emblée.
        $this->postJson('/panier/devis', ['items' => [$this->item()]])->assertStatus(419);

        // Même avec un jeton valide, l'aperçu reste introuvable.
        $this->withSession(['_token' => 'jeton-essai'])->withHeader('X-CSRF-TOKEN', 'jeton-essai');
        $this->postJson('/panier/devis', ['items' => [$this->item()]])->assertNotFound();
        $this->postJson('/commande/apercu', $this->order())->assertNotFound();
    }

    /** @return array{p: string, v: int, q: int} */
    private function item(int $v = 1, int $q = 1): array
    {
        return ['p' => 'poivre-de-penja', 'v' => $v, 'q' => $q];
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  array<string, mixed>  $extra
     */
    private function quote(array $items, array $extra = []): TestResponse
    {
        return $this->postJson('/panier/devis', ['items' => $items] + $extra);
    }

    /** @return array<string, mixed> données entièrement inventées */
    private function order(): array
    {
        return [
            'items' => [$this->item(q: 12)], 'fulfillment_method' => 'delivery', 'delivery_zone_id' => 1, 'expected_total' => 25000,
            'contact' => 'essai@example.test', 'first_name' => 'Prénom', 'last_name' => 'Inventé',
            'whatsapp_phone' => '+000 000 000 000', 'secondary_phone' => '+000 000 001', 'city' => 'Yaoundé',
            'neighborhood' => 'Quartier inventé', 'landmark' => 'Repère inventé', 'payment_choice' => 'on_delivery',
        ];
    }
}
