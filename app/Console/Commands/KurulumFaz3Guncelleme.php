<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

/**
 * Canlıda Faz 3 şema güncellemelerini (maden_sg_dokumanlari) güvenli ve
 * idempotent biçimde kurar.
 * Çağrı: node deploy/onbellek.mjs --komut "kurulum:faz3-guncelleme"
 */
class KurulumFaz3Guncelleme extends Command
{
    protected $signature = 'kurulum:faz3-guncelleme';

    protected $description = 'Faz 3 şema güncellemelerini (Maden İşyerleri SGD tablosu) idempotent kurar';

    public function handle(): int
    {
        if (Schema::hasTable('maden_sg_dokumanlari')) {
            $this->info('Faz 3 tablosu (maden_sg_dokumanlari) zaten kurulu — değişiklik yok.');

            return self::SUCCESS;
        }

        $kod = $this->call('migrate', [
            '--path' => 'database/migrations/2026_12_02_160000_create_maden_sg_dokumanlari_table.php',
            '--force' => true,
        ]);

        $sonuc = Schema::hasTable('maden_sg_dokumanlari');
        $this->info($sonuc ? 'Faz 3 şema güncellemeleri başarıyla kuruldu.' : 'Faz 3 şema güncellemeleri KURULAMADI.');

        return $kod === 0 && $sonuc ? self::SUCCESS : self::FAILURE;
    }
}
