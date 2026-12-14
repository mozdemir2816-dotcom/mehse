<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Firmanın basılı (matbu) evraklarının arşivde durduğu fiziksel klasörün adı (14.12.2026);
 * firma kayıt ekranında girilir.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('firmalar', function (Blueprint $table) {
            $table->string('arsiv_klasoru', 100)->nullable()->after('kisa_ad');
        });
    }

    public function down(): void
    {
        Schema::table('firmalar', function (Blueprint $table) {
            $table->dropColumn('arsiv_klasoru');
        });
    }
};
