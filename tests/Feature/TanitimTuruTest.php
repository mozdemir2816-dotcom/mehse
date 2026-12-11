<?php

namespace Tests\Feature;

use App\Livewire\TanitimTuru;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Site denetimi 22.11 madde 18 (11.12.2026): tanıtım turu. */
class TanitimTuruTest extends TestCase
{
    use RefreshDatabase;

    public function test_turu_gormemis_kullanicida_acilir_bitince_kaydedilir(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Livewire::test(TanitimTuru::class)
            ->assertSet('acik', true)
            ->assertSee('mehse-tur-kart', false)
            ->call('tamamla')
            ->assertSet('acik', false);

        $this->assertNotNull($user->fresh()->ayarlar['tanitim_turu_at'] ?? null);

        // Bir daha kendiliğinden açılmaz; olayla yeniden başlar.
        Livewire::test(TanitimTuru::class)
            ->assertSet('acik', false)
            ->dispatch('tanitim-turu-baslat')
            ->assertSet('acik', true);
    }

    public function test_panel_sayfasinda_tur_ve_menu_girisi_bulunur(): void
    {
        $user = User::factory()->create(['ayarlar' => ['tanitim_turu_at' => now()->toDateTimeString()]]);
        $this->actingAs($user);

        $this->get('/admin')->assertOk()
            ->assertSee('Tanıtım turu')
            ->assertSee('mehseTanitimTuru', false)
            ->assertDontSee('mehse-tur-kart', false);

        $this->get('/admin?tanitim=1')->assertOk()->assertSee('mehse-tur-kart', false);
    }

    public function test_adimlar_baslik_ve_metin_icerir(): void
    {
        foreach (TanitimTuru::adimlar() as $a) {
            $this->assertNotEmpty($a['baslik']);
            $this->assertNotEmpty($a['metin']);
        }
        $this->assertNull(TanitimTuru::adimlar()[0]['hedef']);
    }
}
