<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('keywords', 500)->nullable()->after('description');   // séparés par des virgules
            $table->boolean('featured')->default(false)->after('keywords');
            $table->index(['published', 'featured']);
        });

        Schema::create('product_attributes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->string('name', 80);
            $table->string('value', 255);
            $table->boolean('highlighted')->default(false);                      // caractéristique clé
            $table->unsignedInteger('position')->default(0);
            $table->unique(['product_id', 'name']);
        });

        // Une variante est une combinaison d'une valeur pour chaque option du produit.
        // Les limites (3 options) et la cohérence produit/valeur seront vérifiées
        // par l'administration, qui reste à coder.
        Schema::create('product_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->string('name', 60);
            $table->unsignedInteger('position')->default(0);
            $table->unique(['product_id', 'name']);
        });

        Schema::create('product_option_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('option_id')->constrained('product_options')->restrictOnDelete();
            $table->string('label', 60);
            $table->unsignedInteger('position')->default(0);
            $table->unique(['option_id', 'label']);
        });

        Schema::create('variant_option_values', function (Blueprint $table) {
            $table->foreignId('variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->foreignId('option_value_id')->constrained('product_option_values')->restrictOnDelete();
            $table->primary(['variant_id', 'option_value_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('variant_option_values');
        Schema::dropIfExists('product_option_values');
        Schema::dropIfExists('product_options');
        Schema::dropIfExists('product_attributes');
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex(['published', 'featured']);
            $table->dropColumn(['keywords', 'featured']);
        });
    }
};
