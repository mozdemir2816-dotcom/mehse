<?php

namespace Tests\Feature;

use App\Filament\Isyeri\Pages\IsyeriDofler;
use App\Filament\Pages\HizliSahaBulgusu;
use App\Models\DofRaporu;
use App\Models\Firma;
use App\Models\IsyeriHesabi;
use App\Models\SahaBulgusu;
use App\Models\TespitOneriDefteri;
use App\Models\User;
use App\Support\TopluTespitDofUretici;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class TopluTespitDofPdfTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    private Firma $firma;

    private Firma $digerFirma;

    private IsyeriHesabi $isyeriHesap;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        $this->uzman = User::factory()->create([
            'name' => 'Mehmet Özdemir',
            'sertifika_no' => 'IGU-A-98765',
        ]);

        $this->firma = Firma::factory()->for($this->uzman)->create([
            'unvan' => 'Anadolu Çelik Sanayi A.Ş.',
            'tehlike_sinifi' => 'cok_tehlikeli',
            'isveren_ad' => 'Ali Yılmaz',
            'aktif' => true,
        ]);

        $this->digerFirma = Firma::factory()->for($this->uzman)->create([
            'unvan' => 'Diğer Firma Ltd.',
            'aktif' => true,
        ]);

        $this->isyeriHesap = IsyeriHesabi::firmaIcin($this->firma);
    }

    public function test_toplu_tespit_ve_dof_pdf_tum_bolumleri_fotograflari_ve_mukerrer_engelleme_ile_uretir(): void
    {
        $fotoYolu = UploadedFile::fake()->image('pano-kanit.jpg', 320, 240)->store('dof-foto', 'public');
        $kapanisFoto = UploadedFile::fake()->image('kapanis-kanit.jpg', 320, 240)->store('dof-foto', 'public');

        // 1) Bağımsız saha bulgusu + DÖF'e zaten bağlı saha bulgusu (mükerrer olmamalı)
        $bagliBulgu = SahaBulgusu::create([
            'firma_id' => $this->firma->id,
            'bolum' => 'Elektrik Odası',
            'uygunsuzluk' => 'Pano önünde yalıtkan paspas eksikliği.',
            'oncelik' => 'kritik',
            'durum' => 'acik',
        ]);
        $bagimsizBulgu = SahaBulgusu::create([
            'firma_id' => $this->firma->id,
            'bolum' => 'Depo Rampası',
            'uygunsuzluk' => 'Yükleme rampası kenar korkuluğu hasarlı.',
            'duzeltici_oneri' => 'Korkuluk kaynağı yenilenmeli.',
            'oncelik' => 'yuksek',
            'durum' => 'acik',
        ]);

        // 2) Tespit ve Öneri Defteri kaydı
        TespitOneriDefteri::create([
            'firma_id' => $this->firma->id,
            'maddeler' => [[
                'tarih' => now()->toDateString(),
                'tespit' => 'Yüksekte çalışmalarda tam vücut emniyet kemeri kullanılmadığı gözlemlenmiştir.',
                'oneri' => 'Yaşam hattı kurulmalı ve KKD zimmetlenmelidir.',
                'dayanak' => '6331 Sayılı Kanun m.4',
                'oncelik' => 'yuksek',
                'foto_yolu' => null,
            ]],
        ]);

        // 3) DÖF Raporu (1 açık geciken + 1 kapatılan arşiv)
        DofRaporu::create([
            'firma_id' => $this->firma->id,
            'alan_bolge' => 'Elektrik Odası',
            'rapor_tarihi' => now()->subDays(10)->toDateString(),
            'maddeler' => [
                [
                    'bulgu_id' => $bagliBulgu->id,
                    'tespit' => 'Pano önünde yalıtkan paspas eksikliği.',
                    'oncelik' => 'kritik',
                    'oneri' => 'TSE belgeli yalıtkan paspas serilmelidir.',
                    'sorumlu' => 'Bakım Şefi',
                    'termin' => now()->subDays(2)->toDateString(),
                    'durum' => 'acik',
                    'foto_yolu' => $fotoYolu,
                ],
                [
                    'tespit' => 'Acil çıkış kapısı önündeki paletler kaldırılmalıdır.',
                    'oncelik' => 'orta',
                    'oneri' => 'Kaçış yolu boş bırakıldı.',
                    'sorumlu' => 'Depo Sorumlusu',
                    'termin' => now()->subDays(5)->toDateString(),
                    'durum' => 'tamamlandi',
                    'kapatma_tarihi' => now()->subDays(4)->toDateString(),
                    'kapatma_foto' => $kapanisFoto,
                    'kapatma_notu' => 'Paletler depoya alındı.',
                ],
            ],
        ]);

        $veri = TopluTespitDofUretici::veriHazirla($this->firma);

        $this->assertSame(1, $veri['ozet']['toplam_tespit']);
        $this->assertSame(2, $veri['ozet']['toplam_dof']);
        $this->assertSame(1, $veri['ozet']['acik_dof']);
        $this->assertSame(1, $veri['ozet']['kapali_dof']);
        $this->assertSame(1, $veri['ozet']['geciken_dof']);
        // Bağlı bulgu tekrarlanmaz; yalnızca 1 bağımsız bulgu eklenir
        $this->assertSame(1, $veri['ozet']['bagimsiz_bulgu']);
        $this->assertCount(2, $veri['fotograflar']);

        $html = view('pdf.toplu-tespit-dof-raporu', $veri)->render();
        $this->assertStringContainsString('TOPLU İSG TESPİT, ÖNERİ VE DÖF İLETİM RAPORU', $html);
        $this->assertStringContainsString('Anadolu Çelik Sanayi A.Ş.', $html);
        $this->assertStringContainsString('1. TESPİT VE ÖNERİ DEFTERİ KAYITLARI', $html);
        $this->assertStringContainsString('2. DÜZELTİCİ VE ÖNLEYİCİ FAALİYET (DÖF) KAYITLARI', $html);
        $this->assertStringContainsString('3. DİĞER SAHA GÖZLEM BULGULARI', $html);
        $this->assertStringContainsString('Yükleme rampası kenar korkuluğu hasarlı', $html);
        $this->assertStringContainsString('GECİKTİ', $html);
        $this->assertStringContainsString('FOTOĞRAF KANITLARI', $html);

        // Gerçek DomPDF motoru geçerli PDF baytları üretir
        $pdfBayt = TopluTespitDofUretici::pdfIcerigi($this->firma);
        $this->assertStringStartsWith('%PDF-', $pdfBayt);
        $this->assertGreaterThan(5000, strlen($pdfBayt));

        // Yalnızca açık kayıtlar filtresi kapatılmış maddeyi hariç tutar
        $sadeceAcik = TopluTespitDofUretici::veriHazirla($this->firma, ['durum' => 'acik', 'fotograflari_dahil_et' => false]);
        $this->assertSame(1, $sadeceAcik['ozet']['toplam_dof']);
        $this->assertSame(0, $sadeceAcik['ozet']['kapali_dof']);
        $this->assertCount(0, $sadeceAcik['fotograflar']);
    }

    public function test_toplu_pdf_rotasi_ve_ekran_aksiyonlari_idor_korumalidir(): void
    {
        DofRaporu::create([
            'firma_id' => $this->firma->id,
            'rapor_tarihi' => now()->toDateString(),
            'maddeler' => [['tespit' => 'Test tespiti', 'oncelik' => 'yuksek', 'durum' => 'acik']],
        ]);

        // 1) Firma sahibi uzman indirebilir (200 OK, PDF)
        $this->actingAs($this->uzman, 'web');
        $yanit = $this->get(route('mehse.firma.toplu-tespit-dof.pdf', $this->firma))->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $yanit->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF-', $yanit->streamedContent());

        // Header action Saha sayfasında çalışır
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(HizliSahaBulgusu::class)
            ->set('firmaId', $this->firma->id)
            ->assertActionExists('topluTespitDofPdf');

        // 2) Atanmamış kısıtlı uzman → 403 Forbidden
        $yetkisiz = User::factory()->kisitli()->create();
        $this->actingAs($yetkisiz, 'web');
        $this->get(route('mehse.firma.toplu-tespit-dof.pdf', $this->firma))->assertForbidden();

        // 3) Kendi işvereni indirebilir (200 OK), başka firmanınkini indiremez (403 Forbidden)
        auth('web')->logout();
        $this->actingAs($this->isyeriHesap, 'isyeri');
        $this->get(route('mehse.firma.toplu-tespit-dof.pdf', $this->firma))->assertOk();
        $this->get(route('mehse.firma.toplu-tespit-dof.pdf', $this->digerFirma))->assertForbidden();

        // İşveren DÖF sayfasında topluPdfIndir çalışır
        Filament::setCurrentPanel(Filament::getPanel('isyeri'));
        Livewire::test(IsyeriDofler::class)
            ->call('topluPdfIndir')
            ->assertFileDownloaded();
    }
}
