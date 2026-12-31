<?php

namespace Tests\Feature;

use App\Filament\Pages\KimyasalRiskDegerlendirmesi as KimyasalRiskSayfasi;
use App\Models\Firma;
use App\Models\KimyasalRiskDegerlendirmesi;
use App\Models\User;
use App\Support\CoshhMaruziyetMotoru;
use App\Support\KimyasalRiskUretici;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CoshhMaruziyetModellemeTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    private Firma $firma;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uzman = User::factory()->create(['rol' => 'sahip']);
        $this->actingAs($this->uzman);
        $this->firma = Firma::factory()->for($this->uzman)->create(['unvan' => 'Kimya Test A.Ş.']);
    }

    public function test_33_clp_h_kodu_tehlike_grubu_s_grubu_ve_cmr_tespiti(): void
    {
        $this->assertCount(33, CoshhMaruziyetMotoru::H_KODLARI);

        $tekCilt = CoshhMaruziyetMotoru::hKodlarindanGrup(['H314']);
        $this->assertSame('C', $tekCilt['tehlike_grubu']);
        $this->assertTrue($tekCilt['s_grubu']);
        $this->assertFalse($tekCilt['cmr']);
        $this->assertSame('H314', $tekCilt['baskin_kod']);

        $karma = CoshhMaruziyetMotoru::hKodlarindanGrup(['H315', 'H350', 'GECERSIZ']);
        $this->assertSame('E', $karma['tehlike_grubu']);
        $this->assertTrue($karma['s_grubu']);
        $this->assertTrue($karma['cmr']);
        $this->assertSame('H350', $karma['baskin_kod']);
        $this->assertSame(['H315', 'H350'], $karma['gecerli_kodlar']);
    }

    public function test_kaynama_noktasi_ve_proses_sicakligi_ucuculuk_hesabi(): void
    {
        // T = 20°C → 2T+10 = 50°C, 5T+50 = 150°C
        $yuksek = CoshhMaruziyetMotoru::ucuculukHesapla(40.0, 20.0);
        $this->assertNotNull($yuksek);
        $this->assertSame('yuksek', $yuksek['ucuculuk']);
        $this->assertSame(50.0, $yuksek['esik_yuksek']);
        $this->assertSame(150.0, $yuksek['esik_dusuk']);

        $orta = CoshhMaruziyetMotoru::ucuculukHesapla(100.0, 20.0);
        $this->assertSame('orta', $orta['ucuculuk']);

        $dusuk = CoshhMaruziyetMotoru::ucuculukHesapla(180.0, 20.0);
        $this->assertSame('dusuk', $dusuk['ucuculuk']);

        $this->assertNull(CoshhMaruziyetMotoru::ucuculukHesapla(null, 20.0));
    }

    public function test_svc_ve_oel_kati_hesabi(): void
    {
        // 10132.5 Pa / 101325 * 10^6 = 100.000 ppm; OEL = 500 ppm → 200.0x (kritik)
        $kritik = CoshhMaruziyetMotoru::svcVeOelHesapla(10132.5, 500.0);
        $this->assertNotNull($kritik);
        $this->assertSame(100000.0, $kritik['svc_ppm']);
        $this->assertSame(200.0, $kritik['oel_kati']);
        $this->assertSame('kritik', $kritik['seviye']);

        // 50.6625 Pa → 500 ppm; OEL = 20 ppm → 25.0x (yuksek)
        $yuksek = CoshhMaruziyetMotoru::svcVeOelHesapla(50.6625, 20.0);
        $this->assertSame(500.0, $yuksek['svc_ppm']);
        $this->assertSame(25.0, $yuksek['oel_kati']);
        $this->assertSame('yuksek', $yuksek['seviye']);

        // 10.1325 Pa → 100 ppm; OEL = 200 ppm → 0.5x (dusuk)
        $dusuk = CoshhMaruziyetMotoru::svcVeOelHesapla(10.1325, 200.0);
        $this->assertSame(100.0, $dusuk['svc_ppm']);
        $this->assertSame(0.5, $dusuk['oel_kati']);
        $this->assertSame('dusuk', $dusuk['seviye']);
    }

    public function test_livewire_h_kodu_toggle_ca4_kapisi_ve_saving_otomatik_turetme(): void
    {
        $test = Livewire::test(KimyasalRiskSayfasi::class)
            ->set('firmaId', $this->firma->id)
            ->set('yeniSerbest', 'Benzen')
            ->call('serbestEkle')
            ->call('hKoduToggle', 0, 'H350')
            ->call('hKoduToggle', 0, 'H315')
            ->set('satirlar.0.miktar', 'orta')
            ->set('satirlar.0.kaynama_noktasi_c', 80)
            ->set('satirlar.0.proses_sicakligi_c', 40) // 2*40+10 = 90 > 80 → yüksek uçuculuk
            ->set('satirlar.0.buhar_basinci_pa', 10000)
            ->set('satirlar.0.oel_ppm', 1);

        $analiz = $test->instance()->coshhOnizle(0);
        $this->assertTrue($analiz['ca4_blokaj']);
        $this->assertSame(4, $analiz['yaklasim']);
        $this->assertNotNull($analiz['ca4_mesaj']);

        $test->call('kaydet');

        $kayit = KimyasalRiskDegerlendirmesi::where('firma_id', $this->firma->id)->sole();
        $satir = $kayit->satirlar[0];

        $this->assertSame('E', $satir['tehlike_grubu']);
        $this->assertTrue($satir['deri_goz_yolu']);
        $this->assertTrue($satir['cmr']);
        $this->assertSame('yuksek', $satir['ucuculuk']);
        $this->assertSame(4, $satir['kontrol_yaklasimi']);
        $this->assertGreaterThan(90000, $satir['svc_ppm']);
        $this->assertGreaterThan(90000, $satir['oel_kati']);
    }

    public function test_kimyasal_risk_word_docx_uretilir(): void
    {
        $kayit = KimyasalRiskDegerlendirmesi::firmaIcin($this->firma);
        $kayit->update(['satirlar' => [[
            'kimyasal_adi' => 'Toluen',
            'kullanim_alani' => 'Boya Kabini',
            'h_kodlari' => ['H315', 'H361', 'H373'],
            'miktar' => 'orta',
            'kaynama_noktasi_c' => 111,
            'proses_sicakligi_c' => 25,
            'buhar_basinci_pa' => 3800,
            'oel_ppm' => 50,
            'alinan_onlemler' => 'Yerel egzoz havalandırma + organik buhar maskesi',
        ]]]);

        ob_start();
        KimyasalRiskUretici::word($kayit->fresh())->sendContent();
        $docx = ob_get_clean();

        $this->assertStringStartsWith('PK', $docx);

        $tmp = tempnam(sys_get_temp_dir(), 'coshh').'.docx';
        file_put_contents($tmp, $docx);
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($tmp) === true);
        $xml = (string) $zip->getFromName('word/document.xml');
        $zip->close();
        @unlink($tmp);

        $this->assertStringContainsString('Toluen', $xml);
        $this->assertStringContainsString('H361', $xml);
    }
}
