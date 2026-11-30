<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Aucun mot de passe en base : les identités sont gérées par Firebase Authentication.
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('firebase_uid', 128)->charset('ascii')->collation('ascii_bin')->nullable()->unique();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('role', 20)->default('customer');
            $table->timestamp('disabled_at')->nullable();
            $table->timestamp('email_offers_consent_at')->nullable();
            $table->timestamp('whatsapp_offers_consent_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('users');
    }
};
