<?php

namespace Tests\Feature;

use App\Filament\Pages\DofOlustur;
use App\Filament\Pages\FirmaKimyasallari;
use App\Models\Firma;
use App\Models\KimyasalUrun;
use App\Models\User;
use App\Support\KimyasalDepolamaMotoru;
use App\Support\KimyasalEnvanterUretici;
use App\Support\KimyasalKatalogVerisi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class KimyasalDepolamaUyumlulukTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uzman = User::factory()->create();
        $this->actingAs($this->uzman);
    }

    public function test_tum_24_trgs510_sinifi_tanimli_ve_referans_tablosu_tutarlidir(): void
    {
        $siniflar = KimyasalDepolamaMotoru::LGK_SINIFLARI;
        $this->assertCount(24, $siniflar);

        foreach (array_keys($siniflar) as $kod) {
            $ref = KimyasalDepolamaMotoru::trgs510Referans((string) $kod);
            $this->assertSame((string) $kod, $ref['sinif']);
            $toplam = count($ref['uyumlu']) + count($ref['sartli']) + count($ref['yasak']);
            $this->assertSame(24, $toplam, "LGK {$kod} için 24 sınıfın tamamı sınıflandırılmalıdır.");
        }
    }

    public function test_otomatik_lgk_siniflandirma_ve_elle_lgk_degistirme_calisir(): void
    {
        $aseton = KimyasalDepolamaMotoru::hamProfil([
            'ad' => 'Aseton', 'cas' => '67-64-1', 'hal' => 'sivi', 'ghs' => ['ghs02', 'ghs07'], 'h_kodlari' => ['H225', 'H319'],
        ]);
        $this->assertSame('3', $aseton['lgk']);
        $this->assertSame('yanici', $aseton['bolge_anahtar']);

        $hcl = KimyasalDepolamaMotoru::hamProfil([
            'ad' => 'Hidroklorik Asit (Tuz Ruhu)', 'cas' => '7647-01-0', 'hal' => 'sivi', 'ghs' => ['ghs05'], 'h_kodlari' => ['H290', 'H314'],
        ]);
        $this->assertSame('8B', $hcl['lgk']);
        $this->assertSame('asit', $hcl['alt_grup']);
        $this->assertSame('asit', $hcl['bolge_anahtar']);

        $camasir = KimyasalDepolamaMotoru::hamProfil([
            'ad' => 'Sodyum Hipoklorit (Çamaşır Suyu)', 'cas' => '7681-52-9', 'hal' => 'sivi', 'ghs' => ['ghs05', 'ghs09'], 'h_kodlari' => ['H314'],
        ]);
        $this->assertSame('8B', $camasir['lgk']);
        $this->assertSame('hipoklorit', $camasir['alt_grup']);
        $this->assertSame('baz', $camasir['bolge_anahtar']);

        $kostik = KimyasalDepolamaMotoru::hamProfil([
            'ad' => 'Sodyum Hidroksit (Kostik)', 'cas' => '1310-73-2', 'hal' => 'kati', 'ghs' => ['ghs05'], 'h_kodlari' => ['H290', 'H314'],
        ]);
        $this->assertSame('8B', $kostik['lgk']);
        $this->assertSame('baz', $kostik['alt_grup']);

        $peroksit = KimyasalDepolamaMotoru::hamProfil([
            'ad' => 'Hidrojen Peroksit (%35)', 'cas' => '7722-84-1', 'hal' => 'sivi', 'ghs' => ['ghs03', 'ghs05'], 'h_kodlari' => ['H272', 'H314'],
        ]);
        $this->assertSame('5.1B', $peroksit['lgk']);
        $this->assertSame('oksitleyici', $peroksit['bolge_anahtar']);

        $amonyum = KimyasalDepolamaMotoru::hamProfil([
            'ad' => 'Amonyum Nitrat', 'cas' => '6484-52-2', 'hal' => 'kati', 'ghs' => ['ghs03'], 'h_kodlari' => ['H272'],
        ]);
        $this->assertSame('5.1C', $amonyum['lgk']);

        $oksijen = KimyasalDepolamaMotoru::hamProfil([
            'ad' => 'Oksijen Tüpü', 'cas' => '7782-44-7', 'hal' => 'gaz', 'ghs' => ['ghs03', 'ghs04'], 'h_kodlari' => ['H270', 'H280'],
        ]);
        $this->assertSame('2A', $oksijen['lgk']);
        $this->assertSame('oksijen_gazi', $oksijen['alt_grup']);

        $asetilen = KimyasalDepolamaMotoru::hamProfil([
            'ad' => 'Asetilen Tüpü', 'cas' => '74-86-2', 'hal' => 'gaz', 'ghs' => ['ghs02', 'ghs04'], 'h_kodlari' => ['H220', 'H280'],
        ]);
        $this->assertSame('2A', $asetilen['lgk']);
        $this->assertSame('yanici_gaz', $asetilen['alt_grup']);

        $siyanur = KimyasalDepolamaMotoru::hamProfil([
            'ad' => 'Sodyum Siyanür', 'cas' => '143-33-9', 'hal' => 'kati', 'ghs' => ['ghs06', 'ghs09'], 'h_kodlari' => ['H300', 'H310', 'H330'],
        ]);
        $this->assertSame('6.1B', $siyanur['lgk']);
        $this->assertSame('siyanur', $siyanur['alt_grup']);

        // Manuel LGK override
        $elle = KimyasalDepolamaMotoru::hamProfil([
            'ad' => 'Özel Karışım', 'hal' => 'sivi', 'ghs' => [], 'h_kodlari' => [], 'lgk_elle' => '5.2',
        ]);
        $this->assertSame('5.2', $elle['lgk']);
        $this->assertSame('patlayici', $elle['bolge_anahtar']);
    }

    public function test_kimyasal_tepkime_istisnalari_ve_trgs510_kurallari_dogru_karar_verir(): void
    {
        $asit = KimyasalDepolamaMotoru::hamProfil(['ad' => 'Hidroklorik Asit', 'hal' => 'sivi', 'ghs' => ['ghs05'], 'h_kodlari' => ['H314']]);
        $hipoklorit = KimyasalDepolamaMotoru::hamProfil(['ad' => 'Çamaşır Suyu', 'hal' => 'sivi', 'ghs' => ['ghs05'], 'h_kodlari' => ['H314']]);
        $baz = KimyasalDepolamaMotoru::hamProfil(['ad' => 'Sodyum Hidroksit', 'hal' => 'kati', 'ghs' => ['ghs05'], 'h_kodlari' => ['H314']]);
        $siyanur = KimyasalDepolamaMotoru::hamProfil(['ad' => 'Sodyum Siyanür', 'hal' => 'kati', 'ghs' => ['ghs06'], 'h_kodlari' => ['H300']]);
        $oksijen = KimyasalDepolamaMotoru::hamProfil(['ad' => 'Oksijen Tüpü', 'hal' => 'gaz', 'ghs' => ['ghs03', 'ghs04'], 'h_kodlari' => ['H270', 'H280']]);
        $asetilen = KimyasalDepolamaMotoru::hamProfil(['ad' => 'Asetilen', 'hal' => 'gaz', 'ghs' => ['ghs02', 'ghs04'], 'h_kodlari' => ['H220', 'H280']]);
        $peroksit = KimyasalDepolamaMotoru::hamProfil(['ad' => 'Hidrojen Peroksit', 'hal' => 'sivi', 'ghs' => ['ghs03'], 'h_kodlari' => ['H272']]);
        $aseton = KimyasalDepolamaMotoru::hamProfil(['ad' => 'Aseton', 'hal' => 'sivi', 'ghs' => ['ghs02'], 'h_kodlari' => ['H225']]);
        $yanmazSivi = KimyasalDepolamaMotoru::hamProfil(['ad' => 'Saf Su', 'hal' => 'sivi', 'ghs' => [], 'h_kodlari' => []]);
        $yanmazKati = KimyasalDepolamaMotoru::hamProfil(['ad' => 'Sodyum Klorür', 'hal' => 'kati', 'ghs' => [], 'h_kodlari' => []]);

        // Asit + Hipoklorit => Yasak (Cl2)
        $r1 = KimyasalDepolamaMotoru::ciftDegerlendir($asit, $hipoklorit);
        $this->assertSame('yasak', $r1['durum']);
        $this->assertStringContainsString('Klor', $r1['baslik']);

        // Asit + Siyanür => Yasak (HCN)
        $r2 = KimyasalDepolamaMotoru::ciftDegerlendir($asit, $siyanur);
        $this->assertSame('yasak', $r2['durum']);
        $this->assertStringContainsString('HCN', $r2['baslik']);

        // Oksijen + Asetilen => Yasak (≥6 m)
        $r3 = KimyasalDepolamaMotoru::ciftDegerlendir($oksijen, $asetilen);
        $this->assertSame('yasak', $r3['durum']);
        $this->assertStringContainsString('6 metre', $r3['kosul']);

        // Asit + Baz => Şartlı
        $r4 = KimyasalDepolamaMotoru::ciftDegerlendir($asit, $baz);
        $this->assertSame('sartli', $r4['durum']);

        // Oksitleyici 5.1B + Alevlenir 3 => Yasak
        $r5 = KimyasalDepolamaMotoru::ciftDegerlendir($peroksit, $aseton);
        $this->assertSame('yasak', $r5['durum']);

        // Yanmaz sıvı 12 + Yanmaz katı 13 => Uyumlu
        $r6 = KimyasalDepolamaMotoru::ciftDegerlendir($yanmazSivi, $yanmazKati);
        $this->assertSame('uyumlu', $r6['durum']);
    }

    public function test_otomatik_bolge_planlayici_ayni_depo_cakismasini_yakalar_ve_pdf_excel_uretir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['unvan' => 'Kuzey Kimya A.Ş.']);

        KimyasalUrun::create([
            'firma_id' => $firma->id,
            'urun_adi' => 'Hidroklorik Asit',
            'cas_no' => '7647-01-0',
            'fiziksel_hal' => 'sivi',
            'ghs' => ['ghs05'],
            'ozet' => ['depolama_yeri' => 'Ana Kimyasal Deposu', 'h_ifadeleri' => 'H290, H314'],
            'aktif' => true,
        ]);
        KimyasalUrun::create([
            'firma_id' => $firma->id,
            'urun_adi' => 'Sodyum Hipoklorit (Çamaşır Suyu)',
            'cas_no' => '7681-52-9',
            'fiziksel_hal' => 'sivi',
            'ghs' => ['ghs05', 'ghs09'],
            'ozet' => ['depolama_yeri' => 'Ana Kimyasal Deposu', 'h_ifadeleri' => 'H314'],
            'aktif' => true,
        ]);
        KimyasalUrun::create([
            'firma_id' => $firma->id,
            'urun_adi' => 'Aseton',
            'cas_no' => '67-64-1',
            'fiziksel_hal' => 'sivi',
            'ghs' => ['ghs02', 'ghs07'],
            'ozet' => ['depolama_yeri' => 'Boyahane Yanıcı Dolabı', 'h_ifadeleri' => 'H225, H319'],
            'aktif' => true,
        ]);
        KimyasalUrun::create([
            'firma_id' => $firma->id,
            'urun_adi' => 'Hidrojen Peroksit',
            'cas_no' => '7722-84-1',
            'fiziksel_hal' => 'sivi',
            'ghs' => ['ghs03', 'ghs05'],
            'ozet' => ['depolama_yeri' => 'Boyahane Yanıcı Dolabı', 'h_ifadeleri' => 'H272, H314'],
            'aktif' => true,
        ]);

        $analiz = KimyasalDepolamaMotoru::analizEt($firma->kimyasalUrunler()->get());
        $this->assertSame(4, $analiz['ozet']['toplam']);
        $this->assertSame(4, $analiz['ozet']['bolge_sayisi']); // Oksitleyici, Yanıcı, Asit, Baz
        $this->assertGreaterThanOrEqual(2, $analiz['ozet']['yasak_sayisi']);
        $this->assertSame(2, $analiz['ozet']['ayni_depo_sayisi']);
        $this->assertTrue($analiz['yasak_ciftler'][0]['ayni_depo']);

        // Geliştirilmiş PDF çıktısı
        $pdfResp = KimyasalEnvanterUretici::depolamaMatrisiPdf($firma);
        ob_start();
        $pdfResp->sendContent();
        $pdfBytes = ob_get_clean();
        $this->assertStringStartsWith('%PDF-', (string) $pdfBytes);

        // 3 sekmeli Excel (.xlsx) çıktısı
        $xlsResp = KimyasalEnvanterUretici::depolamaMatrisiExcel($firma);
        ob_start();
        $xlsResp->sendContent();
        $xlsBytes = (string) ob_get_clean();
        $this->assertNotEmpty($xlsBytes);

        $tmp = tempnam(sys_get_temp_dir(), 'test_kdm').'.xlsx';
        file_put_contents($tmp, $xlsBytes);
        try {
            $kitap = IOFactory::load($tmp);
            $this->assertSame(['Depo Bolumleri A-G', 'NxN Uyumluluk Matrisi', 'Yasak ve Sartli Ciftler'], $kitap->getSheetNames());
            $this->assertStringContainsString('TRGS 510', (string) $kitap->getSheet(0)->getCell('A1')->getValue());
            $this->assertStringContainsString('EVET', (string) $kitap->getSheet(2)->getCell('B2')->getValue());
        } finally {
            @unlink($tmp);
        }
    }

    public function test_livewire_paneli_hucre_tiklama_karsilastirici_lgk_kaydi_ve_dof_aktarimi(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['unvan' => 'Atlas Metal San.']);

        $asit = KimyasalUrun::create([
            'firma_id' => $firma->id,
            'urun_adi' => 'Hidroklorik Asit',
            'cas_no' => '7647-01-0',
            'fiziksel_hal' => 'sivi',
            'ghs' => ['ghs05'],
            'ozet' => ['depolama_yeri' => 'Depo 1', 'h_ifadeleri' => 'H290, H314'],
            'aktif' => true,
        ]);
        $camasir = KimyasalUrun::create([
            'firma_id' => $firma->id,
            'urun_adi' => 'Çamaşır Suyu',
            'cas_no' => '7681-52-9',
            'fiziksel_hal' => 'sivi',
            'ghs' => ['ghs05'],
            'ozet' => ['depolama_yeri' => 'Depo 1', 'h_ifadeleri' => 'H314'],
            'aktif' => true,
        ]);

        $component = Livewire::test(FirmaKimyasallari::class, ['firmaId' => $firma->id])
            ->assertOk()
            ->set('matrisPanelAcik', true)
            ->assertSee('TRGS 510 (2021) Kimyasal Depolama Uyumluluk')
            ->assertSee('AYNI DEPO — ACİL AYIR')
            // Canlı N×N matris sekmesi ve hücre tıklama
            ->set('matrisSekme', 'matris')
            ->call('hucreSec', 0, 1)
            ->assertSee('Ölümcül Klor')
            // İki kimyasal karşılaştırıcı (envanter + envanter)
            ->set('matrisSekme', 'karsilastir')
            ->set('karsilastirA', 'u_'.$asit->id)
            ->set('karsilastirB', 'u_'.$camasir->id)
            ->assertSee('KESİNLİKLE YASAK')
            // 24 sınıflı TRGS 510 referans tablosu
            ->set('matrisSekme', 'trgs510')
            ->set('referansLgk', '5.1B')
            ->assertSee('Oksitleyici maddeler')
            // Sağ çekmeceden elle LGK sınıfı kaydetme (0 migration!)
            ->call('cekmeceAc', $asit->id)
            ->set('cekmece.lgk_sinifi', '8A')
            ->call('cekmeceKaydet');

        $this->assertSame('8A', KimyasalKatalogVerisi::detayOku($asit->fresh())['lgk_sinifi']);

        // Excel & PDF indirme aksiyonları
        $component->call('depolamaMatrisiExcelIndir')->assertFileDownloaded();
        $component->call('depolamaMatrisiPdfIndir')->assertFileDownloaded();

        // Tek tıkla DÖF'e aktar
        $component->call('depolamaCakismalariniDofeAktar')
            ->assertRedirect(DofOlustur::getUrl(['firma' => $firma->id]));

        $aktarim = session('dof_aktarim');
        $this->assertIsArray($aktarim);
        $this->assertSame($firma->id, $aktarim['firma_id']);
        $this->assertStringContainsString('TRGS 510', $aktarim['kaynak']);
        $this->assertNotEmpty($aktarim['maddeler']);
        $this->assertSame('yuksek', $aktarim['maddeler'][0]['oncelik']);
        $this->assertStringContainsString('[AYNI DEPO — ACİL]', $aktarim['maddeler'][0]['tespit']);
    }
}
