<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete(); // vide : compte supprimé
            $table->foreignId('order_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('author', 80);                       // prénom et initiale seulement
            $table->unsignedTinyInteger('rating');
            $table->string('comment', 1000)->nullable();
            $table->string('status', 20)->default('pending');   // pending, published, rejected, hidden
            $table->string('moderation_reason', 500)->nullable();
            $table->foreignId('moderated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('moderated_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'product_id']);
            $table->index(['product_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reviews');
    }
};
