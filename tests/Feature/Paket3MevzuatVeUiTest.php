<?php

namespace Tests\Feature;

use App\Filament\Pages\OlayKomuta360;
use App\Filament\Pages\OrtamOlcumleri;
use App\Filament\Pages\PkdSicili;
use App\Models\DofRaporu;
use App\Models\Firma;
use App\Models\IsEkipmani;
use App\Models\IsKazasiRaporu;
use App\Models\KimyasalUrun;
use App\Models\KkdZimmetFormu;
use App\Models\OrtamOlcumu;
use App\Models\PkdKaydi;
use App\Models\SahaDenetimi;
use App\Models\TespitOneriDefteri;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class Paket3MevzuatVeUiTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    private Firma $firma;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uzman = User::factory()->create();
        $this->firma = Firma::factory()->for($this->uzman)->create([
            'unvan' => 'Paket3 Sanayi A.Ş.',
            'tehlike_sinifi' => 'cok_tehlikeli',
            'isveren_ad' => 'Ali Patron',
        ]);
        $this->actingAs($this->uzman);
    }

    public function test_isg6_pkd_parlayici_kimyasal_atex_ve_exproof_capraz_kontrolu(): void
    {
        // KimyasalUrun'da aciklama/ozet icindeki H225 kodu ve GHS02 yakalanir (h_kodlari hatasi yok)
        $urun = KimyasalUrun::create([
            'firma_id' => $this->firma->id,
            'urun_adi' => 'Tiner Aseton',
            'fiziksel_hal' => 'Sıvı',
            'ghs' => ['ghs02'],
            'aciklama' => 'H225 Çok kolay alevlenir sıvı ve buhar',
            'aktif' => true,
        ]);

        $kkdik = $urun->kkdikUyumOzeti();
        $this->assertFalse($kkdik['gbf_var']);
        $this->assertTrue($kkdik['ghs_tanimli']);
        $this->assertNotEmpty($kkdik['eksik']);

        $pkdSayfa = Livewire::test(PkdSicili::class)->set('firmaId', $this->firma->id);
        $this->assertStringContainsString('Tiner Aseton', (string) $pkdSayfa->instance()->parlayiciKimyasalMetni($this->firma->id));

        // Zone -> ATEX Ekipman Kategorisi + Exproof capraz kontrolu
        $pkd = PkdKaydi::create([
            'firma_id' => $this->firma->id,
            'dokuman_no' => 'PKD-2026-001',
            'bolum' => 'Solvent Deposu',
            'ortam_turu' => 'gaz_buhar_sis',
            'zonelar' => ['zone_1', 'zone_22'],
            'durum' => 'aktif',
        ]);

        $atex = $pkd->atexKategorileri();
        $this->assertCount(2, $atex);
        $this->assertStringContainsString('2G', $atex[0]['kategori']);
        $this->assertStringContainsString('3D', $atex[1]['kategori']);

        // Exproof ekipman yokken uyumsuz + uyari doner
        $uyumYok = $pkd->exproofEkipmanUyumOzeti();
        $this->assertFalse($uyumYok['uyumlu']);
        $this->assertNotNull($uyumYok['uyari']);

        // Exproof ekipman eklenince uyumlu olur
        IsEkipmani::create([
            'firma_id' => $this->firma->id,
            'kategori' => 'elektrik_topraklama',
            'ekipman_adi' => 'Exproof Aydınlatma Armatürü',
            'aktif' => true,
            'ozel_notlar' => 'Exproof: Evet (Ex d IIB T4)',
        ]);
        $uyumVar = $pkd->exproofEkipmanUyumOzeti();
        $this->assertTrue($uyumVar['uyumlu']);
        $this->assertSame(1, $uyumVar['exproof_sayisi']);
    }

    public function test_isg7_defter_3_nusha_saha_tebellug_ve_dof_kok_neden_pdf(): void
    {
        // Onaylı Defter 3 nüsha dağıtım kutusu
        $defter = TespitOneriDefteri::create([
            'firma_id' => $this->firma->id,
            'maddeler' => [['tespit' => 'Topraklama eksik', 'oneri' => 'Pano topraklanmalı', 'oncelik' => 'yuksek']],
        ]);
        $defterHtml = view('pdf.tespit-oneri-defteri', ['defter' => $defter, 'firma' => $this->firma])->render();
        $this->assertStringContainsString('3 Nüsha Dağılımı', $defterHtml);
        $this->assertStringContainsString('1. Nüsha: İşveren', $defterHtml);
        $this->assertStringContainsString('3. Nüsha: Onaylı Defter Koçanı', $defterHtml);

        // Saha Denetimi İşveren / Sorumlu Tebellüğ İmzası
        $denetim = SahaDenetimi::create([
            'firma_id' => $this->firma->id,
            'denetim_tarihi' => now()->toDateString(),
            'santiye_sorumlusu' => 'Hasan Şantiye Şefi',
            'cevaplar' => [],
        ]);
        $sahaHtml = view('pdf.saha-denetimi', ['denetim' => $denetim, 'firma' => $this->firma, 'imzali' => false])->render();
        $this->assertStringContainsString('Hasan Şantiye Şefi', $sahaHtml);
        $this->assertStringContainsString('Tebellüğ İmzası', $sahaHtml);

        // DÖF PDF: Kök Neden, Dayanak, Etkinlik Doğrulama
        $dof = DofRaporu::create([
            'firma_id' => $this->firma->id,
            'rapor_tarihi' => now()->toDateString(),
            'maddeler' => [[
                'tespit' => 'Koruyucu kapak sökülmüş',
                'kok_neden' => 'Bakım sonrası kilitleme prosedürü uygulanmamış',
                'dayanak' => 'İş Ekipmanları Yön. Ek-I',
                'oneri' => 'Switchli koruyucu takılacak',
                'etkinlik_dogrulama' => 'Sahada kapak switchi test edildi, uygun',
                'oncelik' => 'yuksek',
                'durum' => 'tamamlandi',
            ]],
        ]);
        $dofHtml = view('pdf.dof-raporu', ['rapor' => $dof, 'firma' => $this->firma])->render();
        $this->assertStringContainsString('Kök Neden:', $dofHtml);
        $this->assertStringContainsString('Etkinlik Doğrulama:', $dofHtml);
        $this->assertStringContainsString('ISO 45001', $dofHtml);
    }

    public function test_isg9_ortam_olcumu_80_85_87_db_ve_kkd_kat3_pdf(): void
    {
        // Gürültü Yön. m.5 üç kademeli eşik kontrolü
        $this->assertSame('uygun', OrtamOlcumu::gurultuEylemSeviyesi('75')['kod']);
        $this->assertSame('en_dusuk_eylem', OrtamOlcumu::gurultuEylemSeviyesi('82')['kod']);
        $this->assertSame('en_yuksek_eylem', OrtamOlcumu::gurultuEylemSeviyesi('85.5')['kod']);
        $this->assertSame('sinir_asimi', OrtamOlcumu::gurultuEylemSeviyesi('88')['kod']);

        // OrtamOlcumleri serbest satırında yetki_no ve olcum_tipi başlatılır
        $sayfa = Livewire::test(OrtamOlcumleri::class)
            ->set('firmaId', $this->firma->id)
            ->set('yeniParametre', 'Kişisel Gürültü Maruziyeti')
            ->call('serbestOlcumEkle');
        $satirlar = $sayfa->get('satirlar');
        $this->assertArrayHasKey('yetki_no', $satirlar[0]);
        $this->assertArrayHasKey('olcum_tipi', $satirlar[0]);

        // KKD Zimmet Formu PDF: Kategori III (AB 2016/425) + 4 haneli Onaylanmış Kuruluş No
        $form = KkdZimmetFormu::create([
            'firma_id' => $this->firma->id,
            'teslim_tarihi' => now()->toDateString(),
            'calisanlar' => [['ad_soyad' => 'Veli Usta', 'tc' => '11111111111', 'gorev' => 'Montaj']],
            'kkdler' => [['ad' => 'Paraşüt Tipi Emniyet Kemeri', 'standart' => 'EN 361', 'onaylanmis_kurulus_no' => '0123', 'donem' => 'Yıllık', 'miktar' => 1]],
        ]);
        $kkdHtml = view('pdf.kkd-zimmet-formu', ['form' => $form, 'firma' => $this->firma])->render();
        $this->assertStringContainsString('CE 0123', $kkdHtml);
        $this->assertStringContainsString('AB 2016/425', $kkdHtml);
    }

    public function test_ux5_olay_komuta_360_is_kazasi_raporlarini_da_kapsar(): void
    {
        IsKazasiRaporu::create([
            'firma_id' => $this->firma->id,
            'kazazede_ad_soyad' => 'Mustafa Kaya',
            'kaza_tarihi' => now()->subDays(5)->toDateString(),
            'kaza_yeri' => 'Kaynak Atölyesi',
            'kaza_tanimi' => 'Taşlama çapağı göz yaralanması',
            'agirlik_derecesi' => 'agir',
            'kayip_gun_sayisi' => 10,
            'durum' => 'taslak',
        ]);

        $sayfa = Livewire::test(OlayKomuta360::class)->set('firmaId', $this->firma->id);
        $ozet = $sayfa->instance()->ozet;

        $this->assertSame(1, $ozet['toplam']);
        $this->assertSame(1, $ozet['kayipli']);
        $this->assertSame(10, $ozet['kayip_gun']);
    }

    public function test_ui3_m8_acil_slate_kurumsal_vurgu_ve_mobil_koruma(): void
    {
        $acilStil = file_get_contents(resource_path('views/filament/pages/partials/acil-slate-stil.blade.php'));
        $this->assertStringNotContainsString('#e11d48', $acilStil);
        $this->assertStringContainsString('var(--mehse-vurgu', $acilStil);

        $tasarimCss = file_get_contents(resource_path('css/filament/admin/tasarim.css'));
        $this->assertStringContainsString('.fi-page .fi-section-content', $tasarimCss);
    }
}
