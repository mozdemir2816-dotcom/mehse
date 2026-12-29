<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('soru_bankasi_sorulari', function (Blueprint $table) {
            $table->unsignedTinyInteger('dogru_index')->nullable()->default(null)->change();
        });
    }

    public function down(): void
    {
        Schema::table('soru_bankasi_sorulari', function (Blueprint $table) {
            $table->unsignedTinyInteger('dogru_index')->default(0)->nullable(false)->change();
        });
    }
};
