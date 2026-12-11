<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\SayfaAramaSaglayicisi;
use Filament\Facades\Filament;
use Filament\Livewire\GlobalSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Site denetimi 22.11 madde 7 (11.12.2026): üst arama sayfa adlarını da bulur. */
class UstAramaSayfalarTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_panel_sayfa_arama_saglayicisini_kullanir(): void
    {
        $this->assertInstanceOf(SayfaAramaSaglayicisi::class, Filament::getGlobalSearchProvider());
    }

    public function test_sayfa_adi_ve_es_anlamli_arama_sayfa_bulur(): void
    {
        $etiketler = fn (string $q) => collect(SayfaAramaSaglayicisi::sayfaSonuclari($q))->map(fn ($r) => (string) $r->title)->implode(' | ');

        $this->assertStringContainsString('Kimyasal', $etiketler('kimyasal'));
        $this->assertStringContainsString('Kimyasal', $etiketler('msds'));      // eş anlamlı
        $this->assertStringContainsString('Kimyasal', $etiketler('KİMYASAL'));  // Türkçe büyük harf
        $this->assertSame('', $etiketler('k'));                                   // tek harf aranmaz
    }

    public function test_ust_arama_bileseni_sayfalar_grubunu_gosterir(): void
    {
        Livewire::test(GlobalSearch::class)
            ->set('search', 'msds')
            ->assertSee('Sayfalar')
            ->assertSee('Kimyasal');
    }
}
