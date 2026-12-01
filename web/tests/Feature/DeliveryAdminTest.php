<?php

namespace Tests\Feature;

use App\Domain\Auth\Identity;
use App\Domain\Delivery\ManageDelivery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Support\ActsAsStaff;
use Tests\Support\UsesDemoCatalog;
use Tests\TestCase;

/** Zones et points de retrait : qui peut les changer, et ce que le client voit ensuite. */
class DeliveryAdminTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase, UsesDemoCatalog;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seedDemoCatalog();
    }

    public function test_the_owner_adds_a_zone_that_customers_see_with_its_price(): void
    {
        $this->signInAs($this->staffUser('owner'));

        $this->post('/equipe/livraison/zones', $this->zone(['fee' => '1 250', 'free_above' => '30 000']))->assertSessionHas('succes');

        $saved = DB::table('delivery_zones')->where('name', 'Zone inventée')->sole();
        $this->assertSame([1250, 30000, 1], [(int) $saved->fee, (int) $saved->free_above, (int) $saved->active]);
        $this->get('/commande')->assertSee('Zone inventée')->assertSee('Quartier un, quartier deux');
        $this->assertDatabaseHas('audit_logs', ['action' => 'delivery_zone_saved', 'subject_id' => $saved->id]);
    }

    public function test_hiding_a_zone_removes_it_from_the_shop_and_refuses_new_orders_to_it(): void
    {
        $id = $this->zoneId('A');
        $name = DB::table('delivery_zones')->where('id', $id)->value('name');
        $this->signInAs($this->staffUser('manager'));

        $this->put("/equipe/livraison/zones/$id", $this->zone(['name' => $name, 'active' => null]))->assertSessionHas('succes');

        $this->get('/equipe/livraison')->assertOk()->assertSee('masquée');
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->get('/commande')->assertDontSee($name);
        $this->postJson('/panier/devis', ['items' => [['p' => 'poivre-de-penja', 'v' => $this->variantId('poivre-de-penja', '100 g'), 'q' => 1]], 'fulfillment_method' => 'delivery', 'delivery_zone_id' => $id])
            ->assertOk()->assertJson(['delivery_chosen' => false]);
    }

    public function test_the_trial_data_warning_disappears_once_no_active_zone_is_an_example(): void
    {
        $this->get('/commande')->assertSee('données d’essai');

        DB::table('delivery_zones')->update(['name' => DB::raw("CONCAT('Zone réelle ', id)")]);

        $this->get('/commande')->assertDontSee('données d’essai')->assertSee('Les délais sont indicatifs');
    }

    public function test_wrong_values_are_refused_and_nothing_changes(): void
    {
        $this->signInAs($this->staffUser('owner'));
        $before = DB::table('delivery_zones')->orderBy('id')->get()->toJson();
        $id = $this->zoneId('A');

        $this->post('/equipe/livraison/zones', $this->zone(['name' => '', 'neighborhoods' => '']))->assertSessionHasErrors(['name', 'neighborhoods']);
        foreach (['abc', '-5', '', '99999999'] as $fee) {
            $this->put("/equipe/livraison/zones/$id", $this->zone(['fee' => $fee]))->assertSessionHasErrors(['fee']);
        }
        $this->put("/equipe/livraison/zones/$id", $this->zone(['free_above' => '0']))->assertSessionHasErrors(['free_above']);
        $other = DB::table('delivery_zones')->where('id', $this->zoneId('B'))->value('name');
        $this->put("/equipe/livraison/zones/$id", $this->zone(['name' => $other]))->assertSessionHasErrors(['name']);
        $this->put('/equipe/livraison/zones/999999', $this->zone())->assertNotFound();
        $this->post('/equipe/livraison/retraits', ['name' => 'Point', 'address' => ''])->assertSessionHasErrors(['address']);

        $this->assertSame($before, DB::table('delivery_zones')->orderBy('id')->get()->toJson());
    }

    public function test_pickup_points_can_be_added_edited_and_hidden(): void
    {
        $this->signInAs($this->staffUser('owner'));
        $this->post('/equipe/livraison/retraits', ['name' => 'Point inventé', 'address' => 'Adresse inventée', 'active' => '1'])->assertSessionHas('succes');
        $id = (int) DB::table('pickup_locations')->where('name', 'Point inventé')->value('id');
        $this->get('/commande')->assertSee('Point inventé');

        $this->put("/equipe/livraison/retraits/$id", ['name' => 'Point inventé', 'address' => 'Autre adresse'])->assertSessionHas('succes');

        $this->assertSame(['Autre adresse', 0, null], array_values((array) DB::table('pickup_locations')->where('id', $id)->first(['address', 'active', 'preparation_delay'])));
        $this->get('/commande')->assertDontSee('Point inventé');
    }

    public function test_html_typed_in_a_zone_is_shown_as_text(): void
    {
        $this->signInAs($this->staffUser('owner'));
        $this->post('/equipe/livraison/zones', $this->zone(['neighborhoods' => '<script>alert(1)</script>']))->assertSessionHas('succes');

        $this->get('/commande')->assertDontSee('<script>alert(1)</script>', false);
        $this->get('/equipe/livraison')->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_only_the_owner_and_the_manager_can_change_delivery(): void
    {
        $count = DB::table('delivery_zones')->count();
        $this->post('/equipe/livraison/zones', $this->zone())->assertRedirect('/equipe/connexion');

        foreach (['preparer', 'courier'] as $role) {
            $this->signInAs($this->staffUser($role));
            $this->get('/equipe')->assertDontSee('/equipe/livraison', false);
            $this->get('/equipe/livraison')->assertForbidden();
            $this->post('/equipe/livraison/zones', $this->zone())->assertForbidden();
        }
        $this->signInAs($this->staffUser('owner'), Identity::GOOGLE);
        $this->post('/equipe/livraison/zones', $this->zone())->assertForbidden();

        $this->assertSame($count, DB::table('delivery_zones')->count());
    }

    public function test_the_service_itself_checks_the_role_and_the_values(): void
    {
        $this->expectException(ValidationException::class);

        app(ManageDelivery::class)->saveZone($this->staffUser('owner')->id, null, ['name' => 'Z', 'neighborhoods' => 'q', 'fee' => -1]);
    }

    /** @return array<string, mixed> */
    private function zone(array $changes = []): array
    {
        return $changes + ['name' => 'Zone inventée', 'neighborhoods' => 'Quartier un, quartier deux', 'fee' => '1000', 'free_above' => '', 'delay_text' => '24 h', 'position' => '5', 'active' => '1'];
    }
}
