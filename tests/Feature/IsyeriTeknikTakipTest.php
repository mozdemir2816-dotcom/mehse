<?php

namespace Tests\Feature;

use App\Filament\Isyeri\Pages\IsyeriTeknikTakip;
use App\Models\Firma;
use App\Models\IsEkipmani;
use App\Models\IsyeriHesabi;
use App\Models\KimyasalUrun;
use App\Models\OrtamOlcumu;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * İşveren Portalı (/isyeri/teknik-takip):
 *  - Ekipman Periyodik Kontrolleri + Pasaport PDF
 *  - Ortam Ölçümleri + Çizelge PDF + Akredite Lab PDF (local disk)
 *  - Kimyasallar / MSDS + Envanter PDF + SDS İndirme
 *  - Sıkı multi-tenant izolasyonu ve rol güvenliği.
 */
class IsyeriTeknikTakipTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    private Firma $firmaA;

    private Firma $firmaB;

    private IsyeriHesabi $hesapA;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uzman = User::factory()->create();
        $this->firmaA = Firma::factory()->for($this->uzman)->create(['unvan' => 'Alfa Metal A.Ş.']);
        $this->firmaB = Firma::factory()->for($this->uzman)->create(['unvan' => 'Beta Kimya Ltd.']);
        $this->hesapA = IsyeriHesabi::firmaIcin($this->firmaA);
    }

    public function test_isveren_sadece_kendi_firmasinin_ekipman_ortam_ve_kimyasallarini_gorur(): void
    {
        $ekipmanA = IsEkipmani::create([
            'firma_id' => $this->firmaA->id,
            'kategori' => 'kaldirma_iletme',
            'tip' => 'forklift',
            'ekipman_adi' => 'Alfa Forklift 3T',
            'son_muayene_tarihi' => now()->subMonths(13)->toDateString(),
            'muayene_periyodu_ay' => 12,
            'sonuc' => 'uygun',
            'aktif' => true,
        ]);
        IsEkipmani::create([
            'firma_id' => $this->firmaB->id,
            'kategori' => 'kaldirma_iletme',
            'tip' => 'forklift',
            'ekipman_adi' => 'Beta Gizli Vinç',
            'aktif' => true,
        ]);

        OrtamOlcumu::create([
            'firma_id' => $this->firmaA->id,
            'olcumler' => [[
                'parametre' => 'Gürültü Ölçümü (Alfa)',
                'bolge' => 'Pres Atölyesi',
                'olcum_tarihi' => now()->subMonth()->toDateString(),
                'olculen_deger' => '91',
                'sinir_deger' => '87',
                'birim' => 'dB(A)',
                'sonuc' => 'asim',
            ]],
        ]);
        OrtamOlcumu::create([
            'firma_id' => $this->firmaB->id,
            'olcumler' => [[
                'parametre' => 'Beta Gizli Ölçüm',
                'bolge' => 'Laboratuvar',
                'sonuc' => 'uygun',
            ]],
        ]);

        KimyasalUrun::create([
            'firma_id' => $this->firmaA->id,
            'urun_adi' => 'Alfa Tiner 400',
            'cas_no' => '108-88-3',
            'aktif' => true,
        ]);
        KimyasalUrun::create([
            'firma_id' => $this->firmaB->id,
            'urun_adi' => 'Beta Gizli Asit',
            'aktif' => true,
        ]);

        Filament::setCurrentPanel(Filament::getPanel('isyeri'));
        $this->actingAs($this->hesapA, 'isyeri');

        Livewire::test(IsyeriTeknikTakip::class)
            ->assertSee('Alfa Forklift 3T')
            ->assertSee('Gürültü Ölçümü (Alfa)')
            ->assertSee('Alfa Tiner 400')
            ->assertDontSee('Beta Gizli Vinç')
            ->assertDontSee('Beta Gizli Ölçüm')
            ->assertDontSee('Beta Gizli Asit');

        // Rozet: 1 süresi dolmuş ekipman + 1 sınır aşımı ortam ölçümü = 2
        $this->assertSame('2', IsyeriTeknikTakip::getNavigationBadge());
        $this->assertNotNull($ekipmanA->id);
    }

    public function test_isveren_kendi_pdf_lab_ve_sds_dosyalarini_indirebilir_baska_firmaya_erisemez(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $ekipmanA = IsEkipmani::create([
            'firma_id' => $this->firmaA->id,
            'kategori' => 'kaldirma_iletme',
            'tip' => 'forklift',
            'ekipman_adi' => 'Alfa Forklift',
            'aktif' => true,
        ]);
        $ekipmanB = IsEkipmani::create([
            'firma_id' => $this->firmaB->id,
            'kategori' => 'kaldirma_iletme',
            'tip' => 'forklift',
            'ekipman_adi' => 'Beta Forklift',
            'aktif' => true,
        ]);

        $labYol = 'ortam-raporlari/alfa-gurultu.pdf';
        Storage::disk('local')->put($labYol, '%PDF-1.4 fake-lab');
        OrtamOlcumu::create([
            'firma_id' => $this->firmaA->id,
            'olcumler' => [[
                'parametre' => 'Gürültü',
                'bolge' => 'Atölye',
                'olcum_tarihi' => '2026-04-01',
                'sonuc' => 'uygun',
                'rapor_dosyasi' => $labYol,
            ]],
        ]);

        $sdsA = 'sds/alfa-tiner.pdf';
        $sdsB = 'sds/beta-asit.pdf';
        Storage::disk('public')->put($sdsA, '%PDF-1.4 alfa-sds');
        Storage::disk('public')->put($sdsB, '%PDF-1.4 beta-sds');

        $kimA = KimyasalUrun::create([
            'firma_id' => $this->firmaA->id,
            'urun_adi' => 'Alfa Tiner',
            'sds_dosya_yolu' => $sdsA,
            'aktif' => true,
        ]);
        $kimB = KimyasalUrun::create([
            'firma_id' => $this->firmaB->id,
            'urun_adi' => 'Beta Asit',
            'sds_dosya_yolu' => $sdsB,
            'aktif' => true,
        ]);

        Filament::setCurrentPanel(Filament::getPanel('isyeri'));
        $this->actingAs($this->hesapA, 'isyeri');

        $sayfa = Livewire::test(IsyeriTeknikTakip::class);

        // Kendi belgelerini indirebilir
        $sayfa->call('ekipmanPasaportIndir', $ekipmanA->id)->assertFileDownloaded();
        $sayfa->call('ortamOlcumPdfIndir')->assertFileDownloaded();
        $sayfa->call('ortamLabRaporuIndir', 0)->assertFileDownloaded('lab-raporu-gurultu.pdf');
        $sayfa->call('kimyasalEnvanterPdfIndir')->assertFileDownloaded();
        $sayfa->call('sdsIndir', $kimA->id)->assertFileDownloaded('gbf-sds-alfa-tiner.pdf');

        // Başka firmanın ekipman pasaportu veya SDS'ini indiremez (IDOR koruması)
        $this->assertNull($sayfa->instance()->ekipmanPasaportIndir($ekipmanB->id));
        $this->assertNull($sayfa->instance()->sdsIndir($kimB->id));
    }

    public function test_isg_uzmani_isyeri_teknik_takip_rotasina_giremez(): void
    {
        $this->actingAs($this->uzman, 'web')
            ->get('/isyeri/teknik-takip')
            ->assertStatus(403);
    }
}
