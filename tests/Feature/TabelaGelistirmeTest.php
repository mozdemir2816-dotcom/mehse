<?php

namespace Tests\Feature;

use App\Filament\Pages\TabelaTasarimi as TabelaSayfasi;
use App\Models\Firma;
use App\Models\TabelaTasarimi;
use App\Models\User;
use App\Support\TabelaPdfUretici;
use App\Support\TabelaPiktogramlari;
use App\Support\TabelaSektorPaketleri;
use App\Support\TabelaSvgUretici;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;
use ZipArchive;

class TabelaGelistirmeTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    private Firma $firma;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uzman = User::factory()->create(['rol' => 'sahip']);
        $this->actingAs($this->uzman);
        $this->firma = Firma::factory()->for($this->uzman)->create(['unvan' => 'Marmara Kimya A.Ş.']);
    }

    public function test_kutuphane_80_piktograma_ulasti_ve_ghs_adr_gecerli_xml_svg_uretir(): void
    {
        $tum = TabelaPiktogramlari::tum();
        $this->assertGreaterThanOrEqual(80, count($tum));

        foreach ([
            'ghs_01_explosive', 'ghs_02_flammable', 'ghs_05_corrosive', 'ghs_06_toxic', 'ghs_08_health', 'ghs_09_environment',
            'adr_class2_flam_gas', 'adr_class3_flam_liq', 'adr_class8_corrosive', 'adr_lq',
            'cmd_vest', 'cmd_welding', 'cmd_lockout', 'no_mobile', 'no_lift_fire', 'fire_blanket', 'emerg_aed',
        ] as $kod) {
            $this->assertTrue(TabelaPiktogramlari::var($kod), "Eksik piktogram: {$kod}");
            $svg = TabelaSvgUretici::svg([
                'picCount' => 1,
                'slots' => [$kod, null, null, null],
                'signCode' => 'MEHSE-TEST-01',
                'showLogo' => true,
                'companyName' => 'Marmara Kimya A.Ş.',
            ]);
            $dom = new \DOMDocument;
            $this->assertTrue(@$dom->loadXML($svg), "Geçersiz SVG XML: {$kod}");
            $this->assertStringContainsString('MEHSE-TEST-01', $svg);
            $this->assertStringContainsString('Marmara Kimya A.Ş.', $svg);
        }
    }

    public function test_alti_sektor_paketi_ve_ral_renk_rehberi_eksiksizdir(): void
    {
        $paketler = TabelaSektorPaketleri::paketler();
        $this->assertCount(6, $paketler);

        foreach ($paketler as $pKod => $paket) {
            $this->assertNotEmpty($paket['levhalar'], "Boş paket: {$pKod}");
            foreach ($paket['levhalar'] as $l) {
                foreach (array_filter($l['tasarim']['slots']) as $slot) {
                    $this->assertTrue(TabelaPiktogramlari::var($slot), "{$pKod} / {$l['baslik']} geçersiz slot: {$slot}");
                }
            }
        }

        $raller = collect(TabelaSektorPaketleri::ralRenkRehberi())->pluck('ral')->all();
        $this->assertContains('RAL 3001', $raller);
        $this->assertContains('RAL 1003', $raller);
        $this->assertContains('RAL 5005', $raller);
        $this->assertContains('RAL 6032', $raller);
    }

    public function test_a4_coklu_dizim_1_2_4_8_16_ve_kesim_cizgili_pdf_uretir(): void
    {
        $paket = TabelaSektorPaketleri::paketler()['elektrik_odasi']['levhalar']; // 6 levha

        // 4/sayfa dizimde 6 levha → 2 sayfa
        $pdf4 = TabelaPdfUretici::cokluPdfIcerik($paket, 4, true, 5, $this->firma->unvan);
        $this->assertStringStartsWith('%PDF-', $pdf4);
        $this->assertSame(2, preg_match_all('/\/Type\s*\/Page[^s]/', $pdf4));

        // 8/sayfa dizimde 6 levha → 1 sayfa (A4 yatay)
        $pdf8 = TabelaPdfUretici::cokluPdfIcerik($paket, 8, true, 5, $this->firma->unvan);
        $this->assertStringStartsWith('%PDF-', $pdf8);
        $this->assertSame(1, preg_match_all('/\/Type\s*\/Page[^s]/', $pdf8));

        // 16/sayfa etiket dizimi → 1 sayfa
        $pdf16 = TabelaPdfUretici::cokluPdfIcerik($paket, 16, false, 0, $this->firma->unvan);
        $this->assertStringStartsWith('%PDF-', $pdf16);
        $this->assertSame(1, preg_match_all('/\/Type\s*\/Page[^s]/', $pdf16));
    }

    public function test_png_ciktisi_ve_sektor_paketi_zip_calisir(): void
    {
        $tasarim = TabelaTasarimi::create([
            'firma_id' => $this->firma->id,
            'baslik' => 'GHS02 Alevlenir Deposu',
            'tasarim' => [
                'slots' => ['ghs_02_flammable', 'no_smoking', null, null],
                'picCount' => 2,
                'signCode' => 'MEHSE-GHS02',
                'showLogo' => true,
                'companyName' => $this->firma->unvan,
            ] + TabelaTasarimi::varsayilanTasarim(),
        ]);

        $png = TabelaPdfUretici::pngIcerik((array) $tasarim->tasarim, $tasarim->baslik, $this->firma->unvan);
        $this->assertStringStartsWith("\x89PNG\r\n\x1a\n", $png);
        $info = getimagesizefromstring($png);
        $this->assertSame(960, $info[0]);
        $this->assertGreaterThanOrEqual(680, $info[1]);

        $zipYanit = TabelaPdfUretici::sektorPaketiZip('kimyasal_alan', $this->firma, 'a4');
        $this->assertNotNull($zipYanit);
        ob_start();
        $zipYanit->sendContent();
        $raw = ob_get_clean();
        $tmp = tempnam(sys_get_temp_dir(), 'tsek');
        file_put_contents($tmp, $raw);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($tmp) === true);
        $this->assertSame(19, $zip->numFiles); // 9 PDF + 9 SVG + 1 OKUBENI.txt
        $zip->close();
        @unlink($tmp);
    }

    public function test_livewire_baski_listesi_sektor_seti_a3_ve_png_indirme_calisir(): void
    {
        $tasarim = TabelaTasarimi::create([
            'firma_id' => $this->firma->id,
            'baslik' => 'Elektrik Panosu',
            'tasarim' => TabelaTasarimi::varsayilanTasarim(),
        ]);

        Livewire::withQueryParams(['firma' => $this->firma->id])->test(TabelaSayfasi::class)
            ->assertSee('6 Hazır Sektör Levha Seti')
            ->call('pdfIndir', $tasarim->id, 'a3')
            ->assertFileDownloaded('tabela-elektrik-panosu-a3.pdf')
            ->call('pngIndir', $tasarim->id)
            ->assertFileDownloaded('tabela-elektrik-panosu.png')
            ->call('sektorPaketiniListeyeEkle', 'elektrik_odasi')
            ->assertCount('baskiListesi', 6)
            ->call('baskiAdetGuncelle', 0, 2)
            ->set('cokluSayfaBasi', 4)
            ->call('baskiListesiPdf')
            ->assertFileDownloaded('baski-listesi-marmara-kimya-as-a4-4li.pdf')
            ->call('sektorPaketiZip', 'yangin_cikis', 'a3')
            ->assertFileDownloaded('sektor-levha-paketi-yangin-cikis-a3.zip');
    }
}
