<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Écritures ajoutées seulement : une erreur se corrige par une écriture inverse.
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->string('request_id', 64)->charset('ascii')->collation('ascii_bin');
            $table->bigInteger('amount');                 // positif : encaissement ; négatif : remboursement
            $table->string('method', 30);
            $table->string('reference', 120)->nullable();
            $table->unsignedBigInteger('balance_after_paid');   // montant net encaissé après l'écriture
            $table->bigInteger('balance_after_due');            // solde après l'écriture (pour les reçus)
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->timestamp('created_at');
            $table->unique(['order_id', 'request_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
