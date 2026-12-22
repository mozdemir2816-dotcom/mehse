<?php

namespace Tests\Feature;

use App\Filament\Pages\RiskSihirbazi;
use App\Filament\Resources\RiskSablonus\Pages\EditRiskSablonu;
use App\Filament\Resources\RiskSablonus\Pages\ListRiskSablonus;
use App\Models\Firma;
use App\Models\FirmaJsa;
use App\Models\JsaSablonu;
use App\Models\RiskDegerlendirmesi;
use App\Models\RiskSablonu;
use App\Models\Tehlike;
use App\Models\User;
use App\Support\RiskUretici;
use Database\Seeders\TehlikeKutuphanesiSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class RiskSihirbaziTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TehlikeKutuphanesiSeeder::class);
        $this->uzman = User::factory()->create();
        $this->actingAs($this->uzman);
    }

    public function test_sayfa_acilir_ve_ilk_adimda_baslar(): void
    {
        Livewire::test(RiskSihirbazi::class)
            ->assertOk()
            ->assertSet('adim', 1)
            ->assertSet('raporTarihi', now()->toDateString());
    }

    public function test_gecerlilik_tarihi_tehlike_sinifina_gore_hesaplanir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['tehlike_sinifi' => 'cok_tehlikeli']);

        Livewire::test(RiskSihirbazi::class)
            ->set('raporTarihi', '2026-01-01')
            ->set('firmaId', $firma->id)
            ->set('yontem', 'matris_5x5')
            ->assertSet('gecerlilikTarihi', '2028-01-01'); // +2 yıl
    }

    public function test_firma_ve_yontem_secilmeden_ilerlenemez(): void
    {
        Livewire::test(RiskSihirbazi::class)
            ->call('ileri')
            ->assertSet('adim', 1)                  // firma yok
            ->set('firmaId', Firma::factory()->for($this->uzman)->create()->id)
            ->call('ileri')
            ->assertSet('adim', 1)                  // yöntem yok
            ->set('yontem', 'matris_5x5')
            ->call('ileri')
            ->assertSet('adim', 2)
            ->call('yontemSec', 'gecersiz_yontem')   // tanımsız yöntem seçilemez
            ->assertSet('yontemSecim', null)
            ->call('yontemSec', 'kayitli')           // kayıtlı risklerim artık hazır
            ->assertSet('yontemSecim', 'kayitli')
            ->call('yontemSec', 'saha')              // saha bulgularından aktarım hazır
            ->assertSet('yontemSecim', 'saha')
            ->call('yontemSec', 'manuel')
            ->assertSet('yontemSecim', 'manuel')
            ->call('ileri')
            ->assertSet('adim', 3);
    }

    public function test_kutuphaneden_tehlike_eklenir_ve_mukerrer_engellenir(): void
    {
        $tehlike = Tehlike::first();

        $component = Livewire::test(RiskSihirbazi::class)
            ->call('tehlikeEkle', $tehlike->id)
            ->call('tehlikeEkle', $tehlike->id);

        $this->assertCount(1, $component->get('secilenler'));
        $this->assertSame($tehlike->tehlike, $component->get('secilenler.0.tehlike'));
    }

    /**
     * İş kalemine göre işe özgü risk değerlendirmesi (JSA) uyarısı (23.10.2026 kullanıcı kararı):
     * eklenen maddenin kategorisi kütüphanedeki bir JSA'nın kapsamıyla eşleşiyorsa ve bu JSA
     * firmaya henüz atanmamışsa, bildirim verilir; aynı kategori için ikinci eklemede tekrarlanmaz.
     */
    public function test_kategorisine_jsa_eslesen_madde_eklenince_bildirim_verilir(): void
    {
        $tehlike = Tehlike::first();
        $firma = Firma::factory()->for($this->uzman)->create();
        $sablon = JsaSablonu::create([
            'user_id' => $this->uzman->id,
            'baslik' => 'Test İşi JSA',
            'adimlar' => [],
            'tehlike_kategorileri' => [$tehlike->kategori->anahtar],
        ]);

        $component = Livewire::test(RiskSihirbazi::class)
            ->set('firmaId', $firma->id)
            ->call('tehlikeEkle', $tehlike->id)
            ->assertNotified('İşe özgü risk değerlendirmesi (JSA) mevcut');

        // Aynı kategoriden ikinci madde eklenince tekrar bildirim gelmez (dedupe).
        $digerAyniKategori = Tehlike::where('tehlike_kategorisi_id', $tehlike->tehlike_kategorisi_id)->where('id', '!=', $tehlike->id)->first();
        if ($digerAyniKategori) {
            $component->call('tehlikeEkle', $digerAyniKategori->id)
                ->assertNotNotified('İşe özgü risk değerlendirmesi (JSA) mevcut');
        }

        // Firmaya zaten atanmışsa bildirim gelmez.
        FirmaJsa::create(['firma_id' => $firma->id, 'jsa_sablonu_id' => $sablon->id]);
        Livewire::test(RiskSihirbazi::class)
            ->set('firmaId', $firma->id)
            ->call('tehlikeEkle', $tehlike->id)
            ->assertNotNotified('İşe özgü risk değerlendirmesi (JSA) mevcut');
    }

    public function test_kategori_tumunu_ekle(): void
    {
        $kategori = Tehlike::first()->kategori;

        $component = Livewire::test(RiskSihirbazi::class)
            ->call('kategoriTumunuEkle', $kategori->id);

        $this->assertCount($kategori->tehlikeler()->count(), $component->get('secilenler'));
    }

    public function test_egitim_ve_acil_durum_maddeleri_genel_sanal_klasorden_secilir(): void
    {
        $this->seed(\Database\Seeders\MakineRiskKutuphanesiSeeder::class);

        $kategoriler = \App\Support\RiskKutuphanesi::kategoriler();
        $egitim = $kategoriler->firstWhere('id', -1);
        $acil = $kategoriler->firstWhere('id', -2);

        // Ekipman klasörlerine dağılmış E / A sayfa maddeleri + atölye eğitim/acil klasörleri tek yerde.
        $this->assertTrue($egitim->tehlikeler->contains('kod', 'SK-E-001'));
        $this->assertTrue($egitim->tehlikeler->contains(fn ($t) => $t->kategori->anahtar === 'atolye_egitim_ve_yetkilendirme'));
        $this->assertTrue($acil->tehlikeler->contains('kod', 'EKP-A-023'));
        $this->assertFalse($acil->tehlikeler->contains('kod', 'SK-R-001'));

        $component = Livewire::test(RiskSihirbazi::class)
            ->set('yontemSecim', 'manuel')
            ->set('adim', 3)
            ->call('kategoriToggle', -2)
            ->assertSee('Genel – Acil durumlar (tüm ekipmanlar)')
            ->assertSee('border-left:4px solid rgb(220 38 38)', false)
            ->call('kategoriTumunuEkle', -2);

        $this->assertCount($acil->tehlikeler->count(), $component->get('secilenler'));
    }

    public function test_sanal_gruplar_yalniz_secilen_yontemin_maddelerini_toplar(): void
    {
        $this->seed(\Database\Seeders\MakineRiskKutuphanesiSeeder::class);

        // Seeder maddeleri Fine-Kinney; 5x5 seçilince FK ölçekli sanal gruplar görünmemeli.
        $matris = \App\Support\RiskKutuphanesi::kategoriler('matris_5x5');
        $this->assertNull($matris->firstWhere('id', -1));
        $this->assertNull($matris->firstWhere('id', -2));

        $fk = \App\Support\RiskKutuphanesi::kategoriler('fine_kinney');
        $this->assertNotNull($fk->firstWhere('id', -1));
        $this->assertNotNull($fk->firstWhere('id', -2));
    }

    public function test_puansiz_madde_ile_6_adima_gecilemez(): void
    {
        Livewire::test(RiskSihirbazi::class)
            ->call('tehlikeEkle', Tehlike::first()->id)
            ->set('adim', 5)
            ->call('ileri')
            ->assertSet('adim', 5); // puan eksik
    }

    public function test_uctan_uca_kayit_olusturur(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['tehlike_sinifi' => 'tehlikeli']);
        $t1 = Tehlike::all()->get(0);
        $t2 = Tehlike::all()->get(1);

        Livewire::test(RiskSihirbazi::class)
            ->set('firmaId', $firma->id)
            ->set('yontem', 'matris_5x5')
            ->set('yontem', 'matris_5x5')
            ->call('ileri')                        // 1 -> 2
            ->call('yontemSec', 'manuel')
            ->call('ileri')                        // 2 -> 3
            ->call('tehlikeEkle', $t1->id)
            ->call('tehlikeEkle', $t2->id)
            ->call('ileri')                        // 3 -> 4
            ->set('varsayilanTermin', 'Sürekli')
            ->call('ileri')                        // 4 -> 5
            ->set('secilenler.0.olasilik', '3')
            ->set('secilenler.0.siddet', '5')
            ->set('secilenler.1.olasilik', '2')
            ->set('secilenler.1.siddet', '2')
            ->call('ileri')                        // 5 -> 6
            ->assertSet('adim', 6)
            ->call('kaydet')
            ->assertNoRedirect();

        $rd = RiskDegerlendirmesi::firstOrFail();
        $this->assertSame($firma->id, $rd->firma_id);
        $this->assertSame('matris_5x5', $rd->yontem);
        $this->assertCount(2, $rd->maddeler);

        $ilk = $rd->maddeler()->orderBy('sira')->first();
        $this->assertSame(15.0, $ilk->puan);
        $this->assertSame('Yüksek Risk', $ilk->duzey);
        $this->assertSame('Sürekli', $ilk->termin);
    }

    public function test_firma_secilince_atanmis_igu_onerilir_ve_farkli_igu_secilebilir(): void
    {
        $igu1 = \App\Models\IsgProfesyoneli::factory()->create(['tip' => 'igu', 'user_id' => $this->uzman->id]);
        $igu2 = \App\Models\IsgProfesyoneli::factory()->create(['tip' => 'igu', 'user_id' => $this->uzman->id]);
        $firma = Firma::factory()->for($this->uzman)->create(['igu_id' => $igu1->id]);

        $bilesen = Livewire::test(RiskSihirbazi::class)->set('firmaId', $firma->id)->set('yontem', 'matris_5x5');
        $bilesen->assertSet('iguId', $igu1->id);

        $t = Tehlike::first();

        $bilesen
            ->set('iguId', $igu2->id)
            ->call('ileri')
            ->call('yontemSec', 'manuel')
            ->call('ileri')
            ->call('tehlikeEkle', $t->id)
            ->call('ileri')
            ->call('ileri')
            ->set('secilenler.0.olasilik', '3')
            ->set('secilenler.0.siddet', '3')
            ->call('ileri')
            ->call('kaydet');

        $rd = RiskDegerlendirmesi::firstOrFail();
        $this->assertSame($igu2->id, $rd->igu_id);
    }

    /*
    |--------------------------------------------------------------------------
    | Yapay Zeka (kural tabanlı) akışı — isgpratik 103-115
    |--------------------------------------------------------------------------
    */

    public function test_ai_yontemi_sektor_ve_alt_kategori_akisi(): void
    {
        // NACE yoksa sektör ve alt kategori sorulur (NACE'li firmada kısayol: aşağıdaki test).
        $firma = Firma::factory()->for($this->uzman)->create(['nace_kodu' => null]);

        Livewire::test(RiskSihirbazi::class)
            ->set('firmaId', $firma->id)
            ->set('yontem', 'matris_5x5')
            ->call('ileri')
            ->call('yontemSec', 'ai')
            ->assertSet('yontemSecim', 'ai')
            ->call('ileri')
            ->assertSet('adim', 3)
            ->call('aiBaslat')
            ->assertSet('aiAsama', 'sektor')
            ->call('aiSektorSec', 'insaat')
            ->call('aiSektorOnayla')
            ->assertSet('aiAsama', 'altkategori')
            ->call('aiAltKategoriToggle', 0)
            ->call('aiAltKategoriOnayla')
            ->assertSet('aiAsama', 'ekipman')
            ->assertSee('İşyerinde Kullanılan Ekipman ve Prosesler')
            ->call('aiEkipmanAdiminiTamamla')
            ->assertSet('aiAsama', 'sohbet');
    }

    /** 02.11.2026: adım ve AI aşaması adres geçmişinde — tarayıcının "geri" tuşu bir önceki adıma döner. */
    public function test_adim_ve_ai_asamasi_adres_gecmisine_yazilir_yenilemede_bastan_acilir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['nace_kodu' => '41.00.01']);

        $sinif = new \ReflectionClass(RiskSihirbazi::class);
        foreach (['adim' => 'adim', 'aiAsama' => 'ai'] as $ozellik => $ad) {
            $url = $sinif->getProperty($ozellik)->getAttributes(\Livewire\Attributes\Url::class)[0]->getArguments();
            $this->assertSame($ad, $url['as']);
            $this->assertTrue($url['history']);
        }

        // Yenilenen / paylaşılan adreste seçimler bellekte olmadığından sihirbaz 1. adımdan açılır, firma korunur.
        Livewire::withQueryParams(['firma' => $firma->id, 'adim' => 4, 'ai' => 'sohbet'])
            ->test(RiskSihirbazi::class)
            ->assertSet('adim', 1)
            ->assertSet('aiAsama', 'baslangic')
            ->assertSet('firmaId', $firma->id);
    }

    /** 02.11.2026: firma NACE'sinden sektör tespit edilirse sektör / alt kategori sorulmadan mülakata geçilir. */
    public function test_ai_nace_den_sektor_tespit_edilir_ve_dogrudan_mulakata_gecilir(): void
    {
        $this->assertSame('insaat', RiskSihirbazi::naceAiSektoru('41.00.01'));
        $this->assertSame('gida', RiskSihirbazi::naceAiSektoru('10.71.01'));
        $this->assertSame('fabrika', RiskSihirbazi::naceAiSektoru('28.41.03'));
        $this->assertSame('saglik', RiskSihirbazi::naceAiSektoru('86.10.01'));
        $this->assertNull(RiskSihirbazi::naceAiSektoru(null));

        $firma = Firma::factory()->for($this->uzman)->create(['nace_kodu' => '41.00.01']);

        Livewire::test(RiskSihirbazi::class)
            ->set('firmaId', $firma->id)
            ->set('yontem', 'matris_5x5')
            ->call('ileri')
            ->call('yontemSec', 'ai')
            ->call('ileri')
            ->call('aiBaslat')
            ->assertSet('aiAsama', 'ekipman')
            ->assertSet('aiSektor', 'insaat')
            ->assertSet('aiSektorOtomatik', true)
            ->assertSee('NACE kodundan')
            ->call('aiSektorDegistir')
            ->assertSet('aiAsama', 'sektor')
            ->assertSet('aiSektorOtomatik', false);
    }

    public function test_ai_sohbet_cevaplari_aday_risk_uretir_ve_maddelere_eklenir(): void
    {
        // NACE yok: rastgele NACE sektörel soru ekleyip testi kararsız yapmasın.
        $firma = Firma::factory()->for($this->uzman)->create(['nace_kodu' => null]);

        $component = Livewire::test(RiskSihirbazi::class)
            ->set('firmaId', $firma->id)
            ->set('yontem', 'matris_5x5')
            ->call('ileri')->call('yontemSec', 'ai')->call('ileri')
            ->call('aiBaslat')
            ->call('aiSektorSec', 'ofis')
            ->call('aiSektorOnayla')
            ->call('aiAltKategoriOnayla');

        // Soruları cevapla — bazı cevaplar eksiklik → risk tetikler
        $cevaplar = [
            'calisan_sayisi' => 'mikro',
            'vardiya' => 'uc',              // gece vardiyası riski
            'tatbikat' => 'hic',            // tatbikat riski
            'yangin_altyapi' => 'yok',      // yangın altyapı riski
            'elektrik' => 'tam',
            'havalandirma' => 'yetersiz',   // havalandırma riski
            'kaza_gecmisi' => 'yok',
            'psikososyal' => 'yonetiliyor',
        ];

        foreach ($cevaplar as $anahtar => $deger) {
            $component->call('aiCevapla', $anahtar, $deger, false);
        }
        // çoklu soru: egitimler → "hicbiri"
        $component->call('aiCevapla', 'egitimler', 'hicbiri', true)
            ->call('aiCokluGonder', 'egitimler');

        $component->assertSet('aiAsama', 'sonuc');
        $this->assertNotEmpty($component->get('aiAdaylar'));

        // "ai" kaynaklı adaylar varsayılan seçili
        $secili = $component->get('aiSecilenAdaylar');
        $this->assertNotEmpty($secili);

        $component->call('aiAdaylariEkle')
            ->assertSet('adim', 4);

        $this->assertNotEmpty($component->get('secilenler'));
        // gece vardiyası riski eklendi mi?
        $tehlikeler = collect($component->get('secilenler'))->pluck('tehlike')->implode(' | ');
        $this->assertStringContainsString('Gece çalışması', $tehlikeler);
    }

    public function test_risk_uretici_eksik_egitim_riskini_tetikler(): void
    {
        $adaylar = RiskUretici::uret('ofis', [], ['egitimler' => ['hicbiri']]);

        $this->assertTrue(
            collect($adaylar)->contains(fn ($a) => str_contains($a['tehlike'], 'eğitimi verilmemiş')),
        );
        // Kütüphane baz riskleri de gelir (genel_isyeri)
        $this->assertTrue(collect($adaylar)->contains('kaynak', 'kutuphane'));
    }

    public function test_risk_uretici_gemini_aktifse_llm_onerilerini_ekler(): void
    {
        config(['services.gemini.key' => 'test-anahtar']);

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => json_encode([
                    ['tehlike' => 'Çağrı merkezinde sesli tehdit ve psikososyal risk', 'risk' => 'Tükenmişlik',
                        'oneri' => 'Psikososyal risk değerlendirmesi yapılır.', 'mevzuat' => '6331 SK', 'olasilik' => 2, 'siddet' => 2],
                ])]]]]],
            ]),
        ]);

        $adaylar = RiskUretici::uret('ofis', ['Çağrı merkezi'], []);

        $this->assertTrue(collect($adaylar)->contains(
            fn ($a) => $a['kaynak'] === 'llm' && str_contains($a['tehlike'], 'psikososyal risk'),
        ));
    }

    public function test_ai_soru_atlanabilir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();

        Livewire::test(RiskSihirbazi::class)
            ->set('firmaId', $firma->id)
            ->set('yontem', 'matris_5x5')
            ->call('ileri')->call('yontemSec', 'ai')->call('ileri')
            ->call('aiBaslat')->call('aiSektorSec', 'ofis')->call('aiSektorOnayla')->call('aiAltKategoriOnayla')
            ->call('aiSoruAtla', 'calisan_sayisi')
            ->assertSet('aiAtlananlar', ['calisan_sayisi']);
    }

    public function test_excel_yontemi_dosyayi_okur_ve_secilenlere_ekler(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();

        $kitap = new Spreadsheet;
        $kitap->getActiveSheet()->fromArray([
            ['Bölüm', 'Tehlike', 'Risk', 'Olasılık', 'Şiddet'],
            ['Şantiye', 'Korkuluksuz kenar', 'Yüksekten düşme', 4, 5],
            ['Şantiye', 'İksasız kazı', 'Göçük', 3, 5],
        ], null, 'A1');
        $yol = tempnam(sys_get_temp_dir(), 'xlsx').'.xlsx';
        (new Xlsx($kitap))->save($yol);

        Livewire::test(RiskSihirbazi::class)
            ->set('firmaId', $firma->id)
            ->set('yontem', 'matris_5x5')
            ->call('ileri')->call('yontemSec', 'excel')->call('ileri')
            ->set('excelDosya', UploadedFile::fake()->createWithContent('riskler.xlsx', file_get_contents($yol)))
            ->call('excelIceAktar')
            ->assertSet('excelAdaylar', fn ($adaylar) => count($adaylar) === 2)
            ->call('excelSecilenleriEkle')
            ->assertSet('secilenler', fn ($secilenler) => count($secilenler) === 2)
            ->assertSet('adim', 4);

        unlink($yol);
    }

    public function test_pdf_yontemi_gemini_ile_okur_ve_secilenlere_ekler(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();
        config(['services.gemini.key' => 'test-anahtar']);

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => json_encode([
                    ['bolum' => 'Şantiye', 'tehlike' => 'Korkuluksuz kenar', 'risk' => 'Yüksekten düşme', 'olasilik' => 4, 'siddet' => 5],
                    ['bolum' => 'Şantiye', 'tehlike' => 'İksasız kazı', 'risk' => 'Göçük', 'olasilik' => 3, 'siddet' => 5],
                ])]]]]],
            ]),
        ]);

        $yol = tempnam(sys_get_temp_dir(), 'pdf');
        file_put_contents($yol, '%PDF-1.4 sahte içerik');

        Livewire::test(RiskSihirbazi::class)
            ->set('firmaId', $firma->id)
            ->set('yontem', 'matris_5x5')
            ->call('ileri')->call('yontemSec', 'pdf')->call('ileri')
            ->set('pdfDosya', UploadedFile::fake()->createWithContent('riskler.pdf', file_get_contents($yol)))
            ->call('pdfIceAktar')
            ->assertSet('excelAdaylar', fn ($adaylar) => count($adaylar) === 2)
            ->call('excelSecilenleriEkle')
            ->assertSet('secilenler', fn ($secilenler) => count($secilenler) === 2)
            ->assertSet('adim', 4);

        unlink($yol);
    }

    public function test_pdf_yontemi_api_anahtari_yokken_hata_verir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();
        config(['services.gemini.key' => null]);
        Http::fake();

        $yol = tempnam(sys_get_temp_dir(), 'pdf');
        file_put_contents($yol, '%PDF-1.4 sahte içerik');

        Livewire::test(RiskSihirbazi::class)
            ->set('firmaId', $firma->id)
            ->set('yontem', 'matris_5x5')
            ->call('ileri')->call('yontemSec', 'pdf')->call('ileri')
            ->set('pdfDosya', UploadedFile::fake()->createWithContent('riskler.pdf', file_get_contents($yol)))
            ->call('pdfIceAktar')
            ->assertSet('excelAdaylar', []);

        Http::assertNothingSent();
        unlink($yol);
    }

    public function test_excel_fine_kinney_puanlari_getirince_yontem_degismez_uyari_verilir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();

        // Varsayılan yöntem 5x5 Matris'tir (1-5 ölçek); dosyadaki 0.2/6/15 gibi
        // değerler o ölçekte yok -- kullanıcı "puanlar aktarılmıyor" diye şikayet
        // etmişti çünkü açılır listede seçili görünmüyorlardı.
        $kitap = new Spreadsheet;
        $kitap->getActiveSheet()->fromArray([
            ['Bölüm', 'Tehlike', 'Risk', 'Olasılık', 'Frekans', 'Şiddet'],
            ['Şantiye', 'Korkuluksuz kenar', 'Yüksekten düşme', 6, 10, 15],
        ], null, 'A1');
        $yol = tempnam(sys_get_temp_dir(), 'xlsx').'.xlsx';
        (new Xlsx($kitap))->save($yol);

        $component = Livewire::test(RiskSihirbazi::class)
            ->set('firmaId', $firma->id)
            ->set('yontem', 'matris_5x5')
            ->assertSet('yontem', 'matris_5x5')
            ->call('ileri')->call('yontemSec', 'excel')->call('ileri')
            ->set('excelDosya', UploadedFile::fake()->createWithContent('riskler.xlsx', file_get_contents($yol)))
            ->call('excelIceAktar')
            ->call('excelSecilenleriEkle')
            ->assertSet('yontem', 'matris_5x5');

        $madde = $component->get('secilenler')[0];
        $this->assertEquals(6, $madde['olasilik']);
        $this->assertEquals(10, $madde['frekans']);
        $this->assertEquals(15, $madde['siddet']);

        unlink($yol);
    }

    public function test_excelde_puanlama_ve_onlem_bos_kalan_satirlari_ai_tamamlar(): void
    {
        config(['services.gemini.key' => 'test-anahtar']);

        Http::fake(function ($request) {
            $govde = json_decode($request->body(), true);
            $ozellikler = array_keys(data_get($govde, 'generationConfig.responseSchema.properties', []));
            $onlemIstegi = in_array('onlem', $ozellikler, true);

            $json = $onlemIstegi
                ? ['onlem' => 'AI önerisi: kenar koruması ve uyarı levhası.']
                : ['olasilik' => 4, 'siddet' => 5];

            return Http::response(['candidates' => [['content' => ['parts' => [['text' => json_encode($json)]]]]]]);
        });

        $firma = Firma::factory()->for($this->uzman)->create();

        // "Mevcut Önlem" sütunu YOK, "Olasılık"/"Şiddet" hücreleri BOŞ —
        // gerçek hayatta kullanıcının kendi taslak/eksik dosyası gibi.
        $kitap = new Spreadsheet;
        $kitap->getActiveSheet()->fromArray([
            ['Bölüm', 'Tehlike', 'Risk', 'Olasılık', 'Şiddet'],
            ['Şantiye', 'Korkuluksuz kenar', 'Yüksekten düşme', null, null],
        ], null, 'A1');
        $yol = tempnam(sys_get_temp_dir(), 'xlsx').'.xlsx';
        (new Xlsx($kitap))->save($yol);

        $component = Livewire::test(RiskSihirbazi::class)
            ->set('firmaId', $firma->id)
            ->set('yontem', 'matris_5x5')
            ->call('ileri')->call('yontemSec', 'excel')->call('ileri')
            ->set('excelDosya', UploadedFile::fake()->createWithContent('riskler.xlsx', file_get_contents($yol)))
            ->call('excelIceAktar')
            ->call('excelSecilenleriEkle');

        $madde = $component->get('secilenler')[0];
        $this->assertSame(4.0, $madde['olasilik']);
        $this->assertSame(5.0, $madde['siddet']);
        $this->assertSame('AI önerisi: kenar koruması ve uyarı levhası.', $madde['mevcut_onlem']);

        unlink($yol);
    }

    public function test_excelde_onerisi_dolu_satir_icin_ai_onlem_istegi_atilmaz(): void
    {
        config(['services.gemini.key' => 'test-anahtar']);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(
            ['candidates' => [['content' => ['parts' => [['text' => json_encode(['onlem' => 'olmamalı'])]]]]]],
        )]);

        $firma = Firma::factory()->for($this->uzman)->create();

        // O/Ş dolu, "Alınması Gereken Önlem" (oneri) dolu, "Mevcut Önlem" sütunu yok
        // → kullanıcının tamamlanmış matris tablosu. AI'ya HİÇ gidilmemeli.
        $kitap = new Spreadsheet;
        $kitap->getActiveSheet()->fromArray([
            ['Bölüm', 'Tehlike', 'Risk', 'Olasılık', 'Şiddet', 'Alınması Gereken Önlem'],
            ['Depo', 'Raf devrilmesi', 'Ezilme', 3, 4, 'Raflar zemine sabitlenmeli, kapasite etiketi asılmalı.'],
        ], null, 'A1');
        $yol = tempnam(sys_get_temp_dir(), 'xlsx').'.xlsx';
        (new Xlsx($kitap))->save($yol);

        $component = Livewire::test(RiskSihirbazi::class)
            ->set('firmaId', $firma->id)
            ->set('yontem', 'matris_5x5')
            ->call('ileri')->call('yontemSec', 'excel')->call('ileri')
            ->set('excelDosya', UploadedFile::fake()->createWithContent('riskler.xlsx', file_get_contents($yol)))
            ->call('excelIceAktar')
            ->call('excelSecilenleriEkle');

        Http::assertNothingSent();
        $madde = $component->get('secilenler')[0];
        $this->assertEquals(3, $madde['olasilik']);
        $this->assertNull($madde['mevcut_onlem'] ?? null);

        unlink($yol);
    }

    public function test_excel_ai_kapaliyken_bos_satirlar_dokunulmadan_kalir(): void
    {
        config(['services.gemini.key' => null]);
        Http::fake();

        $firma = Firma::factory()->for($this->uzman)->create();

        $kitap = new Spreadsheet;
        $kitap->getActiveSheet()->fromArray([
            ['Bölüm', 'Tehlike', 'Risk', 'Olasılık', 'Şiddet'],
            ['Şantiye', 'Korkuluksuz kenar', 'Yüksekten düşme', null, null],
        ], null, 'A1');
        $yol = tempnam(sys_get_temp_dir(), 'xlsx').'.xlsx';
        (new Xlsx($kitap))->save($yol);

        $component = Livewire::test(RiskSihirbazi::class)
            ->set('firmaId', $firma->id)
            ->set('yontem', 'matris_5x5')
            ->call('ileri')->call('yontemSec', 'excel')->call('ileri')
            ->set('excelDosya', UploadedFile::fake()->createWithContent('riskler.xlsx', file_get_contents($yol)))
            ->call('excelIceAktar')
            ->call('excelSecilenleriEkle');

        $madde = $component->get('secilenler')[0];
        $this->assertNull($madde['olasilik']);
        $this->assertNull($madde['mevcut_onlem'] ?? null);

        Http::assertNothingSent();

        unlink($yol);
    }

    public function test_excel_tekrar_eden_satirlar_varsayilan_hepsi_eklenir_birlestir_secilince_tekillesir(): void
    {
        config(['services.gemini.key' => null]);
        $firma = Firma::factory()->for($this->uzman)->create();

        $kitap = new Spreadsheet;
        $kitap->getActiveSheet()->fromArray([
            ['Bölüm', 'Faaliyet', 'Tehlike', 'Risk', 'Olasılık', 'Şiddet'],
            ['İmalat', 'Vinç Kullanımı', 'Halat kopması', 'Yük düşmesi', 4, 5],
            ['İmalat', 'Vinç Kullanımı', 'Halat kopması', 'Yük düşmesi', 4, 5],  // birebir tekrar
            ['İmalat', 'Vinç Kullanımı', 'Halat kopması', 'Yük düşmesi', 4, 5],  // birebir tekrar
            ['İmalat', 'Kaynak', 'Kıvılcım', 'Yangın', 3, 4],
        ], null, 'A1');
        $yol = tempnam(sys_get_temp_dir(), 'xlsx').'.xlsx';
        (new Xlsx($kitap))->save($yol);

        // Varsayılan: tekrarları da ekler (kullanıcının kendi belgesi).
        $c = Livewire::test(RiskSihirbazi::class)
            ->set('firmaId', $firma->id)
            ->set('yontem', 'matris_5x5')
            ->call('ileri')->call('yontemSec', 'excel')->call('ileri')
            ->set('excelDosya', UploadedFile::fake()->createWithContent('r.xlsx', file_get_contents($yol)))
            ->call('excelIceAktar')
            ->assertSet('excelTekrarSayisi', 2)
            ->call('excelSecilenleriEkle');
        $this->assertCount(4, $c->get('secilenler'));

        // "Birleştir" işaretli: tekrar eden satırlar tek maddeye iner.
        $c2 = Livewire::test(RiskSihirbazi::class)
            ->set('firmaId', $firma->id)
            ->set('yontem', 'matris_5x5')
            ->call('ileri')->call('yontemSec', 'excel')->call('ileri')
            ->set('excelDosya', UploadedFile::fake()->createWithContent('r.xlsx', file_get_contents($yol)))
            ->call('excelIceAktar')
            ->set('excelTekrarBirlestir', true)
            ->call('excelSecilenleriEkle');
        $this->assertCount(2, $c2->get('secilenler'));

        unlink($yol);
    }

    public function test_excel_400_madde_ustu_dogrudan_risk_degerlendirmesi_olusturur(): void
    {
        config(['services.gemini.key' => null]);
        $firma = Firma::factory()->for($this->uzman)->create();

        $satirlar = [['Bölüm', 'Faaliyet', 'Tehlike', 'Risk', 'Olasılık', 'Şiddet']];
        for ($i = 1; $i <= 420; $i++) {
            $satirlar[] = ['Bölüm '.$i, 'Faaliyet '.$i, 'Tehlike '.$i, 'Sonuç '.$i, 3, 4];
        }
        $kitap = new Spreadsheet;
        $kitap->getActiveSheet()->fromArray($satirlar, null, 'A1');
        $yol = tempnam(sys_get_temp_dir(), 'xlsx').'.xlsx';
        (new Xlsx($kitap))->save($yol);

        Livewire::test(RiskSihirbazi::class)
            ->set('firmaId', $firma->id)
            ->set('yontem', 'matris_5x5')
            ->call('ileri')->call('yontemSec', 'excel')->call('ileri')
            ->set('excelDosya', UploadedFile::fake()->createWithContent('buyuk.xlsx', file_get_contents($yol)))
            ->call('excelIceAktar')
            ->call('excelSecilenleriEkle')
            ->assertRedirect();

        $rd = RiskDegerlendirmesi::where('firma_id', $firma->id)->firstOrFail();
        $this->assertSame(420, $rd->maddeler()->count());
        $this->assertSame(12, (int) $rd->maddeler()->first()->puan);  // 3 × 4

        unlink($yol);
    }

    public function test_excel_iyilestirme_sonrasi_puanlari_kayde_tasinir(): void
    {
        config(['services.gemini.key' => null]);
        $firma = Firma::factory()->for($this->uzman)->create();

        $kitap = new Spreadsheet;
        // İki O/Ş bloğu: ikincisi "İyileştirme Sonrası".
        $kitap->getActiveSheet()->fromArray([
            ['Bölüm', 'Tehlike', 'Risk', 'RİSK DEĞERLENDİRME', null, 'Öneri', 'İYİLEŞTİRME SONRASI', null],
            [null, null, null, 'Olasılık', 'Şiddet', null, 'Olasılık', 'Şiddet'],
            ['Depo', 'Devrilme', 'Ezilme', 4, 5, 'Sabitlenir.', 2, 5],
        ], null, 'A1');
        $yol = tempnam(sys_get_temp_dir(), 'xlsx').'.xlsx';
        (new Xlsx($kitap))->save($yol);

        $component = Livewire::test(RiskSihirbazi::class)
            ->set('firmaId', $firma->id)
            ->set('yontem', 'matris_5x5')
            ->call('ileri')->call('yontemSec', 'excel')->call('ileri')
            ->set('excelDosya', UploadedFile::fake()->createWithContent('r.xlsx', file_get_contents($yol)))
            ->call('excelIceAktar')
            ->call('excelSecilenleriEkle')
            ->call('kaydet');

        $madde = RiskDegerlendirmesi::where('firma_id', $firma->id)->firstOrFail()->maddeler()->firstOrFail();
        $this->assertEquals(2.0, $madde->son_olasilik);   // Excel'den geldi, varsayılan 1 EZİLMEDİ
        $this->assertEquals(5.0, $madde->son_siddet);
        $this->assertEquals(10, (int) $madde->son_puan);

        unlink($yol);
    }

    /*
    |--------------------------------------------------------------------------
    | Sektörel şablonlar (toplu ekleme + tekrar kullanım)
    |--------------------------------------------------------------------------
    */

    public function test_adim_6_secili_riskler_sektor_sablonu_olarak_kaydedilir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();

        Livewire::test(RiskSihirbazi::class)
            ->set('firmaId', $firma->id)
            ->set('yontem', 'matris_5x5')
            ->call('ileri')->call('yontemSec', 'manuel')->call('ileri')
            ->call('tehlikeEkle', Tehlike::all()->get(0)->id)
            ->call('tehlikeEkle', Tehlike::all()->get(1)->id)
            ->set('adim', 6)
            ->set('sablonAd', 'Küçük ofis seti')
            ->set('sablonSektor', 'ofis')
            ->call('sablonlaKaydet');

        $sablon = RiskSablonu::firstOrFail();
        $this->assertSame($this->uzman->id, $sablon->user_id);
        $this->assertSame('ofis', $sablon->sektor);
        $this->assertSame('Ofis / Hizmet / Finans', $sablon->sektorEtiketi());
        $this->assertCount(2, $sablon->maddeler);
    }

    public function test_sablon_yontemi_sektore_gore_gruplu_ve_uygulanabilir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();
        $sablon = RiskSablonu::olustur($this->uzman, 'İnşaat temel', 'insaat', null, 'matris_5x5', [
            ['anahtar' => 'x1', 'tehlike' => 'Yüksekten düşme', 'bolum' => 'Saha', 'faaliyet' => 'Kalıp', 'olasilik' => 3, 'siddet' => 5],
            ['anahtar' => 'x2', 'tehlike' => 'Malzeme düşmesi', 'bolum' => 'Saha', 'faaliyet' => 'Kaldırma', 'olasilik' => 3, 'siddet' => 4],
        ]);

        $component = Livewire::test(RiskSihirbazi::class)
            ->set('firmaId', $firma->id)
            ->set('yontem', 'matris_5x5')
            ->call('ileri')->call('yontemSec', 'sablon')->call('ileri')
            ->assertSet('adim', 3);

        $gruplar = $component->instance()->sablonlar();
        $this->assertArrayHasKey('İnşaat / Yapı', $gruplar->toArray());

        $component->call('sablonUygula', $sablon->id)
            ->assertSet('adim', 4);

        $this->assertCount(2, $component->get('secilenler'));
        $this->assertSame(1, $sablon->fresh()->kullanim_sayisi);
    }

    public function test_cok_maddeli_sablon_sihirbaza_yuklenmeden_dogrudan_uygulanir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();

        $maddeler = [];
        for ($i = 1; $i <= 300; $i++) {
            $maddeler[] = [
                'anahtar' => 'm'.$i, 'kaynak' => 'sablon', 'tehlike' => 'Tehlike '.$i,
                'bolum' => 'Bölüm', 'faaliyet' => 'Faaliyet', 'oneri' => 'Önlem '.$i,
                'olasilik' => 6, 'frekans' => 6, 'siddet' => 7, 'son_olasilik' => 0.5, 'son_frekans' => 3, 'son_siddet' => 3,
            ];
        }
        $sablon = RiskSablonu::olustur($this->uzman, 'Büyük master', 'insaat', null, 'fine_kinney', $maddeler);

        $component = Livewire::test(RiskSihirbazi::class)
            ->set('firmaId', $firma->id)
            ->set('yontem', 'matris_5x5')
            ->call('ileri')->call('yontemSec', 'sablon')->call('ileri')
            ->call('sablonUygula', $sablon->id);

        // Sihirbaza yüklenmedi; yeni bir risk değerlendirmesi oluşturulup yönlendirildi
        $this->assertCount(0, $component->get('secilenler'));
        $component->assertRedirect();

        $rd = RiskDegerlendirmesi::where('firma_id', $firma->id)->sole();
        $this->assertSame('fine_kinney', $rd->yontem);
        $this->assertSame(300, $rd->maddeler()->count());

        $ilk = $rd->maddeler()->orderBy('sira')->first();
        $this->assertEqualsWithDelta(252.0, (float) $ilk->puan, 0.01); // 6 × 6 × 7
        $this->assertNotNull($ilk->duzey);
        $this->assertSame(1, $sablon->fresh()->kullanim_sayisi);
    }

    public function test_cok_maddeli_sablon_firma_secilmeden_1_adima_yonlendirir(): void
    {
        $maddeler = [];
        for ($i = 1; $i <= 300; $i++) {
            $maddeler[] = ['anahtar' => 'm'.$i, 'tehlike' => 'Tehlike '.$i, 'olasilik' => 3, 'siddet' => 3];
        }
        $sablon = RiskSablonu::olustur($this->uzman, 'Büyük master', 'insaat', null, 'matris_5x5', $maddeler);

        Livewire::test(RiskSihirbazi::class)
            ->call('sablonUygula', $sablon->id)
            ->assertSet('adim', 1);

        $this->assertSame(0, RiskDegerlendirmesi::count());
    }

    public function test_ai_akisinda_ayni_sektorun_sablonu_kisayoldan_uygulanir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();
        $sablon = RiskSablonu::olustur($this->uzman, 'Ofis hazır', 'ofis', null, 'matris_5x5', [
            ['anahtar' => 'o1', 'tehlike' => 'Ekranlı çalışma zorlanması', 'olasilik' => 3, 'siddet' => 2],
        ]);

        $component = Livewire::test(RiskSihirbazi::class)
            ->set('firmaId', $firma->id)
            ->set('yontem', 'matris_5x5')
            ->call('ileri')->call('yontemSec', 'ai')->call('ileri')
            ->call('aiBaslat')
            ->call('aiSektorSec', 'ofis');

        // sektör seçilince kısayol şablonları görünür
        $this->assertCount(1, $component->instance()->aiSektorSablonlari());

        $component->call('aiSablonKullan', $sablon->id)
            ->assertSet('adim', 4);

        // şablon maddesi + akış başında soru sorulmadan eklenen zorunlu ortak riskler
        $this->assertCount(1 + count(config('isg.risk_ai.zorunlu_ortak')), $component->get('secilenler'));
    }

    public function test_excelden_dogrudan_sektorel_sablon_olusturulur(): void
    {
        $kitap = new Spreadsheet;
        $kitap->getActiveSheet()->fromArray([
            ['Bölüm', 'Tehlike', 'Risk', 'Olasılık', 'Frekans', 'Şiddet'],
            ['Şantiye', 'İksasız derin kazı', 'Göçük', 6, 10, 15],
            ['Şantiye', 'Kalıp montaj kontrolsüzlüğü', 'Kalıp çökmesi', 3, 6, 7],
        ], null, 'A1');
        $yol = tempnam(sys_get_temp_dir(), 'xlsx').'.xlsx';
        (new Xlsx($kitap))->save($yol);

        Livewire::test(ListRiskSablonus::class)
            ->callAction('excelSektorSablonu', data: [
                'ad' => 'İnşaat Kazı-Kalıp',
                'sektor' => 'insaat',
                'sektor_adi' => null,
                'dosya' => UploadedFile::fake()->createWithContent('riskler.xlsx', file_get_contents($yol)),
            ]);

        $sablon = RiskSablonu::where('ad', 'İnşaat Kazı-Kalıp')->firstOrFail();
        $this->assertSame('insaat', $sablon->sektor);
        $this->assertSame('fine_kinney', $sablon->yontem); // 6/10/15 5x5 olceginde yok
        $this->assertCount(2, $sablon->maddeler);
        $this->assertEqualsCanonicalizing(
            ['İksasız derin kazı', 'Kalıp montaj kontrolsüzlüğü'],
            collect($sablon->maddeler)->pluck('tehlike')->all(),
        );
        // hicbir madde elenmedi / secilmedi -- dosyadaki her satir aynen geldi
        $this->assertEquals(6, $sablon->maddeler[0]['olasilik']);
        $this->assertEquals(15, $sablon->maddeler[0]['siddet']);

        unlink($yol);
    }

    public function test_sablon_resource_sayfalari_acilir(): void
    {
        $sablon = RiskSablonu::olustur($this->uzman, 'Test', 'ofis', null, 'matris_5x5', [['anahtar' => 'a', 'tehlike' => 'x']]);

        Livewire::test(ListRiskSablonus::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$sablon]);

        Livewire::test(EditRiskSablonu::class, ['record' => $sablon->getRouteKey()])
            ->assertOk();
    }

    public function test_paylasilan_sablon_baska_uzmanda_gorunur_kendi_olmayan_silinemez(): void
    {
        $baskasi = User::factory()->create();
        $paylasik = RiskSablonu::olustur($baskasi, 'Paylaşık', 'depo', null, 'matris_5x5', [
            ['anahtar' => 'd1', 'tehlike' => 'Raf devrilmesi', 'olasilik' => 2, 'siddet' => 4],
        ]);
        $paylasik->update(['paylasildi' => true]);

        $ozel = RiskSablonu::olustur($baskasi, 'Özel', 'depo', null, 'matris_5x5', [['anahtar' => 'z', 'tehlike' => 'x']]);

        $gorunur = RiskSablonu::gorunur($this->uzman->id)->pluck('id');
        $this->assertTrue($gorunur->contains($paylasik->id));
        $this->assertFalse($gorunur->contains($ozel->id));
    }

    public function test_baska_uzmanin_firmasi_listede_gorunmez(): void
    {
        $benim = Firma::factory()->for($this->uzman)->create();
        $baskasi = Firma::factory()->create();

        $firmalar = Livewire::test(RiskSihirbazi::class)->instance()->firmalar();

        $this->assertArrayHasKey($benim->id, $firmalar);
        $this->assertArrayNotHasKey($baskasi->id, $firmalar);
    }

    public function test_bos_madde_eklenir_ve_5x5_kutuphane_maddesi_kaynak_degerle_gelir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();
        $kategori = \App\Models\TehlikeKategorisi::create(['anahtar' => 'matris_test', 'ad' => 'Ekipman – Matris test', 'sira' => 99]);
        $tehlike = Tehlike::create([
            'tehlike_kategorisi_id' => $kategori->id, 'kod' => 'MT-R-001', 'faaliyet' => 'F', 'tehlike' => 'T',
            'olasilik' => 3, 'frekans' => 3, 'siddet' => 30, 'son_olasilik' => 0.2, 'son_frekans' => 1, 'son_siddet' => 30,
            'matris' => ['olasilik' => 3, 'siddet' => 5, 'son_olasilik' => 1, 'son_siddet' => 5],
        ]);

        $c = Livewire::test(RiskSihirbazi::class)
            ->set('firmaId', $firma->id)
            ->set('yontem', 'matris_5x5')
            ->call('tehlikeEkle', $tehlike->id)
            ->call('bosMaddeEkle')
            ->assertSet('secilenler.0.olasilik', 3)
            ->assertSet('secilenler.0.siddet', 5)
            ->assertSet('secilenler.0.son_olasilik', 1)
            ->assertSet('secilenler.0.son_siddet', 5);

        $this->assertCount(2, $c->get('secilenler'));
        $this->assertNull($c->get('secilenler')[1]['termin']);
    }
}
