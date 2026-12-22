<?php

namespace App\Console\Commands;

use App\Support\NaceKodu;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Faz 0 (22.12.2026) canlı kurulumu (tekrar çalıştırılabilir):
 * - firmalar tablosundaki boşluklu/standart dışı 6 haneli NACE kodlarını XX.XX.XX biçimine normalize eder.
 * - 2026_12_22_120000_normalize_firmalar_nace_kodu migration kaydını migrations tablosuna işler.
 */
class KurulumFaz0Nace extends Command
{
    protected $signature = 'kurulum:faz0-nace';

    protected $description = 'Faz 0 canlı kurulumu: firmalar NACE kodlarını normalize eder ve yapılandırmayı doğrular';

    public function handle(): int
    {
        if (! Schema::hasTable('firmalar') || ! Schema::hasColumn('firmalar', 'nace_kodu')) {
            $this->warn('firmalar.nace_kodu sütunu bulunamadı.');

            return self::SUCCESS;
        }

        $duzeltilen = 0;

        DB::table('firmalar')
            ->select(['id', 'unvan', 'nace_kodu'])
            ->whereNotNull('nace_kodu')
            ->orderBy('id')
            ->chunkById(200, function ($satirlar) use (&$duzeltilen): void {
                foreach ($satirlar as $satir) {
                    $ham = (string) $satir->nace_kodu;
                    $yeni = NaceKodu::normalizeKod($ham);

                    if ($yeni === null) {
                        $temiz = preg_replace('/\s+/', ' ', trim($ham));
                        $yeni = ($temiz !== null && $temiz !== '') ? $temiz : null;
                    }

                    if ($yeni !== null && $yeni !== $ham) {
                        DB::table('firmalar')
                            ->where('id', $satir->id)
                            ->update(['nace_kodu' => $yeni]);
                        $this->line("#{$satir->id} {$satir->unvan}: '{$ham}' -> '{$yeni}'");
                        $duzeltilen++;
                    }
                }
            });

        $migrationAdi = '2026_12_22_120000_normalize_firmalar_nace_kodu';
        if (Schema::hasTable('migrations') && ! DB::table('migrations')->where('migration', $migrationAdi)->exists()) {
            $batch = (int) DB::table('migrations')->max('batch') + 1;
            DB::table('migrations')->insert([
                'migration' => $migrationAdi,
                'batch' => $batch,
            ]);
        }

        $this->info("Normalize edilen firma NACE sayısı: {$duzeltilen}");
        $this->info('queue.connections.database.retry_after = '.(string) config('queue.connections.database.retry_after'));

        return self::SUCCESS;
    }
}
