<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Canlı sunucuda (SSH olmadan) egitim_isveren_hatirlatmalari tablosunu ve
 * uzaktan_egitim_firma_ayarlari.isveren_hatirlatma sütununu güvenle (idempotent) oluşturur.
 */
class KurulumEgitimIsverenHatirlatma extends Command
{
    protected $signature = 'kurulum:egitim-isveren-hatirlatma';

    protected $description = 'Online eğitim işveren hatırlatma tablosunu ve sütununu oluşturur (idempotent).';

    public function handle(): int
    {
        $yapilan = [];

        if (! Schema::hasTable('egitim_isveren_hatirlatmalari')) {
            Schema::create('egitim_isveren_hatirlatmalari', function (Blueprint $table) {
                $table->id();
                $table->foreignId('firma_id')->constrained('firmalar')->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->boolean('otomatik')->default(false);
                $table->unsignedInteger('kisi_sayisi')->default(0);
                $table->string('eposta')->nullable();
                $table->timestamps();

                $table->index(['firma_id', 'created_at']);
            });
            $yapilan[] = 'tablo:egitim_isveren_hatirlatmalari';
        }

        if (Schema::hasTable('uzaktan_egitim_firma_ayarlari') && ! Schema::hasColumn('uzaktan_egitim_firma_ayarlari', 'isveren_hatirlatma')) {
            Schema::table('uzaktan_egitim_firma_ayarlari', function (Blueprint $table) {
                $table->boolean('isveren_hatirlatma')->default(true)->after('calisan_imza_alani');
            });
            $yapilan[] = 'sutun:isveren_hatirlatma';
        }

        $migAdi = '2026_12_14_110000_create_egitim_isveren_hatirlatmalari_table';
        if (Schema::hasTable('migrations') && ! DB::table('migrations')->where('migration', $migAdi)->exists()) {
            $sonBatch = (int) DB::table('migrations')->max('batch');
            DB::table('migrations')->insert([
                'migration' => $migAdi,
                'batch' => $sonBatch + 1,
            ]);
            $yapilan[] = 'migration:kaydedildi';
        }

        $this->line($yapilan === [] ? 'Zaten guncel (tablo ve sutun mevcut).' : 'Uygulandi: '.implode(', ', $yapilan));

        return self::SUCCESS;
    }
}
