<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Expédition hors de Yaoundé : les destinations sont des zones d'un autre genre. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('delivery_zones', function (Blueprint $table) {
            // « local » : livraison à Yaoundé ; « shipping » : expédition vers une autre ville. Ne change jamais.
            $table->string('kind', 10)->default('local')->after('id');
            // Destination « Autre ville » : le client écrit lui-même le nom de sa ville.
            $table->boolean('any_city')->default(false)->after('neighborhoods');
        });
    }

    public function down(): void
    {
        Schema::table('delivery_zones', function (Blueprint $table) {
            $table->dropColumn(['kind', 'any_city']);
        });
    }
};
