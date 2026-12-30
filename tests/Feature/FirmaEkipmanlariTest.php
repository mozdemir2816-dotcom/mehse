<?php

namespace Tests\Feature;

use App\Filament\Pages\FirmaEkipmanlari;
use App\Models\Firma;
use App\Models\IsEkipmani;
use App\Models\User;
use App\Support\EkipmanEk3Meta;
use App\Support\EkipmanExcelIceAktarici;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class FirmaEkipmanlariTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uzman = User::factory()->create();
        $this->actingAs($this->uzman);
    }

    public function test_sayfa_acilir_ek3_periyot_onerir_ve_tekil_ekipman_eklenip_duzenlenip_silinir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['unvan' => 'Atlas Metal Sanayi A.Ş.']);

        $component = Livewire::test(FirmaEkipmanlari::class, ['firmaId' => $firma->id])
            ->assertOk()
            ->assertSee('Atlas Metal Sanayi A.Ş.')
            ->assertSee('Bu firmada henüz ekipman kaydı yok.')
            ->assertSee('MEHSE · QR EMNİYET PASAPORTU')
            ->set('ek3Kalemi', 'T2_YAPI_ISKELESI')
            ->assertSet('muayenePeriyoduAy', 6)
            ->set('ek3Kalemi', 'T1_BASINCLI_KAP')
            ->assertSet('muayenePeriyoduAy', 12)
            ->set('ekipmanAdi', 'Vidalı Kompresör 500 Lt')
            ->set('ekipmanTuru', 'Hava Kompresörü ve Hava Tankı')
            ->set('exproof', 'evet')
            ->set('exproofEtiketi', 'Ex II 2G Ex db IIB T4')
            ->set('marka', 'Atlas Copco')
            ->set('model', 'GX7')
            ->set('seriNo', 'KMP-2026-001')
            ->set('uretimYili', '2024')
            ->set('bolum', 'Üretim')
            ->set('lokasyon', 'Kompresör Odası')
            ->set('azamiBasinc', '10 bar')
            ->set('kapasiteDegeri', '500 Lt')
            ->set('sonMuayeneTarihi', '2026-01-15')
            ->set('sonuc', 'uygun')
            ->set('muayeneYapan', 'TÜRKAK Akredite A.Ş.')
            ->set('ekipnetNo', 'K19004521')
            ->call('kaydet', false);

        $ekipman = IsEkipmani::where('firma_id', $firma->id)->firstOrFail();
        $this->assertSame('Vidalı Kompresör 500 Lt', $ekipman->ekipman_adi);
        $this->assertSame('basincli_kap', $ekipman->kategori);
        $this->assertSame('Atlas Copco / GX7', $ekipman->marka_model);
        $this->assertSame('KMP-2026-001', $ekipman->seri_no);
        $this->assertSame(2024, $ekipman->uretim_yili);
        $this->assertSame('Üretim / Kompresör Odası', $ekipman->konum);
        $this->assertSame('10 bar · 500 Lt', $ekipman->kapasite);
        $this->assertSame('2027-01-15', $ekipman->sonraki_vize_tarihi?->toDateString());
        $this->assertSame('uygun', $ekipman->sonuc);

        $meta = EkipmanEk3Meta::oku($ekipman);
        $this->assertSame('T1_BASINCLI_KAP', $meta['ek3_kalemi']);
        $this->assertSame('evet', $meta['exproof']);
        $this->assertSame('Ex II 2G Ex db IIB T4', $meta['exproof_etiketi']);
        $this->assertSame('K19004521', $meta['ekipnet_no']);

        // Düzenle
        $component->call('duzenle', $ekipman->id)
            ->assertSet('ekipmanAdi', 'Vidalı Kompresör 500 Lt')
            ->assertSet('exproof', 'evet')
            ->assertSet('ekipnetNo', 'K19004521')
            ->set('lokasyon', 'Bina 2')
            ->call('kaydet', false);

        $this->assertSame('Üretim / Bina 2', $ekipman->fresh()->konum);

        // Sil
        $component->call('sil', $ekipman->id);
        $this->assertDatabaseMissing('is_ekipmanlari', ['id' => $ekipman->id]);
    }

    public function test_agir_kusur_giderilmemisse_otomatik_kullanilamaz_olur(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();

        Livewire::test(FirmaEkipmanlari::class, ['firmaId' => $firma->id])
            ->set('ekipmanAdi', 'Tavan Vinci 5 Ton')
            ->set('ek3Kalemi', 'T2_KALDIRMA_ILETME')
            ->set('sonMuayeneTarihi', '2026-02-01')
            ->set('sonuc', 'uygun')
            ->set('kusurDerecesi', 'agir')
            ->call('kaydet', false)
            ->assertSee('KULLANILAMAZ');

        $ekipman = IsEkipmani::where('firma_id', $firma->id)->firstOrFail();
        $this->assertSame('uygun_degil', $ekipman->sonuc);
        $this->assertTrue(EkipmanEk3Meta::kullanilamazMi($ekipman));
        $this->assertSame('uygun_degil', $ekipman->vizeDurumu());
    }

    public function test_toplu_metin_yapistirma_ve_mukerrer_guncelleme(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();

        $metin = implode("\n", [
            'Dizel Forklift 3 Ton ; Kaldırma ; Linde H30D ; FRK-001 ; Ana Depo ; 10.02.2026 ; 12',
            'Cephe İskelesi A Blok ; Yapı İskelesi ; 6 ay',
            'Yangın Pompa Dairesi ; Yangın Tesisatı ; 15.01.2026',
        ]);

        Livewire::test(FirmaEkipmanlari::class, ['firmaId' => $firma->id])
            ->set('topluMetin', $metin)
            ->assertSet('topluMetinSatirSayisi', 3)
            ->call('topluMetinEkle');

        $this->assertSame(3, IsEkipmani::where('firma_id', $firma->id)->count());

        $iskele = IsEkipmani::where('firma_id', $firma->id)->where('ekipman_adi', 'Cephe İskelesi A Blok')->firstOrFail();
        $this->assertSame(6, $iskele->muayene_periyodu_ay);

        // Aynı seri no tekrar yapıştırılırsa mükerrer açmaz, günceller
        Livewire::test(FirmaEkipmanlari::class, ['firmaId' => $firma->id])
            ->set('topluMetin', 'Dizel Forklift 3 Ton (Yenilendi) ; Kaldırma ; Linde H35D ; FRK-001 ; Yeni Depo ; 01.03.2026 ; 12')
            ->call('topluMetinEkle');

        $this->assertSame(3, IsEkipmani::where('firma_id', $firma->id)->count());
        $this->assertSame('Yeni Depo', IsEkipmani::where('seri_no', 'FRK-001')->firstOrFail()->konum);
    }

    public function test_altili_filtre_cubugu_dogru_suzme_yapar(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();

        IsEkipmani::create([
            'firma_id' => $firma->id,
            'kategori' => 'basincli_kap',
            'ekipman_adi' => 'Exproof Tank 1',
            'seri_no' => 'EX-100',
            'konum' => 'Boyahane / Kabin 1',
            'son_muayene_tarihi' => '2026-01-10',
            'muayene_periyodu_ay' => 12,
            'muayene_yapan' => 'TÜRKAK A.Ş.',
            'sonuc' => 'uygun',
            'ozel_notlar' => EkipmanEk3Meta::birlestir([
                'ek3_kalemi' => 'T1_BASINCLI_KAP',
                'exproof' => 'evet',
                'exproof_etiketi' => 'Ex II 2G',
                'bolum' => 'Boyahane',
            ]),
            'aktif' => true,
        ]);

        IsEkipmani::create([
            'firma_id' => $firma->id,
            'kategori' => 'kaldirma_iletme',
            'ekipman_adi' => 'Depo Transpaleti',
            'seri_no' => 'TR-200',
            'konum' => 'Depo',
            'son_muayene_tarihi' => null,
            'muayene_periyodu_ay' => 12,
            'sonuc' => 'bekliyor',
            'ozel_notlar' => EkipmanEk3Meta::birlestir([
                'ek3_kalemi' => 'T2_KALDIRMA_ILETME',
                'exproof' => 'hayir',
                'bolum' => 'Depo',
            ]),
            'aktif' => true,
        ]);

        Livewire::test(FirmaEkipmanlari::class, ['firmaId' => $firma->id])
            ->set('exproofFiltre', 'evet')
            ->assertSee('Exproof Tank 1')
            ->assertDontSee('Depo Transpaleti')
            ->call('filtreTemizle')
            ->set('eksikFiltre', true)
            ->assertSee('Depo Transpaleti')
            ->assertDontSee('Exproof Tank 1')
            ->call('filtreTemizle')
            ->set('ek3Filtre', 'T1_BASINCLI_KAP')
            ->assertSee('Exproof Tank 1')
            ->assertDontSee('Depo Transpaleti');
    }

    public function test_excel_sablonu_ve_yukleme_akisi_calisir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();

        $kitap = new Spreadsheet;
        $sayfa = $kitap->getActiveSheet();
        $sayfa->fromArray(EkipmanExcelIceAktarici::SABLON_BASLIKLARI, null, 'A1');
        $sayfa->fromArray([
            'Elektrikli Forklift 2.5T', 'T2_KALDIRMA_ILETME', 'Forklift', 'Still', 'RX20',
            'STL-99', '2025', 'Depo', 'Koridor A', '15.01.2026', '12', '', '2500 kg',
            'Uygun', '', 'Akredite Muayene', 'K12345678', 'Hayır', '',
        ], null, 'A2');
        $sayfa->fromArray([''], null, 'A3'); // boş satır atlanmalı

        $tmp = tempnam(sys_get_temp_dir(), 'ekp').'.xlsx';
        (new Xlsx($kitap))->save($tmp);

        try {
            $sonuc = EkipmanExcelIceAktarici::iceAktar($tmp, $firma);
            $this->assertSame(1, $sonuc['basarili']);
            $this->assertSame(0, $sonuc['guncellenen']);
            $this->assertSame([], $sonuc['hatalar']);

            $ekipman = IsEkipmani::where('firma_id', $firma->id)->where('seri_no', 'STL-99')->firstOrFail();
            $this->assertSame('kaldirma_iletme', $ekipman->kategori);
            $this->assertSame('Still / RX20', $ekipman->marka_model);
            $this->assertSame('K12345678', EkipmanEk3Meta::oku($ekipman)['ekipnet_no']);

            // Aynı dosya tekrar yüklenince mükerrer açmaz, günceller
            $sonuc2 = EkipmanExcelIceAktarici::iceAktar($tmp, $firma);
            $this->assertSame(0, $sonuc2['basarili']);
            $this->assertSame(1, $sonuc2['guncellenen']);
        } finally {
            @unlink($tmp);
        }
    }

    public function test_qr_pasaport_ve_cikti_aksiyonlari_calisir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();
        $ekipman = IsEkipmani::create([
            'firma_id' => $firma->id,
            'kategori' => 'kaldirma_iletme',
            'ekipman_adi' => 'Caraskal 2 Ton',
            'son_muayene_tarihi' => '2026-02-01',
            'muayene_periyodu_ay' => 12,
            'sonuc' => 'uygun',
            'aktif' => true,
        ]);

        Livewire::test(FirmaEkipmanlari::class, ['firmaId' => $firma->id])
            ->call('qrPasaportIndir', $ekipman->id)
            ->assertFileDownloaded();

        Livewire::test(FirmaEkipmanlari::class, ['firmaId' => $firma->id])
            ->call('sablonIndir')
            ->assertFileDownloaded('ekipman-toplu-yukleme-sablonu.xlsx');
    }

    public function test_yazilan_ekipman_arsivle_eslesmezse_onerilir_ve_tek_tikla_eslestirilir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();

        // Kısa/yaygın adlar katalog tipine çözümlenir; arşivde olmayan ad yanlış eşleşmez.
        $this->assertSame('Forklift / Akülü & Dizel İstifleyici', \App\Support\EkipmanKatalogu::tipBul('Forklift'));
        $this->assertSame('Hava Kompresörü ve Hava Tankı', \App\Support\EkipmanKatalogu::tipBul('Kompresör'));
        $this->assertNull(\App\Support\EkipmanKatalogu::tipBul('Karot Makinesi'));

        // Doğrudan eşleşmeyen serbest metin için yakın arşiv makineleri önerilir.
        $oneriler = \App\Support\EkipmanKatalogu::yakinOneriler('Dizel İstif Forklift 3 Ton');
        $this->assertNotEmpty($oneriler);
        $this->assertSame('Forklift / Akülü & Dizel İstifleyici', $oneriler[0]['tip']);

        // FirmaEkipmanlari formunda eşleşmeyen ad yazıldığında uyarı + öneri görünür, tek tıkla eşleştirilir.
        Livewire::test(FirmaEkipmanlari::class, ['firmaId' => $firma->id])
            ->set('ekipmanAdi', 'Depo 2 Dizel Forklift 3T')
            ->assertSee('doğrudan eşleşmedi')
            ->assertSee('Forklift / Akülü & Dizel İstifleyici')
            ->call('arsivMakinesiEsle', 'Forklift / Akülü & Dizel İstifleyici')
            ->assertSet('ekipmanAdi', 'Depo 2 Dizel Forklift 3T')
            ->assertSet('ekipmanTuru', 'Forklift / Akülü & Dizel İstifleyici')
            ->assertSet('ek3Kalemi', 'T2_KALDIRMA_ILETME')
            ->assertSee('Arşivle eşleşti')
            ->call('kaydet', false);

        $ekipman = IsEkipmani::where('firma_id', $firma->id)->firstOrFail();
        $this->assertSame('Depo 2 Dizel Forklift 3T', $ekipman->ekipman_adi);
        $this->assertSame('Forklift / Akülü & Dizel İstifleyici', $ekipman->tip);
        $this->assertTrue($firma->talimatlar()->where('baslik', 'Forklift Kullanma Talimatı')->exists());
    }

    public function test_periyodik_kontrol_ekipman_ayarindan_arsiv_makinesi_eslestirilir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();
        $ekipman = IsEkipmani::create([
            'firma_id' => $firma->id,
            'kategori' => 'kaldirma_iletme',
            'tip' => null,
            'ekipman_adi' => 'Depo 3 Ton Dizel Araç',
            'aktif' => true,
        ]);

        Livewire::test(\App\Filament\Pages\PeriyodikKontrol::class)
            ->set('firmaId', $firma->id)
            ->callAction('ekipmanAyar', [
                'ekipman_adi' => 'Depo 3 Ton Dizel Araç',
                'tip' => 'Forklift / Akülü & Dizel İstifleyici',
            ], ['id' => $ekipman->id])
            ->assertHasNoActionErrors();

        $this->assertSame('Forklift / Akülü & Dizel İstifleyici', $ekipman->fresh()->tip);
        $this->assertTrue($firma->talimatlar()->where('baslik', 'Forklift Kullanma Talimatı')->exists());
    }

    public function test_turkce_ve_harf_hatasi_toleransi_ile_eslestirme_calisir(): void
    {
        $this->assertSame('Forklift / Akülü & Dizel İstifleyici', \App\Support\EkipmanKatalogu::tipBul('Forklıft'));
        $this->assertSame('Forklift / Akülü & Dizel İstifleyici', \App\Support\EkipmanKatalogu::tipBul('Foklift'));
        $this->assertSame('Hava Kompresörü ve Hava Tankı', \App\Support\EkipmanKatalogu::tipBul('Komprosor'));
        $this->assertSame('Transpalet (Motorlu / Manuel)', \App\Support\EkipmanKatalogu::tipBul('Trnspalet'));
        $this->assertSame('Caraskal & Halatlı/Zincirli Çektirme', \App\Support\EkipmanKatalogu::tipBul('Karaskal'));
        $this->assertSame('Torna Tezgâhı', \App\Support\EkipmanKatalogu::tipBul('Torna Tezgahi'));
        $this->assertNull(\App\Support\EkipmanKatalogu::tipBul('Karot Makinesi'));

        $oneriler = \App\Support\EkipmanKatalogu::yakinOneriler('Depo 2 Foklift 3T');
        $this->assertNotEmpty($oneriler);
        $this->assertSame('Forklift / Akülü & Dizel İstifleyici', $oneriler[0]['tip']);
    }

    public function test_eslesmeyenler_filtresi_ve_tek_kaynak_baglantisi_ozel_adi_ezmeden_calisir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();

        $eslesmeyen = IsEkipmani::create([
            'firma_id' => $firma->id,
            'kategori' => 'kaldirma_iletme',
            'tip' => null,
            'ekipman_adi' => 'Depo 2 Özel Kaldırıcı',
            'aktif' => true,
        ]);

        IsEkipmani::create([
            'firma_id' => $firma->id,
            'kategori' => 'uretim_atolye',
            'tip' => 'Torna Tezgâhı',
            'ekipman_adi' => 'Atölye Torna 1',
            'aktif' => true,
        ]);

        // FirmaEkipmanlari: eşleşmeyen uyarısı + filtre + tek tıkla eşleştirme (özel ad korunur)
        Livewire::test(FirmaEkipmanlari::class, ['firmaId' => $firma->id])
            ->assertSee('Arşivle Eşleşmeyen Ekipmanlar (1)')
            ->set('eslesmeyenFiltre', true)
            ->assertSee('Depo 2 Özel Kaldırıcı')
            ->assertDontSee('Atölye Torna 1')
            ->call('kaydiArsivleEsle', $eslesmeyen->id, 'Forklift / Akülü & Dizel İstifleyici')
            ->assertDontSee('Arşivle Eşleşmeyen Ekipmanlar');

        $guncel = $eslesmeyen->fresh();
        $this->assertSame('Depo 2 Özel Kaldırıcı', $guncel->ekipman_adi);
        $this->assertSame('Forklift / Akülü & Dizel İstifleyici', $guncel->tip);
        $this->assertTrue($guncel->katalogEslesmisMi());

        // Tek kaynak: Risk, Günlük Kontrol, Talimat ve Afiş özel ad yerine katalog anahtarından bağlanır
        $this->assertNotEmpty(\App\Support\GunlukEkipmanKontrolUretici::sayfalar($firma, $guncel->id));
        $this->assertNotNull(\App\Support\EkipmanKatalogu::firmaTalimati($guncel));

        $rd = \App\Models\RiskDegerlendirmesi::create([
            'firma_id' => $firma->id,
            'yontem' => 'fine_kinney',
            'rapor_tarihi' => now(),
        ]);
        $rd->maddeler()->create([
            'bolum' => 'Forklift operasyonları',
            'tehlike' => 'Devrilme',
            'olasilik' => 3,
            'frekans' => 3,
            'siddet' => 15,
        ]);
        $eksikAdlar = \App\Support\EkipmanRiskEslesme::eksikEkipmanlar($firma)->pluck('ekipman_adi')->all();
        $this->assertNotContains('Depo 2 Özel Kaldırıcı', $eksikAdlar);

        // PeriyodikKontrol ekranında da eşleşmeyenler filtresi + tek tıkla eşleştirme çalışır
        $eslesmeyen2 = IsEkipmani::create([
            'firma_id' => $firma->id,
            'kategori' => 'basincli_kap',
            'tip' => null,
            'ekipman_adi' => 'Kazan Dairesi Basınç Ünitesi 1',
            'aktif' => true,
        ]);

        Livewire::test(\App\Filament\Pages\PeriyodikKontrol::class)
            ->set('firmaId', $firma->id)
            ->assertSee('Arşivle Eşleşmeyen Ekipmanlar (1)')
            ->set('eslesmeyenFiltre', true)
            ->assertSee('Kazan Dairesi Basınç Ünitesi 1')
            ->assertDontSee('Atölye Torna 1')
            ->call('kaydiArsivleEsle', $eslesmeyen2->id, 'Hava Kompresörü ve Hava Tankı')
            ->assertDontSee('Arşivle Eşleşmeyen Ekipmanlar');

        $this->assertSame('Kazan Dairesi Basınç Ünitesi 1', $eslesmeyen2->fresh()->ekipman_adi);
        $this->assertSame('Hava Kompresörü ve Hava Tankı', $eslesmeyen2->fresh()->tip);
    }
}
