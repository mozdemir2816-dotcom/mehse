<?php

use App\Models\NaceKodu;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Mevcut firmalar tablosundaki boşluklu veya noktasız 6 haneli NACE kodlarını
 * ("02.10 01", "021001" vb.) resmi XX.XX.XX biçimine ("02.10.01") normalize eder.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('firmalar') || ! Schema::hasColumn('firmalar', 'nace_kodu')) {
            return;
        }

        DB::table('firmalar')
            ->whereNotNull('nace_kodu')
            ->select(['id', 'nace_kodu'])
            ->orderBy('id')
            ->chunkById(200, function ($satirlar): void {
                foreach ($satirlar as $satir) {
                    $ham = (string) $satir->nace_kodu;
                    $norm = NaceKodu::normalizeKod($ham);
                    if ($norm !== null && $norm !== $ham) {
                        DB::table('firmalar')
                            ->where('id', $satir->id)
                            ->update(['nace_kodu' => $norm]);
                    }
                }
            });
    }

    public function down(): void
    {
        // Veri normalizasyonu geri alınmaz.
    }
};
