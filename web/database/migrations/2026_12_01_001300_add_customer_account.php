<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cart_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete(); // le panier n'est pas un historique
            $table->foreignId('variant_id')->constrained('product_variants')->cascadeOnDelete();
            $table->unsignedInteger('quantity');
            $table->unique(['user_id', 'variant_id']);
        });

        Schema::create('delivery_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('contact', 191);
            $table->string('first_name', 100);
            $table->string('last_name', 100);
            $table->string('whatsapp_phone', 32);
            $table->string('secondary_phone', 32)->nullable();
            $table->string('neighborhood', 120)->nullable();
            $table->string('landmark')->nullable();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('deleted_at')->nullable()->after('disabled_at'); // suppression demandée par le client
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('deleted_at');
        });
        Schema::dropIfExists('delivery_profiles');
        Schema::dropIfExists('cart_items');
    }
};
