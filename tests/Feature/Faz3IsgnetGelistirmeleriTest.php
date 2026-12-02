<?php

namespace Tests\Feature;

use App\Filament\Pages\DofOlustur;
use App\Filament\Pages\IsKazasiRaporu as IsKazasiSayfasi;
use App\Filament\Pages\MadenIsg;
use App\Filament\Pages\MeslekHastaligiBildirimi;
use App\Filament\Pages\SaglikGozetimi;
use App\Models\DofRaporu;
use App\Models\Firma;
use App\Models\IsKazasiRaporu;
use App\Models\MadenSgDokumani;
use App\Models\User;
use App\Support\DofRaporuUretici;
use App\Support\GuvenliFoto;
use App\Support\IsKazasiRaporuUretici;
use App\Support\MadenSgdUretici;
use App\Support\SayfaAileleri;
use App\Support\SayfaRehberi;
use App\Support\TibbiKatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;
use ZipArchive;

class Faz3IsgnetGelistirmeleriTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uzman = User::factory()->create();
        $this->actingAs($this->uzman);
    }

    private function streamIcerigi(StreamedResponse $yanit): string
    {
        ob_start();
        $yanit->sendContent();

        return (string) ob_get_clean();
    }

    private function docxDogrula(string $icerik): void
    {
        $this->assertStringStartsWith('PK', $icerik);
        $tmp = tempnam(sys_get_temp_dir(), 'mehse-f3-docx').'.docx';
        file_put_contents($tmp, $icerik);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($tmp) === true);
        $this->assertNotFalse($zip->locateName('word/document.xml'));
        $zip->close();
        @unlink($tmp);
    }

    /*
    |--------------------------------------------------------------------------
    | Faz 3.1 — Maden İşyerleri SGD, 7 Yönerge & ÖFK Zimmeti
    |--------------------------------------------------------------------------
    */

    public function test_maden_sgd_crud_revizyon_7_yonerge_ofk_pdf_ve_word(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['unvan' => 'Zonguldak Kömür İşletmesi A.Ş.']);

        $component = Livewire::test(MadenIsg::class)
            ->assertOk()
            ->set('firmaId', $firma->id)
            ->set('ocakTuru', 'yeralti_komur')
            ->call('sablonDoldur')
            ->set('ruhsatNo', 'IR-2026-441')
            ->set('daimiNezaretci', 'Maden Müh. Kemal Arslan')
            ->set('ofkEnvanter', [
                ['seri_no' => 'OFK-001', 'marka_model' => 'Dräger Oxy 3000', 'lot_no' => 'L2026', 'uretim_tarihi' => '2025-01-01', 'skt' => now()->addYears(3)->toDateString(), 'calisan' => 'Ali Yılmaz', 'durum' => 'Aktif'],
                ['seri_no' => 'OFK-002', 'marka_model' => 'Dräger Oxy 3000', 'lot_no' => 'L2020', 'uretim_tarihi' => '2020-01-01', 'skt' => now()->subDays(10)->toDateString(), 'calisan' => 'Veli Kaya', 'durum' => 'Değişim'],
            ])
            ->callAction('kaydet');

        $doc = MadenSgDokumani::where('firma_id', $firma->id)->firstOrFail();
        $this->assertStringStartsWith('SGD-'.now()->year.'-', $doc->belge_no);
        $this->assertSame('00', $doc->revizyon_no);
        $this->assertCount(7, $doc->yonergeler);
        $this->assertTrue($doc->yeraltiMi());

        $ozet = MadenSgdUretici::ofkOzeti($doc->ofk_envanter);
        $this->assertSame(2, $ozet['toplam']);
        $this->assertSame(1, $ozet['gecerli']);
        $this->assertSame(1, $ozet['dolmus']);

        // Revizyon 00 -> 01
        $component->callAction('yeniRevizyon');
        $this->assertSame('arsiv', $doc->fresh()->durum);
        $yeni = MadenSgDokumani::where('firma_id', $firma->id)->latest('id')->firstOrFail();
        $this->assertSame('01', $yeni->revizyon_no);

        // 3 PDF + 1 Word
        $this->assertStringStartsWith('%PDF', $this->streamIcerigi(MadenSgdUretici::sgdPdf($yeni)));
        $this->assertStringStartsWith('%PDF', $this->streamIcerigi(MadenSgdUretici::yonergelerPdf($yeni)));
        $this->assertStringStartsWith('%PDF', $this->streamIcerigi(MadenSgdUretici::ofkZimmetPdf($yeni)));
        $this->docxDogrula($this->streamIcerigi(MadenSgdUretici::sgdWord($yeni)));

        // Navigasyon & Rehber & Kurulum Komutu
        $riskSiniflar = collect(SayfaAileleri::aileler()['risk'])->pluck(0)->all();
        $this->assertContains(MadenIsg::class, $riskSiniflar);
        $this->assertArrayHasKey(MadenIsg::class, SayfaRehberi::harita());
        $this->artisan('kurulum:faz3-guncelleme')->assertExitCode(0);
    }

    /*
    |--------------------------------------------------------------------------
    | Faz 3.2 — ICD-10 Tanı & İSG Revir / İlaç Kataloğu
    |--------------------------------------------------------------------------
    */

    public function test_icd10_ve_ilac_katalogu_arama_ve_sayfa_entegrasyonu(): void
    {
        $this->assertGreaterThanOrEqual(90, count(TibbiKatalog::icd10()));
        $this->assertGreaterThanOrEqual(50, count(TibbiKatalog::ilaclar()));

        $silikozis = TibbiKatalog::icd10Ara('silikozis');
        $this->assertNotEmpty($silikozis);
        $this->assertSame('J62.8', $silikozis[0]['kod']);

        $adrenalin = TibbiKatalog::ilacAra('adrenalin');
        $this->assertNotEmpty($adrenalin);

        $firma = Firma::factory()->for($this->uzman)->create();

        $sg = Livewire::test(SaglikGozetimi::class)
            ->set('firmaId', $firma->id)
            ->set('sekme', 'revir')
            ->set('icdArama', 'H83.3')
            ->call('icdSec', 'H83.3', 'Gürültüye Bağlı İşitme Kaybı');
        $this->assertSame('[H83.3] Gürültüye Bağlı İşitme Kaybı', $sg->get('revirTani'));

        $sg->set('sekme', 'ecza')
            ->set('ilacArama', 'batikon')
            ->call('ilacSec', 'Povidon İyot %10 Solüsyon (Batikon)', 'antiseptik', 'Şişe');
        $this->assertSame('Povidon İyot %10 Solüsyon (Batikon)', $sg->get('eczaAd'));
        $this->assertSame('antiseptik', $sg->get('eczaKategori'));

        $mh = Livewire::test(MeslekHastaligiBildirimi::class)
            ->set('firmaId', $firma->id)
            ->set('icdArama', 'J62.8')
            ->call('icdSec', 'J62.8', 'Silikozis');
        $this->assertSame('[J62.8] Silikozis', $mh->get('meslekHastaligiTanisi'));
    }

    /*
    |--------------------------------------------------------------------------
    | Faz 3.3 — DÖF Word, İş Kazası Word & Fotoğraf SHA-256 Tekilleştirme
    |--------------------------------------------------------------------------
    */

    public function test_dof_ve_is_kazasi_word_ciktilari_uretilir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['unvan' => 'Ege Üretim A.Ş.']);

        $dof = DofRaporu::create([
            'firma_id' => $firma->id,
            'rapor_tarihi' => now()->toDateString(),
            'maddeler' => [
                ['bolum' => 'Kaynak', 'tespit' => 'Topraklama kablosu hasarlı', 'oneri' => 'Kablo yenilenecek', 'sorumlu' => 'Bakım', 'termin' => now()->addDays(7)->toDateString(), 'oncelik' => 'Yüksek', 'durum' => 'Açık'],
            ],
        ]);
        $this->docxDogrula($this->streamIcerigi(DofRaporuUretici::word($dof)));

        $kaza = IsKazasiRaporu::create([
            'firma_id' => $firma->id,
            'kazazede_ad_soyad' => 'Murat Öz',
            'kaza_tarihi' => now()->toDateString(),
            'kaza_yeri' => 'Depo',
            'kaza_tanimi' => 'Forklift palet çarpması',
            'bes_neden' => ['Çarpma oldu', 'Yaya yolu çizgisizdi', '', '', 'Trafik planı yok'],
            'dof_maddeleri' => [['tip' => 'teknik', 'sorumlu' => 'Depo Şefi', 'aciklama' => 'Yaya yolu boyanacak', 'hedef_tarih' => now()->addDays(10)->toDateString(), 'durum' => 'acik']],
        ]);
        $this->docxDogrula($this->streamIcerigi(IsKazasiRaporuUretici::word($kaza)));

        Livewire::test(DofOlustur::class)
            ->set('firmaId', $firma->id)
            ->call('gecmisWord', $dof->id);

        Livewire::test(IsKazasiSayfasi::class)
            ->set('firmaId', $firma->id)
            ->set('kazazedeAdSoyad', 'Murat Öz')
            ->set('kazaTanimi', 'Palet çarpması')
            ->callAction('raporWord');
    }

    public function test_guvenli_foto_sha256_tekillestirme_yapar(): void
    {
        Storage::fake('public');

        $f1 = UploadedFile::fake()->image('saha-1.jpg', 120, 120);
        $f2 = UploadedFile::fake()->createWithContent('saha-kopya.jpg', (string) file_get_contents($f1->getRealPath()));

        $yol1 = GuvenliFoto::yukle($f1, 'saha-foto');
        $yol2 = GuvenliFoto::yukle($f2, 'saha-foto');

        $this->assertNotNull($yol1);
        $this->assertSame($yol1, $yol2, 'Aynı içerikli ikinci fotoğraf diskte mükerrer kopyalanmamalı');
        $this->assertStringContainsString('sha256-', $yol1);
        Storage::disk('public')->assertExists($yol1);

        $ozet = GuvenliFoto::sha256($yol1);
        $this->assertNotNull($ozet);
        $this->assertSame(64, strlen($ozet));
    }
}
