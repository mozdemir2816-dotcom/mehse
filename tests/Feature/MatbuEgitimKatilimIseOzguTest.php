<?php

namespace Tests\Feature;

use App\Models\EgitimKatilim;
use App\Models\Firma;
use App\Models\User;
use App\Models\YillikPlan;
use App\Support\EgitimIcerikOlusturucu;
use App\Support\EgitimKatilimUretici;
use App\Support\YeniFirmaMatbuPaketi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MatbuEgitimKatilimIseOzguTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uzman = User::factory()->create();
        $this->actingAs($this->uzman);
    }

    public function test_insaat_firmasinda_yep_4_bolumde_5_konu_varsa_matbuda_tam_5_konu_cikar_18_konuya_sismez(): void
    {
        // Düzkaya senaryosu: NACE 41.00.01 (inşaat) + iş kalemleri seçili + kütüphanede çok konu var,
        // ama firmanın Yıllık Eğitim Planı 4. bölümünde TAM 5 konu tanımlı!
        $firma = Firma::factory()->for($this->uzman)->create([
            'unvan' => 'Düzkaya Yapı Mühendislik Ltd. Şti.',
            'tehlike_sinifi' => 'cok_tehlikeli',
            'nace_kodu' => '41.00.01',
            'is_kalemleri' => ['hafriyat_kazi', 'kalip_isleri', 'demir_beton'],
        ]);

        $besKonu = [
            'Yüksekte Çalışma ve Yaşam Hattı Kullanımı',
            'Kazı ve Şev Güvenliği',
            'Kalıp ve İskele Kurulum Kuralları',
            'Kaldırma Araçları ve Saha Trafiği',
            'Şantiye Elektrik Tesisatı ve Topraklama',
        ];

        YillikPlan::create([
            'firma_id' => $firma->id,
            'yil' => (int) now()->year,
            'faaliyetler' => [],
            'egitimler' => collect($besKonu)->map(fn (string $k) => [
                'konu' => $k,
                'kategori' => 'ise_ozgu',
                'egitici' => 'İŞ GÜVENLİĞİ UZMANI',
                'hafta' => 2,
                'aylar' => array_fill(0, 12, 'planlandi'),
            ])->all(),
            'degerlendirmeler' => [],
        ]);

        $veri = EgitimKatilimUretici::firmaBosFormVerisi($firma, 'genel', false, true);
        $maddeler = collect($veri['icerik']['isyerine_ozgu']['maddeler'] ?? [])
            ->where('dahil', true)
            ->pluck('madde')
            ->all();

        // Kütüphane ve genel inşaat şablonu ÜSTÜNE YIĞILMAMALI — tam olarak firmanın 5 konusu!
        $this->assertSame($besKonu, $maddeler);
        $this->assertCount(5, $maddeler);
        $this->assertStringContainsString('Firmaya özgü', (string) ($veri['icerik']['isyerine_ozgu']['sektor'] ?? ''));

        $belgeler = YeniFirmaMatbuPaketi::belgeler($firma, ['egitim_katilim'], false, true, true);
        $this->assertNotEmpty($belgeler);
        $this->assertStringStartsWith('%PDF', $belgeler[0]['pdf']);
    }

    public function test_nace_bos_firmada_2027_yep_4_bolum_konulari_matbu_forma_birebir_gelir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create([
            'unvan' => 'NACE Boş Özel Firma A.Ş.',
            'tehlike_sinifi' => 'cok_tehlikeli',
            'nace_kodu' => null,
        ]);

        YillikPlan::create([
            'firma_id' => $firma->id,
            'yil' => (int) now()->year + 1,
            'faaliyetler' => [],
            'egitimler' => [
                [
                    'konu' => 'Yüksekte Çalışma ve Yaşam Hattı Kullanımı',
                    'kategori' => 'ise_ozgu',
                    'egitici' => 'İŞ GÜVENLİĞİ UZMANI',
                    'hafta' => 2,
                    'aylar' => array_fill(0, 12, 'planlandi'),
                ],
                [
                    'konu' => 'Vinç ve Kaldırma Aksesuarları Güvenliği',
                    'kategori' => 'ise_ozgu',
                    'egitici' => 'İŞ GÜVENLİĞİ UZMANI',
                    'hafta' => 2,
                    'aylar' => array_fill(0, 12, 'planlandi'),
                ],
            ],
            'degerlendirmeler' => [],
        ]);

        $veri = EgitimKatilimUretici::firmaBosFormVerisi($firma, 'genel', false, true);
        $ozguMaddeler = collect($veri['icerik']['isyerine_ozgu']['maddeler'] ?? [])->where('dahil', true)->pluck('madde')->all();

        $this->assertSame([
            'Yüksekte Çalışma ve Yaşam Hattı Kullanımı',
            'Vinç ve Kaldırma Aksesuarları Güvenliği',
        ], $ozguMaddeler);

        $html = view('pdf.egitim-katilim', [
            'kayit' => $veri['kayit'],
            'firma' => $firma,
            'icerik' => $veri['icerik'],
            'imzali' => false,
            'dil' => 'tr',
        ])->render();

        $this->assertStringNotContainsString('Sektör seçilmedi.', $html);
        $this->assertStringContainsString('Yüksekte Çalışma ve Yaşam Hattı Kullanımı', $html);
    }

    public function test_son_egitim_katilim_formu_ve_daha_yeni_yep_guncellemesi_sismeden_birebir_gelir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create([
            'unvan' => 'Güncel Eğitim Şantiye Ltd.',
            'tehlike_sinifi' => 'cok_tehlikeli',
            'nace_kodu' => '41.20.02',
            'is_kalemleri' => ['hafriyat_kazi', 'kalip_isleri'],
        ]);

        // 1) Geçen hafta yapılan EN SON form: tam 2 işe özgü konu (tekrar + iş kolu dolu)
        $sonIcerik = EgitimIcerikOlusturucu::olustur('genel', 'ozel', 'cok_tehlikeli', 'tekrar');
        $sonIcerik['isyerine_ozgu'] = [
            'sektor' => 'Firmaya özgü (Saha)',
            'maddeler' => [
                ['madde' => 'Kule Vinç İşaretçiliği ve Sapanlama', 'dakika' => 90, 'dahil' => true],
                ['madde' => 'Kalıp İskelesi Kurulum Güvenliği', 'dakika' => 90, 'dahil' => true],
            ],
        ];
        $sonForm = EgitimKatilim::create([
            'firma_id' => $firma->id,
            'baslik_anahtari' => 'genel',
            'sektor_anahtari' => 'ozel',
            'egitim_turu' => 'tekrar',
            'egitim_sekli' => 'yuz_yuze',
            'belge_tarihi' => now()->subDays(5)->toDateString(),
            'is_kolu' => 'Kaba İşler Ekibi',
            'konu_secimleri' => $sonIcerik,
            'katilimcilar' => [],
        ]);
        // Eski YEP kaydı (son formdan daha eski) -> son form kazanmalı ve TAM 2 konu gelmeli!
        $eskiPlan = YillikPlan::create([
            'firma_id' => $firma->id,
            'yil' => (int) now()->year,
            'faaliyetler' => [],
            'egitimler' => [
                ['konu' => 'Eski YEP Konusu', 'kategori' => 'ise_ozgu', 'egitici' => 'İGU', 'hafta' => 2, 'aylar' => array_fill(0, 12, 'planlandi')],
            ],
            'degerlendirmeler' => [],
        ]);
        $eskiPlan->forceFill(['updated_at' => now()->subDays(10)])->saveQuietly();
        $sonForm->forceFill(['updated_at' => now()->subDays(2)])->saveQuietly();

        $veri1 = EgitimKatilimUretici::firmaBosFormVerisi($firma, 'genel', false, true);
        $maddeler1 = collect($veri1['icerik']['isyerine_ozgu']['maddeler'] ?? [])->where('dahil', true)->pluck('madde')->all();
        $this->assertSame('tekrar', $veri1['kayit']->egitim_turu);
        $this->assertSame(['Kule Vinç İşaretçiliği ve Sapanlama', 'Kalıp İskelesi Kurulum Güvenliği'], $maddeler1);

        // 2) Kullanıcı son formdan SONRA YEP 4. bölümünü 3 yeni konuyla güncellerse -> tam o 3 YEP konusu gelir (şişme yok!)
        $eskiPlan->update([
            'egitimler' => [
                ['konu' => 'Güncel YEP Konu 1', 'kategori' => 'ise_ozgu', 'egitici' => 'İGU', 'hafta' => 2, 'aylar' => array_fill(0, 12, 'planlandi')],
                ['konu' => 'Güncel YEP Konu 2', 'kategori' => 'ise_ozgu', 'egitici' => 'İGU', 'hafta' => 2, 'aylar' => array_fill(0, 12, 'planlandi')],
                ['konu' => 'Güncel YEP Konu 3', 'kategori' => 'ise_ozgu', 'egitici' => 'İGU', 'hafta' => 2, 'aylar' => array_fill(0, 12, 'planlandi')],
            ],
        ]);
        $eskiPlan->forceFill(['updated_at' => now()])->saveQuietly();

        $veri2 = EgitimKatilimUretici::firmaBosFormVerisi($firma, 'genel', false, true);
        $maddeler2 = collect($veri2['icerik']['isyerine_ozgu']['maddeler'] ?? [])->where('dahil', true)->pluck('madde')->all();
        $this->assertSame(['Güncel YEP Konu 1', 'Güncel YEP Konu 2', 'Güncel YEP Konu 3'], $maddeler2);
    }

    public function test_son_form_uzaktan_online_ise_matbu_formda_4_bolum_bos_kalmaz_yepten_gelir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create([
            'unvan' => 'Online Eğitim Alan Fabrika A.Ş.',
            'tehlike_sinifi' => 'tehlikeli',
            'nace_kodu' => '25.11.01',
        ]);

        YillikPlan::create([
            'firma_id' => $firma->id,
            'yil' => (int) now()->year,
            'faaliyetler' => [],
            'egitimler' => [
                [
                    'konu' => 'CNC ve Pres Makinelerinde Güvenli Çalışma',
                    'kategori' => 'ise_ozgu',
                    'egitici' => 'İŞ GÜVENLİĞİ UZMANI',
                    'hafta' => 2,
                    'aylar' => array_fill(0, 12, 'planlandi'),
                ],
            ],
            'degerlendirmeler' => [],
        ]);

        $uzaktanIcerik = EgitimIcerikOlusturucu::olustur('genel', 'ozel', 'tehlikeli', 'tekrar');
        $uzaktanIcerik['isyerine_ozgu'] = [
            'sektor' => 'Firmaya özgü',
            'maddeler' => [
                ['madde' => 'CNC ve Pres Makinelerinde Güvenli Çalışma', 'dakika' => 180, 'dahil' => false],
            ],
        ];
        EgitimKatilim::create([
            'firma_id' => $firma->id,
            'baslik_anahtari' => 'genel',
            'egitim_turu' => 'tekrar',
            'egitim_sekli' => 'uzaktan',
            'belge_tarihi' => now()->toDateString(),
            'konu_secimleri' => $uzaktanIcerik,
            'katilimcilar' => [],
        ]);

        $veri = EgitimKatilimUretici::firmaBosFormVerisi($firma, 'genel', false, true);
        $aktifOzgu = collect($veri['icerik']['isyerine_ozgu']['maddeler'] ?? [])->where('dahil', true)->pluck('madde')->all();

        $this->assertSame('yuz_yuze', $veri['kayit']->egitim_sekli);
        $this->assertSame(['CNC ve Pres Makinelerinde Güvenli Çalışma'], $aktifOzgu);
    }
}
