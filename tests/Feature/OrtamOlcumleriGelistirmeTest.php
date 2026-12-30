<?php

namespace Tests\Feature;

use App\Filament\Pages\OrtamOlcumleri as OrtamOlcumleriSayfasi;
use App\Models\Firma;
use App\Models\OrtamOlcumu;
use App\Models\User;
use App\Support\OrtamOlcumHesapMotoru;
use App\Support\OrtamOlcumuUretici;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class OrtamOlcumleriGelistirmeTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    private Firma $firma;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uzman = User::factory()->create();
        $this->actingAs($this->uzman);
        $this->firma = Firma::factory()->for($this->uzman)->create();
    }

    public function test_gurultu_sure_tepe_ve_kkd_hesabi_dogrudur(): void
    {
        // 89,4 dB(A), 4 saat → LEX,8h = 86,4 dB(A) (en yüksek eylem: sinir)
        $h1 = OrtamOlcumHesapMotoru::gurultuHesapla(89.4, 4.0);
        $this->assertSame(86.4, $h1['deger']);
        $this->assertSame('sinir', $h1['sonuc']);

        // 89,4 dB(A), 8 saat ama KKD ile kulağa ulaşan 76 dB(A) → sınır aşımı yerine önlem gerekli (sinir)
        $h2 = OrtamOlcumHesapMotoru::gurultuHesapla(89.4, 8.0, null, 76.0);
        $this->assertSame(89.4, $h2['deger']);
        $this->assertSame('sinir', $h2['sonuc']);
        $this->assertStringContainsString('76.0 dB(A)', $h2['aciklama']);

        // Tepe > 140 dB(C) → her koşulda asim
        $h3 = OrtamOlcumHesapMotoru::gurultuHesapla(82.0, 8.0, 141.2);
        $this->assertSame('asim', $h3['sonuc']);
    }

    public function test_titresim_a8_hesabi_el_kol_ve_tum_vucut_icin_dogrudur(): void
    {
        // 4,2 m/s², 4 saat → 4,2 * sqrt(0,5) = 2,97 m/s² (el-kol eylem ≥ 2,5)
        $ek = OrtamOlcumHesapMotoru::titresimHesapla(4.2, 'el_kol', 4.0);
        $this->assertSame(2.97, $ek['deger']);
        $this->assertSame('sinir', $ek['sonuc']);

        // Tüm vücut 1,4 m/s², 8 saat → > 1,15 sınır aşımı
        $tv = OrtamOlcumHesapMotoru::titresimHesapla(1.4, 'tum_vucut', 8.0);
        $this->assertSame(1.4, $tv['deger']);
        $this->assertSame('asim', $tv['sonuc']);
    }

    public function test_toz_katalogu_kanserojen_alara_ve_erken_uyari_uretir(): void
    {
        $this->assertGreaterThanOrEqual(18, count(OrtamOlcumHesapMotoru::tozKatalogu()));

        $kuvars = OrtamOlcumHesapMotoru::tozHesapla(0.06, 'kuvars', 8.0);
        $this->assertSame('sinir', $kuvars['sonuc']);
        $this->assertTrue($kuvars['kanserojen']);
        $this->assertStringContainsString('ALARA', $kuvars['aciklama']);

        $asbest = OrtamOlcumHesapMotoru::tozHesapla(0.15, 'asbest', 8.0);
        $this->assertSame('lif/cm³', $asbest['birim']);
        $this->assertSame('asim', $asbest['sonuc']);
    }

    public function test_kimyasal_twa_stel_ve_ayni_bolge_toplam_etki_orani_sinerji(): void
    {
        $this->assertGreaterThanOrEqual(34, count(OrtamOlcumHesapMotoru::kimyasalKatalogu()));

        // Toluen 8s 115 mg/m³ (%59,9 → sinir), 15dk STEL 400 > 384 → asim
        $stel = OrtamOlcumHesapMotoru::kimyasalHesapla(115.0, 'toluen', 'mg/m³', 8.0, 400.0);
        $this->assertSame('asim', $stel['sonuc']);
        $this->assertStringContainsString('STEL', $stel['etiket']);

        // Aynı bölgede (Boyahane) Toluen 115/192 (0,599) + Ksilen 105/221 (0,475) = 1,07 > 1,00
        $sinerji = OrtamOlcumHesapMotoru::kimyasalToplamEtkiAnalizi([
            ['grup' => 'Kimyasal Maruziyet', 'kategori_kod' => 'kimyasal', 'bolge' => 'Boyahane', 'parametre' => 'Toluen', 'olculen_deger' => '115', 'sinir_deger' => '192'],
            ['grup' => 'Kimyasal Maruziyet', 'kategori_kod' => 'kimyasal', 'bolge' => 'Boyahane', 'parametre' => 'Ksilen', 'olculen_deger' => '105', 'sinir_deger' => '221'],
        ]);

        $this->assertCount(1, $sinerji);
        $this->assertSame('Boyahane', $sinerji[0]['bolge']);
        $this->assertSame(1.07, $sinerji[0]['toplam_oran']);
        $this->assertTrue($sinerji[0]['asim']);
    }

    public function test_aydinlatma_wbgt_ve_pmv_ppd_hesaplari_dogrudur(): void
    {
        $this->assertCount(31, OrtamOlcumHesapMotoru::aydinlatmaKatalogu());

        // Orta montaj 300 lux, ölçülen 245 → yetersiz (-55 lux)
        $ayd = OrtamOlcumHesapMotoru::aydinlatmaHesapla(245.0, 'metal_orta_montaj');
        $this->assertSame('asim', $ayd['sonuc']);
        $this->assertSame(55, $ayd['eksik_lux']);

        // WBGT gölge: 0,7*24 + 0,3*36 = 27,6 °C; orta iş alışmamış referans 26 °C → asim
        $wbgt = OrtamOlcumHesapMotoru::wbgtHesapla(null, 'orta', false, 'golge', 24.0, 36.0);
        $this->assertSame(27.6, $wbgt['deger']);
        $this->assertSame(26.0, $wbgt['sinir']);
        $this->assertSame('asim', $wbgt['sonuc']);

        // PMV 0,9 → PPD ~%22,1 (sinir), PMV 2,2 → PPD ~%84,9 (asim), PMV 0,2 → uygun
        $pmv1 = OrtamOlcumHesapMotoru::pmvHesapla(0.9);
        $this->assertEqualsWithDelta(22.1, $pmv1['ppd'], 0.3);
        $this->assertSame('sinir', $pmv1['sonuc']);

        $pmv2 = OrtamOlcumHesapMotoru::pmvHesapla(2.2);
        $this->assertEqualsWithDelta(84.9, $pmv2['ppd'], 0.5);
        $this->assertSame('asim', $pmv2['sonuc']);

        $this->assertSame('uygun', OrtamOlcumHesapMotoru::pmvHesapla(0.2)['sonuc']);
    }

    public function test_hesaplayici_toplu_ekle_onlem_cipi_yetki_uyarisi_ve_word_pdf_uretimi(): void
    {
        $sayfa = Livewire::test(OrtamOlcumleriSayfasi::class)
            ->set('firmaId', $this->firma->id)
            ->set('labYetkiDurumu', 'hayir')
            ->assertSee('geçerli sayılmaz')
            ->set('hesapKategori', 'gurultu')
            ->set('hBolge', 'Pres Hattı')
            ->set('hGurultuDb', '91')
            ->set('hSure', '8')
            ->call('hesapSonucunuListeyeEkle')
            ->set('topluKategori', 'kimyasal')
            ->set('topluMetin', "Boyahane; Toluen; 115; 192; mg/m³\nBoyahane; Ksilen; 105; 221; mg/m³")
            ->call('topluListedenEkle')
            ->call('onlemCipiEkle', 0, 'Gürültü kaynağında akustik kabin / susturucu / titreşim takozu uygula')
            ->call('otomatikGorusuDoldur')
            ->call('kaydet');

        $olcum = OrtamOlcumu::where('firma_id', $this->firma->id)->sole();
        $this->assertCount(3, $olcum->olcumler);
        $this->assertSame('Pres Hattı', $olcum->olcumler[0]['bolge']);
        $this->assertSame('asim', $olcum->olcumler[0]['sonuc']);
        $this->assertStringContainsString('akustik kabin', $olcum->olcumler[0]['eylem_onlemler']);
        $this->assertSame('hayir', $olcum->olcumler[0]['lab_yetki_durumu']);

        // PDF üretimi
        ob_start();
        OrtamOlcumuUretici::pdf($olcum, $sayfa->get('degerlendirmeGorusu'), 'hayir')->sendContent();
        $this->assertStringStartsWith('%PDF', ob_get_clean());

        // Word (.docx) üretimi (ZIP / PK başlığı)
        ob_start();
        OrtamOlcumuUretici::word($olcum, $sayfa->get('degerlendirmeGorusu'), 'hayir')->sendContent();
        $docx = ob_get_clean();
        $this->assertStringStartsWith('PK', $docx);
        $this->assertGreaterThan(3000, strlen($docx));
    }
}
