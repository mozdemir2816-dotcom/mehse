<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('kaldirma_planlari', 'ek_veriler')) {
            Schema::table('kaldirma_planlari', function (Blueprint $table): void {
                // F01-F06 ekleri, Metot Beyanı (Method Statement), Aksesuar Sicili,
                // Vinç Mekanik Kontrolü ve Personel Sepeti verileri (geriye dönük uyumlu JSON).
                $table->json('ek_veriler')->nullable()->after('ozel_notlar');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('kaldirma_planlari', 'ek_veriler')) {
            Schema::table('kaldirma_planlari', function (Blueprint $table): void {
                $table->dropColumn('ek_veriler');
            });
        }
    }
};
