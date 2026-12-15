<?php

namespace Tests\Feature;

use App\Filament\Pages\YillikPlan\YillikEgitimPlani;
use App\Models\EgitimKatilim;
use App\Models\Firma;
use App\Models\User;
use App\Models\YillikPlan;
use App\Support\YillikEgitimPlanlayici;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Yıllık Eğitim Planı — Eğitim Katılım'dan 4 Bölümü Seçerek Güncelleme / Aktarma testleri.
 */
class YillikEgitimKatilimdanGuncelleTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uzman = User::factory()->create();
        $this->actingAs($this->uzman);
    }

    public function test_kayitli_egitim_katilimdan_4_bolum_aktarilir_dahil_olmayanlar_atlanir_ve_diger_korunur(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create([
            'tehlike_sinifi' => 'cok_tehlikeli',
            'nace_kodu' => '41.00.01',
        ]);
        $plan = YillikPlan::firmaYilIcin($firma, 2026);
        $oncekiDigerSayisi = collect($plan->egitimler)->where('kategori', 'diger')->count();

        $katilim = EgitimKatilim::create([
            'firma_id' => $firma->id,
            'baslik_anahtari' => 'genel',
            'sektor_anahtari' => 'insaat',
            'egitim_turu' => 'ilk',
            'belge_tarihi' => '2026-03-15',
            'konu_secimleri' => [
                'tip' => 'genel',
                'genel_konular' => [
                    ['kod' => 'G1', 'madde' => 'Çalışma mevzuatı ile ilgili bilgiler', 'dakika' => 60, 'dahil' => true],
                    ['kod' => 'G2', 'madde' => 'Çalışanların yasal hak ve sorumlulukları', 'dakika' => 60, 'dahil' => false],
                ],
                'saglik_konulari' => [
                    ['kod' => 'S1', 'madde' => 'Meslek hastalıklarının sebepleri', 'dakika' => 90, 'dahil' => true],
                ],
                'teknik_konular' => [
                    ['kod' => 'T1', 'madde' => 'Kimyasal, fiziksel ve ergonomik risk etmenleri', 'dakika' => 90, 'dahil' => true],
                    ['kod' => 'T2', 'madde' => 'Elle kaldırma ve taşıma', 'dakika' => 90, 'dahil' => true],
                ],
                'isyerine_ozgu' => [
                    'sektor' => 'İnşaat',
                    'maddeler' => [
                        ['madde' => 'Yüksekte Çalışma ve İskele Güvenliği', 'dakika' => 90, 'dahil' => true],
                        ['madde' => 'Kalıp ve Demir İşlerinde İş Güvenliği', 'dakika' => 90, 'dahil' => true],
                        ['madde' => 'Dahil Edilmeyen Konu', 'dakika' => 30, 'dahil' => false],
                    ],
                ],
            ],
        ]);

        Livewire::test(YillikEgitimPlani::class)
            ->set('firmaId', $firma->id)
            ->set('yil', 2026)
            ->callAction('egitimKatilimdanGuncelle', data: [
                'kaynak_id' => 'katilim:'.$katilim->id,
                'bolumler' => ['genel', 'saglik', 'teknik', 'ise_ozgu'],
                'islem' => 'guncelle',
            ])
            ->assertHasNoActionErrors()
            ->assertNotified();

        $guncel = collect($plan->fresh()->egitimler);

        $this->assertSame(['Çalışma mevzuatı ile ilgili bilgiler'], $guncel->where('kategori', 'genel')->pluck('konu')->values()->all());
        $this->assertSame(['Meslek hastalıklarının sebepleri'], $guncel->where('kategori', 'saglik')->pluck('konu')->values()->all());
        $this->assertSame([
            'Kimyasal, fiziksel ve ergonomik risk etmenleri',
            'Elle kaldırma ve taşıma',
        ], $guncel->where('kategori', 'teknik')->pluck('konu')->values()->all());
        $this->assertSame([
            'Yüksekte Çalışma ve İskele Güvenliği',
            'Kalıp ve Demir İşlerinde İş Güvenliği',
        ], $guncel->where('kategori', 'ise_ozgu')->pluck('konu')->values()->all());

        // 5. Bölüm (Diğer Eğitimler) dokunulmadan korunmalı
        $this->assertSame($oncekiDigerSayisi, $guncel->where('kategori', 'diger')->count());

        // RG 02.04.2026 saat toplamları dengeli ve uyumlu kalmalı
        $ozet = YillikEgitimPlanlayici::ozet($guncel->all(), $firma);
        $this->assertTrue($ozet['uyumlu']);
        $this->assertSame(16.0, $ozet['ilk_toplam']);
    }

    public function test_yalniz_secilen_bolumler_guncellenir_diger_bolumlere_dokunulmaz(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create([
            'tehlike_sinifi' => 'tehlikeli',
            'nace_kodu' => '25.62.01',
        ]);
        $plan = YillikPlan::firmaYilIcin($firma, 2026);
        $oncekiGenel = collect($plan->egitimler)->where('kategori', 'genel')->pluck('konu')->values()->all();
        $oncekiSaglik = collect($plan->egitimler)->where('kategori', 'saglik')->pluck('konu')->values()->all();

        $katilim = EgitimKatilim::create([
            'firma_id' => $firma->id,
            'baslik_anahtari' => 'genel',
            'egitim_turu' => 'ilk',
            'belge_tarihi' => '2026-04-10',
            'konu_secimleri' => [
                'tip' => 'genel',
                'genel_konular' => [['madde' => 'Değişmemeli Genel', 'dakika' => 60, 'dahil' => true]],
                'saglik_konulari' => [['madde' => 'Değişmemeli Sağlık', 'dakika' => 60, 'dahil' => true]],
                'teknik_konular' => [['kod' => 'T4', 'madde' => 'Yangın ve yangından korunma', 'dakika' => 90, 'dahil' => true]],
                'isyerine_ozgu' => [
                    'maddeler' => [
                        ['madde' => 'CNC Torna ve Freze Tezgahlarında Güvenlik', 'dakika' => 90, 'dahil' => true],
                    ],
                ],
            ],
        ]);

        Livewire::test(YillikEgitimPlani::class)
            ->set('firmaId', $firma->id)
            ->set('yil', 2026)
            ->callAction('egitimKatilimdanGuncelle', data: [
                'kaynak_id' => 'katilim:'.$katilim->id,
                'bolumler' => ['ise_ozgu'],
                'islem' => 'guncelle',
            ])
            ->assertHasNoActionErrors();

        $guncel = collect($plan->fresh()->egitimler);
        $this->assertSame($oncekiGenel, $guncel->where('kategori', 'genel')->pluck('konu')->values()->all());
        $this->assertSame($oncekiSaglik, $guncel->where('kategori', 'saglik')->pluck('konu')->values()->all());
        $this->assertSame(['CNC Torna ve Freze Tezgahlarında Güvenlik'], $guncel->where('kategori', 'ise_ozgu')->pluck('konu')->values()->all());
    }

    public function test_eslesen_konularda_mevcut_tamamlandi_ve_planlandi_aylari_korunur(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['tehlike_sinifi' => 'tehlikeli']);
        $plan = YillikPlan::firmaYilIcin($firma, 2026);

        $egitimler = $plan->egitimler;
        $g1Idx = collect($egitimler)->search(fn ($e) => ($e['kod'] ?? null) === 'G1');
        $this->assertNotFalse($g1Idx);

        $ozelAylar = array_fill(0, 12, 'bos');
        $ozelAylar[1] = 'tamamlandi'; // Şubat G
        $ozelAylar[8] = 'planlandi';  // Eylül P
        $egitimler[$g1Idx]['aylar'] = $ozelAylar;
        $plan->update(['egitimler' => $egitimler]);

        $katilim = EgitimKatilim::create([
            'firma_id' => $firma->id,
            'baslik_anahtari' => 'genel',
            'egitim_turu' => 'ilk',
            'belge_tarihi' => '2026-02-20',
            'konu_secimleri' => [
                'tip' => 'genel',
                'genel_konular' => [
                    ['kod' => 'G1', 'madde' => 'Çalışma mevzuatı ile ilgili bilgiler', 'dakika' => 60, 'dahil' => true],
                ],
                'saglik_konulari' => [],
                'teknik_konular' => [],
                'isyerine_ozgu' => ['maddeler' => []],
            ],
        ]);

        Livewire::test(YillikEgitimPlani::class)
            ->set('firmaId', $firma->id)
            ->set('yil', 2026)
            ->callAction('egitimKatilimdanGuncelle', data: [
                'kaynak_id' => 'katilim:'.$katilim->id,
                'bolumler' => ['genel'],
                'islem' => 'guncelle',
            ]);

        $g1 = collect($plan->fresh()->egitimler)->firstWhere('kod', 'G1');
        $this->assertNotNull($g1);
        $this->assertSame('tamamlandi', $g1['aylar'][1]);
        $this->assertSame('planlandi', $g1['aylar'][8]);
    }

    public function test_ekle_modu_mevcut_konulari_silmeden_yalniz_eksikleri_ekler(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['tehlike_sinifi' => 'cok_tehlikeli']);
        $plan = YillikPlan::firmaYilIcin($firma, 2026);
        $oncekiIseOzgu = collect($plan->egitimler)->where('kategori', 'ise_ozgu')->pluck('konu')->values()->all();

        $katilim = EgitimKatilim::create([
            'firma_id' => $firma->id,
            'baslik_anahtari' => 'genel',
            'egitim_turu' => 'ilk',
            'belge_tarihi' => '2026-05-01',
            'konu_secimleri' => [
                'tip' => 'genel',
                'genel_konular' => [],
                'saglik_konulari' => [],
                'teknik_konular' => [],
                'isyerine_ozgu' => [
                    'maddeler' => [
                        ['madde' => 'Kule Vinç İşaretçi ve Sapancı Güvenliği', 'dakika' => 60, 'dahil' => true],
                    ],
                ],
            ],
        ]);

        Livewire::test(YillikEgitimPlani::class)
            ->set('firmaId', $firma->id)
            ->set('yil', 2026)
            ->callAction('egitimKatilimdanGuncelle', data: [
                'kaynak_id' => 'katilim:'.$katilim->id,
                'bolumler' => ['ise_ozgu'],
                'islem' => 'ekle',
            ]);

        $sonra = collect($plan->fresh()->egitimler)->where('kategori', 'ise_ozgu')->pluck('konu')->values()->all();
        foreach ($oncekiIseOzgu as $eski) {
            $this->assertContains($eski, $sonra);
        }
        $this->assertContains('Kule Vinç İşaretçi ve Sapancı Güvenliği', $sonra);
    }

    public function test_baska_firmanin_egitim_katilim_kaydi_idor_korumasiyla_reddedilir(): void
    {
        $firmaA = Firma::factory()->for($this->uzman)->create(['tehlike_sinifi' => 'tehlikeli']);
        $digerUzman = User::factory()->create();
        $firmaB = Firma::factory()->for($digerUzman)->create(['tehlike_sinifi' => 'tehlikeli']);

        $planA = YillikPlan::firmaYilIcin($firmaA, 2026);
        $onceki = $planA->egitimler;

        $yabanciKatilim = EgitimKatilim::create([
            'firma_id' => $firmaB->id,
            'baslik_anahtari' => 'genel',
            'egitim_turu' => 'ilk',
            'belge_tarihi' => '2026-05-01',
            'konu_secimleri' => [
                'tip' => 'genel',
                'genel_konular' => [['madde' => 'Yabancı Firma Gizli Konusu', 'dakika' => 60, 'dahil' => true]],
                'saglik_konulari' => [],
                'teknik_konular' => [],
                'isyerine_ozgu' => ['maddeler' => []],
            ],
        ]);

        $component = Livewire::test(YillikEgitimPlani::class)
            ->set('firmaId', $firmaA->id)
            ->set('yil', 2026);

        $sonuc = $component->instance()->egitimKatilimdan4BolumGuncelle(
            'katilim:'.$yabanciKatilim->id,
            ['genel', 'saglik', 'teknik', 'ise_ozgu'],
            'guncelle',
        );

        $this->assertFalse($sonuc['ok']);
        $this->assertSame($onceki, $planA->fresh()->egitimler);
    }

    public function test_varsayilan_sablon_kayitli_katilim_olmasa_da_4_bolumu_gunceller(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create([
            'tehlike_sinifi' => 'az_tehlikeli',
            'nace_kodu' => '62.01.01',
        ]);
        $plan = YillikPlan::firmaYilIcin($firma, 2026);
        $plan->update(['egitimler' => []]);

        Livewire::test(YillikEgitimPlani::class)
            ->set('firmaId', $firma->id)
            ->set('yil', 2026)
            ->callAction('egitimKatilimdanGuncelle', data: [
                'kaynak_id' => 'varsayilan',
                'bolumler' => ['genel', 'saglik', 'teknik', 'ise_ozgu'],
                'islem' => 'guncelle',
            ])
            ->assertHasNoActionErrors();

        $guncel = collect($plan->fresh()->egitimler);
        $this->assertGreaterThan(0, $guncel->where('kategori', 'genel')->count());
        $this->assertGreaterThan(0, $guncel->where('kategori', 'saglik')->count());
        $this->assertGreaterThan(0, $guncel->where('kategori', 'teknik')->count());
    }
}
