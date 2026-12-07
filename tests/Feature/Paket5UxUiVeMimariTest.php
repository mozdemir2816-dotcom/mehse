<?php

namespace Tests\Feature;

use App\Filament\Pages\DofOlustur;
use App\Filament\Pages\EgitimKatilim;
use App\Filament\Pages\FirmaEkipmanlari;
use App\Filament\Pages\FirmaKimyasallari;
use App\Filament\Pages\KontrolMerkezi;
use App\Filament\Pages\RiskSihirbazi;
use App\Filament\Pages\SertifikaOlustur;
use App\Filament\Pages\YillikPlan\YillikCalismaPlani;
use App\Models\Calisan;
use App\Models\Firma;
use App\Models\TespitOneriDefteri as TespitOneriDefteriModel;
use App\Models\User;
use App\Support\KomutaFirma;
use Filament\Support\Enums\Width;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Livewire\Livewire;
use Tests\TestCase;

class Paket5UxUiVeMimariTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    private Firma $firma;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uzman = User::factory()->create();
        $this->firma = Firma::factory()->for($this->uzman)->create([
            'unvan' => 'Epsilon Mühendislik A.Ş.',
            'tehlike_sinifi' => 'tehlikeli',
            'nace_kodu' => '28.99.01',
        ]);
        $this->actingAs($this->uzman);
    }

    public function test_ui6_css_zoom_ve_mutation_observer_hacki_kaldirildi(): void
    {
        $tasarim = (string) file_get_contents(base_path('resources/css/filament/admin/tasarim.css'));
        $head = (string) file_get_contents(base_path('resources/views/filament/components/head-ayarlar.blade.php'));

        $this->assertStringNotContainsString('zoom: .92', $tasarim);
        $this->assertStringNotContainsString('zoom: 1.1', $tasarim);
        $this->assertStringContainsString('font-size: 93.75%', $tasarim);
        $this->assertStringContainsString('font-size: 106.25%', $tasarim);

        $this->assertStringNotContainsString('MutationObserver', $head);
        $this->assertStringNotContainsString('mehseZoomKonum', $head);
    }

    public function test_m8_matris_yogun_sayfalar_tam_genislik_kullanir(): void
    {
        foreach ([
            YillikCalismaPlani::class,
            RiskSihirbazi::class,
            FirmaEkipmanlari::class,
            KontrolMerkezi::class,
            FirmaKimyasallari::class,
        ] as $sayfaSinifi) {
            $sayfa = app($sayfaSinifi);
            $this->assertSame(Width::Full, $sayfa->getMaxContentWidth(), "{$sayfaSinifi} Width::Full kullanmalı.");
        }
    }

    public function test_ux6_dof_acik_maddeleri_tek_tikla_tespit_oneri_defterine_aktarilir(): void
    {
        KomutaFirma::sec($this->firma->id);

        Livewire::test(DofOlustur::class)
            ->set('maddeler', [
                [
                    'tespit' => 'Yüksekte çalışma korkuluk eksik',
                    'oncelik' => 'kritik',
                    'oneri' => 'Çift korkuluk ve eteklik monte edilmeli',
                    'sorumlu' => 'Şantiye Şefi',
                    'termin' => now()->addDays(2)->toDateString(),
                    'durum' => 'acik',
                ],
                [
                    'tespit' => 'Kapatılmış madde',
                    'oncelik' => 'dusuk',
                    'oneri' => 'Tamamlandı',
                    'sorumlu' => 'Bakım',
                    'termin' => now()->toDateString(),
                    'durum' => 'tamamlandi',
                ],
            ])
            ->callAction('deftereAktar')
            ->assertRedirect();

        $defter = TespitOneriDefteriModel::where('firma_id', $this->firma->id)->first();
        $this->assertNotNull($defter);
        $tespitler = collect($defter->maddeler)->pluck('tespit')->all();
        $this->assertContains('Yüksekte çalışma korkuluk eksik', $tespitler);
        $this->assertNotContains('Kapatılmış madde', $tespitler);
    }

    public function test_ux6_create_firma_sonrasi_aktif_firma_otomatik_secilir(): void
    {
        $createFirmaKaynak = (string) file_get_contents(base_path('app/Filament/Resources/Firmas/Pages/CreateFirma.php'));
        $this->assertStringContainsString('function afterCreate()', $createFirmaKaynak);
        $this->assertStringContainsString('KomutaFirma::sec(', $createFirmaKaynak);
    }

    public function test_ui2_ux7_ui8_ortak_bilesenler_ve_kurumsal_pdf_duzeni_render_edilir(): void
    {
        $cardHtml = Blade::render('<x-mehse.card baslik="Özet" alt-baslik="Detay">İçerik</x-mehse.card>');
        $this->assertStringContainsString('Özet', $cardHtml);
        $this->assertStringContainsString('İçerik', $cardHtml);

        $kpiHtml = Blade::render('<x-mehse.kpi etiket="Açık DÖF" deger="12" ton="danger" />');
        $this->assertStringContainsString('Açık DÖF', $kpiHtml);
        $this->assertStringContainsString('tabular-nums', $kpiHtml);

        $badgeHtml = Blade::render('<x-mehse.badge ton="success">Uygun</x-mehse.badge>');
        $this->assertStringContainsString('Uygun', $badgeHtml);
        $this->assertStringContainsString('text-xs', $badgeHtml);

        $tabloHtml = Blade::render('<x-mehse.tablo-sar aranabilir><table><tr><td>Belge-1</td></tr></table></x-mehse.tablo-sar>');
        $this->assertStringContainsString('overflow-x-auto', $tabloHtml);
        $this->assertStringContainsString('filtrele()', $tabloHtml);

        // Çalışan seçici gerçek sayfalarda sorunsuz açılır
        Calisan::factory()->for($this->firma)->create(['ad_soyad' => 'Ali Yılmaz', 'gorev' => 'Kaynakçı']);
        KomutaFirma::sec($this->firma->id);

        Livewire::test(SertifikaOlustur::class)
            ->assertSee('Çalışan adı veya görev ara...')
            ->assertSee('Ali Yılmaz');

        Livewire::test(EgitimKatilim::class)
            ->assertSee('Çalışan adı veya görev ara...')
            ->assertSee('Ali Yılmaz');

        // Kurumsal PDF temel düzeni
        $pdfHtml = view('pdf.layouts.kurumsal', [
            'belgeBaslik' => 'ÖRNEK RESMÎ TUTANAK',
            'belgeNo' => 'MEHSE-ORNEK-2026-0001',
            'revizyon' => '01',
            'firma' => $this->firma,
            'dayanak' => '6331 Sayılı İSG Kanunu m.4',
        ])->render();

        $this->assertStringContainsString('ÖRNEK RESMÎ TUTANAK', $pdfHtml);
        $this->assertStringContainsString('MEHSE-ORNEK-2026-0001', $pdfHtml);
        $this->assertStringContainsString('28.99.01', $pdfHtml);
        $this->assertStringContainsString('SHA-256:', $pdfHtml);
        $this->assertStringContainsString('Sayfa {PAGE_NUM} / {PAGE_COUNT}', $pdfHtml);
    }
}
