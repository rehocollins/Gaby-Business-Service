<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('video_path')->nullable();
            $table->string('video_poster_path')->nullable();
            $table->unsignedInteger('video_size')->nullable();
        });

        Schema::create('banners', function (Blueprint $table) {
            $table->id();
            $table->string('image_path');
            $table->string('alt', 150);                 // texte lu à la place de l'image
            $table->string('title', 100)->nullable();
            $table->string('link', 255)->nullable();    // une page de la boutique seulement
            $table->unsignedInteger('position')->default(0);
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('banners');
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['video_path', 'video_poster_path', 'video_size']);
        });
    }
};
