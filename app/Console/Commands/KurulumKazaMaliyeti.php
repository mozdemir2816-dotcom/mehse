<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Canlı paylaşımlı sunucuda (SSH olmadan deploy/onbellek.mjs üzerinden)
 * `kaza_maliyetleri` tablosunu idempotent biçimde oluşturur.
 */
class KurulumKazaMaliyeti extends Command
{
    protected $signature = 'kurulum:kaza-maliyeti';

    protected $description = 'İş Kazası Maliyet Analizi (Buzdağı Modeli) tablosunu idempotent kurar.';

    public function handle(): int
    {
        if (! Schema::hasTable('kaza_maliyetleri')) {
            Schema::create('kaza_maliyetleri', function (Blueprint $table) {
                $table->id();
                $table->foreignId('firma_id')->constrained('firmalar')->cascadeOnDelete();
                $table->foreignId('is_kazasi_raporu_id')->nullable()->constrained('is_kazasi_raporlari')->nullOnDelete();
                $table->foreignId('olusturan_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('analiz_kodu', 40)->unique();
                $table->string('baslik');
                $table->date('kaza_tarihi')->nullable();
                $table->string('kazazede_ad_soyad')->nullable();
                $table->string('tedavi_tipi', 20)->default('ayakta');
                $table->unsignedInteger('istirahat_gunu')->default(0);
                $table->decimal('gunluk_brut_ucret', 12, 2)->default(0);
                $table->boolean('isveren_fark_oduyor_mu')->default(true);
                $table->decimal('saatlik_ucret_calisan', 10, 2)->default(250);
                $table->decimal('saatlik_ucret_igu', 10, 2)->default(650);
                $table->decimal('saatlik_ucret_yonetici', 10, 2)->default(900);
                $table->decimal('net_kar_marji_yuzde', 5, 2)->default(10);
                $table->decimal('onleme_yatirimi_tl', 14, 2)->default(0);
                $table->json('dogrudan_kalemler')->nullable();
                $table->json('dolayli_kalemler')->nullable();
                $table->decimal('sgk_ucret_farki_tl', 14, 2)->default(0);
                $table->decimal('dogrudan_toplam_tl', 14, 2)->default(0);
                $table->decimal('dolayli_toplam_tl', 14, 2)->default(0);
                $table->decimal('genel_toplam_tl', 14, 2)->default(0);
                $table->decimal('buzdagi_carpani', 8, 2)->default(0);
                $table->decimal('esdeger_ciro_tl', 16, 2)->default(0);
                $table->decimal('onleme_roi_carpani', 8, 2)->nullable();
                $table->text('yonetici_ozeti')->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['firma_id', 'kaza_tarihi']);
            });
            $this->info('kaza_maliyetleri tablosu oluşturuldu.');
        } else {
            $this->info('kaza_maliyetleri tablosu zaten mevcut.');
        }

        $this->line('KURULUM_TAMAM');

        return self::SUCCESS;
    }
}
