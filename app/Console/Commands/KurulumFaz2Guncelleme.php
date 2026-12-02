<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

/**
 * Canlıda Faz 2 şema güncellemelerini (sivil_savunma_planlari) güvenli ve
 * idempotent biçimde kurar.
 * Çağrı: node deploy/onbellek.mjs --komut "kurulum:faz2-guncelleme"
 */
class KurulumFaz2Guncelleme extends Command
{
    protected $signature = 'kurulum:faz2-guncelleme';

    protected $description = 'Faz 2 şema güncellemelerini (Sivil Savunma Planı tablosu) idempotent kurar';

    public function handle(): int
    {
        if (Schema::hasTable('sivil_savunma_planlari')) {
            $this->info('Faz 2 tablosu (sivil_savunma_planlari) zaten kurulu — değişiklik yok.');

            return self::SUCCESS;
        }

        $kod = $this->call('migrate', [
            '--path' => 'database/migrations/2026_12_02_140000_create_sivil_savunma_planlari_table.php',
            '--force' => true,
        ]);

        $sonuc = Schema::hasTable('sivil_savunma_planlari');
        $this->info($sonuc ? 'Faz 2 şema güncellemeleri başarıyla kuruldu.' : 'Faz 2 şema güncellemeleri KURULAMADI.');

        return $kod === 0 && $sonuc ? self::SUCCESS : self::FAILURE;
    }
}
