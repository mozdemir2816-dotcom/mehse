<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 31.12.2026 ADHY değişikliği + inşaat/şantiye dinamik alanları + OED + EK-6 ortak alan
 * ve 21 senaryo uygulanabilirlik kayıtları.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('acil_durum_planlari', function (Blueprint $table) {
            $table->string('dogalgaz_durumu', 40)->default('mevcut')->after('toplanma_yeri');
            $table->text('enerji_tipi_notu')->nullable()->after('dogalgaz_durumu');
            $table->text('ziyaretci_politikasi')->nullable()->after('enerji_tipi_notu');
            $table->text('toplanma_faz_notu')->nullable()->after('ziyaretci_politikasi');
            $table->date('toplanma_revizyon_tarihi')->nullable()->after('toplanma_faz_notu');
            $table->boolean('ortak_alan_koordinasyonu')->default(false)->after('disaridan_etkileyebilecek_isyerleri');
            $table->text('ortak_alan_notu')->nullable()->after('ortak_alan_koordinasyonu');
            $table->string('oed_konum', 300)->nullable()->after('ortak_alan_notu');
            $table->json('uygulanmayan_senaryolar')->nullable()->after('konular');
        });
    }

    public function down(): void
    {
        Schema::table('acil_durum_planlari', function (Blueprint $table) {
            $table->dropColumn([
                'dogalgaz_durumu',
                'enerji_tipi_notu',
                'ziyaretci_politikasi',
                'toplanma_faz_notu',
                'toplanma_revizyon_tarihi',
                'ortak_alan_koordinasyonu',
                'ortak_alan_notu',
                'oed_konum',
                'uygulanmayan_senaryolar',
            ]);
        });
    }
};
