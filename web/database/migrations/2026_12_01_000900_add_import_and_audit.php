<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            // Référence facultative, qui regroupe les variantes d'un même produit à l'import.
            $table->string('reference', 64)->nullable()->unique()->after('slug');
        });

        Schema::create('imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('filename', 191);
            $table->mediumText('content');
            $table->json('result')->nullable();   // vide : pas encore confirmé
            $table->timestamp('applied_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('imports');
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('reference');
        });
    }
};
