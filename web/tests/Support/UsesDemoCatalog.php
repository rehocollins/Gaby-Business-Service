<?php

namespace Tests\Support;

use Database\Seeders\DemoCatalogSeeder;
use Illuminate\Support\Facades\DB;

/** Charge les données d'essai et retrouve leurs identifiants. */
trait UsesDemoCatalog
{
    protected function seedDemoCatalog(): void
    {
        $this->seed(DemoCatalogSeeder::class);
    }

    protected function productId(string $slug): int
    {
        return (int) DB::table('products')->where('slug', $slug)->value('id');
    }

    protected function variantId(string $slug, string $label): int
    {
        return (int) DB::table('product_variants')->where('product_id', $this->productId($slug))->where('label', $label)->value('id');
    }

    protected function zoneId(string $letter): int
    {
        return (int) DB::table('delivery_zones')->where('name', "Yaoundé — Zone $letter (exemple)")->value('id');
    }

    protected function pickupId(): int
    {
        return (int) DB::table('pickup_locations')->value('id');
    }
}
