<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->boolean('tracks_lots')->default(false);
            $table->unsignedInteger('min_days_before_expiry')->default(0); // en dessous, le lot n'est plus vendu
        });

        Schema::create('stock_lots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->string('lot_number', 60);
            $table->date('expires_on');
            $table->unsignedInteger('quantity');              // unités ni vendues ni réservées
            $table->timestamp('blocked_at')->nullable();
            $table->string('block_reason', 500)->nullable();
            $table->timestamp('expired_at')->nullable();      // sorti de la vente pour sa date
            $table->timestamps();
            $table->unique(['variant_id', 'lot_number']);
        });

        Schema::create('order_item_lots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lot_id')->constrained('stock_lots')->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('returned_quantity')->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_item_lots');
        Schema::dropIfExists('stock_lots');
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['tracks_lots', 'min_days_before_expiry']);
        });
    }
};
