<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Faz 1 (22.12.2026) canlı kurulumu (tekrar çalıştırılabilir):
 * - calisanlar tablosuna SoftDeletes için deleted_at sütununu ekler (mevcut veriye dokunmaz).
 * - 2026_12_22_140000_add_soft_deletes_to_calisanlar_table kaydını migrations tablosuna işler.
 */
class KurulumFaz1CalisanSoftDelete extends Command
{
    protected $signature = 'kurulum:faz1-calisan-soft-delete';

    protected $description = 'Faz 1 canlı kurulumu: calisanlar tablosuna deleted_at (SoftDeletes) ekler';

    public function handle(): int
    {
        if (! Schema::hasTable('calisanlar')) {
            $this->warn('calisanlar tablosu bulunamadı.');

            return self::SUCCESS;
        }

        if (! Schema::hasColumn('calisanlar', 'deleted_at')) {
            Schema::table('calisanlar', function (Blueprint $table): void {
                $table->softDeletes();
            });
            $this->info('calisanlar.deleted_at sütunu eklendi.');
        } else {
            $this->info('calisanlar.deleted_at sütunu zaten mevcut.');
        }

        $migrationAdi = '2026_12_22_140000_add_soft_deletes_to_calisanlar_table';
        if (Schema::hasTable('migrations') && ! DB::table('migrations')->where('migration', $migrationAdi)->exists()) {
            $batch = (int) DB::table('migrations')->max('batch') + 1;
            DB::table('migrations')->insert([
                'migration' => $migrationAdi,
                'batch' => $batch,
            ]);
            $this->info("Migration kaydı eklendi: {$migrationAdi}");
        }

        $toplam = DB::table('calisanlar')->count();
        $this->info("Toplam çalışan kaydı (korundu): {$toplam}");

        return self::SUCCESS;
    }
}
