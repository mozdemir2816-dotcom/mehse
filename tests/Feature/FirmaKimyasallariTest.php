<?php

namespace Tests\Feature;

use App\Filament\Pages\FirmaKimyasallari;
use App\Models\Firma;
use App\Models\KimyasalUrun;
use App\Models\User;
use App\Support\KimyasalEnvanterUretici;
use App\Support\KimyasalKatalogVerisi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class FirmaKimyasallariTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uzman = User::factory()->create();
        $this->actingAs($this->uzman);
    }

    public function test_katalogdan_ekleme_35_alani_doldurur_ve_h_kodlarini_cozer(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['unvan' => 'Ahmet Bulut İnşaat']);

        $component = Livewire::test(FirmaKimyasallari::class, ['firmaId' => $firma->id])
            ->assertOk()
            ->assertSee('Ahmet Bulut İnşaat')
            ->assertSee('Katalog yasal GBF yerine geçmez.')
            ->set('katalogSorgu', 'aseton')
            ->assertSee('67-64-1')
            ->assertSee('Türkçe adıyla ekle')
            ->call('katalogdanEkle', 'y_0', false);

        $urun = KimyasalUrun::where('firma_id', $firma->id)->firstOrFail();
        $this->assertSame('Aseton', $urun->urun_adi);
        $this->assertSame('67-64-1', $urun->cas_no);
        $this->assertSame('sivi', $urun->fiziksel_hal);
        $this->assertContains('ghs02', $urun->ghsKodlari());

        $detay = KimyasalKatalogVerisi::detayOku($urun);
        $this->assertSame('200-662-2', $detay['ec_no']);
        $this->assertSame('1090', $detay['un_no']);
        $this->assertSame('Tehlike', $detay['sinyal_kelime']);
        $this->assertStringContainsString('H225', $detay['h_ifadeleri']);
        $this->assertSame('-20 °C', $detay['parlama_noktasi']);

        // Sağ çekmecede düzenle + GHS toggle + kaydet + çoğalt + sil
        $component->assertSet('acikUrunId', $urun->id)
            ->set('cekmece.miktar_sayi', '200')
            ->set('cekmece.birim', 'L')
            ->set('cekmece.depolama_yeri', 'Boyahane Yanıcı Dolap')
            ->set('cekmece.gbf_surumu', 'Rev.3')
            ->call('ghsToggle', 'ghs09')
            ->call('cekmeceKaydet');

        $guncel = $urun->fresh();
        $this->assertSame('200 L', $guncel->miktar);
        $this->assertContains('ghs09', $guncel->ghsKodlari());
        $this->assertSame('Boyahane Yanıcı Dolap', KimyasalKatalogVerisi::detayOku($guncel)['depolama_yeri']);
        $this->assertSame('Rev.3', KimyasalKatalogVerisi::detayOku($guncel)['gbf_surumu']);

        $component->call('cogalt', $urun->id);
        $this->assertSame(2, KimyasalUrun::where('firma_id', $firma->id)->count());

        $component->call('sil', $urun->id);
        $this->assertSame(1, KimyasalUrun::where('firma_id', $firma->id)->count());
    }

    public function test_capraz_depolama_uyumsuzlugu_asit_ve_camasir_suyunu_otomatik_uyarir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();

        Livewire::test(FirmaKimyasallari::class, ['firmaId' => $firma->id])
            ->set('katalogSorgu', 'tuz ruhu')
            ->call('katalogdanEkle', 'y_0', false)
            ->set('katalogSorgu', 'çamaşır suyu')
            ->call('katalogdanEkle', 'y_0', false)
            ->assertSee('ÇAPRAZ DEPOLAMA UYUMSUZLUĞU TESPİT EDİLDİ')
            ->assertSee('Zehirli Klor Gazı');

        $uyumsuzluklar = KimyasalKatalogVerisi::depolamaUyumsuzluklari($firma->kimyasalUrunler()->get());
        $this->assertNotEmpty($uyumsuzluklar);
        $this->assertStringContainsString('Klor', $uyumsuzluklar[0]['baslik']);
    }

    public function test_inline_satir_duzenleme_ve_toplu_metin_ekleme_calisir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();

        $component = Livewire::test(FirmaKimyasallari::class, ['firmaId' => $firma->id])
            ->set('topluMetin', "Aseton ; 67-64-1 ; 50 L ; Boyahane\nSodyum Hidroksit ; 1310-73-2 ; 25 kg ; Kimyasal Depo")
            ->assertSet('topluMetinSatirSayisi', 2)
            ->call('topluMetinEkle');

        $this->assertSame(2, KimyasalUrun::where('firma_id', $firma->id)->count());

        $aseton = KimyasalUrun::where('firma_id', $firma->id)->where('urun_adi', 'Aseton')->firstOrFail();
        $component->set("satirlar.{$aseton->id}.depolama_yeri", 'Yeni Yanıcı Dolap')
            ->call('satirKaydet', $aseton->id);

        $this->assertSame('Yeni Yanıcı Dolap', KimyasalKatalogVerisi::detayOku($aseton->fresh())['depolama_yeri']);
    }

    public function test_sutun_secicili_excel_ve_iki_bicimli_pdf_ve_excel_ice_aktarma_calisir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['unvan' => 'Test Kimya Ltd.']);

        $kitap = new Spreadsheet;
        $s = $kitap->getActiveSheet();
        $s->fromArray(['Madde Adı *', 'CAS No', 'Miktar', 'Birim', 'Depolama Yeri'], null, 'A1');
        $s->fromArray(['Toluen', '108-88-3', '120', 'L', 'Solvent Odası'], null, 'A2');

        $tmp = tempnam(sys_get_temp_dir(), 'kimtest').'.xlsx';
        (new Xlsx($kitap))->save($tmp);

        try {
            $sonuc = KimyasalEnvanterUretici::excelIceAktar($tmp, $firma);
            $this->assertSame(1, $sonuc['basarili']);
            $this->assertSame([], $sonuc['hatalar']);

            $toluen = KimyasalUrun::where('firma_id', $firma->id)->where('urun_adi', 'Toluen')->firstOrFail();
            $this->assertContains('ghs08', $toluen->ghsKodlari());
            $this->assertStringContainsString('H225', KimyasalKatalogVerisi::detayOku($toluen)['h_ifadeleri']);
        } finally {
            @unlink($tmp);
        }

        Livewire::test(FirmaKimyasallari::class, ['firmaId' => $firma->id])
            ->call('pdfBelgeIndir', 'belge')
            ->assertFileDownloaded('kimyasal-envanter-belge-test-kimya-ltd.pdf');

        Livewire::test(FirmaKimyasallari::class, ['firmaId' => $firma->id])
            ->call('pdfBelgeIndir', 'tablo')
            ->assertFileDownloaded('kimyasal-envanter-tablo-test-kimya-ltd.pdf');

        Livewire::test(FirmaKimyasallari::class, ['firmaId' => $firma->id])
            ->call('excelIndir')
            ->assertFileDownloaded('kimyasal-envanter-test-kimya-ltd.xlsx');

        Livewire::test(FirmaKimyasallari::class, ['firmaId' => $firma->id])
            ->call('sablonIndir')
            ->assertFileDownloaded('kimyasal-toplu-yukleme-sablonu.xlsx');
    }
}
