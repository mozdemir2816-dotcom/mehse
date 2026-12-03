<?php

namespace Tests\Feature;

use App\Filament\Pages\EgitimKatilim as EgitimSayfasi;
use App\Filament\Pages\Profilim;
use App\Filament\Pages\SertifikaOlustur as SertifikaSayfasi;
use App\Filament\Resources\Firmas\Pages\EditFirma;
use App\Filament\Resources\Firmas\RelationManagers\SertifikalarSekmesi;
use App\Models\Calisan;
use App\Models\EgitimKatilim;
use App\Models\Firma;
use App\Models\Sertifika;
use App\Models\User;
use App\Support\EgitimIcerikOlusturucu;
use App\Support\SertifikaUretici;
use App\Support\SertifikaYildizGrupUretici;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;
use ZipArchive;

class SertifikaPdfDagitimTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    private Firma $firma;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uzman = User::factory()->create();
        $this->actingAs($this->uzman);
        Filament::setCurrentPanel('admin');
        $this->firma = Firma::factory()->for($this->uzman)->create(['unvan' => 'Örnek Firma A.Ş.']);
    }

    public function test_yildiz_grup_pdf_tek_tek_isimle_ayri_pdf_zip_dondurur(): void
    {
        $s = Sertifika::create([
            'firma_id' => $this->firma->id,
            'tip' => 'isg',
            'tur' => 'ilk_defa',
            'sekil' => 'yuz_yuze',
            'egitim_tarihleri' => ['2026-09-01'],
            'sure_metni' => '16 Ders Saati',
            'katilimcilar' => [
                ['ad_soyad' => 'Ahmet Yılmaz', 'tc' => '11111111111', 'gorev' => 'Operatör'],
                ['ad_soyad' => 'Ayşe Kaya', 'tc' => '22222222222', 'gorev' => 'Teknisyen'],
                ['ad_soyad' => 'Ahmet Yılmaz', 'tc' => '33333333333', 'gorev' => 'Ustabaşı'],
            ],
            'konu_icerigi' => EgitimIcerikOlusturucu::olustur('genel', 'tekstil', 'az_tehlikeli'),
        ]);

        $yanit = SertifikaYildizGrupUretici::pdf($s, true, true);
        $this->assertNotNull($yanit);
        $this->assertSame('application/zip', $yanit->headers->get('Content-Type'));
        $this->assertStringContainsString('-pdf.zip', (string) $yanit->headers->get('content-disposition'));

        ob_start();
        $yanit->sendContent();
        $zipIcerik = ob_get_clean();
        $this->assertStringStartsWith('PK', $zipIcerik);

        $gecici = tempnam(sys_get_temp_dir(), 'ygp_test_').'.zip';
        file_put_contents($gecici, $zipIcerik);

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($gecici) === true);
        $this->assertSame(3, $zip->numFiles);

        $adlar = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $ad = $zip->getNameIndex($i);
            $adlar[] = $ad;
            $pdfIcerik = (string) $zip->getFromIndex($i);
            $this->assertStringStartsWith('%PDF', $pdfIcerik);
            // Her katılımcının kendi PDF'i: belge + eğitim konuları = 2 sayfa.
            $this->assertSame(2, preg_match_all('/\/Type\s*\/Page[^s]/', $pdfIcerik));
        }
        $zip->close();
        @unlink($gecici);

        $this->assertSame(['ahmet-yilmaz.pdf', 'ayse-kaya.pdf', 'ahmet-yilmaz-2.pdf'], $adlar);
    }

    public function test_sertifika_uretici_indir_tek_tek_ve_toplu_ayirir(): void
    {
        $tekli = Sertifika::create([
            'firma_id' => $this->firma->id,
            'tip' => 'isg',
            'katilimcilar' => [
                ['ad_soyad' => 'Zeynep Demir', 'tc' => '11111111111', 'gorev' => 'Mühendis'],
            ],
            'konu_icerigi' => ['tip' => 'genel', 'genel_konular' => [], 'saglik_konulari' => [], 'teknik_konular' => []],
        ]);

        // Tek katılımcıda tek tek seçilirse ZIP yerine doğrudan kişi adıyla PDF iner.
        $tekYanit = SertifikaUretici::indir($tekli, true, false, false, true);
        $this->assertStringContainsString('zeynep-demir.pdf', (string) $tekYanit->headers->get('content-disposition'));

        $coklu = Sertifika::create([
            'firma_id' => $this->firma->id,
            'tip' => 'isg',
            'katilimcilar' => [
                ['ad_soyad' => 'Ali Veli', 'tc' => '11111111111', 'gorev' => 'İşçi'],
                ['ad_soyad' => 'Fatma Çelik', 'tc' => '22222222222', 'gorev' => 'Teknisyen'],
            ],
            'konu_icerigi' => ['tip' => 'genel', 'genel_konular' => [], 'saglik_konulari' => [], 'teknik_konular' => []],
        ]);

        // Toplu: tek PDF
        $topluYanit = SertifikaUretici::indir($coklu, true, false, false, false);
        $this->assertStringEndsWith('.pdf', trim((string) $topluYanit->headers->get('content-disposition'), '"'));

        // Tek tek: kişi adlarıyla ayrılmış PDF'lerden oluşan ZIP
        $zipYanit = SertifikaUretici::indir($coklu, true, false, false, true);
        $zipYolu = $zipYanit->getFile()->getPathname();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($zipYolu) === true);
        $this->assertSame(['ali-veli.pdf', 'fatma-celik.pdf'], [$zip->getNameIndex(0), $zip->getNameIndex(1)]);
        $zip->close();
        @unlink($zipYolu);
    }

    public function test_sertifika_olustur_ekraninda_toplu_ve_tek_tek_pdf_secimi_calisir(): void
    {
        Calisan::factory()->for($this->firma)->create(['ad_soyad' => 'Mehmet Arslan']);
        Calisan::factory()->for($this->firma)->create(['ad_soyad' => 'Elif Şahin']);

        Livewire::test(SertifikaSayfasi::class)
            ->set('firmaId', $this->firma->id)
            ->set('tip', 'isg')
            ->callAction('pdf', data: ['pdf_dagitim' => 'tek_tek', 'imzali' => '1', 'sayfa_duzeni' => 'tek'])
            ->assertHasNoActionErrors()
            ->assertFileDownloaded('sertifikalar-isg-sertifikasi-ornek-firma-as.zip');

        Livewire::test(SertifikaSayfasi::class)
            ->set('firmaId', $this->firma->id)
            ->set('tip', 'isg')
            ->callAction('topluPdf', data: ['pdf_dagitim' => 'tek_tek', 'imzali' => '1'])
            ->assertHasNoActionErrors()
            ->assertFileDownloaded('sertifika-yildiz-grup-ornek-firma-as-pdf.zip');

        Livewire::test(SertifikaSayfasi::class)
            ->set('firmaId', $this->firma->id)
            ->set('tip', 'isg')
            ->callAction('yildizGrup', data: ['bicim' => 'pdf', 'pdf_dagitim' => 'tek_tek', 'imzali' => '1'])
            ->assertHasNoActionErrors()
            ->assertFileDownloaded('sertifika-yildiz-grup-ornek-firma-as-pdf.zip');

        $kayit = Sertifika::where('firma_id', $this->firma->id)->firstOrFail();

        Livewire::test(SertifikaSayfasi::class)
            ->set('firmaId', $this->firma->id)
            ->callAction('gecmisPdf', data: ['pdf_dagitim' => 'tek_tek', 'imzali' => '1'], arguments: ['id' => $kayit->id])
            ->assertHasNoActionErrors()
            ->assertFileDownloaded('sertifikalar-isg-sertifikasi-ornek-firma-as.zip');

        Livewire::test(SertifikaSayfasi::class)
            ->set('firmaId', $this->firma->id)
            ->callAction('gecmisYildizGrup', data: ['bicim' => 'pdf', 'pdf_dagitim' => 'tek_tek', 'imzali' => '1'], arguments: ['id' => $kayit->id])
            ->assertHasNoActionErrors()
            ->assertFileDownloaded('sertifika-yildiz-grup-ornek-firma-as-pdf.zip');
    }

    public function test_egitim_katilim_ekraninda_sertifika_toplu_ve_tek_tek_secimi_calisir(): void
    {
        $kayit = EgitimKatilim::create([
            'firma_id' => $this->firma->id,
            'baslik_anahtari' => 'genel',
            'sektor_anahtari' => 'insaat',
            'belge_tarihi' => now(),
            'sure_gun' => 1,
            'konu_secimleri' => EgitimIcerikOlusturucu::olustur('genel', 'insaat', 'tehlikeli'),
            'katilimcilar' => [
                ['ad_soyad' => 'Ali Kaya', 'tc' => '11111111111', 'gorev' => 'İşçi'],
                ['ad_soyad' => 'Veli Demir', 'tc' => '22222222222', 'gorev' => 'Usta'],
            ],
        ]);

        // Menüden Katılımcı Sertifikaları — Tek Tek
        Livewire::test(EgitimSayfasi::class)
            ->set('firmaId', $this->firma->id)
            ->set('manuelKatilimcilar', [
                ['ad_soyad' => 'Ali Kaya', 'tc' => null, 'gorev' => 'İşçi'],
                ['ad_soyad' => 'Veli Demir', 'tc' => null, 'gorev' => 'Usta'],
            ])
            ->callAction('sertifika', data: ['pdf_dagitim' => 'tek_tek', 'imzali' => '1', 'egitim_gun_1' => now()->toDateString()])
            ->assertHasNoActionErrors()
            ->assertFileDownloaded('sertifikalar-isg-sertifikasi-ornek-firma-as.zip');

        // Menüden Yıldız Grup PDF — Tek Tek
        Livewire::test(EgitimSayfasi::class)
            ->set('firmaId', $this->firma->id)
            ->set('manuelKatilimcilar', [
                ['ad_soyad' => 'Ali Kaya', 'tc' => null, 'gorev' => 'İşçi'],
                ['ad_soyad' => 'Veli Demir', 'tc' => null, 'gorev' => 'Usta'],
            ])
            ->callAction('yildizGrupSertifika', data: ['bicim' => 'pdf', 'pdf_dagitim' => 'tek_tek', 'imzali' => '1', 'egitim_gun_1' => now()->toDateString()])
            ->assertHasNoActionErrors()
            ->assertFileDownloaded('sertifika-yildiz-grup-ornek-firma-as-pdf.zip');

        // Geçmiş kayıttan Sertifika — Tek Tek
        Livewire::test(EgitimSayfasi::class)
            ->set('firmaId', $this->firma->id)
            ->callAction('gecmisSertifika', data: ['pdf_dagitim' => 'tek_tek', 'imzali' => '1'], arguments: ['id' => $kayit->id])
            ->assertHasNoActionErrors()
            ->assertFileDownloaded('sertifikalar-isg-sertifikasi-ornek-firma-as.zip');

        // Geçmiş kayıttan Yıldız Grup PDF — Tek Tek
        Livewire::test(EgitimSayfasi::class)
            ->set('firmaId', $this->firma->id)
            ->callAction('gecmisYildizGrup', data: ['bicim' => 'pdf', 'pdf_dagitim' => 'tek_tek', 'imzali' => '1'], arguments: ['id' => $kayit->id])
            ->assertHasNoActionErrors()
            ->assertFileDownloaded('sertifika-yildiz-grup-ornek-firma-as-pdf.zip');
    }

    public function test_firma_sertifikalar_sekmesi_ve_profilim_raporlar_tek_tek_indirir(): void
    {
        $sertifika = Sertifika::create([
            'firma_id' => $this->firma->id,
            'tip' => 'isg',
            'katilimcilar' => [
                ['ad_soyad' => 'Can Öz', 'tc' => '11111111111', 'gorev' => 'Operatör'],
                ['ad_soyad' => 'Deniz Ak', 'tc' => '22222222222', 'gorev' => 'Teknisyen'],
            ],
            'konu_icerigi' => EgitimIcerikOlusturucu::olustur('genel', null, 'az_tehlikeli'),
        ]);

        Livewire::test(SertifikalarSekmesi::class, ['ownerRecord' => $this->firma, 'pageClass' => EditFirma::class])
            ->callTableAction('pdf', $sertifika, data: ['pdf_dagitim' => 'tek_tek', 'imzali' => '1'])
            ->assertHasNoTableActionErrors()
            ->assertFileDownloaded('sertifikalar-isg-sertifikasi-ornek-firma-as.zip');

        Livewire::test(Profilim::class)
            ->callAction('raporIndir', data: ['pdf_dagitim' => 'tek_tek', 'imzali' => '1'], arguments: ['model' => Sertifika::class, 'id' => $sertifika->id, 'format' => 'birincil'])
            ->assertHasNoActionErrors()
            ->assertFileDownloaded('sertifikalar-isg-sertifikasi-ornek-firma-as.zip');

        Livewire::test(Profilim::class)
            ->callAction('raporIndir', data: ['bicim' => 'pdf', 'pdf_dagitim' => 'tek_tek', 'imzali' => '1'], arguments: ['model' => Sertifika::class, 'id' => $sertifika->id, 'format' => 'ikincil'])
            ->assertHasNoActionErrors()
            ->assertFileDownloaded('sertifika-yildiz-grup-ornek-firma-as-pdf.zip');
    }
}
