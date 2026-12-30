<?php

namespace Tests\Feature;

use App\Filament\Pages\JsaDegerlendirmesi as JsaSayfasi;
use App\Models\Calisan;
use App\Models\Firma;
use App\Models\JsaSablonu;
use App\Models\User;
use App\Support\JsaRamsMotoru;
use App\Support\JsaUretici;
use App\Support\JsaWordUretici;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;
use ZipArchive;

class JsaRamsGelistirmeTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uzman = User::factory()->create();
        $this->actingAs($this->uzman);
    }

    public function test_on_hazir_sablon_bes_carpi_bes_risk_ve_kkd_svg_dogru_calisir(): void
    {
        $sablonlar = JsaRamsMotoru::hazirSablonlar();
        $this->assertCount(10, $sablonlar);
        $this->assertCount(13, JsaRamsMotoru::KKD_LISTESI);
        $this->assertCount(6, JsaRamsMotoru::IZIN_LISTESI);

        foreach ($sablonlar as $kod => $s) {
            $this->assertNotEmpty($s['baslik'], $kod);
            $this->assertGreaterThanOrEqual(4, count($s['adimlar']), $kod);
            $this->assertNotEmpty($s['acil_durum'], $kod);
        }

        // 5×5 O×Ş risk sınıflandırması
        $dusuk = JsaRamsMotoru::riskHesapla(1, 5);
        $this->assertSame(5, $dusuk['skor']);
        $this->assertSame('Düşük', $dusuk['duzey']);
        $this->assertFalse($dusuk['baslanamaz']);

        $orta = JsaRamsMotoru::riskHesapla(3, 3);
        $this->assertSame(9, $orta['skor']);
        $this->assertSame('Orta', $orta['duzey']);
        $this->assertFalse($orta['baslanamaz']);

        $yuksek = JsaRamsMotoru::riskHesapla(4, 5);
        $this->assertSame(20, $yuksek['skor']);
        $this->assertSame('Yüksek', $yuksek['duzey']);
        $this->assertTrue($yuksek['baslanamaz']);

        // Canlı çalışan KKD SVG silüeti
        $svg = JsaRamsMotoru::kkdCalisanSvg(['baret', 'gozluk', 'emniyet_kemeri', 'eldiven', 'is_ayakkabisi']);
        $this->assertStringStartsWith('<svg', $svg);
        $this->assertStringContainsString('5 KKD Seçili', $svg);
    }

    public function test_web_rams_editoru_hazir_sablon_adim_duzenleme_calisan_teblig_ve_kayit(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['unvan' => 'Marmara Yapı A.Ş.']);
        Calisan::factory()->for($firma)->create(['ad_soyad' => 'Ahmet Demir', 'gorev' => 'İskele Ustası']);
        Calisan::factory()->for($firma)->create(['ad_soyad' => 'Mehmet Çelik', 'gorev' => 'Formen']);

        $component = Livewire::test(JsaSayfasi::class, ['firmaId' => $firma->id])
            ->assertOk()
            ->call('hazirSablonYukle', 'iskele_cephe', false)
            ->assertSet('editorAcik', true)
            ->set('editorSekme', 'adimlar')
            ->call('adimEkle')
            ->call('hizliTehlikeEkle', 5, 0) // Kaygan zemin
            ->set('form.adimlar.5.is_adimi', 'Zemin temizliği')
            ->call('adimTasi', 5, -1)
            ->set('editorSekme', 'donanim')
            ->call('kkdToggle', 'kulaklik')
            ->call('izinToggle', 'kaldirma')
            ->set('editorSekme', 'belge')
            ->call('tumFirmaCalisanlariniEkibeEkle')
            ->call('ramsKaydet');

        $sablon = JsaSablonu::where('user_id', $this->uzman->id)->firstOrFail();
        $this->assertTrue($sablon->ramsVarMi());
        $this->assertCount(6, $sablon->adimlar);
        $this->assertSame('Zemin temizliği', $sablon->adimlar[4]['is_adimi']);
        $this->assertContains('kulaklik', $sablon->ramsMeta()['kkd']);
        $this->assertContains('kaldirma', $sablon->ramsMeta()['izinler']);
        $this->assertCount(2, $sablon->ramsMeta()['ekip_uyeleri']);
        $this->assertStringContainsString('Ahmet Demir', $sablon->ramsMeta()['ekip_uyeleri'][0]);
        $this->assertSame(['Bu İş Yapım Metodu ve JSA işe başlamadan önce tüm ekibe tebliğ edilmelidir.'], $sablon->temizNotlar());
        $this->assertTrue($sablon->firmalar()->where('firmalar.id', $firma->id)->exists());

        // Kayıtlı şablonu tekrar editöre açıp doğrulama
        $yeniden = Livewire::test(JsaSayfasi::class, ['firmaId' => $firma->id])
            ->call('sablonDuzenle', $sablon->id);
        $this->assertSame($sablon->id, $yeniden->get('duzenlenenSablonId'));
        $this->assertCount(6, $yeniden->get('form.adimlar'));
        $this->assertStringContainsString('Mehmet Çelik', (string) $yeniden->get('form.ekip_uyeleri_metin'));

        // Yüksek kalıntı risk kilidi uyarısı
        $yeniden->set('form.adimlar.0.kal_o', 4)->set('form.adimlar.0.kal_s', 5)
            ->assertSee('Yüksek risk varken işe başlanmaz');
    }

    public function test_uc_cikti_modu_pdf_word_ve_cok_sekmeli_excel_uretilir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['unvan' => 'Kuzey Çelik San.']);

        Livewire::test(JsaSayfasi::class, ['firmaId' => $firma->id])
            ->call('hazirSablonYukle', 'kaynak_kesme', true);

        $sablon = JsaSablonu::where('user_id', $this->uzman->id)->firstOrFail();

        // 1) PDF HTML: 3 çıktı modu ('ikisi', 'metot', 'jsa')
        $htmlIkisi = view('pdf.jsa', ['sablon' => $sablon, 'firma' => $firma, 'belgeTuru' => 'ikisi'])->render();
        $this->assertStringContainsString('İŞ YAPIM METODU (İŞİN YAPILIŞI)', $htmlIkisi);
        $this->assertStringContainsString('İŞ TEHLİKE ANALİZİ (JSA', $htmlIkisi);
        $this->assertStringContainsString('ACİL DURUMDA NE YAPILACAK?', $htmlIkisi);
        $this->assertStringContainsString('OKUDUM, ANLADIM, UYGULAYACAĞIM', $htmlIkisi);

        $htmlMetot = view('pdf.jsa', ['sablon' => $sablon, 'firma' => $firma, 'belgeTuru' => 'metot'])->render();
        $this->assertStringContainsString('İŞ YAPIM METODU (İŞİN YAPILIŞI)', $htmlMetot);
        $this->assertStringNotContainsString('İŞ TEHLİKE ANALİZİ (JSA', $htmlMetot);

        $htmlJsa = view('pdf.jsa', ['sablon' => $sablon, 'firma' => $firma, 'belgeTuru' => 'jsa'])->render();
        $this->assertStringNotContainsString('İŞ YAPIM METODU (İŞİN YAPILIŞI)', $htmlJsa);

        // 2) Binary PDF
        ob_start();
        JsaUretici::pdf($sablon, $firma, true, 'ikisi')->sendContent();
        $this->assertStringStartsWith('%PDF-', (string) ob_get_clean());

        // 3) Word (.docx)
        ob_start();
        JsaWordUretici::word($sablon, $firma, true, 'ikisi')->sendContent();
        $docxBytes = (string) ob_get_clean();
        $tmpDocx = tempnam(sys_get_temp_dir(), 'test_rams_w').'.docx';
        file_put_contents($tmpDocx, $docxBytes);
        try {
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($tmpDocx) === true);
            $xml = (string) $zip->getFromName('word/document.xml');
            $zip->close();
            $this->assertStringContainsString('İŞ YAPIM METODU', $xml);
            $this->assertStringContainsString('OKUDUM, ANLADIM', $xml);
        } finally {
            @unlink($tmpDocx);
        }

        // 4) Excel (.xlsx) — 'ikisi' 4 sekme, 'metot' 3 sekme
        ob_start();
        JsaUretici::excel($sablon, $firma, 'ikisi')->sendContent();
        $xlsxBytes = (string) ob_get_clean();
        $tmpXlsx = tempnam(sys_get_temp_dir(), 'test_rams_x').'.xlsx';
        file_put_contents($tmpXlsx, $xlsxBytes);
        try {
            $kitap = IOFactory::load($tmpXlsx);
            $this->assertSame(
                ['Kunye ve Hazirlik', 'Is Yapim Metodu', 'Is Tehlike Analizi JSA', 'Teblig ve Imza'],
                $kitap->getSheetNames()
            );
        } finally {
            @unlink($tmpXlsx);
        }

        ob_start();
        JsaUretici::excel($sablon, $firma, 'metot')->sendContent();
        $xlsxMetot = (string) ob_get_clean();
        $tmpMetot = tempnam(sys_get_temp_dir(), 'test_rams_m').'.xlsx';
        file_put_contents($tmpMetot, $xlsxMetot);
        try {
            $kitapM = IOFactory::load($tmpMetot);
            $this->assertSame(['Kunye ve Hazirlik', 'Is Yapim Metodu', 'Teblig ve Imza'], $kitapM->getSheetNames());
        } finally {
            @unlink($tmpMetot);
        }

        // 5) Livewire Excel indirme aksiyonu
        Livewire::test(JsaSayfasi::class, ['firmaId' => $firma->id])
            ->call('excel', $sablon->id)
            ->assertFileDownloaded();
    }
}
