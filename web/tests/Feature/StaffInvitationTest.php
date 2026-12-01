<?php

namespace Tests\Feature;

use App\Domain\Auth\Identity;
use App\Domain\Auth\IdentityVerifier;
use App\Domain\Staff\ManageStaff;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\ActsAsStaff;
use Tests\TestCase;

/** Ajouter une personne à l'équipe par son e-mail. Toutes les adresses sont inventées. */
class StaffInvitationTest extends TestCase
{
    use ActsAsStaff, RefreshDatabase;

    private const EMAIL = 'invitee@example.test';

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['services.firebase.project_id' => 'demo-gaby', 'services.firebase.web' => [
            'apiKey' => 'cle-essai', 'authDomain' => 'demo-gaby.firebaseapp.com',
            'projectId' => 'demo-gaby', 'appId' => '1:0:web:essai',
        ]]);
        $this->owner = $this->staffUser('owner');
    }

    public function test_the_owner_gets_a_link_once_and_only_its_fingerprint_is_kept(): void
    {
        $this->signInAs($this->owner);
        $this->put('/equipe/reglages/annonce', ['announcement' => '']); // une page de départ pour le retour

        $this->post('/equipe/reglages/equipe', $this->form(['staff_email' => ' Invitee@Example.TEST ']))
            ->assertRedirect(route('staff.settings').'#equipe')->assertSessionHas('invitation');
        $url = session('invitation')['url'];
        $token = basename($url);

        $this->assertDatabaseHas('staff_invitations', ['email' => self::EMAIL, 'role' => 'manager', 'token_hash' => hash('sha256', $token), 'invited_by' => $this->owner->id]);
        $this->assertDatabaseMissing('staff_invitations', ['token_hash' => $token]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'staff_invited', 'user_id' => $this->owner->id]);
        $this->get('/equipe/reglages')->assertSee($token)->assertSee('Envoyer par e-mail')->assertSee('mailto:invitee%40example.test', false)->assertSee(self::EMAIL);
        $this->get('/equipe/reglages')->assertDontSee($token)->assertSee('Invitations en attente');
    }

    public function test_the_invited_person_gets_the_chosen_rights_once_the_address_is_proven(): void
    {
        $token = $this->invite('manager');

        $this->get("/equipe/invitation/$token")->assertOk()->assertSee('Créer mon mot de passe')->assertSee('data-invitation="'.$token.'"', false)
            ->assertHeader('Cache-Control', 'no-store, private')->assertHeader('Referrer-Policy', 'no-referrer');

        $this->signIn($this->identity(verified: false), $token)->assertForbidden()->assertJson(['reason' => 'email_not_verified']);
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('staff_invitations', 1);

        $this->signIn($this->identity(email: 'INVITEE@example.test'), $token)->assertOk()->assertJson(['redirect' => route('staff.home')]);

        $this->assertDatabaseHas('users', ['firebase_uid' => 'uid-invitee', 'role' => 'manager', 'name' => 'Personne Inventée', 'email' => self::EMAIL]);
        $this->assertDatabaseCount('staff_invitations', 0);
        $this->assertDatabaseHas('audit_logs', ['action' => 'staff_invitation_accepted']);
        $this->app['auth']->forgetGuards();
        $this->get('/equipe/produits')->assertOk();
        $this->get('/equipe/reglages')->assertForbidden();
    }

    public function test_nothing_is_given_without_the_link_or_to_another_address(): void
    {
        $token = $this->invite();

        // Une adresse confirmée ne suffit pas sans le lien.
        $this->signIn($this->identity())->assertForbidden()->assertJson(['reason' => 'not_staff']);
        $this->signIn($this->identity(email: 'autre@example.test'), $token)->assertForbidden()->assertJson(['reason' => 'invitation_email']);
        $this->signIn($this->identity(), str_repeat('a', 40))->assertForbidden()->assertJson(['reason' => 'invitation_invalid']);
        // Avec Google, on reste client, même avec le lien.
        $this->signIn(new Identity('uid-google', Identity::GOOGLE, now()->timestamp, self::EMAIL, 'Cliente', true), $token)->assertOk();

        $this->assertSame(1, DB::table('users')->where('role', '!=', 'customer')->count());
        $this->assertDatabaseCount('staff_invitations', 1);
    }

    public function test_an_old_cancelled_replaced_or_used_link_is_refused(): void
    {
        $first = $this->invite();
        $second = $this->invite(); // remplace la première
        $this->assertDatabaseCount('staff_invitations', 1);
        $this->assertRefusedLink($first);

        $this->travel(ManageStaff::VALID_DAYS)->days();
        $this->travel(1)->minutes();
        $this->assertRefusedLink($second);
        $this->travelBack();

        $third = $this->invite();
        app(ManageStaff::class)->cancel($this->owner->id, DB::table('staff_invitations')->value('id'));
        $this->assertRefusedLink($third);

        $fourth = $this->invite();
        $this->signIn($this->identity(), $fourth)->assertOk();
        $this->app['auth']->forgetGuards();
        $this->post('/deconnexion');
        $this->signIn($this->identity('uid-second'), $fourth)->assertForbidden()->assertJson(['reason' => 'invitation_invalid']);
        $this->get("/equipe/invitation/$fourth")->assertOk()->assertSee('n’est plus valable')->assertDontSee('Créer mon mot de passe');
    }

    public function test_an_invitation_dies_with_the_rights_of_the_person_who_sent_it(): void
    {
        $token = $this->invite();
        $this->owner->forceFill(['role' => 'manager'])->save();

        $this->assertRefusedLink($token);
    }

    public function test_a_known_customer_is_upgraded_and_disabled_or_current_members_are_not_changed(): void
    {
        $customer = User::factory()->create(['firebase_uid' => 'uid-invitee']);
        $this->signIn($this->identity(), $this->invite('preparer'))->assertOk();
        $this->assertDatabaseHas('users', ['id' => $customer->id, 'role' => 'preparer']);
        $this->assertDatabaseCount('users', 2);

        // Un membre qui ouvre un lien garde ses droits ; le lien reste inutilisé.
        $this->app['auth']->forgetGuards();
        $this->post('/deconnexion');
        $token = app(ManageStaff::class)->invite($this->owner->id, 'Autre', 'autre@example.test', 'courier');
        $this->signIn($this->identity(), $token)->assertOk();
        $this->assertDatabaseHas('users', ['id' => $customer->id, 'role' => 'preparer']);
        $this->assertDatabaseCount('staff_invitations', 1);

        $disabled = User::factory()->create(['firebase_uid' => 'uid-coupe']);
        $disabled->forceFill(['disabled_at' => now()])->save();
        $this->app['auth']->forgetGuards();
        $this->post('/deconnexion');
        $this->signIn($this->identity('uid-coupe', 'autre@example.test'), $token)->assertForbidden()->assertJson(['reason' => 'account_disabled']);
        $this->assertDatabaseHas('users', ['id' => $disabled->id, 'role' => 'customer']);
    }

    public function test_the_owner_changes_or_removes_rights_with_immediate_effect(): void
    {
        $member = $this->staffUser('manager');
        DB::table('sessions')->insert(['id' => 'session-essai', 'user_id' => $member->id, 'payload' => '', 'last_activity' => now()->timestamp]);
        $this->signInAs($this->owner);

        $this->get('/equipe/reglages')->assertSee($member->name)->assertSee('Retirer de l’équipe');
        $this->put("/equipe/reglages/equipe/$member->id", ['role' => 'courier'])->assertSessionHas('succes');
        $this->assertDatabaseHas('users', ['id' => $member->id, 'role' => 'courier']);
        $this->assertDatabaseMissing('sessions', ['id' => 'session-essai']);

        $this->put("/equipe/reglages/equipe/$member->id", ['role' => 'owner'])->assertSessionHasErrors(['member']);
        $this->put("/equipe/reglages/equipe/$member->id", ['role' => 'customer'])->assertSessionHas('succes', 'Accès retiré : effet immédiat.');
        $this->assertDatabaseHas('users', ['id' => $member->id, 'role' => 'customer']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'staff_role_set', 'user_id' => $this->owner->id, 'subject_id' => $member->id]);

        // Ni soi-même ni un autre propriétaire.
        foreach ([$this->owner, $this->staffUser('owner')] as $other) {
            $this->put("/equipe/reglages/equipe/$other->id", ['role' => 'customer'])->assertSessionHasErrors(['member']);
            $this->assertDatabaseHas('users', ['id' => $other->id, 'role' => 'owner']);
        }
    }

    public function test_wrong_entries_are_refused_and_create_nothing(): void
    {
        $this->staffUser('courier')->forceFill(['email' => 'deja@example.test'])->save();
        $this->signInAs($this->owner);

        foreach ([
            'confirm_staff' => ['confirm_staff' => null],
            'staff_name' => ['staff_name' => '   '],
            'staff_email' => ['staff_email' => "a@example.test\r\nBcc: b@example.test"],
            'staff_role' => ['staff_role' => 'owner'],
        ] as $field => $change) {
            $this->post('/equipe/reglages/equipe', $this->form($change))->assertSessionHasErrors([$field]);
        }
        $this->post('/equipe/reglages/equipe', $this->form(['staff_role' => 'customer']))->assertSessionHasErrors(['staff_role']);
        $this->post('/equipe/reglages/equipe', $this->form(['staff_email' => 'DEJA@example.test']))->assertSessionHasErrors(['staff_email']);

        $this->assertDatabaseCount('staff_invitations', 0);
    }

    public function test_only_the_owner_manages_people(): void
    {
        $this->invite();
        $invitation = DB::table('staff_invitations')->value('id');
        $target = $this->staffUser('courier');
        $actors = array_map(fn (string $role) => [$this->staffUser($role), Identity::PASSWORD], ['manager', 'preparer', 'courier']);
        $actors[] = [$this->owner, Identity::GOOGLE];

        foreach ($actors as [$actor, $provider]) {
            $this->signInAs($actor, $provider);
            $this->post('/equipe/reglages/equipe', $this->form(['staff_email' => 'intrus@example.test']))->assertForbidden();
            $this->delete("/equipe/reglages/equipe/invitations/$invitation")->assertForbidden();
            $this->put("/equipe/reglages/equipe/$target->id", ['role' => 'manager'])->assertForbidden();
        }

        $this->assertDatabaseCount('staff_invitations', 1);
        $this->assertDatabaseHas('users', ['id' => $target->id, 'role' => 'courier']);
    }

    private function invite(string $role = 'manager'): string
    {
        return app(ManageStaff::class)->invite($this->owner->id, 'Personne Inventée', self::EMAIL, $role);
    }

    private function assertRefusedLink(string $token): void
    {
        $this->signIn($this->identity(), $token)->assertForbidden()->assertJson(['reason' => 'invitation_invalid']);
        $this->assertDatabaseMissing('users', ['firebase_uid' => 'uid-invitee']);
    }

    private function identity(string $uid = 'uid-invitee', string $email = self::EMAIL, bool $verified = true): Identity
    {
        return new Identity($uid, Identity::PASSWORD, now()->timestamp, $email, null, $verified);
    }

    private function signIn(Identity $identity, ?string $invitation = null): TestResponse
    {
        $this->app->instance(IdentityVerifier::class, new class($identity) implements IdentityVerifier
        {
            public function __construct(private readonly Identity $identity) {}

            public function verify(string $idToken): Identity
            {
                return $this->identity;
            }
        });
        $this->app['auth']->forgetGuards();

        return $this->postJson('/session', ['id_token' => 'jeton-factice', 'invitation' => $invitation]);
    }

    /** @return array<string, mixed> */
    private function form(array $changes = []): array
    {
        return $changes + ['staff_name' => 'Personne Inventée', 'staff_email' => self::EMAIL, 'staff_role' => 'manager', 'confirm_staff' => '1'];
    }
}
