<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            // Le dernier changement dont le client n'est pas encore prévenu ; vide : rien à lui dire.
            $table->unsignedBigInteger('to_inform_event_id')->nullable()->after('status')->index();
            // Rappel à la boutique avant l'annulation automatique : envoyé une seule fois.
            $table->timestamp('reminded_at')->nullable()->after('expires_at');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['to_inform_event_id']);
            $table->dropColumn(['to_inform_event_id', 'reminded_at']);
        });
    }
};
