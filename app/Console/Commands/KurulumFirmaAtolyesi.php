<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

/**
 * Canlıda Firma Atölyesi & KVKK Erişim Defteri (erisim_defteri) tablosunu
 * güvenli ve idempotent biçimde kurar.
 * Çağrı: node deploy/onbellek.mjs --komut "kurulum:firma-atolyesi"
 */
class KurulumFirmaAtolyesi extends Command
{
    protected $signature = 'kurulum:firma-atolyesi';

    protected $description = 'KVKK Erişim Defteri (erisim_defteri) tablosunu idempotent kurar';

    public function handle(): int
    {
        if (Schema::hasTable('erisim_defteri')) {
            $this->info('erisim_defteri tablosu zaten kurulu — değişiklik yok.');

            return self::SUCCESS;
        }

        $kod = $this->call('migrate', [
            '--path' => 'database/migrations/2026_12_02_180000_create_erisim_defteri_table.php',
            '--force' => true,
        ]);

        $sonuc = Schema::hasTable('erisim_defteri');
        $this->info($sonuc ? 'erisim_defteri tablosu başarıyla kuruldu.' : 'erisim_defteri tablosu KURULAMADI.');

        return $kod === 0 && $sonuc ? self::SUCCESS : self::FAILURE;
    }
}
