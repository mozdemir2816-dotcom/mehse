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

    public function test_nace_bos_firmada_yillik_egitim_plani_4_bolum_konulari_matbu_forma_gelir(): void
    {
        // NACE kodu boş -> naceSektoru() null döner (önceden erken çıkış yüzünden "Sektör seçilmedi." basılıyordu!)
        $firma = Firma::factory()->for($this->uzman)->create([
            'unvan' => 'NACE Boş Özel Firma A.Ş.',
            'tehlike_sinifi' => 'cok_tehlikeli',
            'nace_kodu' => null,
        ]);

        // 2027 yılına hazırlanmış Yıllık Eğitim Planı 4. Bölüm konuları (mevcut yılda plan yok)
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

        $this->assertContains('Yüksekte Çalışma ve Yaşam Hattı Kullanımı', $ozguMaddeler);
        $this->assertContains('Vinç ve Kaldırma Aksesuarları Güvenliği', $ozguMaddeler);

        // Blade şablonunda "Sektör seçilmedi." yerine gerçek konular basılmalı
        $html = view('pdf.egitim-katilim', [
            'kayit' => $veri['kayit'],
            'firma' => $firma,
            'icerik' => $veri['icerik'],
            'imzali' => false,
            'dil' => 'tr',
        ])->render();

        $this->assertStringNotContainsString('Sektör seçilmedi.', $html);
        $this->assertStringContainsString('Yüksekte Çalışma ve Yaşam Hattı Kullanımı', $html);
        $this->assertStringContainsString('Vinç ve Kaldırma Aksesuarları Güvenliği', $html);

        // Matbu Başlangıç Paketi üzerinden gerçek PDF üretimi de sorunsuz olmalı
        $belgeler = YeniFirmaMatbuPaketi::belgeler($firma, ['egitim_katilim'], false, true, true);
        $this->assertNotEmpty($belgeler);
        $this->assertStringStartsWith('%PDF', $belgeler[0]['pdf']);
    }

    public function test_son_tekrar_veya_is_kolu_egitim_formu_ve_sonradan_eklenen_yep_konulari_matbuda_birlesir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create([
            'unvan' => 'Güncel Eğitim Şantiye Ltd.',
            'tehlike_sinifi' => 'cok_tehlikeli',
            'nace_kodu' => null,
        ]);

        // 1) 6 ay önce 4. bölümü boş eski bir genel form kaydedilmiş
        $eskiIcerik = EgitimIcerikOlusturucu::olustur('genel', null, 'cok_tehlikeli', 'ilk');
        EgitimKatilim::create([
            'firma_id' => $firma->id,
            'baslik_anahtari' => 'genel',
            'egitim_turu' => 'ilk',
            'egitim_sekli' => 'yuz_yuze',
            'belge_tarihi' => now()->subMonths(6)->toDateString(),
            'is_kolu' => null,
            'konu_secimleri' => $eskiIcerik,
            'katilimcilar' => [],
        ]);

        // 2) Geçen hafta yapılan EN SON form: 'tekrar' (yenileme) + iş kolu dolu + özel 4. bölüm konulu
        $sonIcerik = EgitimIcerikOlusturucu::olustur('genel', 'ozel', 'cok_tehlikeli', 'tekrar');
        $sonIcerik['isyerine_ozgu'] = [
            'sektor' => 'Firmaya özgü (Saha)',
            'maddeler' => [
                ['madde' => 'Kule Vinç İşaretçiliği ve Sapanlama', 'dakika' => 90, 'dahil' => true],
                ['madde' => 'Kalıp İskelesi Kurulum Güvenliği', 'dakika' => 90, 'dahil' => true],
            ],
        ];
        EgitimKatilim::create([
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

        // 3) Son formdan SONRA Yıllık Eğitim Planı 4. Bölüm'e yeni bir işe özgü konu eklendi
        YillikPlan::create([
            'firma_id' => $firma->id,
            'yil' => (int) now()->year,
            'faaliyetler' => [],
            'egitimler' => [
                [
                    'konu' => 'Kule Vinç İşaretçiliği ve Sapanlama',
                    'kategori' => 'ise_ozgu',
                    'egitici' => 'İŞ GÜVENLİĞİ UZMANI',
                    'hafta' => 2,
                    'aylar' => array_fill(0, 12, 'planlandi'),
                ],
                [
                    'konu' => 'YEP Eklenen Dış Cephe Asma İskele Güvenliği',
                    'kategori' => 'ise_ozgu',
                    'egitici' => 'İŞ GÜVENLİĞİ UZMANI',
                    'hafta' => 2,
                    'aylar' => array_fill(0, 12, 'planlandi'),
                ],
            ],
            'degerlendirmeler' => [],
        ]);

        $veri = EgitimKatilimUretici::firmaBosFormVerisi($firma, 'genel', false, true);
        $maddeler = collect($veri['icerik']['isyerine_ozgu']['maddeler'] ?? [])->where('dahil', true)->pluck('madde')->all();

        $this->assertSame('tekrar', $veri['kayit']->egitim_turu);
        $this->assertContains('Kule Vinç İşaretçiliği ve Sapanlama', $maddeler);
        $this->assertContains('Kalıp İskelesi Kurulum Güvenliği', $maddeler);
        $this->assertContains('YEP Eklenen Dış Cephe Asma İskele Güvenliği', $maddeler);
        // Tekrarlanan konu çoğaltılmamalı
        $this->assertCount(1, array_keys($maddeler, 'Kule Vinç İşaretçiliği ve Sapanlama', true));
    }

    public function test_son_form_uzaktan_online_ise_matbu_formda_4_bolum_bos_kalmaz_yepten_gelir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create([
            'unvan' => 'Online Eğitim Alan Fabrika A.Ş.',
            'tehlike_sinifi' => 'tehlikeli',
            'nace_kodu' => null,
        ]);

        // Yıllık Eğitim Planı'nda firmanın 4. bölüm konuları tanımlı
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

        // En son yapılan oturum UZAKTAN (online): RG 02.04.2026 gereği 4. bölüm dahil=false!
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
        $this->assertContains('CNC ve Pres Makinelerinde Güvenli Çalışma', $aktifOzgu);

        $html = view('pdf.egitim-katilim', [
            'kayit' => $veri['kayit'],
            'firma' => $firma,
            'icerik' => $veri['icerik'],
            'imzali' => false,
            'dil' => 'tr',
        ])->render();

        $this->assertStringNotContainsString('Bu oturumda yok', $html);
        $this->assertStringContainsString('CNC ve Pres Makinelerinde Güvenli Çalışma', $html);
    }
}
