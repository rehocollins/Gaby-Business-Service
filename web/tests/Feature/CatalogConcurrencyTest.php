<?php

namespace Tests\Feature;

use App\Domain\Catalog\ManageCategory;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\ActsAsStaff;
use Tests\Support\MakesShopData;
use Tests\Support\RunsWorkers;
use Tests\TestCase;

/** Actions réellement simultanées de l'équipe : un processus et une connexion chacune. */
class CatalogConcurrencyTest extends TestCase
{
    use ActsAsStaff, DatabaseMigrations, MakesShopData, RunsWorkers;

    private const ROUNDS = 3;

    public function test_the_same_stock_request_sent_at_once_is_applied_once(): void
    {
        $actor = $this->staffUser('manager')->id;
        $variant = $this->makeVariant(['stock' => 10]);

        for ($round = 1; $round <= self::ROUNDS; $round++) {
            $args = ['actor' => $actor, 'variant' => $variant, 'type' => 'add', 'quantity' => 5, 'request' => (string) Str::uuid()];

            $this->assertSame(['ALREADY_APPLIED' => 4, 'APPLIED' => 1], $this->race(array_fill(0, 5, ['adjust', $args])));
            $this->assertSame(10 + 5 * $round, (int) DB::table('product_variants')->where('id', $variant)->value('stock'));
            $this->assertSame($round, DB::table('stock_movements')->count());
        }
    }

    public function test_simultaneous_removals_never_make_the_stock_negative(): void
    {
        $actor = $this->staffUser('manager')->id;
        $variant = $this->makeVariant(['stock' => 10]);
        $job = fn () => ['adjust', ['actor' => $actor, 'variant' => $variant, 'type' => 'remove', 'quantity' => 6, 'request' => (string) Str::uuid()]];

        $this->assertSame(['APPLIED' => 1, 'REJECTED:catalog' => 3], $this->race([$job(), $job(), $job(), $job()]));
        $this->assertSame(4, (int) DB::table('product_variants')->where('id', $variant)->value('stock'));
        $this->assertSame(-6, (int) DB::table('stock_movements')->sum('delta'));
    }

    public function test_two_moves_each_allowed_alone_never_create_a_fourth_level(): void
    {
        $actor = $this->staffUser('owner')->id;
        $make = fn (string $name, ?int $parent = null) => app(ManageCategory::class)->create($actor, $name, $parent);
        $a = $make('A');
        $make('A bis', $a);                 // « A » occupe deux niveaux
        $b = $make('B');
        $c = $make('C');

        for ($round = 0; $round < self::ROUNDS; $round++) {
            DB::table('categories')->whereIn('id', [$a, $b, $c])->update(['parent_id' => null]);

            // Seul, chaque déplacement tient dans trois niveaux ; ensemble : C > B > A > A bis.
            $outcomes = $this->race([
                ['move', ['actor' => $actor, 'category' => $a, 'name' => 'A', 'parent' => $b]],
                ['move', ['actor' => $actor, 'category' => $b, 'name' => 'B', 'parent' => $c]],
            ]);

            $this->assertSame(['MOVED' => 1, 'REJECTED:catalog' => 1], $outcomes);
        }
    }

    public function test_two_crossed_moves_never_create_a_loop(): void
    {
        $actor = $this->staffUser('owner')->id;
        $a = app(ManageCategory::class)->create($actor, 'A', null);
        $b = app(ManageCategory::class)->create($actor, 'B', null);

        for ($round = 0; $round < self::ROUNDS; $round++) {
            DB::table('categories')->update(['parent_id' => null]);

            $outcomes = $this->race([
                ['move', ['actor' => $actor, 'category' => $a, 'name' => 'A', 'parent' => $b]],
                ['move', ['actor' => $actor, 'category' => $b, 'name' => 'B', 'parent' => $a]],
            ]);

            $this->assertSame(['MOVED' => 1, 'REJECTED:catalog' => 1], $outcomes);
            $this->assertSame(1, DB::table('categories')->whereNull('parent_id')->count());
        }
    }
}
