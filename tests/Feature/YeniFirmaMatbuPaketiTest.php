<?php

namespace Tests\Feature;

use App\Filament\Pages\MatbuEvrakPaketi;
use App\Models\Firma;
use App\Models\User;
use App\Support\YeniFirmaMatbuPaketi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\StreamReader;
use Tests\TestCase;
use ZipArchive;

class YeniFirmaMatbuPaketiTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    private Firma $firma;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uzman = User::factory()->create();
        $this->actingAs($this->uzman);
        $this->firma = Firma::factory()->for($this->uzman)->create([
            'unvan' => 'Yeni Başlayan İmalat Sanayi A.Ş.',
            'tehlike_sinifi' => 'cok_tehlikeli',
            'calisan_sayisi' => 35,
            'nace_kodu' => '25.11.01',
        ]);
    }

    public function test_sifir_kayitli_yeni_firmada_tum_matbu_gruplar_ve_noktali_tarih_uretilir(): void
    {
        // Hiç çalışan, plan, ekipman, kimyasal olmadan dahi tüm matbu başlangıç evrakları üretilir
        $belgeler = YeniFirmaMatbuPaketi::belgeler($this->firma, [], false, true, true);
        $yollar = array_column($belgeler, 'yol');

        $this->assertNotEmpty($belgeler);
        $this->assertContains('01-Planlar-ve-Matris/01-kkd-secim-matrisi.pdf', $yollar);
        $this->assertContains('01-Planlar-ve-Matris/02-yillik-calisma-plani-'.now()->year.'.pdf', $yollar);
        $this->assertContains('01-Planlar-ve-Matris/03-yillik-egitim-plani-'.now()->year.'.pdf', $yollar);
        $this->assertContains('03-Egitim-ve-KKD-Zimmet/04-kkd-zimmet-ve-teslim-tutanagi.pdf', $yollar);
        $this->assertContains('04-Talimat-Makine-Kimyasal/talimat-01-genel-isg-calisma-talimati.pdf', $yollar);
        $this->assertContains('04-Talimat-Makine-Kimyasal/kimyasal-madde-envanteri-ve-msds-takip-formu.pdf', $yollar);
        $this->assertContains('05-Is-Kazasi-ve-Defter/01-is-kazasi-olay-tutanagi.pdf', $yollar);
        $this->assertContains('05-Is-Kazasi-ve-Defter/02-is-kazasi-arastirma-ve-kok-neden-formu.pdf', $yollar);
        $this->assertContains('05-Is-Kazasi-ve-Defter/03-tespit-ve-oneri-defteri-ilk-yazi.pdf', $yollar);

        foreach ($belgeler as $b) {
            $this->assertStringStartsWith('%PDF', $b['pdf']);
            $this->assertGreaterThanOrEqual(1, $b['sayfa']);
        }

        // Noktalı tarih şablonlarda basılır
        $zimmetHtml = view('pdf.matbu.kkd-zimmet-tutanagi', [
            'firma' => $this->firma,
            'matbuTarih' => YeniFirmaMatbuPaketi::MATBU_TARIH,
            'kaseBas' => false,
            'iguKase' => null,
        ])->render();
        $this->assertStringContainsString('.... / .... / 20....', $zimmetHtml);
        $this->assertStringContainsString('Yeni Başlayan İmalat Sanayi A.Ş.', $zimmetHtml);
    }

    public function test_klasorlu_zip_ve_tek_birlesik_pdf_kapakla_birlikte_uretilir(): void
    {
        $kalemler = ['kkd_matrisi', 'kkd_zimmet', 'is_kazasi_formlari', 'tespit_oneri_defteri'];

        // 1) Klasörlü ZIP doğrulaması
        $zipResp = YeniFirmaMatbuPaketi::zip($this->firma, $kalemler, false, true, true);
        ob_start();
        $zipResp->sendContent();
        $zipIcerik = (string) ob_get_clean();

        $tmp = tempnam(sys_get_temp_dir(), 'mehse-test-zip');
        file_put_contents($tmp, $zipIcerik);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($tmp) === true);

        $isimler = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $isimler[] = $zip->getNameIndex($i);
        }
        $zip->close();
        @unlink($tmp);

        $this->assertContains('00-KAPAK-VE-TESLIM-TUTANAGI.pdf', $isimler);
        $this->assertContains('01-Planlar-ve-Matris/01-kkd-secim-matrisi.pdf', $isimler);
        $this->assertContains('03-Egitim-ve-KKD-Zimmet/04-kkd-zimmet-ve-teslim-tutanagi.pdf', $isimler);
        $this->assertContains('05-Is-Kazasi-ve-Defter/01-is-kazasi-olay-tutanagi.pdf', $isimler);
        $this->assertContains('05-Is-Kazasi-ve-Defter/02-is-kazasi-arastirma-ve-kok-neden-formu.pdf', $isimler);
        $this->assertContains('05-Is-Kazasi-ve-Defter/03-tespit-ve-oneri-defteri-ilk-yazi.pdf', $isimler);

        // 2) Tek Birleşik PDF doğrulaması (Kapak + 5 evrak >= 6 sayfa)
        $pdfResp = YeniFirmaMatbuPaketi::birlesikPdf($this->firma, $kalemler, false, true, true);
        ob_start();
        $pdfIcerik = (string) tap($pdfResp->sendContent(), fn () => null);
        $pdfIcerik = (string) ob_get_clean();

        $this->assertStringStartsWith('%PDF', $pdfIcerik);
        $sayfaSayisi = (new Fpdi)->setSourceFile(StreamReader::createByString($pdfIcerik));
        $this->assertGreaterThanOrEqual(6, $sayfaSayisi);
    }

    public function test_matbu_evrak_paketi_sayfasi_preset_zip_ve_birlesik_pdf_indirir(): void
    {
        Livewire::test(MatbuEvrakPaketi::class)
            ->set('firmaId', $this->firma->id)
            ->assertSet('tarihlerBos', true)
            ->assertSet('kaseBas', false)
            ->assertCount('matbuKalemler', 12)
            ->call('presetUygula', 'saha_ekipman')
            ->assertCount('matbuKalemler', 5)
            ->set('matbuKalemler', ['kkd_zimmet', 'tespit_oneri_defteri'])
            ->call('baslangicZipIndir')
            ->assertFileDownloaded()
            ->call('baslangicBirlesikPdfIndir')
            ->assertFileDownloaded();
    }

    public function test_tanimsiz_veya_bos_kkd_matrisi_matbu_ciktida_santiye_matrisine_gore_otomatik_tanimlanir(): void
    {
        $santiye = Firma::factory()->for($this->uzman)->create([
            'unvan' => 'Örnek Şantiye İnşaat Ltd. Şti.',
            'tehlike_sinifi' => 'cok_tehlikeli',
            'nace_kodu' => '41.20.02',
            'is_kalemleri' => ['hafriyat_kazi', 'kalip_isleri', 'demir_beton'],
        ]);

        // Önceden KKD sayfası açılıp boş satırlarla kayıt oluşmuş olsa bile otomatik doldurulmalı
        $bosMatris = \App\Models\KkdMatrisi::firmaIcin($santiye);
        $this->assertFalse($bosMatris->doluMu());

        $belgeler = YeniFirmaMatbuPaketi::belgeler($santiye, ['kkd_matrisi'], false, true, true);
        $this->assertCount(1, $belgeler);
        $this->assertSame(1, $belgeler[0]['sayfa']);

        $guncel = $bosMatris->fresh();
        $this->assertTrue($guncel->doluMu());
        $this->assertCount(3, $guncel->satirlar);
        $this->assertSame(
            ['Hafriyat ve Kazı İşleri', 'Kalıp İşleri', 'Demir ve Beton İşleri'],
            array_column($guncel->satirlar, 'is_kalemi')
        );

        // İş kalemi seçilmemiş şantiye firmasında tüm 16 şantiye kalemi otomatik tanımlanır ve tek sayfaya sığar
        $santiyeGenel = Firma::factory()->for($this->uzman)->create([
            'unvan' => 'Genel Şantiye Taahhüt A.Ş.',
            'tehlike_sinifi' => 'cok_tehlikeli',
            'nace_kodu' => '41.20.02',
            'is_kalemleri' => [],
        ]);
        $genelBelgeler = YeniFirmaMatbuPaketi::belgeler($santiyeGenel, ['kkd_matrisi'], false, true, true);
        $this->assertCount(1, $genelBelgeler);
        $this->assertSame(1, $genelBelgeler[0]['sayfa']);
        $this->assertCount(16, $santiyeGenel->fresh()->kkdMatrisi->satirlar);
    }

    public function test_santiye_firmasinda_bes_teblig_formu_otomatik_pakete_girer_ve_tekil_indirilir(): void
    {
        $santiye = Firma::factory()->for($this->uzman)->create([
            'unvan' => 'Abdullatif Şener İnşaat Taahhüt Ltd. Şti.',
            'tehlike_sinifi' => 'cok_tehlikeli',
            'nace_kodu' => '41.20.02',
            'calisan_sayisi' => 25,
        ]);

        $this->assertTrue(YeniFirmaMatbuPaketi::santiyeFirmasiMi($santiye));

        $belgeler = YeniFirmaMatbuPaketi::belgeler($santiye, ['santiye_teblig_formlari'], false, true, true);
        $yollar = array_column($belgeler, 'yol');

        $this->assertCount(5, $belgeler);
        $this->assertContains('06-Santiye-Teblig-ve-Kontrol-Formlari/01-isyeri-isg-ozluk-ekipman-kontrol-formu.pdf', $yollar);
        $this->assertContains('06-Santiye-Teblig-ve-Kontrol-Formlari/02-alt-isveren-taseron-isg-evrak-ve-myk-listesi.pdf', $yollar);
        $this->assertContains('06-Santiye-Teblig-ve-Kontrol-Formlari/03-kazi-calismalari-isg-malzeme-talep-ve-kontrol-formu.pdf', $yollar);
        $this->assertContains('06-Santiye-Teblig-ve-Kontrol-Formlari/04-kaba-isler-kalip-demir-tugla-cati-isg-malzeme-kontrol.pdf', $yollar);
        $this->assertContains('06-Santiye-Teblig-ve-Kontrol-Formlari/05-dis-cephe-siva-yalitim-ic-siva-havalandirma-isg-kontrol.pdf', $yollar);

        foreach ($belgeler as $b) {
            $this->assertStringStartsWith('%PDF', $b['pdf']);
            $this->assertGreaterThanOrEqual(2, $b['sayfa']);
        }

        // Livewire sayfasında şantiye firması seçilince 5 form grubu otomatik seçili gelir ve tekil PDF indirilebilir
        Livewire::test(MatbuEvrakPaketi::class)
            ->set('firmaId', $santiye->id)
            ->assertSet('matbuKalemler', YeniFirmaMatbuPaketi::PRESETLER['santiye_tam']['kalemler'])
            ->call('santiyeFormuIndir', 'dos_01')
            ->assertFileDownloaded();
    }
}
