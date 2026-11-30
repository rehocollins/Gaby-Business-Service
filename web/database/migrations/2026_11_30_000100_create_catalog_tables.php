<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('categories')->restrictOnDelete();
            // MySQL considère deux NULL comme différents : cette colonne calculée
            // rend le nom unique aussi parmi les catégories de niveau 1.
            $table->unsignedBigInteger('parent_key')->virtualAs('coalesce(parent_id, 0)');
            $table->string('name', 120);
            $table->string('slug', 160)->unique();
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
            $table->unique(['parent_key', 'name']);
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('primary_category_id')->constrained('categories')->restrictOnDelete();
            $table->string('name');
            $table->string('slug', 191)->unique();
            $table->text('description')->nullable();
            $table->boolean('published')->default(false);
            $table->timestamp('notified_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('category_product', function (Blueprint $table) {
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->primary(['category_id', 'product_id']);
        });

        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->string('label', 120);
            $table->string('sku', 64)->nullable()->unique();
            $table->unsignedInteger('price');                        // FCFA
            $table->unsignedInteger('wholesale_price')->nullable();
            $table->unsignedInteger('min_wholesale_qty')->nullable();
            $table->unsignedInteger('stock')->default(0);            // réserve en ligne
            $table->unsignedInteger('low_stock_threshold')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_variants');
        Schema::dropIfExists('category_product');
        Schema::dropIfExists('products');
        Schema::dropIfExists('categories');
    }
};
