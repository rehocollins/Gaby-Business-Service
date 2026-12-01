<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Les invitations en attente seulement : acceptée ou annulée, la ligne est effacée (le journal garde la trace).
        Schema::create('staff_invitations', function (Blueprint $table) {
            $table->id();
            $table->string('email', 191)->unique(); // une seule invitation en attente par adresse
            $table->string('name', 100);
            $table->string('role', 20);
            $table->char('token_hash', 64)->unique(); // le lien lui-même n'est jamais enregistré
            $table->foreignId('invited_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('expires_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_invitations');
    }
};
