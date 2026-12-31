<?php

namespace Tests\Feature;

use App\Filament\Pages\KazaMaliyeti as KazaMaliyetiSayfasi;
use App\Models\Firma;
use App\Models\IsKazasiRaporu;
use App\Models\KazaMaliyeti;
use App\Models\User;
use App\Support\KazaMaliyetiHesapMotoru;
use App\Support\KazaMaliyetiUretici;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory as SpreadsheetIOFactory;
use Tests\TestCase;

class KazaMaliyetiTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uzman = User::factory()->create(['rol' => 'sahip']);
        $this->actingAs($this->uzman);
    }

    public function test_5510_madde_18_ayakta_ve_yatarak_ucret_farki_ile_13_13_buzdagi_hesabi(): void
    {
        $this->assertCount(13, KazaMaliyetiHesapMotoru::dogrudanKatalog());
        $this->assertCount(13, KazaMaliyetiHesapMotoru::dolayliKatalog());

        // Ayakta tedavi: 15 gün × 1.200 TL = 18.000 TL → SGK 2/3 (12.000 TL), işveren farkı 1/3 (6.000 TL)
        $ayakta = KazaMaliyetiHesapMotoru::sgk5510Hesapla('ayakta', 15, 1200, true);
        $this->assertSame(18000.0, $ayakta['toplam_brut_ucret_tl']);
        $this->assertSame(12000.0, $ayakta['sgk_odenegi_tl']);
        $this->assertSame(6000.0, $ayakta['isveren_farki_tl']);

        // Yatarak tedavi: 20 gün × 1.500 TL = 30.000 TL → SGK 1/2 (15.000 TL), işveren farkı 1/2 (15.000 TL)
        $yatarak = KazaMaliyetiHesapMotoru::sgk5510Hesapla('yatarak', 20, 1500, true);
        $this->assertSame(30000.0, $yatarak['toplam_brut_ucret_tl']);
        $this->assertSame(15000.0, $yatarak['sgk_odenegi_tl']);
        $this->assertSame(15000.0, $yatarak['isveren_farki_tl']);

        // İşveren fark ödemiyorsa işveren payı 0 TL
        $farksiz = KazaMaliyetiHesapMotoru::sgk5510Hesapla('yatarak', 20, 1500, false);
        $this->assertSame(0.0, $farksiz['isveren_farki_tl']);

        // Tam Buzdağı + Saat→TL + Eşdeğer Ciro + Önleme ROI hesabı
        $dogrudan = KazaMaliyetiHesapMotoru::varsayilanDogrudan();
        $dogrudan['makine_ekipman_hasari']['tutar'] = 15000; // + 15.000 SGK farkı = 30.000 doğrudan

        $dolayli = KazaMaliyetiHesapMotoru::varsayilanDolayli();
        $dolayli['kaza_inceleme_suresi']['saat'] = 10;       // 10 × 600 (İGU) = 6.000
        $dolayli['isg_kurulu_toplantisi']['saat'] = 10;      // 10 × 900 (Yönetici) = 9.000
        $dolayli['olay_ani_duran_calisanlar']['saat'] = 40;  // 40 × 250 (Çalışan) = 10.000
        $dolayli['teslimat_gecikme_cezasi']['tutar'] = 35000; // direkt = 35.000 → toplam dolaylı = 60.000

        $sonuc = KazaMaliyetiHesapMotoru::hesapla([
            'tedavi_tipi' => 'yatarak',
            'istirahat_gunu' => 20,
            'gunluk_brut_ucret' => 1500,
            'isveren_fark_oduyor_mu' => true,
            'saatlik_ucret_calisan' => 250,
            'saatlik_ucret_igu' => 600,
            'saatlik_ucret_yonetici' => 900,
            'net_kar_marji_yuzde' => 10,
            'onleme_yatirimi_tl' => 15000,
            'dogrudan_kalemler' => $dogrudan,
            'dolayli_kalemler' => $dolayli,
        ]);

        $this->assertSame(30000.0, $sonuc['dogrudan_toplam_tl']);
        $this->assertSame(60000.0, $sonuc['dolayli_toplam_tl']);
        $this->assertSame(90000.0, $sonuc['genel_toplam_tl']);
        $this->assertSame(2.0, $sonuc['buzdagi_carpani']);       // 60.000 / 30.000 = 2.00×
        $this->assertSame(900000.0, $sonuc['esdeger_ciro_tl']);  // 90.000 / 0.10 = 900.000 TL
        $this->assertSame(6.0, $sonuc['onleme_roi_carpani']);    // 90.000 / 15.000 = 6.00×
        $this->assertSame(60.0, $sonuc['toplam_kayip_saat']);
    }

    public function test_kaza_raporundan_cekme_crud_soft_delete_ve_firma_izolasyonu(): void
    {
        $firmaA = Firma::factory()->for($this->uzman)->create(['unvan' => 'Alpha Makina A.Ş.']);
        $firmaB = Firma::factory()->for($this->uzman)->create(['unvan' => 'Beta Metal Ltd.']);

        $rapor = IsKazasiRaporu::create([
            'firma_id' => $firmaA->id,
            'kaza_tarihi' => '2026-12-15',
            'kazazede_ad_soyad' => 'Kemal Arslan',
            'kaza_turu' => 'sikisma',
            'agirlik_derecesi' => 'agir',
            'kayip_gun_sayisi' => 30,
        ]);

        $test = Livewire::test(KazaMaliyetiSayfasi::class)
            ->set('firmaId', $firmaA->id)
            ->call('kazaRaporundanCek', $rapor->id)
            ->assertSet('isKazasiRaporuId', $rapor->id)
            ->assertSet('kazazedeAdSoyad', 'Kemal Arslan')
            ->assertSet('istirahatGunu', 30)
            ->assertSet('tedaviTipi', 'yatarak')
            ->set('onlemeYatirimiTl', 20000)
            ->set('dolayliKalemler.teslimat_gecikme_cezasi.tutar', 40000)
            ->call('kaydet');

        $kayit1 = KazaMaliyeti::where('firma_id', $firmaA->id)->firstOrFail();
        $this->assertStringStartsWith('KM-'.now()->format('Y').'-', $kayit1->analiz_kodu);
        $this->assertSame($rapor->id, $kayit1->is_kazasi_raporu_id);
        $this->assertGreaterThan(0, $kayit1->genel_toplam_tl);
        $this->assertSame(1, $rapor->fresh()->kazaMaliyetleri()->count());

        // Soft delete sonrası yeni kod benzersiz üretilir
        $ilkKod = $kayit1->analiz_kodu;
        $test->call('analizSil', $kayit1->id);
        $this->assertSoftDeleted('kaza_maliyetleri', ['id' => $kayit1->id]);

        $test->call('ornekYukle', 'makine_sikisma')->call('kaydet');
        $kayit2 = KazaMaliyeti::where('firma_id', $firmaA->id)->firstOrFail();
        $this->assertNotSame($ilkKod, $kayit2->analiz_kodu);

        // Çoklu firma izolasyonu: Firma B ekranında Firma A'nın analizi görünmez
        $testB = Livewire::test(KazaMaliyetiSayfasi::class)->set('firmaId', $firmaB->id);
        $this->assertCount(0, $testB->instance()->kayitliAnalizler);
    }

    public function test_pdf_word_ve_uc_sekmeli_excel_ciktilari_uretilir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['unvan' => 'Özdemir Endüstri A.Ş.']);
        $ornek = KazaMaliyetiHesapMotoru::ornekSenaryo('makine_sikisma');

        $analiz = KazaMaliyeti::create([
            'firma_id' => $firma->id,
            'olusturan_id' => $this->uzman->id,
            'kaza_tarihi' => '2026-12-20',
            'kazazede_ad_soyad' => 'Murat Yıldız',
            ...$ornek,
        ]);

        // 1) PDF
        ob_start();
        KazaMaliyetiUretici::pdf($analiz)->sendContent();
        $pdf = ob_get_clean();
        $this->assertStringStartsWith('%PDF', $pdf);

        // 2) Word (.docx)
        ob_start();
        KazaMaliyetiUretici::word($analiz)->sendContent();
        $docx = ob_get_clean();
        $this->assertStringStartsWith('PK', $docx);
        $tmpDocx = tempnam(sys_get_temp_dir(), 'kmt').'.docx';
        file_put_contents($tmpDocx, $docx);
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($tmpDocx) === true);
        $xml = (string) $zip->getFromName('word/document.xml');
        $zip->close();
        @unlink($tmpDocx);
        $this->assertStringContainsString('BUZDA', $xml);
        $this->assertStringContainsString($analiz->analiz_kodu, $xml);

        // 3) 3 sekmeli Excel (.xlsx)
        ob_start();
        KazaMaliyetiUretici::excel($analiz)->sendContent();
        $xlsx = ob_get_clean();
        $this->assertStringStartsWith('PK', $xlsx);
        $tmpXlsx = tempnam(sys_get_temp_dir(), 'kmx').'.xlsx';
        file_put_contents($tmpXlsx, $xlsx);
        $kitap = SpreadsheetIOFactory::load($tmpXlsx);
        @unlink($tmpXlsx);

        $this->assertSame(['Özet & Buzdağı KPI', '13 Doğrudan Maliyet', '13 Dolaylı Maliyet'], $kitap->getSheetNames());
        $this->assertEquals($analiz->genel_toplam_tl, $kitap->getSheet(0)->getCell('B12')->getValue());
    }

    public function test_sektor_ortalamasi_1_4_buzdagi_tahmini_tam_dort_kat_hesaplar(): void
    {
        $dagitim = KazaMaliyetiHesapMotoru::sektorOrtalamasiDolayliDagitim(25000.0);
        $toplam = array_sum(array_map(fn ($s) => (float) $s['tutar'], $dagitim));
        $this->assertSame(100000.0, round($toplam, 2));

        $firma = Firma::factory()->for($this->uzman)->create(['unvan' => 'Buzdağı Tahmin A.Ş.']);

        $test = Livewire::test(KazaMaliyetiSayfasi::class)
            ->set('firmaId', $firma->id)
            ->set('istirahatGunu', 0)
            ->set('dogrudanKalemler.makine_ekipman_hasari.tutar', 25000)
            ->call('buzdagiTahminEt')
            ->assertSet('aktifSekme', 'dolayli');

        $ozet = $test->instance()->ozet;
        $this->assertSame(25000.0, $ozet['dogrudan_toplam_tl']);
        $this->assertSame(100000.0, $ozet['dolayli_toplam_tl']);
        $this->assertSame(125000.0, $ozet['genel_toplam_tl']);
        $this->assertSame(4.0, $ozet['buzdagi_carpani']);
    }

    public function test_baska_uzmanin_veya_firmanin_kaza_maliyetine_erisilemez(): void
    {
        $firmaA = Firma::factory()->for($this->uzman)->create(['unvan' => 'Firma A']);
        $baskaUzman = User::factory()->create(['rol' => 'sahip']);
        $firmaB = Firma::factory()->for($baskaUzman)->create(['unvan' => 'Başka Uzman Firması']);

        $ornek = KazaMaliyetiHesapMotoru::ornekSenaryo('hafif_kesik');
        $analizB = KazaMaliyeti::create([
            'firma_id' => $firmaB->id,
            'olusturan_id' => $baskaUzman->id,
            'kaza_tarihi' => '2026-12-10',
            ...$ornek,
        ]);

        $testA = Livewire::test(KazaMaliyetiSayfasi::class)->set('firmaId', $firmaA->id);
        $this->assertArrayNotHasKey($firmaB->id, $testA->instance()->firmalar);
        $this->assertCount(0, $testA->instance()->kayitliAnalizler);

        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        $testA->instance()->analizYukle($analizB->id);
    }

    public function test_uyeliksiz_kaza_maliyeti_hesaplayici_ve_sitemap_200_doner(): void
    {
        auth()->logout();

        $this->get('/kaza-maliyeti-hesaplayici')
            ->assertOk()
            ->assertSee('İş Kazası Maliyet Hesaplayıcı')
            ->assertSee('Sektör Ortalamasıyla (1:4 Buzdağı) Tahmin Et');

        $this->get('/sitemap.xml')
            ->assertOk()
            ->assertSee('https://mehse.com/kaza-maliyeti-hesaplayici');
    }
}
