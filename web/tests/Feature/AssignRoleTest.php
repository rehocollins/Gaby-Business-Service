<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AssignRoleTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_first_owner_is_created_by_the_command(): void
    {
        $this->artisan('staff:role', ['uid' => 'uid-patron', 'role' => 'owner', '--name' => 'Patron Essai'])->assertSuccessful();

        $this->assertDatabaseHas('users', ['firebase_uid' => 'uid-patron', 'role' => 'owner', 'name' => 'Patron Essai']);
    }

    public function test_bad_input_creates_nothing(): void
    {
        $this->artisan('staff:role', ['uid' => 'uid-x', 'role' => 'administrateur', '--name' => 'X'])->assertFailed();
        $this->artisan('staff:role', ['uid' => 'uid-x', 'role' => 'owner'])->assertFailed();                 // sans nom
        $this->artisan('staff:role', ['uid' => 'uid-x', 'role' => 'customer', '--name' => 'X'])->assertFailed();
        $this->artisan('staff:role', ['uid' => 'a b', 'role' => 'owner', '--name' => 'X'])->assertFailed();
        $this->artisan('staff:role', ['uid' => 'uid-x', 'role' => 'owner', '--name' => 'X', '--email' => 'faux'])->assertFailed();

        $this->assertDatabaseCount('users', 0);
    }

    public function test_the_last_active_owner_cannot_be_removed(): void
    {
        $this->artisan('staff:role', ['uid' => 'un', 'role' => 'owner', '--name' => 'Un'])->assertSuccessful();
        $this->artisan('staff:role', ['uid' => 'un', 'role' => 'manager'])->assertFailed();
        $this->artisan('staff:role', ['uid' => 'un', 'role' => 'customer'])->assertFailed();
        $this->assertDatabaseHas('users', ['firebase_uid' => 'un', 'role' => 'owner']);

        // Un propriétaire désactivé ne compte pas.
        $this->artisan('staff:role', ['uid' => 'deux', 'role' => 'owner', '--name' => 'Deux'])->assertSuccessful();
        User::where('firebase_uid', 'deux')->update(['disabled_at' => now()]);
        $this->artisan('staff:role', ['uid' => 'un', 'role' => 'manager'])->assertFailed();

        User::where('firebase_uid', 'deux')->update(['disabled_at' => null]);
        $this->artisan('staff:role', ['uid' => 'un', 'role' => 'manager'])->assertSuccessful();
    }

    public function test_changing_a_role_deletes_the_stored_sessions_of_that_account_only(): void
    {
        $target = User::factory()->create(['firebase_uid' => 'cible']);
        $other = User::factory()->create();
        foreach ([$target->id, $other->id] as $i => $userId) {
            DB::table('sessions')->insert(['id' => "session-$i", 'user_id' => $userId, 'payload' => '', 'last_activity' => time()]);
        }

        $this->artisan('staff:role', ['uid' => 'cible', 'role' => 'courier'])->assertSuccessful();

        $this->assertSame([$other->id], DB::table('sessions')->pluck('user_id')->all());
        $this->assertSame($target->name, $target->fresh()->name);
    }
}
