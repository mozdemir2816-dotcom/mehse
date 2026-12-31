<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 31.12.2026 canlı veritabanı kurulumu (tekrar çalıştırılabilir / idempotent):
 * 1) İSG Kurtarma Planı tabloları (kurtarma_planlari, kurtarma_ekip_uyeleri, kurtarma_ekipman_kontrolleri)
 * 2) ADHY 31.12.2026 & şantiye dinamik alanları (acil_durum_planlari sütunları)
 */
class KurulumKurtarmaVeAdhy2026 extends Command
{
    protected $signature = 'kurulum:kurtarma-ve-adhy2026';

    protected $description = 'İSG Kurtarma Planı tabloları ve ADHY 31.12.2026 sütunlarının canlı kurulumu (idempotent)';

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
            $this->line('kurtarma_planlari zaten mevcut.');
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
            $this->line('kurtarma_ekip_uyeleri zaten mevcut.');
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
            $this->line('kurtarma_ekipman_kontrolleri zaten mevcut.');
        }

        if (Schema::hasTable('acil_durum_planlari')) {
            $eklenen = [];
            Schema::table('acil_durum_planlari', function (Blueprint $table) use (&$eklenen) {
                if (! Schema::hasColumn('acil_durum_planlari', 'dogalgaz_durumu')) {
                    $table->string('dogalgaz_durumu', 40)->default('mevcut')->after('toplanma_yeri');
                    $eklenen[] = 'dogalgaz_durumu';
                }
                if (! Schema::hasColumn('acil_durum_planlari', 'enerji_tipi_notu')) {
                    $table->text('enerji_tipi_notu')->nullable()->after('dogalgaz_durumu');
                    $eklenen[] = 'enerji_tipi_notu';
                }
                if (! Schema::hasColumn('acil_durum_planlari', 'ziyaretci_politikasi')) {
                    $table->text('ziyaretci_politikasi')->nullable()->after('enerji_tipi_notu');
                    $eklenen[] = 'ziyaretci_politikasi';
                }
                if (! Schema::hasColumn('acil_durum_planlari', 'toplanma_faz_notu')) {
                    $table->text('toplanma_faz_notu')->nullable()->after('ziyaretci_politikasi');
                    $eklenen[] = 'toplanma_faz_notu';
                }
                if (! Schema::hasColumn('acil_durum_planlari', 'toplanma_revizyon_tarihi')) {
                    $table->date('toplanma_revizyon_tarihi')->nullable()->after('toplanma_faz_notu');
                    $eklenen[] = 'toplanma_revizyon_tarihi';
                }
                if (! Schema::hasColumn('acil_durum_planlari', 'ortak_alan_koordinasyonu')) {
                    $table->boolean('ortak_alan_koordinasyonu')->default(false)->after('disaridan_etkileyebilecek_isyerleri');
                    $eklenen[] = 'ortak_alan_koordinasyonu';
                }
                if (! Schema::hasColumn('acil_durum_planlari', 'ortak_alan_notu')) {
                    $table->text('ortak_alan_notu')->nullable()->after('ortak_alan_koordinasyonu');
                    $eklenen[] = 'ortak_alan_notu';
                }
                if (! Schema::hasColumn('acil_durum_planlari', 'oed_konum')) {
                    $table->string('oed_konum', 300)->nullable()->after('ortak_alan_notu');
                    $eklenen[] = 'oed_konum';
                }
                if (! Schema::hasColumn('acil_durum_planlari', 'uygulanmayan_senaryolar')) {
                    $table->json('uygulanmayan_senaryolar')->nullable()->after('konular');
                    $eklenen[] = 'uygulanmayan_senaryolar';
                }
            });
            $this->info($eklenen ? 'acil_durum_planlari sütunları eklendi: '.implode(', ', $eklenen) : 'acil_durum_planlari ADHY sütunları zaten mevcut.');
        }

        if (Schema::hasTable('migrations')) {
            $batch = ((int) DB::table('migrations')->max('batch')) + 1;
            foreach ([
                '2026_12_31_100000_create_kurtarma_planlari_tables',
                '2026_12_31_120000_add_adhy2026_ve_santiye_alanlari_to_acil_durum_planlari_table',
            ] as $mig) {
                if (! DB::table('migrations')->where('migration', $mig)->exists()) {
                    DB::table('migrations')->insert(['migration' => $mig, 'batch' => $batch]);
                }
            }
        }

        $this->info('KURULUM_TAMAM');

        return self::SUCCESS;
    }
}
