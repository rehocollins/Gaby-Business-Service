<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('returns', function (Blueprint $table) {
            $table->id();
            $table->string('number', 32)->nullable()->unique(); // tiré de l'identifiant
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->string('request_id', 64)->charset('ascii')->collation('ascii_bin')->unique();
            $table->string('status', 20)->default('requested');
            $table->string('reason', 1000);
            $table->string('decision_note', 1000)->nullable();
            $table->unsignedBigInteger('merchandise_amount')->default(0); // fixé à la réception
            $table->unsignedBigInteger('delivery_refund')->default(0);
            $table->string('delivery_refund_reason', 500)->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('received_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('received_at')->nullable(); // traité une seule fois
            $table->timestamps();
        });

        Schema::create('return_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('return_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_item_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->string('reason_type', 20);              // boutique ou client
            $table->string('condition', 20)->nullable();    // à la réception : revendable ou non
            $table->unsignedBigInteger('amount')->default(0);
            $table->unique(['return_id', 'order_item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('return_items');
        Schema::dropIfExists('returns');
    }
};
