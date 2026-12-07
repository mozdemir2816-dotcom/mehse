<?php

namespace Tests\Feature;

use App\Filament\Pages\Concerns\EgitimKatilimCiktiVeKatilimci;
use App\Filament\Pages\Concerns\RiskSihirbaziIceAktarim;
use App\Filament\Pages\Concerns\YillikPlanDegerlendirmeVeAi;
use App\Filament\Pages\EgitimKatilim;
use App\Filament\Pages\RiskSihirbazi;
use App\Filament\Pages\YillikPlan\YillikCalismaPlani;
use App\Filament\Pages\YillikPlan\YillikDegerlendirmeRaporu;
use App\Filament\Pages\YillikPlan\YillikEgitimPlani;
use App\Filament\Pages\YillikPlanlar;
use App\Models\Firma;
use App\Models\User;
use App\Support\KomutaFirma;
use Filament\Enums\ThemeMode;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class Paket7FinalDenetimTest extends TestCase
{
    use RefreshDatabase;

    public function test_ui4_karanlik_mod_etkin_varsayilan_acik_ve_css_katmani_bagli(): void
    {
        $panel = Filament::getPanel('admin');

        $this->assertTrue($panel->hasDarkMode(), 'Admin panelde kontrollü karanlık mod etkin olmalı.');
        $this->assertSame(ThemeMode::Light, $panel->getDefaultThemeMode(), 'Varsayılan tema Açık Mod (Light) olarak korunmalı.');

        $themeCss = (string) file_get_contents(base_path('resources/css/filament/admin/theme.css'));
        $darkCss = (string) file_get_contents(base_path('resources/css/filament/admin/karanlik-mod.css'));

        $this->assertStringContainsString("./karanlik-mod.css", $themeCss);
        $this->assertStringContainsString('html.dark', $darkCss);
        $this->assertStringContainsString('--saas-zemin: #0B1120', $darkCss);
        $this->assertStringContainsString('color-scheme: dark', $darkCss);
    }

    public function test_m5_dev_sayfa_siniflari_moduler_concern_traitlerine_ayristirildi_ve_calisir(): void
    {
        $this->assertContains(YillikPlanDegerlendirmeVeAi::class, class_uses_recursive(YillikPlanlar::class));
        $this->assertContains(RiskSihirbaziIceAktarim::class, class_uses_recursive(RiskSihirbazi::class));
        $this->assertContains(EgitimKatilimCiktiVeKatilimci::class, class_uses_recursive(EgitimKatilim::class));

        $uzman = User::factory()->create();
        $firma = Firma::factory()->for($uzman)->create(['unvan' => 'Omega Üretim A.Ş.', 'tehlike_sinifi' => 'tehlikeli']);
        $this->actingAs($uzman);
        KomutaFirma::sec($firma->id);

        // Ayrıştırılan trait metotları gerçek Livewire bileşenlerinde sorunsuz çalışır
        Livewire::test(YillikDegerlendirmeRaporu::class)
            ->call('ydFiltreTemizle')
            ->assertSet('ydFiltre', 'hepsi');

        Livewire::test(YillikCalismaPlani::class)
            ->assertSet('firmaId', $firma->id);

        Livewire::test(YillikEgitimPlani::class)
            ->assertSet('firmaId', $firma->id);

        Livewire::test(RiskSihirbazi::class)
            ->assertSet('firmaId', $firma->id);

        Livewire::test(EgitimKatilim::class)
            ->call('tumCalisanlar', false)
            ->assertSet('secilenCalisanIdler', []);
    }
}
