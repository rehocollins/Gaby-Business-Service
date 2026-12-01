<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Commander sans compte : le client devient facultatif dans une commande. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable()->change();   // vide : commande sans compte
            // Secret gardé dans la session du visiteur : il remplace le compte pour reconnaître un double envoi.
            $table->char('guest_token', 64)->charset('ascii')->collation('ascii_bin')->nullable()->after('user_id');
            // Numéro WhatsApp réduit à ses chiffres : sert à la limite des commandes en attente.
            $table->string('guest_phone', 32)->nullable()->after('guest_token');

            $table->unique(['guest_token', 'request_id']);
            $table->index(['guest_phone', 'status']);
        });
    }

    /** « user_id » reste facultatif : des commandes sans compte peuvent exister, et aucune n'est effacée. */
    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropUnique(['guest_token', 'request_id']);
            $table->dropIndex(['guest_phone', 'status']);
            $table->dropColumn(['guest_token', 'guest_phone']);
        });
    }
};
