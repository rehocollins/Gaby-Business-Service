<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            // Image de bannière, sans extension : « .webp » et « -mini.webp » sur le disque « photos ».
            $table->string('image_path', 120)->charset('ascii')->collation('ascii_bin')->nullable()->after('slug');
        });
    }

    public function down(): void
    {
        Schema::table('categories', fn (Blueprint $table) => $table->dropColumn('image_path'));
    }
};
