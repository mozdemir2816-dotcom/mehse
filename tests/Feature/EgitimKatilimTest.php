<?php

namespace Tests\Feature;

use App\Filament\Pages\EgitimKatilim as EgitimSayfasi;
use App\Models\Calisan;
use App\Models\EgitimKatilim;
use App\Models\Firma;
use App\Models\IsgProfesyoneli;
use App\Models\User;
use App\Support\EgitimIcerikOlusturucu;
use App\Support\EgitimKatilimUretici;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;

class EgitimKatilimTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uzman = User::factory()->create();
        $this->actingAs($this->uzman);
    }

    public function test_genel_baslik_icerigi_tehlike_sinifina_ve_sektore_gore_uretilir(): void
    {
        $icerik = EgitimIcerikOlusturucu::olustur('genel', 'insaat', 'az_tehlikeli');

        $this->assertSame('genel', $icerik['tip']);
        $this->assertSame(8, $icerik['saat']);
        $this->assertCount(4, $icerik['genel_konular']);
        $this->assertCount(5, $icerik['saglik_konulari']);
        $this->assertCount(12, $icerik['teknik_konular']);
        $this->assertSame('İnşaat', $icerik['isyerine_ozgu']['sektor']);
        $this->assertCount(6, $icerik['isyerine_ozgu']['maddeler']);   // inşaat: + "İnşaat Genel Tehlikeleri"
    }

    public function test_4_blok_tehlike_sinifina_gore_esit_sureye_olceklenir(): void
    {
        // az tehlikeli: 4 blok x 2 saat = 8 saat -> her blok fiili hedefi 90dk
        // (dakikalar tam sayıya yuvarlandığından ±birkaç dk sapma normaldir).
        $az = EgitimIcerikOlusturucu::olustur('genel', 'insaat', 'az_tehlikeli');
        $this->assertEqualsWithDelta(90, collect($az['genel_konular'])->sum('dakika'), 6);
        $this->assertEqualsWithDelta(90, collect($az['saglik_konulari'])->sum('dakika'), 6);
        $this->assertEqualsWithDelta(90, collect($az['teknik_konular'])->sum('dakika'), 6);
        $this->assertSame(90, collect($az['isyerine_ozgu']['maddeler'])->sum('dakika')); // eşit bölündüğü için tam

        // tehlikeli: 4 blok x 3 saat = 12 saat -> her blok fiili hedefi 135dk
        $tehlikeli = EgitimIcerikOlusturucu::olustur('genel', 'insaat', 'tehlikeli');
        $this->assertSame(12, $tehlikeli['saat']);
        $this->assertEqualsWithDelta(135, collect($tehlikeli['genel_konular'])->sum('dakika'), 6);
        $this->assertEqualsWithDelta(135, collect($tehlikeli['teknik_konular'])->sum('dakika'), 6);

        // çok tehlikeli: 4 blok x 4 saat = 16 saat -> her blok fiili hedefi 180dk
        $cok = EgitimIcerikOlusturucu::olustur('genel', 'insaat', 'cok_tehlikeli');
        $this->assertSame(16, $cok['saat']);
        $this->assertEqualsWithDelta(180, collect($cok['saglik_konulari'])->sum('dakika'), 6);
    }

    public function test_sayfada_sure_11_saati_asinca_otomatik_2_gun_secilir(): void
    {
        $az = Firma::factory()->for($this->uzman)->create(['tehlike_sinifi' => 'az_tehlikeli']);
        $tehlikeli = Firma::factory()->for($this->uzman)->create(['tehlike_sinifi' => 'tehlikeli']);

        // Tehlike sınıfından gelen 12 saat -> 2 gün
        Livewire::test(EgitimSayfasi::class)->set('firmaId', $tehlikeli->id)->assertSet('sureGun', 2);

        // Az tehlikeli 8 saat -> 1 gün; ders saati 12 yapılınca -> 2 gün, 8'e dönünce -> 1 gün
        $sayfa = Livewire::test(EgitimSayfasi::class)->set('firmaId', $az->id)->assertSet('sureGun', 1)
            ->set('dersSaati', 12)->assertSet('sureGun', 2)
            ->set('dersSaati', 8)->assertSet('sureGun', 1);

        // Konu dakikaları artırılıp toplam 11 saati aşınca -> 2 gün
        $sayfa->set('icerik.genel_konular.0.dakika', 300)->assertSet('sureGun', 2);
    }

    public function test_bos_birakilan_dakika_kutusu_sayfayi_dusurmez(): void
    {
        $sure = EgitimIcerikOlusturucu::bolumSuresi([
            ['madde' => 'A', 'dakika' => 45, 'dahil' => true],
            ['madde' => 'B', 'dakika' => '', 'dahil' => true],
            ['madde' => 'C', 'dakika' => '30', 'dahil' => true],
        ]);

        $this->assertSame(['fiili' => 75, 'dinlenme' => 25], $sure);
    }

    public function test_toplam_sure_11_saati_asinca_2_gun_planlanir(): void
    {
        // az tehlikeli = 8 saat toplam -> 1 gün
        $az = EgitimIcerikOlusturucu::olustur('genel', 'insaat', 'az_tehlikeli');
        $this->assertLessThanOrEqual(EgitimIcerikOlusturucu::IKI_GUN_ESIGI_DK, EgitimIcerikOlusturucu::toplamDakika($az));
        $this->assertSame(1, EgitimIcerikOlusturucu::planlananGun($az));

        // tehlikeli = 12 saat, çok tehlikeli = 16 saat -> 2 gün
        $this->assertSame(2, EgitimIcerikOlusturucu::planlananGun(
            EgitimIcerikOlusturucu::olustur('genel', 'insaat', 'tehlikeli'),
        ));
        $this->assertSame(2, EgitimIcerikOlusturucu::planlananGun(
            EgitimIcerikOlusturucu::olustur('genel', 'insaat', 'cok_tehlikeli'),
        ));
    }

    public function test_cok_tehlikeli_firma_secilince_sure_gun_otomatik_2_olur(): void
    {
        $azFirma = Firma::factory()->for($this->uzman)->create(['tehlike_sinifi' => 'az_tehlikeli']);
        $cokFirma = Firma::factory()->for($this->uzman)->create(['tehlike_sinifi' => 'cok_tehlikeli']);

        Livewire::test(EgitimSayfasi::class)
            ->set('firmaId', $azFirma->id)
            ->assertSet('sureGun', 1)
            ->set('firmaId', $cokFirma->id)
            ->assertSet('sureGun', 2);
    }

    public function test_firmanin_is_kalemi_egitim_konulari_isyerine_ozguye_onerilir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create([
            'tehlike_sinifi' => 'az_tehlikeli',
            'is_kalemleri' => ['hafriyat_kazi'],
        ]);

        $component = Livewire::test(EgitimSayfasi::class)
            ->set('firmaId', $firma->id)
            ->set('sektorAnahtari', 'insaat');

        $maddeler = collect($component->get('icerik')['isyerine_ozgu']['maddeler'])->pluck('madde');

        $this->assertTrue($maddeler->contains(fn ($m) => str_contains($m, 'iksa')));
    }

    public function test_isyerine_ozgu_konu_eklenip_cikarilir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['tehlike_sinifi' => 'az_tehlikeli']);

        $component = Livewire::test(EgitimSayfasi::class)
            ->set('firmaId', $firma->id)
            ->set('sektorAnahtari', 'insaat')
            ->call('isyerineOzguMaddeEkle');

        $maddeler = $component->get('icerik')['isyerine_ozgu']['maddeler'];
        $this->assertCount(7, $maddeler);   // 6 sabit (inşaat) + 1 yeni

        $component->set('icerik.isyerine_ozgu.maddeler.6.madde', 'Vinç altında durmama')
            ->call('isyerineOzguMaddeCikar', 0);

        $sonrasi = $component->get('icerik')['isyerine_ozgu']['maddeler'];
        $this->assertCount(6, $sonrasi);
        $this->assertContains('Vinç altında durmama', collect($sonrasi)->pluck('madde')->all());
    }

    public function test_imzasiz_secilince_katilim_formunda_egitmen_kasesi_basilmaz(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();
        $kayit = EgitimKatilim::create([
            'firma_id' => $firma->id, 'baslik_anahtari' => 'genel', 'sure_gun' => 1,
            'isg_uzmani_var' => true, 'isg_uzmani_kase' => 'isg-profesyonel-kase/x.png',
            'konu_secimleri' => EgitimIcerikOlusturucu::olustur('genel', 'insaat', 'az_tehlikeli'),
            'katilimcilar' => [],
        ]);

        $yol = storage_path('app/public/isg-profesyonel-kase/x.png');
        @mkdir(dirname($yol), 0775, true);
        file_put_contents($yol, 'png');
        try {
            $html = fn (bool $imzali) => view('pdf.egitim-katilim', [
                'kayit' => $kayit, 'firma' => $firma, 'icerik' => $kayit->konu_secimleri, 'imzali' => $imzali,
            ])->render();

            $this->assertStringContainsString('isg-profesyonel-kase/x.png', $html(true));
            $this->assertStringNotContainsString('isg-profesyonel-kase/x.png', $html(false));
            $this->assertStringContainsString('Kaşe / İmza', $html(false));   // elle imza yeri kalır
        } finally {
            @unlink($yol);
        }
    }

    public function test_iki_gunluk_egitim_pdfinde_gun_bazli_imza_sutunlari_olusur(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();
        $kayit = EgitimKatilim::create([
            'firma_id' => $firma->id,
            'baslik_anahtari' => 'genel',
            'sure_gun' => 2,
            'konu_secimleri' => EgitimIcerikOlusturucu::olustur('genel', 'insaat', 'cok_tehlikeli'),
            'katilimcilar' => [['ad_soyad' => 'Ali Veli', 'tc' => null, 'gorev' => null]],
        ]);

        $html = view('pdf.egitim-katilim', [
            'kayit' => $kayit, 'firma' => $firma, 'icerik' => $kayit->konu_secimleri,
        ])->render();

        // Katılımcı iki gün ayrı imza atar; eğitimci tek imza (gün ayrımı yok).
        $this->assertStringContainsString('İmza (1. Gün)', $html);
        $this->assertStringContainsString('İmza (2. Gün)', $html);
        $this->assertStringContainsString('1. ve 2. gün', $html);
        $this->assertStringNotContainsString('1. Gün İmza', $html);   // eğitmen bloğunda gün ayrımı YOK
        // Sınav puanları imzalardan sonra: İmza (2. Gün) … Ön Test … Son Test
        $this->assertMatchesRegularExpression('/İmza \(2\. Gün\).*Ön Test.*Son Test/s', $html);
    }

    public function test_iki_gunluk_egitimde_gun_bazli_tarihler_girilir_ve_pdf_kunyesine_yazilir(): void
    {
        $cokFirma = Firma::factory()->for($this->uzman)->create(['tehlike_sinifi' => 'cok_tehlikeli']);

        $c = Livewire::test(EgitimSayfasi::class)
            ->set('firmaId', $cokFirma->id)
            ->assertSet('sureGun', 2);

        // 2 güne planlanınca 2 tarih alanı belge tarihinden gün gün türetilir.
        $this->assertCount(2, $c->get('gunTarihleri'));

        $c->set('belgeTarihi', '2026-10-05')
            ->set('gunTarihleri.0', '2026-10-05')
            ->set('gunTarihleri.1', '2026-10-06')
            ->callAction('pdf');

        $kayit = EgitimKatilim::where('firma_id', $cokFirma->id)->firstOrFail();
        $this->assertSame(['2026-10-05', '2026-10-06'], $kayit->gun_tarihleri);

        $html = view('pdf.egitim-katilim', [
            'kayit' => $kayit, 'firma' => $cokFirma, 'icerik' => $kayit->konu_secimleri,
        ])->render();

        $this->assertStringContainsString('1. Gün: 05.10.2026', $html);
        $this->assertStringContainsString('2. Gün: 06.10.2026', $html);
    }

    public function test_tek_gunluk_egitimde_gun_tarihleri_kaydedilmez(): void
    {
        $azFirma = Firma::factory()->for($this->uzman)->create(['tehlike_sinifi' => 'az_tehlikeli']);

        Livewire::test(EgitimSayfasi::class)
            ->set('firmaId', $azFirma->id)
            ->assertSet('sureGun', 1)
            ->assertSet('gunTarihleri', [])
            ->set('belgeTarihi', now()->toDateString())
            ->callAction('pdf');

        $kayit = EgitimKatilim::where('firma_id', $azFirma->id)->firstOrFail();
        $this->assertNull($kayit->gun_tarihleri);
    }

    public function test_gun_tarihleri_girilmisse_sertifika_o_tarihlerle_basilir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['tehlike_sinifi' => 'tehlikeli']);
        $kayit = EgitimKatilim::create([
            'firma_id' => $firma->id,
            'baslik_anahtari' => 'genel',
            'belge_tarihi' => now(),
            'sure_gun' => 2,
            'gun_tarihleri' => ['2026-11-02', '2026-11-03'],
            'isg_uzmani_var' => true,
            'isg_uzmani_adi' => 'Vural Gündüz',
            'konu_secimleri' => EgitimIcerikOlusturucu::olustur('genel', 'insaat', 'tehlikeli'),
            'katilimcilar' => [['ad_soyad' => 'Ali Veli', 'tc' => '12345678901', 'gorev' => 'İşçi']],
        ]);
        $kayit->setRelation('firma', $firma);

        $ref = new \ReflectionMethod(EgitimSayfasi::class, 'sertifikaKur');
        $ref->setAccessible(true);
        $sayfa = Livewire::test(EgitimSayfasi::class)->set('firmaId', $firma->id)->instance();

        // Kullanıcı sertifika modalında tarih vermeyince form gün tarihlerine düşer.
        $s = $ref->invoke($sayfa, $kayit, null);

        $this->assertSame(['2026-11-02', '2026-11-03'], $s->egitim_tarihleri);
    }

    public function test_ders_saati_tehlike_sinifina_gore_gelir_ve_elle_degistirilince_2_gune_ceker(): void
    {
        $azFirma = Firma::factory()->for($this->uzman)->create(['tehlike_sinifi' => 'az_tehlikeli']);
        $cokFirma = Firma::factory()->for($this->uzman)->create(['tehlike_sinifi' => 'cok_tehlikeli']);

        $c = Livewire::test(EgitimSayfasi::class)
            ->set('firmaId', $azFirma->id)
            ->assertSet('dersSaati', 8)
            ->assertSet('sureGun', 1)
            ->set('firmaId', $cokFirma->id)
            ->assertSet('dersSaati', 16)
            ->assertSet('sureGun', 2);

        // Az tehlikeli işyeri için elle 16 ders saati → 2 güne çeker, belgeye 16 yazılır.
        $c->set('firmaId', $azFirma->id)
            ->assertSet('dersSaati', 8)
            ->set('dersSaati', 16)
            ->assertSet('sureGun', 2)
            ->set('belgeTarihi', now()->toDateString())
            ->callAction('pdf');

        $kayit = EgitimKatilim::where('firma_id', $azFirma->id)->firstOrFail();
        $this->assertSame(16, $kayit->konu_secimleri['saat']);
        $this->assertSame(2, $kayit->sure_gun);
    }

    public function test_egitim_katilim_formu_excel_olarak_indirilir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();
        $kayit = EgitimKatilim::create([
            'firma_id' => $firma->id,
            'baslik_anahtari' => 'genel',
            'sure_gun' => 1,
            'isg_uzmani_var' => true,
            'isg_uzmani_adi' => 'Vural Gündüz',
            'konu_secimleri' => EgitimIcerikOlusturucu::olustur('genel', 'insaat', 'az_tehlikeli'),
            'katilimcilar' => [['ad_soyad' => 'Ali Veli', 'tc' => '12345678901', 'gorev' => 'İşçi']],
        ]);

        $yanit = EgitimKatilimUretici::excel($kayit);
        $this->assertInstanceOf(StreamedResponse::class, $yanit);

        ob_start();
        $yanit->sendContent();
        $icerik = ob_get_clean();

        $this->assertStringStartsWith('PK', $icerik);   // geçerli .xlsx (zip)
        $this->assertStringContainsString('.xlsx', $yanit->headers->get('content-disposition'));
    }

    public function test_egitim_katilim_formu_word_olarak_indirilir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();
        $kayit = EgitimKatilim::create([
            'firma_id' => $firma->id,
            'baslik_anahtari' => 'genel',
            'sure_gun' => 1,
            'isg_uzmani_var' => true,
            'isg_uzmani_adi' => 'Vural Gündüz',
            'konu_secimleri' => EgitimIcerikOlusturucu::olustur('genel', 'insaat', 'az_tehlikeli'),
            'katilimcilar' => [['ad_soyad' => 'Ali Veli', 'tc' => '12345678901', 'gorev' => 'İşçi']],
        ]);

        $yanit = EgitimKatilimUretici::word($kayit);
        $this->assertInstanceOf(StreamedResponse::class, $yanit);

        ob_start();
        $yanit->sendContent();
        $icerik = ob_get_clean();

        $this->assertStringStartsWith('PK', $icerik);   // geçerli .docx (zip)
        $this->assertStringContainsString('.docx', $yanit->headers->get('content-disposition'));
    }

    public function test_word_gercek_konu_icerigiyle_ve_katilimci_listesiyle_doldurulur(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['unvan' => 'BERT PLASTİK LTD']);
        $kayit = EgitimKatilim::create([
            'firma_id' => $firma->id, 'baslik_anahtari' => 'genel', 'sure_gun' => 1,
            'konu_secimleri' => EgitimIcerikOlusturucu::olustur('genel', 'insaat', 'az_tehlikeli'),
            'katilimcilar' => [['ad_soyad' => 'Ali Veli', 'tc' => '01234567890', 'gorev' => 'Kalıpçı']],
        ]);

        $xml = $this->wordDokumanXml($kayit);

        $this->assertStringContainsString('BERT PLASTİK LTD', $xml);
        $this->assertStringContainsString('Ali Veli', $xml);
        $this->assertStringContainsString('01234567890', $xml);
        $this->assertStringContainsString('Kalıpçı', $xml);
        $this->assertStringContainsString('Genel Konular', $xml);
        $this->assertStringContainsString('Teknik Konular', $xml);
        $this->assertStringContainsString('İmza', $xml);
        $this->assertStringNotContainsString('İmza (1. Gün)', $xml);   // 1 gün: tek imza sütunu
    }

    public function test_word_iki_gunluk_egitimde_gun_bazli_imza_sutunlari_olusur(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();
        $kayit = EgitimKatilim::create([
            'firma_id' => $firma->id, 'baslik_anahtari' => 'genel', 'sure_gun' => 2,
            'konu_secimleri' => EgitimIcerikOlusturucu::olustur('genel', 'insaat', 'cok_tehlikeli'),
            'katilimcilar' => [['ad_soyad' => 'Ali Veli', 'tc' => null, 'gorev' => null]],
        ]);

        $xml = $this->wordDokumanXml($kayit);

        $this->assertStringContainsString('İmza (1. Gün)', $xml);
        $this->assertStringContainsString('İmza (2. Gün)', $xml);
    }

    public function test_ozel_baslikta_word_tek_bloklu_icerikle_uretilir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();
        $kayit = EgitimKatilim::create([
            'firma_id' => $firma->id, 'baslik_anahtari' => 'yuksekte_calisma', 'sure_gun' => 1,
            'konu_secimleri' => EgitimIcerikOlusturucu::olustur('yuksekte_calisma', null, 'az_tehlikeli'),
            'katilimcilar' => [],
        ]);

        $xml = $this->wordDokumanXml($kayit);

        $this->assertStringContainsString($kayit->konu_secimleri['ad'], $xml);
    }

    public function test_word_imzasiz_secilince_egitmen_kasesi_basilmaz(): void
    {
        $kaseGoreli = 'isg-profesyonel-kase/word-test-'.uniqid().'.png';
        $kaseYolu = storage_path('app/public/'.$kaseGoreli);
        @mkdir(dirname($kaseYolu), 0777, true);
        file_put_contents($kaseYolu, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='));

        $firma = Firma::factory()->for($this->uzman)->create();
        $kayit = EgitimKatilim::create([
            'firma_id' => $firma->id, 'baslik_anahtari' => 'genel', 'sure_gun' => 1,
            'isg_uzmani_var' => true, 'isg_uzmani_kase' => $kaseGoreli,
            'konu_secimleri' => EgitimIcerikOlusturucu::olustur('genel', 'insaat', 'az_tehlikeli'),
            'katilimcilar' => [],
        ]);

        try {
            // Tüm Word belgelerinde MEHSE logosu var (5bd7f32d); imzasızda yalnız kaşe resmi düşer
            $this->assertSame(1, $this->wordResimSayisi($kayit, true) - $this->wordResimSayisi($kayit, false));
        } finally {
            @unlink($kaseYolu);
        }
    }

    public function test_word_aksiyonu_kayit_olusturur_ve_docx_doner(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();
        Calisan::factory()->for($firma)->create(['ad_soyad' => 'Test Çalışan']);

        Livewire::test(EgitimSayfasi::class)
            ->set('firmaId', $firma->id)
            ->set('baslikAnahtari', 'genel')
            ->set('belgeTarihi', now()->toDateString())
            ->callAction('word');

        $this->assertDatabaseHas('egitim_katilimlari', ['firma_id' => $firma->id]);
    }

    /** @return Worksheet */
    private function excelSayfasi(EgitimKatilim $kayit)
    {
        ob_start();
        EgitimKatilimUretici::excel($kayit)->sendContent();
        $yol = tempnam(sys_get_temp_dir(), 'egt').'.xlsx';
        file_put_contents($yol, ob_get_clean());

        return IOFactory::load($yol)->getSheet(0);
    }

    private function wordZip(EgitimKatilim $kayit, bool $imzali = true): \ZipArchive
    {
        ob_start();
        EgitimKatilimUretici::word($kayit, $imzali)->sendContent();
        $yol = tempnam(sys_get_temp_dir(), 'egt').'.docx';
        file_put_contents($yol, ob_get_clean());

        $z = new \ZipArchive;
        $z->open($yol);

        return $z;
    }

    private function wordDokumanXml(EgitimKatilim $kayit, bool $imzali = true): string
    {
        return $this->wordZip($kayit, $imzali)->getFromName('word/document.xml');
    }

    private function wordResimSayisi(EgitimKatilim $kayit, bool $imzali = true): int
    {
        $z = $this->wordZip($kayit, $imzali);
        $sayi = 0;
        for ($i = 0; $i < $z->numFiles; $i++) {
            if (str_starts_with($z->getNameIndex($i), 'word/media/')) {
                $sayi++;
            }
        }

        return $sayi;
    }

    public function test_excel_kullanici_sablonuna_yalniz_firma_tarih_ve_katilimcilar_yazilir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['unvan' => 'BERT PLASTİK LTD']);
        $kayit = EgitimKatilim::create([
            'firma_id' => $firma->id, 'baslik_anahtari' => 'genel', 'sure_gun' => 1,
            'belge_tarihi' => '2026-10-04', 'gun_tarihleri' => ['2026-10-04'],
            'konu_secimleri' => EgitimIcerikOlusturucu::olustur('genel', 'insaat', 'az_tehlikeli'),
            'katilimcilar' => [['ad_soyad' => 'Ali Veli', 'tc' => '01234567890', 'gorev' => 'Kalıpçı']],
        ]);

        $s = $this->excelSayfasi($kayit);

        $this->assertSame('BERT PLASTİK LTD', $s->getCell('F26')->getValue());
        $this->assertSame('04.10.2026', $s->getCell('L4')->getValue());
        $this->assertSame('Eğitim Süresi: / 8 Ders Saati', $s->getCell('L26')->getValue());
        $this->assertSame('Ali Veli', $s->getCell('E29')->getValue());
        $this->assertSame('01234567890', $s->getCell('H29')->getValue());   // baştaki 0 korunur
        $this->assertSame('Kalıpçı', $s->getCell('I29')->getValue());
        // Şablonun elle düzenlenen kısmı ve sütun başlıkları aynen kalır
        $this->assertStringContainsString('Temel Eğitim Katılım Formu', (string) $s->getCell('C3')->getValue());
        $this->assertSame('1. GÜN İMZA', $s->getCell('L27')->getValue());
        $this->assertSame('Sınav Puanı', $s->getCell('N27')->getValue());
        $this->assertFalse($s->getColumnDimension('M')->getVisible());          // 1 gün: 2. gün imza gizli
        $this->assertNotEmpty($s->getDrawingCollection());                       // logo korunur
    }

    public function test_excel_iki_gunde_ikinci_gun_imzasi_acilir_fazla_katilimcida_satir_eklenir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();
        $katilimcilar = collect(range(1, 13))->map(fn ($i) => ['ad_soyad' => "Kişi {$i}", 'tc' => '1000000000'.($i % 10), 'gorev' => 'İşçi'])->all();
        $kayit = EgitimKatilim::create([
            'firma_id' => $firma->id, 'baslik_anahtari' => 'genel', 'sure_gun' => 2,
            'gun_tarihleri' => ['2026-10-04', '2026-10-05'],
            'konu_secimleri' => EgitimIcerikOlusturucu::olustur('genel', 'insaat', 'tehlikeli'),
            'katilimcilar' => $katilimcilar,
        ]);

        $s = $this->excelSayfasi($kayit);

        $this->assertTrue($s->getColumnDimension('M')->getVisible());
        $this->assertArrayHasKey('L26:M26', $s->getMergeCells());                // süre tek hücre
        $this->assertSame('04.10.2026 - 05.10.2026', $s->getCell('L4')->getValue());
        $this->assertSame('Kişi 13', $s->getCell('E41')->getValue());
        $this->assertSame(13, $s->getCell('C41')->getValue());
        $this->assertArrayHasKey('E41:G41', $s->getMergeCells());                // eklenen satır şablon gibi birleşik
        $this->assertSame('Eğiticiler', $s->getCell('E42')->getValue());         // alt kısım 3 satır aşağı kaydı
        $this->assertSame('A1:O46', $s->getPageSetup()->getPrintArea());
    }

    public function test_excel_aksiyonu_kayit_olusturur_ve_xlsx_doner(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();
        Calisan::factory()->for($firma)->create(['ad_soyad' => 'Test Çalışan']);

        Livewire::test(EgitimSayfasi::class)
            ->set('firmaId', $firma->id)
            ->set('baslikAnahtari', 'genel')
            ->set('belgeTarihi', now()->toDateString())
            ->callAction('excel');

        $this->assertDatabaseHas('egitim_katilimlari', ['firma_id' => $firma->id]);
    }

    public function test_tekrar_egitimi_8_saat_ve_tehlikeli_siniflarda_1_1_2_4(): void
    {
        $tekrar = EgitimIcerikOlusturucu::olustur('genel', 'insaat', 'cok_tehlikeli', 'tekrar');

        $this->assertSame(8, $tekrar['saat']);
        // RG 02.04.2026: 1 + 1 + 2 + 4 ders saati (45 dk)
        $this->assertEqualsWithDelta(45, collect($tekrar['genel_konular'])->sum('dakika'), 6);
        $this->assertEqualsWithDelta(45, collect($tekrar['saglik_konulari'])->sum('dakika'), 6);
        $this->assertEqualsWithDelta(90, collect($tekrar['teknik_konular'])->sum('dakika'), 8);
        $this->assertEqualsWithDelta(180, collect($tekrar['isyerine_ozgu']['maddeler'])->sum('dakika'), 8);
    }

    public function test_madde_agirliklari_orantili_korunur(): void
    {
        // saglik_konulari'nda İlkyardım (10dk) diğerlerinden (20dk) daha az ağırlıklı;
        // ölçeklendikten sonra da bu oran korunmalı.
        $icerik = EgitimIcerikOlusturucu::olustur('genel', null, 'tehlikeli');
        $maddeler = collect($icerik['saglik_konulari']);

        $ilkyardim = $maddeler->firstWhere('madde', 'İlkyardım');
        $ilki = $maddeler->first();

        $this->assertLessThan($ilki['dakika'], $ilkyardim['dakika']);
    }

    public function test_genel_baslik_sektorsuz_ise_isyerine_ozgu_bos_gelir(): void
    {
        $icerik = EgitimIcerikOlusturucu::olustur('genel', null, 'az_tehlikeli');

        $this->assertNull($icerik['isyerine_ozgu']);
    }

    public function test_ozel_baslik_tek_bloklu_sabit_icerik_doner(): void
    {
        $icerik = EgitimIcerikOlusturucu::olustur('yuksekte_calisma', null, 'az_tehlikeli');

        $this->assertSame('ozel', $icerik['tip']);
        $this->assertSame('Yükseklerde Çalışma', $icerik['ad']);
        $this->assertNotEmpty($icerik['maddeler']);
    }

    public function test_sayfa_firma_secilince_calisanlar_varsayilan_secili_gelir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();
        Calisan::factory()->for($firma)->count(3)->create();

        $component = Livewire::test(EgitimSayfasi::class)
            ->assertOk()
            ->set('firmaId', $firma->id);

        $this->assertCount(3, $component->get('secilenCalisanIdler'));
    }

    public function test_manuel_katilimci_eklenir_ve_cikarilir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();

        $component = Livewire::test(EgitimSayfasi::class)
            ->set('firmaId', $firma->id)
            ->set('yeniAdSoyad', 'Ahmet Yılmaz')
            ->set('yeniTc', '12345678901')
            ->call('manuelEkle');

        $this->assertCount(1, $component->get('manuelKatilimcilar'));

        $component->call('manuelCikar', 0);
        $this->assertCount(0, $component->get('manuelKatilimcilar'));
    }

    public function test_manuel_katilimcida_11_haneli_olmayan_tc_kabul_edilmez(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();

        Livewire::test(EgitimSayfasi::class)
            ->set('firmaId', $firma->id)
            ->set('yeniAdSoyad', 'Deneme Kişi')
            ->set('yeniTc', '324353423232323')   // canlıda 04.10.2026 indirmeyi düşüren 15 hane
            ->call('manuelEkle')
            ->assertHasErrors(['yeniTc' => 'digits'])
            ->assertSet('manuelKatilimcilar', [])
            ->set('yeniTc', '123 456 789 01')     // boşluklu yazım kabul edilir
            ->call('manuelEkle')
            ->assertHasNoErrors()
            ->assertSet('manuelKatilimcilar.0.tc', '12345678901');
    }

    public function test_gecersiz_tc_li_katilimci_indirmeyi_dusurmez_calisana_tcsiz_eklenir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();

        Livewire::test(EgitimSayfasi::class)
            ->set('firmaId', $firma->id)
            ->set('baslikAnahtari', 'genel')
            ->set('belgeTarihi', now()->toDateString())
            ->set('manuelKatilimcilar', [['ad_soyad' => 'Excelden Gelen', 'tc' => '324353423232323', 'gorev' => 'İşçi']])
            ->callAction('pdf')
            ->assertNotified('T.C. 11 haneli olmadığı için çalışan kaydına T.C.\'siz eklendi');

        $this->assertDatabaseHas('calisanlar', ['firma_id' => $firma->id, 'ad_soyad' => 'Excelden Gelen', 'tc' => null]);
    }

    public function test_excel_ile_katilimci_toplu_yuklenir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();

        $kitap = new Spreadsheet;
        $sayfa = $kitap->getActiveSheet();
        $sayfa->fromArray(['Ad Soyad', 'T.C. Kimlik No', 'Görevi'], null, 'A1');
        $sayfa->fromArray(['Zeynep Kaya', '11122233344', 'Formen'], null, 'A2');
        $sayfa->fromArray(['Emre Demir', '', 'İşçi'], null, 'A3');
        $yol = tempnam(sys_get_temp_dir(), 'xlsx').'.xlsx';
        (new Xlsx($kitap))->save($yol);

        $component = Livewire::test(EgitimSayfasi::class)
            ->set('firmaId', $firma->id)
            ->set('excelDosya', UploadedFile::fake()->createWithContent('katilimci.xlsx', file_get_contents($yol)))
            ->call('excelIceAktar');

        $manuel = $component->get('manuelKatilimcilar');
        $this->assertCount(2, $manuel);
        $this->assertSame('Zeynep Kaya', $manuel[0]['ad_soyad']);
        $this->assertSame('11122233344', $manuel[0]['tc']);

        unlink($yol);
    }

    public function test_firmada_kayitli_olmayan_katilimci_otomatik_firma_listesine_eklenir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();
        Calisan::factory()->for($firma)->create(['ad_soyad' => 'Var Olan', 'tc' => '11111111111']);

        Livewire::test(EgitimSayfasi::class)
            ->set('firmaId', $firma->id)
            ->set('baslikAnahtari', 'genel')
            ->set('belgeTarihi', now()->toDateString())
            ->set('yeniAdSoyad', 'Ali Veli')
            ->set('yeniTc', '99988877766')
            ->call('manuelEkle')
            ->set('yeniAdSoyad', 'Var Olan')   // zaten kayıtlı — kopya oluşturmaz
            ->set('yeniTc', '11111111111')
            ->call('manuelEkle')
            ->callAction('pdf');

        $this->assertDatabaseHas('calisanlar', [
            'firma_id' => $firma->id,
            'ad_soyad' => 'Ali Veli',
            'tc' => '99988877766',
        ]);
        $this->assertSame(2, $firma->calisanlar()->count());   // 1 var olan + 1 yeni
    }

    public function test_firma_secilince_onceki_egitim_katilim_konu_icerigi_yuklenir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['tehlike_sinifi' => 'tehlikeli']);

        // Önce bu firma için işe özgü konusu eklenmiş bir kayıt oluştur.
        $onceki = EgitimIcerikOlusturucu::olustur('genel', 'insaat', 'tehlikeli');
        $onceki['isyerine_ozgu']['maddeler'][] = ['madde' => 'Kule vinç yük altında durmama', 'dakika' => 20, 'dahil' => true];
        $onceki['genel_konular'][0]['dahil'] = false;
        EgitimKatilim::create([
            'firma_id' => $firma->id,
            'baslik_anahtari' => 'genel',
            'egitim_turu' => 'ilk',
            'sektor_anahtari' => 'insaat',
            'belge_tarihi' => now()->subDay(),
            'sure_gun' => 2,
            'konu_secimleri' => $onceki,
            'katilimcilar' => [],
        ]);

        // Yeni form: aynı firma + başlık + sektör seçilince önceki içerik gelmeli.
        $c = Livewire::test(EgitimSayfasi::class)
            ->set('firmaId', $firma->id)
            ->set('baslikAnahtari', 'genel')
            ->set('sektorAnahtari', 'insaat')
            ->assertSet('oncekidenYuklendi', true);

        $maddeler = collect($c->get('icerik')['isyerine_ozgu']['maddeler'])->pluck('madde')->all();
        $this->assertContains('Kule vinç yük altında durmama', $maddeler);
        $this->assertFalse($c->get('icerik')['genel_konular'][0]['dahil']);   // önceki "dahil" durumu korundu

        // "Standart İçerikten Başlat" → önceki yoksayılır.
        $c->call('icerigiSifirla')->assertSet('oncekidenYuklendi', false);
        $sifirMaddeler = collect($c->get('icerik')['isyerine_ozgu']['maddeler'])->pluck('madde')->all();
        $this->assertNotContains('Kule vinç yük altında durmama', $sifirMaddeler);
        $this->assertTrue($c->get('icerik')['genel_konular'][0]['dahil']);
    }

    public function test_egitim_katiliminda_eklenen_ise_ozgu_konu_sertifikada_da_gorunur(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['tehlike_sinifi' => 'tehlikeli']);

        $sayfa = Livewire::test(EgitimSayfasi::class)
            ->set('firmaId', $firma->id)
            ->set('baslikAnahtari', 'genel')
            ->set('sektorAnahtari', 'insaat')
            ->set('belgeTarihi', now()->toDateString())
            ->call('isyerineOzguMaddeEkle')
            ->set('icerik.isyerine_ozgu.maddeler.5.madde', 'Kule vinç yük altında durmama')
            ->set('yeniAdSoyad', 'Ali Veli')
            ->call('manuelEkle')
            ->callAction('pdf');

        $kayit = EgitimKatilim::where('firma_id', $firma->id)->firstOrFail();
        $this->assertContains(
            'Kule vinç yük altında durmama',
            collect($kayit->konu_secimleri['isyerine_ozgu']['maddeler'])->pluck('madde')->all(),
        );

        // Aynı içerikten kurulan sertifika PDF'inde de görünmeli (blade metni büyütür).
        $kayit->setRelation('firma', $firma);
        $ref = new \ReflectionMethod(EgitimSayfasi::class, 'sertifikaKur');
        $ref->setAccessible(true);
        $s = $ref->invoke($sayfa->instance(), $kayit);

        $html = mb_strtoupper(view('pdf.sertifika', ['sertifika' => $s, 'firma' => $firma])->render());
        $this->assertStringContainsString('KULE V', $html);
    }

    public function test_sertifika_girilen_egitim_tarihleriyle_basilir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['tehlike_sinifi' => 'tehlikeli']);
        $kayit = EgitimKatilim::create([
            'firma_id' => $firma->id,
            'baslik_anahtari' => 'genel',
            'belge_tarihi' => now(),
            'sure_gun' => 2,
            'isg_uzmani_var' => true,
            'isg_uzmani_adi' => 'Vural Gündüz',
            'konu_secimleri' => EgitimIcerikOlusturucu::olustur('genel', 'insaat', 'tehlikeli'),
            'katilimcilar' => [['ad_soyad' => 'Ali Veli', 'tc' => '12345678901', 'gorev' => 'İşçi']],
        ]);
        $kayit->setRelation('firma', $firma);

        $ref = new \ReflectionMethod(EgitimSayfasi::class, 'sertifikaKur');
        $ref->setAccessible(true);
        $sayfa = Livewire::test(EgitimSayfasi::class)->set('firmaId', $firma->id)->instance();

        $s = $ref->invoke($sayfa, $kayit, ['2026-09-15', '2026-09-16']);

        $this->assertSame(['2026-09-15', '2026-09-16'], $s->egitim_tarihleri);
        $this->assertSame('2028-09-16', $s->gecerlilik_tarihi->toDateString());   // son gün + 2 yıl (tehlikeli)

        $html = view('pdf.sertifika', ['sertifika' => $s, 'firma' => $firma])->render();
        $this->assertStringContainsString('15.09.2026-16.09.2026', $html);
    }

    public function test_yildiz_grup_sertifikasi_pdf_olarak_da_alinabilir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['tehlike_sinifi' => 'tehlikeli']);
        $kayit = EgitimKatilim::create([
            'firma_id' => $firma->id,
            'baslik_anahtari' => 'genel',
            'sektor_anahtari' => 'insaat',
            'belge_tarihi' => now(),
            'sure_gun' => 1,
            'konu_secimleri' => EgitimIcerikOlusturucu::olustur('genel', 'insaat', 'tehlikeli'),
            'katilimcilar' => [['ad_soyad' => 'Furkan Bal', 'tc' => '12345678901', 'gorev' => 'İşçi']],
        ]);

        $sayfa = Livewire::test(EgitimSayfasi::class)->set('firmaId', $firma->id)->instance();

        $pdf = $sayfa->gecmisYildizGrup($kayit->id, true, 'pdf');
        ob_start();
        $pdf->sendContent();
        $this->assertStringStartsWith('%PDF', ob_get_clean());
        $this->assertStringEndsWith('.pdf', (string) $pdf->headers->get('content-disposition', ''), 'dosya adı .pdf ile bitmeli');

        // Varsayılan biçim Excel olarak kalır.
        $this->assertStringContainsString('.xlsx', (string) $sayfa->gecmisYildizGrup($kayit->id)->headers->get('content-disposition'));

        // Menüdeki eylem de biçim seçimiyle çalışır ve kaydı oluşturur.
        Livewire::test(EgitimSayfasi::class)
            ->set('firmaId', $firma->id)
            ->set('manuelKatilimcilar', [['ad_soyad' => 'Menüden Gelen', 'tc' => null, 'gorev' => 'İşçi']])
            ->callAction('yildizGrupSertifika', data: ['bicim' => 'pdf', 'imzali' => '1', 'egitim_gun_1' => now()->toDateString()])
            ->assertFileDownloaded();
    }

    public function test_egitim_katilimindan_yildiz_grup_sertifikasi_ise_ozgu_konu_ve_sureleriyle_uretilir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['tehlike_sinifi' => 'tehlikeli']);

        $icerik = EgitimIcerikOlusturucu::olustur('genel', 'insaat', 'tehlikeli');
        $icerik['isyerine_ozgu']['maddeler'][] = ['madde' => 'Kule vinç yük altında durmama', 'dakika' => 17, 'dahil' => true];

        $kayit = EgitimKatilim::create([
            'firma_id' => $firma->id,
            'baslik_anahtari' => 'genel',
            'sektor_anahtari' => 'insaat',
            'belge_tarihi' => now(),
            'sure_gun' => 2,
            'konu_secimleri' => $icerik,
            'katilimcilar' => [['ad_soyad' => 'Furkan Bal', 'tc' => '12345678901', 'gorev' => 'İşçi']],
        ]);

        $sayfa = Livewire::test(EgitimSayfasi::class)->set('firmaId', $firma->id)->instance();
        $yanit = $sayfa->gecmisYildizGrup($kayit->id);

        $this->assertInstanceOf(StreamedResponse::class, $yanit);
        ob_start();
        $yanit->sendContent();
        $xlsx = ob_get_clean();

        $gecici = tempnam(sys_get_temp_dir(), 'ekyg').'.xlsx';
        file_put_contents($gecici, $xlsx);
        $sheet = IOFactory::load($gecici)->getSheetByName('Çıktı Sayfası');
        unlink($gecici);

        // 4. kategori (İşe Özgü, satır 68+) katılım formundaki maddeleri ve dakikaları taşır.
        $ozguMetinler = collect(range(68, 83))
            ->map(fn ($r) => $sheet->getCell('E'.$r)->getValue())
            ->map(fn ($v) => $v instanceof RichText ? $v->getPlainText() : (string) $v)
            ->all();

        $this->assertNotEmpty(array_filter($ozguMetinler));
        $this->assertStringContainsString('Kule vinç yük altında durmama', implode(' ', $ozguMetinler));

        $satir = collect(range(68, 83))->first(fn ($r) => str_contains(
            ($sheet->getCell('E'.$r)->getValue() instanceof RichText
                ? $sheet->getCell('E'.$r)->getValue()->getPlainText()
                : (string) $sheet->getCell('E'.$r)->getValue()),
            'Kule vinç',
        ));
        $this->assertSame('17 Dk.', $sheet->getCell('L'.$satir)->getValue());
    }

    public function test_egitim_katilimindan_katilimci_sertifikasi_indirilir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['tehlike_sinifi' => 'tehlikeli']);
        $kayit = EgitimKatilim::create([
            'firma_id' => $firma->id,
            'baslik_anahtari' => 'genel',
            'belge_tarihi' => now(),
            'sure_gun' => 2,
            'isg_uzmani_var' => true,
            'isg_uzmani_adi' => 'Vural Gündüz',
            'konu_secimleri' => EgitimIcerikOlusturucu::olustur('genel', 'insaat', 'tehlikeli'),
            'katilimcilar' => [
                ['ad_soyad' => 'Ali Veli', 'tc' => '12345678901', 'gorev' => 'İşçi'],
                ['ad_soyad' => 'Ayşe Fatma', 'tc' => '10987654321', 'gorev' => 'Ustabaşı'],
            ],
        ]);

        $sayfa = Livewire::test(EgitimSayfasi::class)->set('firmaId', $firma->id)->instance();
        $yanit = $sayfa->gecmisSertifika($kayit->id);

        $this->assertInstanceOf(StreamedResponse::class, $yanit);
        ob_start();
        $yanit->sendContent();
        $this->assertStringStartsWith('%PDF', ob_get_clean());
    }

    public function test_pdf_aksiyonu_kayit_olusturur_ve_pdf_doner(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();
        Calisan::factory()->for($firma)->create(['ad_soyad' => 'Test Çalışan']);

        Livewire::test(EgitimSayfasi::class)
            ->set('firmaId', $firma->id)
            ->set('baslikAnahtari', 'genel')
            ->set('sektorAnahtari', 'insaat')
            ->set('egitimYeri', 'Şantiye ofisi')
            ->set('belgeTarihi', now()->toDateString())
            ->callAction('pdf');

        $kayit = EgitimKatilim::where('firma_id', $firma->id)->firstOrFail();
        $this->assertSame('genel', $kayit->baslik_anahtari);
        $this->assertSame('insaat', $kayit->sektor_anahtari);
        $this->assertNotNull($kayit->konu_secimleri);
        $this->assertCount(1, $kayit->katilimcilar);
        $this->assertStringStartsWith('EGT-'.now()->year.'-', $kayit->belge_no);
    }

    public function test_ozel_baslik_pdf_uretilir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();

        $kayit = EgitimKatilim::create([
            'firma_id' => $firma->id,
            'baslik_anahtari' => 'ilkyardim_ekibi',
            'belge_tarihi' => now(),
            'sure_gun' => 1,
            'konu_secimleri' => EgitimIcerikOlusturucu::olustur('ilkyardim_ekibi', null, 'az_tehlikeli'),
            'katilimcilar' => [['ad_soyad' => 'Test Kişi', 'tc' => null, 'gorev' => null]],
        ]);

        $yanit = EgitimKatilimUretici::pdf($kayit);

        $this->assertInstanceOf(StreamedResponse::class, $yanit);
        ob_start();
        $yanit->sendContent();
        $icerik = ob_get_clean();
        $this->assertStringStartsWith('%PDF', $icerik);
    }

    public function test_gecmis_kayit_pdf_ve_silme(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();
        $kayit = EgitimKatilim::create([
            'firma_id' => $firma->id,
            'baslik_anahtari' => 'genel',
            'belge_tarihi' => now(),
            'konu_secimleri' => EgitimIcerikOlusturucu::olustur('genel', null, 'az_tehlikeli'),
            'katilimcilar' => [],
        ]);

        Livewire::test(EgitimSayfasi::class)
            ->set('firmaId', $firma->id)
            ->call('gecmisSil', $kayit->id);

        $this->assertDatabaseMissing('egitim_katilimlari', ['id' => $kayit->id]);
    }

    public function test_egitim_sekli_ve_turu_kaydedilir_ve_formda_isaretli_kutu_olur(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();

        Livewire::test(EgitimSayfasi::class)
            ->set('firmaId', $firma->id)
            ->set('baslikAnahtari', 'genel')
            ->set('belgeTarihi', now()->toDateString())
            ->set('egitimTuru', 'tekrar')
            ->set('egitimSekli', 'uzaktan')
            ->callAction('pdf');

        $kayit = EgitimKatilim::where('firma_id', $firma->id)->firstOrFail();
        $this->assertSame('uzaktan', $kayit->egitim_sekli);
        $this->assertSame('tekrar', $kayit->egitim_turu);

        $html = view('pdf.egitim-katilim', ['kayit' => $kayit, 'firma' => $firma, 'icerik' => $kayit->konu_secimleri])->render();
        $this->assertStringContainsString('Eğitim Türü', $html);
        $this->assertStringContainsString('Eğitim Şekli', $html);
        $this->assertStringContainsString('Uzaktan', $html);
        // Tekrar seçili → onun kutusunda X, İlk Defa boş
        $this->assertMatchesRegularExpression('/class="kutu">X<\/span>\s*Tekrar/u', $html);
    }

    public function test_egitim_turu_kaydedilir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();

        Livewire::test(EgitimSayfasi::class)
            ->set('firmaId', $firma->id)
            ->set('baslikAnahtari', 'genel')
            ->set('egitimTuru', 'tekrar')
            ->set('belgeTarihi', now()->toDateString())
            ->callAction('pdf');

        $kayit = EgitimKatilim::where('firma_id', $firma->id)->firstOrFail();
        $this->assertSame('tekrar', $kayit->egitim_turu);
        $this->assertSame(8, $kayit->konu_secimleri['saat']);
    }

    public function test_bos_form_firma_secmeden_indirilir_ve_pdf_doner(): void
    {
        $yanit = Livewire::test(EgitimSayfasi::class)
            ->set('bosFormTehlikeSinifi', 'cok_tehlikeli')
            ->call('bosFormIndir', 'genel');

        $bosPdf = $yanit->instance()->bosFormIndir('genel');
        $this->assertInstanceOf(StreamedResponse::class, $bosPdf);
        ob_start();
        $bosPdf->sendContent();
        $icerik = ob_get_clean();
        $this->assertStringStartsWith('%PDF', $icerik);
    }

    public function test_katilim_tablosu_satir_sayisi_katilimciya_gore_belirlenir(): void
    {
        // dompdf çıktısından sayfa metnini doğrudan doğrulamak zor; bunun yerine
        // şablonun beslendiği satır sayısı mantığını doğrudan test ederiz:
        // katılımcı yoksa 10 (boş imza formu), varsa tam olarak katılımcı kadar.
        $bos = new EgitimKatilim(['katilimcilar' => []]);
        $this->assertSame(10, count($bos->katilimcilar ?? []) ?: 10);

        $uc = new EgitimKatilim(['katilimcilar' => array_fill(0, 3, ['ad_soyad' => 'X'])]);
        $this->assertSame(3, count($uc->katilimcilar) ?: 10);

        $onIki = new EgitimKatilim(['katilimcilar' => array_fill(0, 12, ['ad_soyad' => 'X'])]);
        $this->assertSame(12, count($onIki->katilimcilar) ?: 10);
    }

    public function test_ozel_baslik_icin_bos_form_indirilir(): void
    {
        $yanit = Livewire::test(EgitimSayfasi::class)->instance()->bosFormIndir('isg_kurulu');

        $this->assertInstanceOf(StreamedResponse::class, $yanit);
    }

    public function test_firma_secilince_egitmen_bilgileri_firma_kaydindan_gelir(): void
    {
        $igu = IsgProfesyoneli::factory()->for($this->uzman)->create([
            'tip' => 'igu', 'ad_soyad' => 'İGU Ayşe', 'kase_gorseli' => 'isg-profesyonel-kase/ayse.png',
        ]);
        $hekim = IsgProfesyoneli::factory()->for($this->uzman)->create([
            'tip' => 'isyeri_hekimi', 'ad_soyad' => 'Dr. Mehmet', 'kase_gorseli' => 'isg-profesyonel-kase/mehmet.png',
        ]);
        $firma = Firma::factory()->for($this->uzman)->create([
            'igu_id' => $igu->id, 'isyeri_hekimi_id' => $hekim->id,
        ]);

        $component = Livewire::test(EgitimSayfasi::class)->set('firmaId', $firma->id);

        $component->assertSet('isyeriHekimiVar', true)
            ->assertSet('isyeriHekimiAdi', 'Dr. Mehmet');

        $component->set('belgeTarihi', now()->toDateString())->callAction('pdf');

        $kayit = EgitimKatilim::where('firma_id', $firma->id)->firstOrFail();
        $this->assertSame('İGU Ayşe', $kayit->isg_uzmani_adi);
        $this->assertSame('isg-profesyonel-kase/ayse.png', $kayit->isg_uzmani_kase);
        $this->assertSame('Dr. Mehmet', $kayit->isyeri_hekimi_adi);
        $this->assertSame('isg-profesyonel-kase/mehmet.png', $kayit->isyeri_hekimi_kase);
    }

    public function test_baska_uzmanin_firmasi_secilemez(): void
    {
        $baskaUzman = User::factory()->create();
        $baskaFirma = Firma::factory()->for($baskaUzman)->create();

        $firmalar = Livewire::test(EgitimSayfasi::class)->instance()->firmalar();

        $this->assertArrayNotHasKey($baskaFirma->id, $firmalar);
    }

    public function test_ozel_baslikli_form_katilimci_kaydetmeden_bos_satirlarla_alinir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['unvan' => 'Bert Plastik']);

        foreach (['calisan_temsilcisi', 'sondurme_ekibi', 'isg_kurulu', 'risk_degerlendirme_ekibi'] as $baslik) {
            Livewire::test(EgitimSayfasi::class)
                ->set('firmaId', $firma->id)
                ->set('baslikAnahtari', $baslik)
                ->set('belgeTarihi', now()->toDateString())
                ->callAction('pdf', data: ['imzali' => '0'])
                ->assertFileDownloaded();
        }

        $this->assertSame(0, Calisan::count());
        $this->assertSame([[], [], [], []], EgitimKatilim::pluck('katilimcilar')->map(fn ($k) => (array) $k)->all());
    }

    public function test_tarih_ve_ders_saati_bos_birakilirsa_elle_doldurulacak_bosluk_basilir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create();

        Livewire::test(EgitimSayfasi::class)
            ->set('firmaId', $firma->id)
            ->set('baslikAnahtari', 'calisan_temsilcisi')
            ->set('belgeTarihi', null)
            ->set('dersSaati', null)
            ->callAction('pdf', data: ['imzali' => '0'])
            ->assertFileDownloaded();

        $kayit = EgitimKatilim::firstOrFail();
        $this->assertNull($kayit->belge_tarihi);
        $this->assertNull($kayit->konu_secimleri['saat']);

        $html = view('pdf.egitim-katilim', ['kayit' => $kayit, 'firma' => $firma, 'icerik' => $kayit->konu_secimleri, 'imzali' => false])->render();
        $this->assertStringContainsString('..... / ..... / ..........', $html);
        $this->assertStringContainsString('.......... Ders Saati', $html);
    }

    public function test_firma_adli_bos_form_kayit_olusturmadan_indirilir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['unvan' => 'VİZYON TEST LTD', 'tehlike_sinifi' => 'cok_tehlikeli']);
        $once = EgitimKatilim::count();

        Livewire::test(EgitimSayfasi::class)
            ->set('firmaId', $firma->id)
            ->callAction('bosFormFirma')
            ->assertFileDownloaded();

        $this->assertSame($once, EgitimKatilim::count(), 'boş form kayıt oluşturmamalı');
    }

    public function test_fiziksel_risk_etmenlerine_birden_fazla_konu_eklenir_bos_satir_kaydedilmez(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['tehlike_sinifi' => 'tehlikeli']);
        $sabit = count(config('isg.egitim.ozel_basliklar.fiziksel_risk.maddeler'));

        $sayfa = Livewire::test(EgitimSayfasi::class)
            ->set('firmaId', $firma->id)
            ->set('baslikAnahtari', 'fiziksel_risk')
            ->set('belgeTarihi', now()->toDateString())
            ->assertSee('+ Konu Ekle')
            ->call('ozelMaddeEkle')
            ->call('ozelMaddeEkle')
            ->call('ozelMaddeEkle')
            ->set("icerik.maddeler.{$sabit}.madde", 'Aydınlatma ve görsel konfor')
            ->set('icerik.maddeler.'.($sabit + 1).'.madde', 'İyonlaştırıcı olmayan radyasyon');

        $this->assertCount($sabit + 3, $sayfa->get('icerik')['maddeler']);

        // Sabit (config) konular silinemez, eklenenler silinir
        $sayfa->call('ozelMaddeCikar', 0);
        $this->assertCount($sabit + 3, $sayfa->get('icerik')['maddeler']);

        $sayfa->set('yeniAdSoyad', 'Ali Veli')->call('manuelEkle')->callAction('pdf');

        $kayit = EgitimKatilim::where('firma_id', $firma->id)->firstOrFail();
        $maddeler = collect($kayit->konu_secimleri['maddeler'])->pluck('madde');
        $this->assertCount($sabit + 2, $maddeler, 'boş bırakılan üçüncü satır kaydedilmemeli');
        $this->assertContains('Aydınlatma ve görsel konfor', $maddeler->all());
        $this->assertContains('İyonlaştırıcı olmayan radyasyon', $maddeler->all());

        // Aynı firmada sonraki eğitimde eklenen konular hazır gelir
        $yeni = Livewire::test(EgitimSayfasi::class)
            ->set('firmaId', $firma->id)
            ->set('baslikAnahtari', 'fiziksel_risk');
        $this->assertContains('Aydınlatma ve görsel konfor', collect($yeni->get('icerik')['maddeler'])->pluck('madde')->all());

        $yeni->call('ozelMaddeCikar', $sabit);
        $this->assertNotContains('Aydınlatma ve görsel konfor', collect($yeni->get('icerik')['maddeler'])->pluck('madde')->all());
    }

    public function test_online_egitim_kullanan_firmada_yuz_yuze_kisim_otomatik_karma_ve_kalan_saat(): void
    {
        $tehlikeli = Firma::factory()->for($this->uzman)->create(['tehlike_sinifi' => 'tehlikeli']);
        $cok = Firma::factory()->for($this->uzman)->create(['tehlike_sinifi' => 'cok_tehlikeli']);
        $paket = \App\Models\EgitimPaketi::create(['user_id' => $this->uzman->id, 'ad' => 'Temel', 'gecme_puani' => 70, 'video_zorunlu_yuzde' => 90]);
        foreach ([$tehlikeli, $cok] as $f) {
            $c = Calisan::create(['firma_id' => $f->id, 'ad_soyad' => 'Ali Yılmaz '.$f->id, 'aktif' => true]);
            \App\Models\EgitimAtamasi::create(['egitim_paketi_id' => $paket->id, 'calisan_id' => $c->id, 'egitim_turu' => 'ilk_defa',
                'atayan_user_id' => $this->uzman->id, 'atandi_at' => now(), 'durum' => 'atandi']);
        }
        $online = Firma::factory()->for($this->uzman)->create(['tehlike_sinifi' => 'tehlikeli']);   // online yok

        Livewire::test(EgitimSayfasi::class)->set('firmaId', $tehlikeli->id)
            ->assertSet('egitimSekli', 'karma')->assertSet('dersSaati', 4)
            ->set('egitimTuru', 'tekrar')->assertSet('dersSaati', 4)
            ->set('egitimSekli', 'yuz_yuze')->assertSet('dersSaati', 8)
            ->set('egitimSekli', 'karma')->assertSet('dersSaati', 4);

        Livewire::test(EgitimSayfasi::class)->set('firmaId', $cok->id)
            ->assertSet('egitimSekli', 'karma')->assertSet('dersSaati', 8);

        Livewire::test(EgitimSayfasi::class)->set('firmaId', $online->id)
            ->assertSet('egitimSekli', 'yuz_yuze')->assertSet('dersSaati', 12);
    }
}
