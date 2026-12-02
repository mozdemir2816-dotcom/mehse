<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

/**
 * Canlıda Faz 1 şema güncellemelerini (kurul_toplantilari.serhler/surum_gecmisi +
 * saglik_guvenlik_planlari) güvenli ve tekrar çalıştırılabilir biçimde uygular.
 * Çağrı: node deploy/onbellek.mjs --komut "kurulum:faz1-guncelleme"
 */
class KurulumFaz1Guncelleme extends Command
{
    protected $signature = 'kurulum:faz1-guncelleme';

    protected $description = 'Faz 1 şema güncellemelerini (Kurul şerh/sürüm + SGP tablosu) idempotent kurar';

    public function handle(): int
    {
        $hazir = Schema::hasTable('saglik_guvenlik_planlari')
            && Schema::hasColumn('kurul_toplantilari', 'serhler')
            && Schema::hasColumn('kurul_toplantilari', 'surum_gecmisi');

        if ($hazir) {
            $this->info('Faz 1 tabloları ve sütunları zaten kurulu — değişiklik yok.');

            return self::SUCCESS;
        }

        $kod = $this->call('migrate', [
            '--path' => 'database/migrations/2026_12_02_100000_add_faz1_kurul_serh_ve_sgp_tables.php',
            '--force' => true,
        ]);

        $sonuc = Schema::hasTable('saglik_guvenlik_planlari')
            && Schema::hasColumn('kurul_toplantilari', 'serhler')
            && Schema::hasColumn('kurul_toplantilari', 'surum_gecmisi');

        $this->info($sonuc ? 'Faz 1 şema güncellemeleri başarıyla kuruldu.' : 'Faz 1 şema güncellemeleri KURULAMADI.');

        return $kod === 0 && $sonuc ? self::SUCCESS : self::FAILURE;
    }
}
