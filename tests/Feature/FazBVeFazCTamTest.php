<?php

namespace Tests\Feature;

use App\Filament\Pages\FirmaCalisanlari;
use App\Filament\Pages\FirmaEkipmanlari;
use App\Filament\Pages\FirmaKimyasallari;
use App\Models\Calisan;
use App\Models\Firma;
use App\Models\IsEkipmani;
use App\Models\IsKazasiRaporu;
use App\Models\KimyasalUrun;
use App\Models\MeslekHastaligiBildirimi;
use App\Models\OlayKaydi;
use App\Models\Taseron;
use App\Models\User;
use App\Support\EkipmanEk3Meta;
use App\Support\KaseTemizleyici;
use App\Support\KimyasalKatalogVerisi;
use App\Support\PortfoyKarne;
use App\Support\ResmiBildirimUretici;
use App\Support\RiskSkorlama;
use App\Support\TaseronKoordinasyonUretici;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class FazBVeFazCTamTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uzman = User::factory()->create();
        $this->actingAs($this->uzman);
    }

    public function test_taseron_koordinasyon_pdf_word_ve_myk_eksik_takibi(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['unvan' => 'Demir İnşaat A.Ş.']);
        Taseron::create(['firma_id' => $firma->id, 'unvan' => 'Kaya Elektrik Ltd.', 'tur' => 'alt_isveren', 'aktif' => true]);

        Calisan::create(['firma_id' => $firma->id, 'ad_soyad' => 'MYK Eksik Usta', 'agir_tehlikeli_iste' => true, 'aktif' => true]);
        Calisan::create(['firma_id' => $firma->id, 'ad_soyad' => 'MYK Tam Usta', 'agir_tehlikeli_iste' => true, 'myk_belge_no' => 'MYK-2026-99', 'myk_gecerlilik' => now()->addYear()->toDateString(), 'aktif' => true]);

        $karne = PortfoyKarne::calisanKarne($firma);
        $this->assertCount(1, $karne['myk_eksik']);
        $this->assertSame('MYK Eksik Usta', $karne['myk_eksik'][0]->ad_soyad);

        $pdf = TaseronKoordinasyonUretici::pdf($firma);
        ob_start();
        $pdf->sendContent();
        $pdfBytes = (string) ob_get_clean();
        $this->assertStringStartsWith('%PDF-', $pdfBytes);

        $word = TaseronKoordinasyonUretici::word($firma);
        ob_start();
        $word->sendContent();
        $docxBytes = (string) ob_get_clean();
        $this->assertStringStartsWith('PK', $docxBytes);
    }

    public function test_resmi_bildirim_belgeleri_iskur_kolluk_sevk_ramak_kala_asbest_biyolojik(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['unvan' => 'Yıldız Fabrika A.Ş.']);
        $kaza = IsKazasiRaporu::create([
            'firma_id' => $firma->id,
            'calisan_ad_soyad' => 'Ali Kaya',
            'kaza_tarihi' => now()->toDateString(),
        ]);
        $mh = MeslekHastaligiBildirimi::create([
            'firma_id' => $firma->id,
            'calisan_ad_soyad' => 'Veli Demir',
            'ogrenme_kaynagi' => 'isyeri_hekimi',
            'ogrenme_tarihi' => now()->toDateString(),
            'meslek_hastaligi_tanisi' => 'Gürültüye bağlı işitme kaybı',
        ]);
        OlayKaydi::create([
            'firma_id' => $firma->id,
            'olay_tarihi' => now()->toDateString(),
            'olay_tipi' => 'ramak_kala',
            'olay_yeri' => 'Ana Depo',
            'olay_ozeti' => 'Forklift geçişinde yakın temas',
        ]);

        foreach ([
            ResmiBildirimUretici::hayatiTehlikeIskurPdf($firma),
            ResmiBildirimUretici::kollukBildirimPdf($kaza),
            ResmiBildirimUretici::meslekHastaligiSevkPdf($mh),
            ResmiBildirimUretici::ramakKalaDefteriPdf($firma),
            ResmiBildirimUretici::ozelYonetmelikFormuPdf($firma, 'asbest'),
            ResmiBildirimUretici::ozelYonetmelikFormuPdf($firma, 'biyolojik'),
        ] as $resp) {
            ob_start();
            $resp->sendContent();
            $this->assertStringStartsWith('%PDF-', (string) ob_get_clean());
        }

        $word = ResmiBildirimUretici::hayatiTehlikeIskurWord($firma);
        ob_start();
        $word->sendContent();
        $this->assertStringStartsWith('PK', (string) ob_get_clean());
    }

    public function test_bekra_esik_motoru_kdu_alanlari_ve_genisletilmis_katalog(): void
    {
        $this->assertGreaterThanOrEqual(40, count(KimyasalKatalogVerisi::katalog()));

        $firma = Firma::factory()->for($this->uzman)->create();
        KimyasalUrun::create([
            'firma_id' => $firma->id,
            'urun_adi' => 'Klor Gazı',
            'cas_no' => '7782-50-5',
            'miktar' => '15 ton',
            'ghs' => ['ghs03', 'ghs06'],
            'ozet' => ['miktar_sayi' => '15', 'birim' => 'ton', 'kdu_ad_soyad' => 'Dr. Ayşe KDU', 'kdu_sertifika_no' => 'KDU-A-0-1234', 'turkce_gbf_uygun' => true],
            'aktif' => true,
        ]);

        $bekra = KimyasalKatalogVerisi::bekraAnalizi($firma->kimyasalUrunler()->get());
        $this->assertSame('alt', $bekra['seviye']);
        $this->assertStringContainsString('ALT SEVİYELİ', $bekra['etiket']);

        Livewire::test(FirmaKimyasallari::class, ['firmaId' => $firma->id])
            ->assertOk()
            ->assertSee('BEKRA (Seveso III)')
            ->assertSee('ALT SEVİYELİ');
    }

    public function test_ysc_4_10_yil_turkak_akreditasyon_ve_toplu_secim_islemleri(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();

        Livewire::test(FirmaEkipmanlari::class, ['firmaId' => $firma->id])
            ->set('ek3Kalemi', 'T3_YANGIN_TESISATI')
            ->set('ekipmanAdi', '6 kg KKT Yangın Tüpü #1')
            ->set('akreditasyonNo', 'AB-0456-M')
            ->set('yscSonDolum', '2025-05-01')
            ->set('yscSonHidrostatik', '2024-05-01')
            ->call('kaydet', false);

        $ysc = IsEkipmani::where('firma_id', $firma->id)->firstOrFail();
        $meta = EkipmanEk3Meta::oku($ysc);
        $this->assertSame('AB-0456-M', $meta['akreditasyon_no']);
        $this->assertSame('2025-05-01', $meta['ysc_son_dolum']);
        $this->assertSame('2024-05-01', $meta['ysc_son_hidrostatik']);

        // Toplu ekipman muayene güncelleme
        Livewire::test(FirmaEkipmanlari::class, ['firmaId' => $firma->id])
            ->set('seciliIdler', [$ysc->id])
            ->set('topluMuayeneTarihi', '2026-03-01')
            ->set('topluMuayeneSonuc', 'uygun')
            ->call('topluMuayeneGir');

        $this->assertSame('2026-03-01', $ysc->fresh()->son_muayene_tarihi?->toDateString());

        // Toplu çalışan pasife alma
        $c1 = Calisan::create(['firma_id' => $firma->id, 'ad_soyad' => 'Test İşçi 1', 'aktif' => true]);
        Livewire::test(FirmaCalisanlari::class, ['firmaId' => $firma->id])
            ->set('seciliIdler', [$c1->id])
            ->call('topluDurumDegistir', false);

        $this->assertFalse($c1->fresh()->aktif);
    }

    public function test_bow_tie_what_if_x_matris_ve_kase_temizleyici(): void
    {
        $yontemler = config('isg.risk_yontemleri');
        $this->assertArrayHasKey('what_if', $yontemler);
        $this->assertArrayHasKey('bow_tie', $yontemler);
        $this->assertArrayHasKey('x_matris', $yontemler);

        $bow = RiskSkorlama::hesapla('bow_tie', 4, 5);
        $this->assertSame(20, $bow['puan']);
        $this->assertSame('Çok Yüksek Risk', $bow['duzey']);

        $whatIf = RiskSkorlama::hesapla('what_if', 3, 4);
        $this->assertSame(12, $whatIf['puan']);
        $this->assertSame('Yüksek Risk', $whatIf['duzey']);

        if (function_exists('imagecreatetruecolor')) {
            Storage::fake('public');
            $img = imagecreatetruecolor(40, 40);
            $beyaz = imagecolorallocate($img, 255, 255, 255);
            $mavi = imagecolorallocate($img, 20, 60, 180);
            imagefill($img, 0, 0, $beyaz);
            imagefilledrectangle($img, 10, 10, 29, 29, $mavi);
            $yol = Storage::disk('public')->path('kase-test.png');
            imagepng($img, $yol);
            imagedestroy($img);

            $this->assertTrue(KaseTemizleyici::temizleVeKirp('kase-test.png'));
            $bilgi = getimagesize($yol);
            $this->assertLessThan(40, $bilgi[0]); // kenar boşlukları kırpıldı!
        }
    }
}
