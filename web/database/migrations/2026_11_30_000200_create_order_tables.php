<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_zones', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120)->unique();
            $table->text('neighborhoods');
            $table->unsignedInteger('fee');
            $table->unsignedInteger('free_above')->nullable();
            $table->string('delay_text', 120)->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('pickup_locations', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('address');
            $table->string('preparation_delay', 120)->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('number', 32)->nullable()->unique();     // tiré de l'identifiant
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            // Comparaison exacte : « abc » et « ABC » sont deux demandes différentes.
            $table->string('request_id', 64)->charset('ascii')->collation('ascii_bin');

            $table->string('fulfillment_method', 20);
            $table->string('contact', 191);
            $table->string('first_name', 100);
            $table->string('last_name', 100);
            $table->string('whatsapp_phone', 32);
            $table->string('secondary_phone', 32)->nullable();
            $table->text('note')->nullable();
            $table->string('country', 60)->nullable();
            $table->string('city', 60)->nullable();
            $table->string('neighborhood', 120)->nullable();
            $table->string('landmark')->nullable();

            $table->foreignId('delivery_zone_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('delivery_zone_name', 120)->nullable();
            $table->unsignedInteger('delivery_base_fee')->nullable();
            $table->unsignedInteger('delivery_free_above')->nullable();
            $table->unsignedInteger('delivery_fee');
            $table->string('delay_text', 120)->nullable();

            $table->foreignId('pickup_location_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('pickup_name', 120)->nullable();
            $table->string('pickup_address')->nullable();

            $table->boolean('billing_same')->default(true);
            $table->json('billing_address')->nullable();
            $table->string('payment_choice', 20);

            $table->unsignedBigInteger('subtotal');
            $table->unsignedBigInteger('discount_amount')->default(0);
            $table->unsignedBigInteger('total');
            $table->unsignedBigInteger('amount_paid')->default(0);
            $table->unsignedBigInteger('returned_amount')->default(0);
            $table->unsignedBigInteger('cancellation_fee')->default(0);

            $table->string('status', 20)->default('pending');
            $table->string('cancel_reason', 40)->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'request_id']);
            $table->index(['user_id', 'status']);
            $table->index(['status', 'expires_at']);
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->string('product_name');
            $table->string('variant_label', 120);
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('retail_price');
            $table->unsignedInteger('wholesale_price')->nullable();
            $table->unsignedInteger('min_wholesale_qty')->nullable();
            $table->unsignedInteger('unit_price');
            $table->unsignedBigInteger('total');
            $table->timestamps();
            $table->unique(['order_id', 'variant_id']);
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('variant_id')->constrained('product_variants')->restrictOnDelete();
            $table->integer('delta');
            $table->string('reason', 30);
            $table->foreignId('order_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('request_id', 64)->charset('ascii')->collation('ascii_bin')->nullable()->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('pickup_locations');
        Schema::dropIfExists('delivery_zones');
    }
};
