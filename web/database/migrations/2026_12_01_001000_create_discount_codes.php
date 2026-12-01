<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('discount_codes', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();        // en majuscules
            $table->string('type', 10);                  // fixed (FCFA) ou percent
            $table->unsignedInteger('value');
            $table->unsignedInteger('min_subtotal')->default(0);
            $table->date('starts_on')->nullable();       // jours à l'heure du Cameroun, bornes comprises
            $table->date('ends_on')->nullable();
            $table->unsignedInteger('max_uses')->nullable();
            $table->unsignedInteger('max_uses_per_customer')->nullable();
            $table->unsignedInteger('used_count')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('discount_code_id')->nullable()->after('subtotal')->constrained()->restrictOnDelete();
            $table->string('discount_code', 40)->nullable()->after('discount_code_id');
            $table->json('discount_terms')->nullable()->after('discount_code'); // figées à la commande
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('discount_code_id');
            $table->dropColumn(['discount_code', 'discount_terms']);
        });
        Schema::dropIfExists('discount_codes');
    }
};
