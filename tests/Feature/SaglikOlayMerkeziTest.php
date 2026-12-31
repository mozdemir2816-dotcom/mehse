<?php

namespace Tests\Feature;

use App\Filament\Pages\KazaIstatistikleri;
use App\Filament\Pages\OlayKayitlari;
use App\Filament\Pages\SaglikGozetimi;
use App\Models\User;
use App\Support\SayfaAileleri;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Sağlık & Olay Yönetim Merkezi: tek menü girişi ve 3 ana sekme. */
class SaglikOlayMerkeziTest extends TestCase
{
    use RefreshDatabase;

    public function test_menude_tek_giris_ve_uc_ana_sekme(): void
    {
        $this->actingAs(User::factory()->create(['rol' => 'sahip']));

        $menu = collect(Filament::getNavigation());
        $this->assertNull($menu->first(fn ($g) => $g->getLabel() === 'Sağlık & Olaylar'));
        $this->assertCount(1, $menu->flatMap(fn ($g) => $g->getItems())->filter(fn ($i) => $i->getLabel() === 'Sağlık Muayeneleri'));
        $this->assertCount(1, $menu->flatMap(fn ($g) => $g->getItems())->filter(fn ($i) => $i->getLabel() === 'Kaza & Olay Yönetimi'));
        $this->assertTrue(OlayKayitlari::shouldRegisterNavigation());

        // Sağlık ve Olay aileleri birbirinden ayrıldı (düz sekme şeridi).
        $this->assertNull(SayfaAileleri::sekmeGruplari([SaglikGozetimi::class]));
        $this->assertNull(SayfaAileleri::sekmeGruplari([KazaIstatistikleri::class]));

        $saglik = SayfaAileleri::sekmeler([SaglikGozetimi::class]);
        $this->assertSame(
            ['Sağlık Gözetimi', 'Muayene Formu (EK-2)', 'İşe Dönüş Belgesi', 'Meslek Hastalığı Bildirimi'],
            array_column($saglik, 'etiket'),
        );

        $olay = SayfaAileleri::sekmeler([KazaIstatistikleri::class]);
        $this->assertSame(
            ['Olay & Ramak Kala Arşivi', 'Kaza İnceleme Raporu', 'Kaza İstatistikleri', 'Kaza Maliyeti (Buzdağı)', 'Olay Komuta 360°'],
            array_column($olay, 'etiket'),
        );
        $this->assertSame('Kaza İstatistikleri', collect($olay)->firstWhere('aktif', true)['etiket']);

        $this->get(SaglikGozetimi::getUrl())->assertSuccessful()->assertSee('Muayene Formu (EK-2)');
        $this->get(OlayKayitlari::getUrl())->assertSuccessful()->assertSee('Kaza İstatistikleri');
    }

    public function test_sgk_sayaci_uc_is_gununu_hafta_sonu_atlayarak_hesaplar(): void
    {
        // Cuma günü kaza → son gün Çarşamba (hafta sonu sayılmaz)
        $s = \App\Support\SgkBildirimSayaci::hesapla('2026-10-02', false, \Illuminate\Support\Carbon::parse('2026-10-05 09:00'));
        $this->assertSame('2026-10-07', $s['son']->toDateString());
        $this->assertSame('surede', $s['durum']);

        $acil = \App\Support\SgkBildirimSayaci::hesapla('2026-10-02', false, \Illuminate\Support\Carbon::parse('2026-10-07 10:00'));
        $this->assertSame('acil', $acil['durum']);
        $this->assertStringContainsString('Kalan', \App\Support\SgkBildirimSayaci::metin($acil)[0]);

        $this->assertSame('gecti', \App\Support\SgkBildirimSayaci::hesapla('2026-10-02', false, \Illuminate\Support\Carbon::parse('2026-10-09'))['durum']);
        $this->assertSame('yapildi', \App\Support\SgkBildirimSayaci::hesapla('2026-10-02', true, \Illuminate\Support\Carbon::parse('2026-10-09'))['durum']);
        $this->assertNull(\App\Support\SgkBildirimSayaci::hesapla(null));
    }

    public function test_olay_kaydinda_is_kazasi_sgk_sayaci_ve_saglik_sayfasinda_kvkk_rozeti(): void
    {
        $uzman = User::factory()->create(['rol' => 'sahip']);
        $this->actingAs($uzman);

        $firma = \App\Models\Firma::factory()->for($uzman)->create();

        \Livewire\Livewire::test(OlayKayitlari::class)
            ->set('firmaId', $firma->id)
            ->set('olayTipi', 'is_kazasi')
            ->set('olayTarihi', now()->toDateString())
            ->assertSee('SGK Bildirim Süresi');

        \Livewire\Livewire::test(SaglikGozetimi::class)->assertSee('KVKK Korumalı Sağlık Verisi');
        \Livewire\Livewire::test(\App\Filament\Pages\MuayeneFormu::class)->assertSee('KVKK Korumalı Sağlık Verisi');
    }
}
