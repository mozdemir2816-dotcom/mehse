<?php

namespace Tests\Feature;

use App\Filament\Pages\YanginGuvenligi as YanginSayfasi;
use App\Models\Firma;
use App\Models\KimyasalUrun;
use App\Models\User;
use App\Models\YanginGuvenligiDegerlendirmesi;
use App\Support\YanginGuvenligiUretici;
use App\Support\YanginYukuHesaplayici;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class YanginYukuTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    private Firma $firma;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uzman = User::factory()->create();
        $this->actingAs($this->uzman);
        $this->firma = Firma::factory()->for($this->uzman)->create(['unvan' => 'Bursa Ambalaj Sanayi A.Ş.']);
    }

    public function test_kalorifik_yangin_yuku_formulleri_birimler_pik_ve_what_if_dogru_hesaplanir(): void
    {
        $this->assertCount(32, YanginYukuHesaplayici::malzemeler());
        $this->assertCount(25, YanginYukuHesaplayici::hazirNesneler());
        $this->assertCount(11, YanginYukuHesaplayici::mekanTurleri());
        $this->assertCount(9, YanginYukuHesaplayici::jrcReferanslari());

        $mahal = [
            'ad' => 'Ambalaj Deposu',
            'mekan_turu' => 'depo',
            'kat' => 'Zemin Kat',
            'alan_m2' => 100.0,
            'kalemler' => [
                // 40 adet × 25 kg = 1000 kg × 17.5 MJ/kg = 17,500 MJ (Pik: 80 adet = 35,000 MJ)
                ['ad' => 'Ahşap Palet', 'grup' => 'Ahşap ürünler', 'miktar' => 40, 'azami_miktar' => 80, 'birim' => 'adet', 'birim_kutle' => 25.0, 'mj_kg' => 17.5],
                // 2 ton = 2000 kg × 40 MJ/kg = 80,000 MJ
                ['ad' => 'Polietilen Film', 'grup' => 'Plastikler', 'miktar' => 2, 'azami_miktar' => null, 'birim' => 'ton', 'birim_kutle' => 1.0, 'mj_kg' => 40.0],
                // 100 litre × 0.87 kg/L = 87 kg × 40 MJ/kg = 3,480 MJ
                ['ad' => 'Tiner', 'grup' => 'Yanıcı sıvılar', 'miktar' => 100, 'azami_miktar' => null, 'birim' => 'litre', 'birim_kutle' => 0.87, 'mj_kg' => 40.0],
                // 5000 g = 5 kg × 20 MJ/kg = 100 MJ
                ['ad' => 'Kâğıt', 'grup' => 'Kâğıt ve karton', 'miktar' => 5000, 'azami_miktar' => null, 'birim' => 'g', 'birim_kutle' => 1.0, 'mj_kg' => 20.0],
            ],
        ];

        $h = YanginYukuHesaplayici::mahalHesapla($mahal);

        // Toplam enerji = 17500 + 80000 + 3480 + 100 = 101,080 MJ; Alan = 100 m² → 1010.8 MJ/m²
        $this->assertEquals(101080.0, $h['toplam_mj']);
        $this->assertEquals(1010.8, $h['yogunluk_mj_m2']);
        $this->assertEquals(808.6, $h['tasarim_qfd_mj_m2']); // 1010.8 × 0.8
        $this->assertEquals(57.8, $h['odun_esdegeri_kg_m2']); // 1010.8 / 17.5
        $this->assertEquals(1185.8, $h['pik_yogunluk_mj_m2']); // (101080 + 17500) / 100
        $this->assertSame('Polietilen Film', $h['katki_sirali'][0]['ad']);

        // Öneriler: >=1000 MJ/m², plastik >=%30, yanıcı sıvı >0
        $basliklar = collect($h['oneriler'])->pluck('baslik')->all();
        $this->assertContains('Yüksek Yangın Yükü — Kompartımantasyon & Sprinkler', $basliklar);
        $this->assertContains('Yüksek Plastik / Kauçuk Payı — Toksik Duman Riski', $basliklar);
        $this->assertContains('Yanıcı Sıvı / Parlayıcı Depolama Önlemi', $basliklar);

        // What-If: En büyük kalem (Polietilen Film = 80,000 MJ) %50 azaltılırsa → 61,080 MJ → 610.8 MJ/m²
        $wi = YanginYukuHesaplayici::whatIfHesapla($h, 50);
        $this->assertNotNull($wi);
        $this->assertEquals(610.8, $wi['yeni_yogunluk']);
        $this->assertEquals(39.6, $wi['dusus_yuzde']);
    }

    public function test_firma_kimyasal_envanterinden_yalnizca_yanici_urunler_cekilir(): void
    {
        KimyasalUrun::create([
            'firma_id' => $this->firma->id,
            'urun_adi' => 'Selülozik Tiner',
            'fiziksel_hal' => 'sivi',
            'miktar' => '250 L / ay',
            'ghs' => ['ghs02', 'ghs07'],
            'aktif' => true,
        ]);
        KimyasalUrun::create([
            'firma_id' => $this->firma->id,
            'urun_adi' => 'Sıvı El Sabunu',
            'fiziksel_hal' => 'sivi',
            'miktar' => '50 L',
            'ghs' => ['ghs07'],
            'aktif' => true,
        ]);

        $kalemler = YanginYukuHesaplayici::firmaKimyasallarindanCek($this->firma);
        $this->assertCount(1, $kalemler);
        $this->assertStringContainsString('Selülozik Tiner', $kalemler[0]['ad']);
        $this->assertEquals(250.0, $kalemler[0]['miktar']);
        $this->assertSame('litre', $kalemler[0]['birim']);
        $this->assertEquals(40.0, $kalemler[0]['mj_kg']);
    }

    public function test_livewire_yangin_yuku_kaydetme_tespite_aktarma_pdf_ve_excel_calisir(): void
    {
        KimyasalUrun::create([
            'firma_id' => $this->firma->id,
            'urun_adi' => 'Akrilik Boya',
            'fiziksel_hal' => 'sivi',
            'miktar' => '120 L',
            'ghs' => ['ghs02'],
            'aktif' => true,
        ]);

        Livewire::test(YanginSayfasi::class)
            ->set('firmaId', $this->firma->id)
            ->call('ornekYanginYukuYukle')
            ->assertCount('yanginYukuMahalleri', 3)
            ->call('kimyasallardanYaniciCek')
            ->call('hazirNesneEkle', 'ahsap_palet', 15)
            ->set('whatIfAzaltim', 40)
            ->call('yanginYukuOnerileriniTespiteEkle')
            ->call('kaydet')
            ->call('yanginYukuExcelIndir')
            ->assertFileDownloaded('yangin-yuku-analizi-bursa-ambalaj-sanayi-as.xlsx');

        $kayit = YanginGuvenligiDegerlendirmesi::where('firma_id', $this->firma->id)->sole()->fresh();
        $analiz = $kayit->yanginYukuAnalizi();
        $this->assertNotNull($analiz);
        $this->assertSame(3, $analiz['mahal_sayisi']);
        $this->assertNotEmpty($kayit->tespitler);

        // PDF şablonunda 5. Kalorifik Yangın Yükü bölümü yer alır ve 'yangin_yuku' Özel Kullanım'a sızmaz
        $html = view('pdf.yangin-guvenligi', ['kayit' => $kayit, 'firma' => $this->firma])->render();
        $this->assertStringContainsString('5. KALORİFİK YANGIN YÜKÜ ANALİZİ', $html);
        $this->assertStringContainsString('Ambalaj Deposu', $html);
        $this->assertStringNotContainsString('>yangin_yuku<', $html);

        // PDF binary üretilir
        $pdfYanit = YanginGuvenligiUretici::pdf($kayit);
        ob_start();
        $pdfYanit->sendContent();
        $this->assertStringStartsWith('%PDF-', ob_get_clean());

        // Excel 3 sekmeli geçerli xlsx dosyası üretir
        $xlsYanit = YanginGuvenligiUretici::yanginYukuExcel($kayit);
        ob_start();
        $xlsYanit->sendContent();
        $tmp = tempnam(sys_get_temp_dir(), 'yy').'.xlsx';
        file_put_contents($tmp, ob_get_clean());
        try {
            $kitap = IOFactory::load($tmp);
            $this->assertSame(['Mahal Ozeti', 'Malzeme Detaylari', 'Oneriler'], $kitap->getSheetNames());
            $this->assertSame('Ambalaj Deposu', $kitap->getSheetByName('Mahal Ozeti')->getCell('A6')->getValue());
        } finally {
            @unlink($tmp);
        }
    }
}
