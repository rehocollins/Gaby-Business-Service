<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Pages de la boutique (conditions, confidentialité…) : un brouillon, et des versions publiées jamais modifiées. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('page_versions', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 40);
            $table->mediumText('body');
            $table->foreignId('published_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('published_at');
            $table->index('slug');
        });

        Schema::create('pages', function (Blueprint $table) {
            $table->string('slug', 40)->primary();
            $table->mediumText('draft');
            // Vide : la page n'est pas visible des clients.
            $table->foreignId('published_version_id')->nullable()->constrained('page_versions')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::table('orders', function (Blueprint $table) {
            // La version des conditions de vente acceptée à la validation.
            $table->foreignId('terms_version_id')->nullable()->after('payment_choice')->constrained('page_versions')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('terms_version_id');
        });
        Schema::dropIfExists('pages');
        Schema::dropIfExists('page_versions');
    }
};
