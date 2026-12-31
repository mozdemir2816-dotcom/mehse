<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Canlı paylaşımlı sunucuda (SSH olmadan deploy/onbellek.mjs üzerinden)
 * Kurtarma Planı tablolarını (`kurtarma_planlari`, `kurtarma_ekip_uyeleri`,
 * `kurtarma_ekipman_kontrolleri`) idempotent biçimde oluşturur / doğrular.
 */
class KurulumKurtarmaPlani extends Command
{
    protected $signature = 'kurulum:kurtarma-plani';

    protected $description = 'İSG Kurtarma Planı tablolarını idempotent kurar veya doğrular.';

    public function handle(): int
    {
        if (! Schema::hasTable('kurtarma_planlari')) {
            Schema::create('kurtarma_planlari', function (Blueprint $table) {
                $table->id();
                $table->foreignId('firma_id')->constrained('firmalar')->cascadeOnDelete();
                $table->foreignId('is_izin_formu_id')->nullable()->constrained('is_izin_formlari')->nullOnDelete();
                $table->foreignId('olusturan_id')->nullable()->constrained('users')->nullOnDelete();

                $table->string('plan_kodu')->unique();
                $table->string('baslik');
                $table->string('senaryo_kodu')->index();
                $table->string('calisma_alani');
                $table->string('risk_seviyesi')->default('kritik');
                $table->unsignedInteger('hedef_mudahale_dakika')->default(15);
                $table->text('fizyolojik_esik_notu')->nullable();
                $table->string('hazirlik_durumu')->default('taslak')->index();
                $table->unsignedInteger('eksik_ekipman_sayisi')->default(0);

                $table->json('dis_yardim_kurumlari')->nullable();
                $table->json('yapilmayacaklar')->nullable();
                $table->date('tatbikat_tarihi')->nullable();
                $table->text('tatbikat_notlari')->nullable();
                $table->json('imza_durumu')->nullable();
                $table->boolean('aktif_mi')->default(true);

                $table->timestamps();
                $table->softDeletes();

                $table->index(['firma_id', 'aktif_mi']);
            });
            $this->info('kurtarma_planlari tablosu oluşturuldu.');
        } else {
            $this->line('kurtarma_planlari tablosu zaten mevcut.');
        }

        if (! Schema::hasTable('kurtarma_ekip_uyeleri')) {
            Schema::create('kurtarma_ekip_uyeleri', function (Blueprint $table) {
                $table->id();
                $table->foreignId('kurtarma_plani_id')->constrained('kurtarma_planlari')->cascadeOnDelete();
                $table->foreignId('calisan_id')->nullable()->constrained('calisanlar')->nullOnDelete();

                $table->string('rol_kodu');
                $table->string('rol_adi');
                $table->string('ad_soyad');
                $table->string('telefon')->nullable();
                $table->string('yetkinlik_notu')->nullable();
                $table->boolean('yedek_mi')->default(false);

                $table->timestamps();

                $table->index(['kurtarma_plani_id', 'rol_kodu']);
            });
            $this->info('kurtarma_ekip_uyeleri tablosu oluşturuldu.');
        } else {
            $this->line('kurtarma_ekip_uyeleri tablosu zaten mevcut.');
        }

        if (! Schema::hasTable('kurtarma_ekipman_kontrolleri')) {
            Schema::create('kurtarma_ekipman_kontrolleri', function (Blueprint $table) {
                $table->id();
                $table->foreignId('kurtarma_plani_id')->constrained('kurtarma_planlari')->cascadeOnDelete();

                $table->string('ekipman_kodu');
                $table->string('ekipman_adi');
                $table->string('kategori');
                $table->boolean('zorunlu_mu')->default(true);
                $table->string('durum')->default('eksik');
                $table->unsignedInteger('adet')->default(1);
                $table->date('son_kontrol_tarihi')->nullable();
                $table->string('not')->nullable();

                $table->timestamps();

                $table->index(['kurtarma_plani_id', 'durum']);
            });
            $this->info('kurtarma_ekipman_kontrolleri tablosu oluşturuldu.');
        } else {
            $this->line('kurtarma_ekipman_kontrolleri tablosu zaten mevcut.');
        }

        $this->line('KURULUM_TAMAM');

        return self::SUCCESS;
    }
}
