<?php

namespace Tests\Feature;

use App\Filament\Pages\KkdSecimMatrisi as KkdSayfasi;
use App\Models\Firma;
use App\Models\KkdMatrisi;
use App\Models\User;
use App\Support\KkdMatrisiUretici;
use App\Support\KkdSecimMotoru;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;
use ZipArchive;

class KkdSecimGelistirmeTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    private Firma $firma;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uzman = User::factory()->create();
        $this->actingAs($this->uzman);
        $this->firma = Firma::factory()->for($this->uzman)->create(['unvan' => 'Bursa Metal San. A.Ş.']);
    }

    public function test_oniki_hazir_is_dinamik_parametreler_ve_uyumluluk_uyarilari_calisir(): void
    {
        $this->assertCount(12, KkdSecimMotoru::HAZIR_ISLER);
        $this->assertCount(8, KkdSecimMotoru::TEHLIKE_GRUPLARI);

        $toplamTehlike = collect(KkdSecimMotoru::TEHLIKE_GRUPLARI)->sum(fn ($g) => count($g['tehlikeler']));
        $this->assertSame(25, $toplamTehlike);

        // 1) Gürültü 88 dB → SNR 10–18 dB + Silis → FFP3 + Baret+Kulaklık uyarısı
        $sonuc = KkdSecimMotoru::hesapla(
            ['bas_dusme', 'kulak_gurultu', 'sol_toz', 'goz_capak'],
            ['gurultu_db' => 88, 'toz_turu' => 'silis_kanserojen', 'goz_hiz' => 'cok_hizli']
        );
        $metin = json_encode($sonuc['donanimlar'], JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('SNR 10–18 dB', (string) $metin);
        $this->assertStringContainsString('FFP3', (string) $metin);
        $this->assertStringContainsString('Kategori III', (string) $metin);
        $uyumMetin = json_encode($sonuc['uyumluluk_uyarilari'], JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('EN 352-3', (string) $uyumMetin);
        $this->assertStringContainsString('Buğulanma', (string) $uyumMetin);

        // 2) Kapalı alan solunumda filtre maskeyi ezer → EN 137 SCBA
        $kapali = KkdSecimMotoru::hesapla(['sol_kapali', 'sol_toz', 'sol_gaz']);
        $kodlar = array_column($kapali['donanimlar'], 'kod');
        $this->assertContains('temiz_hava', $kodlar);
        $this->assertNotContains('toz_maskesi', $kodlar);
        $this->assertNotContains('gaz_maskesi', $kodlar);

        // 3) Elektrik panosu + ayakkabı → EN 60903 Sınıf 0 + EN 50321-1 çakışma uyarısı
        $elk = KkdSecimMotoru::hesapla(['el_elektrik', 'ayak_dusme'], ['voltaj' => '1000']);
        $elkUyum = json_encode($elk['uyumluluk_uyarilari'], JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('EN 50321-1', (string) $elkUyum);
    }

    public function test_etkilesimli_etiket_okuyucu_tum_standartlari_cozumler(): void
    {
        $eldiven = KkdSecimMotoru::etiketOku('EN 388 4X43D');
        $this->assertStringContainsString('EN 388', $eldiven['baslik']);
        $this->assertStringContainsString('TDM Kesilme: D', json_encode($eldiven['maddeler'], JSON_UNESCAPED_UNICODE));

        $maske = KkdSecimMotoru::etiketOku('FFP2 NR D CE 2797');
        $this->assertStringContainsString('CE 2797', (string) $maske['ce_notu']);
        $this->assertStringContainsString('Dolomit', json_encode($maske['maddeler'], JSON_UNESCAPED_UNICODE));

        $ayak = KkdSecimMotoru::etiketOku('EN ISO 20345 S3S SR FO');
        $this->assertStringContainsString('S3S', json_encode($ayak['maddeler'], JSON_UNESCAPED_UNICODE));
        $this->assertStringContainsString('FO', json_encode($ayak['maddeler'], JSON_UNESCAPED_UNICODE));

        $kulak = KkdSecimMotoru::etiketOku('EN 352-1 SNR 31');
        $this->assertStringContainsString('SNR 31 dB', json_encode($kulak['maddeler'], JSON_UNESCAPED_UNICODE));
        $this->assertStringContainsString('106 dB', json_encode($kulak['maddeler'], JSON_UNESCAPED_UNICODE));

        $gaz = KkdSecimMotoru::etiketOku('A2B2E2K2P3 CE 0194');
        $gazJson = json_encode($gaz['maddeler'], JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('A2', (string) $gazJson);
        $this->assertStringContainsString('K2', (string) $gazJson);
        $this->assertStringContainsString('CE 0194', (string) $gaz['ce_notu']);
    }

    public function test_livewire_sihirbazdan_matrise_aktarim_etiket_okuyucu_ve_pdf_word_excel_ciktilari(): void
    {
        $component = Livewire::test(KkdSayfasi::class)
            ->set('firmaId', $this->firma->id)
            ->call('hazirIsYukle', 'kaynak')
            ->assertSet('sihirbazAcik', true)
            ->assertSet('sihirbazIsAdi', 'Kaynak İşleri')
            ->assertSee('Otomatik Kararan Kaynak Maskesi')
            ->call('sihirbazdanMatriseAktar')
            // Etiket okuyucu sekmesi
            ->call('etiketOrnekYukle', 'EN 388 4X43D')
            ->assertSee('EN 388 Mekanik Risk Eldiveni');

        $matris = KkdMatrisi::where('firma_id', $this->firma->id)->sole();
        $this->assertCount(1, $matris->satirlar);
        $this->assertSame('Kaynak İşleri', $matris->satirlar[0]['is_kalemi']);
        $this->assertSame('zorunlu', $matris->satirlar[0]['gozluk']);
        $this->assertSame('zorunlu', $matris->satirlar[0]['maske']);
        $this->assertSame('zorunlu', $matris->satirlar[0]['eldiven']);
        $this->assertStringContainsString('FFP2', (string) $matris->satirlar[0]['maske_not']);

        // 1) PDF + Birlikte Kullanım bandı
        $html = view('pdf.kkd-matris', [
            'matris' => $matris,
            'firma' => $this->firma,
            'sutunlar' => config('isg.kkd_matris.sutunlar'),
            'durumlar' => config('isg.kkd_matris.durumlar'),
        ])->render();
        $this->assertStringContainsString('Birlikte Kullanım', $html);
        $this->assertStringContainsString('Kategori III', $html);

        ob_start();
        KkdMatrisiUretici::pdf($matris)->sendContent();
        $this->assertStringStartsWith('%PDF-', (string) ob_get_clean());

        // 2) Word (.docx)
        ob_start();
        KkdMatrisiUretici::word($matris)->sendContent();
        $docxBytes = (string) ob_get_clean();
        $tmpDocx = tempnam(sys_get_temp_dir(), 'test_kkd_w').'.docx';
        file_put_contents($tmpDocx, $docxBytes);
        try {
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($tmpDocx) === true);
            $xml = (string) $zip->getFromName('word/document.xml');
            $zip->close();
            $this->assertStringContainsString('Kaynak İşleri', $xml);
            $this->assertStringContainsString('BİRLİKTE KULLANIM', $xml);
        } finally {
            @unlink($tmpDocx);
        }

        // 3) 3 Sekmeli Excel (.xlsx)
        ob_start();
        KkdMatrisiUretici::excel($matris)->sendContent();
        $xlsxBytes = (string) ob_get_clean();
        $tmpXlsx = tempnam(sys_get_temp_dir(), 'test_kkd_x').'.xlsx';
        file_put_contents($tmpXlsx, $xlsxBytes);
        try {
            $kitap = IOFactory::load($tmpXlsx);
            $this->assertSame(['KKD Secim Matrisi', 'Birlikte Kullanim ve CE', 'Standart Rehberi'], $kitap->getSheetNames());
            $this->assertSame('Kaynak İşleri', (string) $kitap->getSheet(0)->getCell('A5')->getValue());
        } finally {
            @unlink($tmpXlsx);
        }

        // 4) Header aksiyonları görünür ve indirme çalışır
        $component->assertActionVisible('word')->assertActionVisible('excel');
        $component->callAction('word')->assertFileDownloaded();
        $component->callAction('excel')->assertFileDownloaded();
    }
}
