<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Canlı paylaşımlı sunucuda (SSH olmadan deploy/onbellek.mjs üzerinden)
 * `calisan_yetkinlikleri` tablosunu idempotent biçimde oluşturur.
 */
class KurulumYetkinlikMatrisi extends Command
{
    protected $signature = 'kurulum:yetkinlik-matrisi';

    protected $description = 'Personel İSG Yetkinlik Matrisi (calisan_yetkinlikleri) tablosunu idempotent kurar.';

    public function handle(): int
    {
        if (! Schema::hasTable('calisan_yetkinlikleri')) {
            Schema::create('calisan_yetkinlikleri', function (Blueprint $table) {
                $table->id();
                $table->foreignId('firma_id')->constrained('firmalar')->cascadeOnDelete();
                $table->foreignId('calisan_id')->constrained('calisanlar')->cascadeOnDelete();
                $table->string('yetkinlik_kodu', 60);
                $table->boolean('zorunlu_mu')->default(true);
                $table->date('tamamlanma_tarihi')->nullable();
                $table->date('gecerlilik_bitis')->nullable();
                $table->string('belge_no', 100)->nullable();
                $table->string('kurum', 150)->nullable();
                $table->string('dosya_yolu', 255)->nullable();
                $table->string('not', 255)->nullable();
                $table->timestamps();

                $table->unique(['calisan_id', 'yetkinlik_kodu']);
                $table->index(['firma_id', 'yetkinlik_kodu']);
            });
            $this->info('calisan_yetkinlikleri tablosu oluşturuldu.');
        } else {
            if (! Schema::hasColumn('calisan_yetkinlikleri', 'dosya_yolu')) {
                Schema::table('calisan_yetkinlikleri', function (Blueprint $table) {
                    $table->string('dosya_yolu', 255)->nullable()->after('kurum');
                });
                $this->info('calisan_yetkinlikleri.dosya_yolu sütunu eklendi.');
            }
            $this->info('calisan_yetkinlikleri tablosu zaten mevcut.');
        }

        $this->line('KURULUM_TAMAM');

        return self::SUCCESS;
    }
}
