<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->date('delivery_date')->nullable()->after('courier_id');
        });

        // Les échecs de livraison : la réussite est déjà dans l'historique de la commande.
        Schema::create('delivery_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('courier_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete(); // qui l'a noté
            $table->string('result', 20);
            $table->string('reason', 500)->nullable();
            $table->timestamp('created_at');
        });

        // Ce que le livreur déclare avoir reçu. Ce n'est PAS un paiement tant qu'une personne autorisée n'a pas vérifié.
        Schema::create('courier_collections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained()->restrictOnDelete(); // une seule déclaration par commande
            $table->foreignId('courier_id')->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('due_amount');      // ce qui restait à encaisser à la livraison
            $table->unsignedBigInteger('declared_amount');
            $table->string('method', 30)->nullable();      // vide si rien n'a été reçu
            $table->timestamp('declared_at');
            $table->foreignId('validated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('validated_at')->nullable();
            $table->unsignedBigInteger('received_amount')->nullable();
            $table->string('note', 500)->nullable();
            $table->foreignId('payment_id')->nullable()->unique()->constrained('payments')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('courier_collections');
        Schema::dropIfExists('delivery_attempts');
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('delivery_date');
        });
    }
};
