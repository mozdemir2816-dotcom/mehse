<?php

namespace Tests\Feature;

use App\Filament\Pages\KaldirmaPlani as KaldirmaPlaniSayfasi;
use App\Models\Firma;
use App\Models\IsEkipmani;
use App\Models\KaldirmaPlani;
use App\Models\User;
use App\Support\KaldirmaPlaniHesaplayici;
use App\Support\KaldirmaPlaniSemaUretici;
use App\Support\KaldirmaPlaniUretici;
use App\Support\SayfaAileleri;
use DOMDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Livewire\Livewire;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;

class KaldirmaPlaniTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uzman = User::factory()->create();
        $this->actingAs($this->uzman);
    }

    public function test_doluluk_orani_esikleri_yesil_sari_kirmizi_ve_yasak_hesaplanir(): void
    {
        // <= %75 yeşil (standart)
        $yesil = KaldirmaPlaniHesaplayici::hesapla([
            'yuk_agirligi_kg' => 6000,
            'dara_agirligi_kg' => 1500,
            'vinc_kapasitesi_kg' => 10000,
        ]);
        $this->assertSame(7500.0, $yesil['toplam_yuk_kg']);
        $this->assertSame(75.0, $yesil['doluluk_orani']);
        $this->assertSame('yesil', $yesil['risk_seviyesi']);
        $this->assertSame('standart', $yesil['kaldirma_sinifi']);
        $this->assertFalse($yesil['kaldirma_yasak']);

        // %75,1 - %85 sarı (kritik)
        $sari = KaldirmaPlaniHesaplayici::hesapla([
            'yuk_agirligi_kg' => 7500,
            'dara_agirligi_kg' => 500,
            'vinc_kapasitesi_kg' => 10000,
        ]);
        $this->assertSame(80.0, $sari['doluluk_orani']);
        $this->assertSame('sari', $sari['risk_seviyesi']);
        $this->assertSame('kritik', $sari['kaldirma_sinifi']);
        $this->assertFalse($sari['kaldirma_yasak']);

        // > %85 - %100 kırmızı (yüksek risk, onay yine de engellenmez)
        $kirmizi = KaldirmaPlaniHesaplayici::hesapla([
            'yuk_agirligi_kg' => 8600,
            'dara_agirligi_kg' => 400,
            'vinc_kapasitesi_kg' => 10000,
        ]);
        $this->assertSame(90.0, $kirmizi['doluluk_orani']);
        $this->assertSame('kirmizi', $kirmizi['risk_seviyesi']);
        $this->assertSame('kritik', $kirmizi['kaldirma_sinifi']);
        $this->assertFalse($kirmizi['kaldirma_yasak']);

        // > %100 kesin kaldırma yasağı
        $yasak = KaldirmaPlaniHesaplayici::hesapla([
            'yuk_agirligi_kg' => 10200,
            'dara_agirligi_kg' => 300,
            'vinc_kapasitesi_kg' => 10000,
        ]);
        $this->assertSame(105.0, $yasak['doluluk_orani']);
        $this->assertSame('kirmizi', $yasak['risk_seviyesi']);
        $this->assertTrue($yasak['kaldirma_yasak']);
        $this->assertStringContainsString('Kaldırma Yapılamaz', $yasak['risk_etiketi']);
    }

    public function test_sapan_aci_katsayilari_kilit_wll_ruzgar_ve_vize_uyarilari(): void
    {
        $this->assertSame(1.0, KaldirmaPlaniHesaplayici::sapanKatsayisi(1, 0));
        $this->assertSame(1.4, KaldirmaPlaniHesaplayici::sapanKatsayisi(2, 45));
        $this->assertSame(1.0, KaldirmaPlaniHesaplayici::sapanKatsayisi(2, 60));
        $this->assertSame(2.1, KaldirmaPlaniHesaplayici::sapanKatsayisi(3, 45));
        $this->assertSame(2.1, KaldirmaPlaniHesaplayici::sapanKatsayisi(4, 30));
        $this->assertSame(1.5, KaldirmaPlaniHesaplayici::sapanKatsayisi(4, 60));
        $this->assertSame(0.0, KaldirmaPlaniHesaplayici::sapanKatsayisi(2, 65));

        $h = KaldirmaPlaniHesaplayici::hesapla([
            'vinc_tipi' => 'mobil',
            'yuk_agirligi_kg' => 4000,
            'dara_agirligi_kg' => 200,
            'vinc_kapasitesi_kg' => 10000,
            'calisma_yaricapi_m' => 9,
            'bom_uzunlugu_m' => 18,
            'vinc_vize_durumu' => 'dolmus',
            'sapan_bilgisi' => [
                'tip' => 'celik_halat',
                'kol_sayisi' => 2,
                'sapan_acisi_derece' => 65,
                'tek_kol_wll_kg' => 3000,
            ],
            'kontrol_listesi' => [
                'ruzgar_hizi_ms' => 15.5,
                'enerji_hatti' => 'uygun_degil',
            ],
        ]);

        // acos(9/18) = 60.0 derece
        $this->assertSame(60.0, $h['bom_acisi_derece']);
        $this->assertSame('kirmizi', $h['sapan']['sapan_risk']);
        $mesajlar = implode(' | ', array_column($h['uyarilar'], 'mesaj'));
        $this->assertStringContainsString('60° üzeri', $mesajlar);
        $this->assertStringContainsString('periyodik muayene vizesi dolmuş', $mesajlar);
        $this->assertStringContainsString('Rüzgar hızı', $mesajlar);
        $this->assertStringContainsString('Havai enerji hattı', $mesajlar);

        // Kilit/mapa WLL kol başına gerilmeden düşükse kırmızı uyarı
        $kilit = KaldirmaPlaniHesaplayici::hesapla([
            'yuk_agirligi_kg' => 4200,
            'dara_agirligi_kg' => 0,
            'vinc_kapasitesi_kg' => 10000,
            'sapan_bilgisi' => [
                'kol_sayisi' => 2,
                'sapan_acisi_derece' => 45, // M=1.4 → kol başı 3000 kg
                'tek_kol_wll_kg' => 3500,
                'kilit_mapa_wll_kg' => 2000,
            ],
        ]);
        $this->assertStringContainsString('Kilit/mapa WLL', implode(' | ', array_column($kilit['uyarilar'], 'mesaj')));
    }

    public function test_yuzde_yuz_ustu_dolulukta_onaylandi_olarak_kayit_hem_modelde_hem_arayuzde_engellenir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();

        // 1) Model düzeyinde engelleme
        $this->expectException(InvalidArgumentException::class);
        try {
            KaldirmaPlani::create([
                'firma_id' => $firma->id,
                'user_id' => $this->uzman->id,
                'plan_adi' => 'Aşırı Yük Denemesi',
                'plan_tarihi' => now()->toDateString(),
                'durum' => 'onaylandi',
                'vinc_tipi' => 'mobil',
                'yuk_agirligi_kg' => 9500,
                'dara_agirligi_kg' => 1000,
                'vinc_kapasitesi_kg' => 10000,
            ]);
        } finally {
            $this->assertSame(0, KaldirmaPlani::where('firma_id', $firma->id)->count());

            // 2) Livewire UI düzeyinde onaylandi engellenir, taslak olarak kayıt serbesttir
            Livewire::test(KaldirmaPlaniSayfasi::class)
                ->set('firmaId', $firma->id)
                ->set('planAdi', 'Ağır Trafo Kaldırma')
                ->set('yukAgirligiKg', 9500)
                ->set('daraAgirligiKg', 1000)
                ->set('vincKapasitesiKg', 10000)
                ->set('durum', 'onaylandi')
                ->call('kaydet')
                ->assertNotified('Kaldırma Yapılamaz — Onay Engellendi');

            $this->assertSame(0, KaldirmaPlani::where('firma_id', $firma->id)->count());

            Livewire::test(KaldirmaPlaniSayfasi::class)
                ->set('firmaId', $firma->id)
                ->set('planAdi', 'Ağır Trafo Kaldırma (Taslak)')
                ->set('yukAgirligiKg', 9500)
                ->set('daraAgirligiKg', 1000)
                ->set('vincKapasitesiKg', 10000)
                ->set('durum', 'taslak')
                ->call('kaydet')
                ->assertNotified('Kaldırma planı kaydedildi');

            $kayit = KaldirmaPlani::where('firma_id', $firma->id)->sole();
            $this->assertSame('taslak', $kayit->durum);
            $this->assertSame(105.0, $kayit->doluluk_orani);
            $this->assertSame('kirmizi', $kayit->risk_seviyesi);
        }
    }

    public function test_is_ekipmani_secimi_vinc_bilgilerini_kapasiteyi_ve_vize_durumunu_doldurur(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();
        $ekipman = IsEkipmani::create([
            'firma_id' => $firma->id,
            'user_id' => $this->uzman->id,
            'kategori' => 'kaldirma_iletme',
            'tip' => 'tavan_vinci',
            'ekipman_adi' => '10 Ton Köprülü Tavan Vinci',
            'marka_model' => 'BVS-10T',
            'seri_no' => 'SN-2026-88',
            'kapasite' => '10 ton',
            'periyot_ay' => 12,
            'son_muayene_tarihi' => now()->subMonths(14)->toDateString(),
            'sonraki_vize_tarihi' => now()->subMonths(2)->toDateString(),
            'sonuc' => 'uygun',
            'aktif' => true,
        ]);

        Livewire::test(KaldirmaPlaniSayfasi::class)
            ->set('firmaId', $firma->id)
            ->set('isEkipmaniId', $ekipman->id)
            ->assertSet('vincTipi', 'koprulu_tavan')
            ->assertSet('vincKapasitesiKg', 10000.0)
            ->assertSet('vincSeriNo', 'SN-2026-88')
            ->assertSet('vincVizeDurumu', 'dolmus')
            ->set('planAdi', 'Pres Kalıbı Taşıma')
            ->set('yukAgirligiKg', 6000)
            ->set('daraAgirligiKg', 500)
            ->set('durum', 'onaylandi')
            ->call('kaydet')
            ->assertNotified('Kaldırma planı kaydedildi');

        $plan = KaldirmaPlani::where('firma_id', $firma->id)->sole();
        $this->assertSame($ekipman->id, $plan->is_ekipmani_id);
        $this->assertSame('onaylandi', $plan->durum);
        $this->assertSame(65.0, $plan->doluluk_orani);
        $this->assertStringStartsWith('KLD-', (string) $plan->belge_no);
    }

    public function test_yetki_izolasyonu_baska_kullanicinin_firmasi_ve_plani_erisilemez(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['unvan' => 'Kendi Firmam A.Ş.']);
        $baskaKullanici = User::factory()->create();
        $baskaFirma = Firma::factory()->for($baskaKullanici)->create(['unvan' => 'Başka Firma Ltd.']);

        $baskaPlan = KaldirmaPlani::create([
            'firma_id' => $baskaFirma->id,
            'user_id' => $baskaKullanici->id,
            'plan_adi' => 'Gizli Plan',
            'plan_tarihi' => now()->toDateString(),
            'durum' => 'taslak',
            'vinc_tipi' => 'mobil',
            'yuk_agirligi_kg' => 2000,
            'dara_agirligi_kg' => 200,
            'vinc_kapasitesi_kg' => 5000,
        ]);

        // Sayfa yüklenir ve sekme şeridi 'ekipman' ailesinde görünür
        $sekmeler = SayfaAileleri::sekmeler([KaldirmaPlaniSayfasi::class]);
        $this->assertContains('Kaldırma Planı', array_column($sekmeler, 'etiket'));

        // Başka kullanıcının firması seçilemez / planı yüklenip silinemez
        Livewire::test(KaldirmaPlaniSayfasi::class)
            ->assertSee('Kendi Firmam A.Ş.')
            ->assertDontSee('Başka Firma Ltd.')
            ->set('firmaId', $baskaFirma->id)
            ->set('planAdi', 'Yetkisiz Kayıt')
            ->call('kaydet')
            ->assertNotified('Önce firma seçin');

        $this->assertSame(1, KaldirmaPlani::where('firma_id', $baskaFirma->id)->count());

        Livewire::test(KaldirmaPlaniSayfasi::class)
            ->set('firmaId', $firma->id)
            ->call('planYukle', $baskaPlan->id)
            ->assertSet('seciliId', null)
            ->call('planSil', $baskaPlan->id);

        $this->assertDatabaseHas('kaldirma_planlari', ['id' => $baskaPlan->id]);
    }

    public function test_2b_svg_sema_gecerli_xml_ve_a4_pdf_uretir(): void
    {
        foreach (['mobil', 'kule', 'koprulu_tavan'] as $tip) {
            $svg = KaldirmaPlaniSemaUretici::svg([
                'vinc_tipi' => $tip,
                'yuk_agirligi_kg' => 4500,
                'dara_agirligi_kg' => 500,
                'vinc_kapasitesi_kg' => 8000,
                'calisma_yaricapi_m' => 12,
                'bom_uzunlugu_m' => 20,
                'kaldirma_yuksekligi_m' => 9,
                'sapan_bilgisi' => ['kol_sayisi' => 4, 'sapan_acisi_derece' => 45, 'tek_kol_wll_kg' => 3000],
                'kontrol_listesi' => ['enerji_hatti' => 'uygun_degil'],
            ]);

            $dom = new DOMDocument;
            $this->assertTrue($dom->loadXML($svg), "SVG geçerli XML değil: {$tip}");
            $this->assertStringContainsString('viewBox="0 0 720 285"', $svg);
            $this->assertStringContainsString('data:image/svg+xml;base64,', KaldirmaPlaniSemaUretici::dataUri(['vinc_tipi' => $tip]));
        }

        $firma = Firma::factory()->for($this->uzman)->create(['unvan' => 'Örnek Mühendislik A.Ş.']);
        $plan = KaldirmaPlani::create([
            'firma_id' => $firma->id,
            'user_id' => $this->uzman->id,
            'plan_adi' => 'Chiller Ünitesi Çatı Montajı',
            'calisma_alani' => 'B Blok Çatı',
            'plan_tarihi' => now()->toDateString(),
            'durum' => 'onaylandi',
            'vinc_tipi' => 'mobil',
            'vinc_adi' => 'Liebherr LTM 1055 (55T)',
            'vinc_seri_no' => 'LTM-5501',
            'vinc_vize_tarihi' => now()->addMonths(6)->toDateString(),
            'vinc_vize_durumu' => 'gecerli',
            'yuk_tanimi' => 'Chiller Soğutma Grubu',
            'yuk_agirligi_kg' => 4200,
            'dara_agirligi_kg' => 300,
            'vinc_kapasitesi_kg' => 6500,
            'calisma_yaricapi_m' => 11,
            'bom_uzunlugu_m' => 22,
            'kaldirma_yuksekligi_m' => 14,
            'sapan_bilgisi' => [
                'tip' => 'polyester_bez',
                'kol_sayisi' => 4,
                'sapan_acisi_derece' => 45,
                'tek_kol_wll_kg' => 3000,
                'kilit_mapa_wll_kg' => 3250,
            ],
            'kontrol_listesi' => [
                'ruzgar_hizi_ms' => 7.5,
                'zemin_takoz' => 'uygun',
                'enerji_hatti' => 'uygun',
            ],
            'imzalar' => [
                'operator_ad' => 'Ali Kaya',
                'operator_belge' => 'G-12345',
                'isaretci_ad' => 'Veli Demir',
                'sorumlu_ad' => 'Mehmet Yılmaz',
                'igu_ad' => 'Ayşe Öztürk',
                'isveren_ad' => 'Hasan Çelik',
            ],
            'ozel_notlar' => 'Kaldırma sırasında kuzey kapısı yaya trafiğine kapatılacaktır.',
        ]);

        $pdfBytes = KaldirmaPlaniUretici::pdfIcerik($plan);
        $this->assertStringStartsWith('%PDF', $pdfBytes);
        $this->assertGreaterThan(5000, strlen($pdfBytes));

        $resp = KaldirmaPlaniUretici::pdf($plan);
        $this->assertInstanceOf(StreamedResponse::class, $resp);

        // Livewire üzerinden PDF indirme
        Livewire::test(KaldirmaPlaniSayfasi::class)
            ->set('firmaId', $firma->id)
            ->call('planYukle', $plan->id)
            ->call('pdfIndir')
            ->assertFileDownloaded();
    }
}
