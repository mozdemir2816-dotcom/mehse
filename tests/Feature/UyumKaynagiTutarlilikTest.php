<?php

namespace Tests\Feature;

use App\Models\Firma;
use App\Models\User;
use App\Models\YillikPlan;
use App\Support\PortfoyKarne;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Denetim 07.12.2026 (UX2): yıllık plan kriteri yalnız içinde bulunulan yılın planını sayar (Arşiv ile aynı kural);
 * Arşiv karşılığı (imzalı belge) ayrıca hesaplanır.
 */
class UyumKaynagiTutarlilikTest extends TestCase
{
    use RefreshDatabase;

    private function planOlustur(Firma $firma, int $yil): void
    {
        YillikPlan::create([
            'firma_id' => $firma->id,
            'yil' => $yil,
            'faaliyetler' => [['ad' => 'Eğitim', 'aylar' => ['ocak' => 'planli']]],
            'egitimler' => [['ad' => 'Temel İSG', 'aylar' => ['ocak' => 'planli']]],
        ]);
    }

    public function test_gecen_yilin_plani_guncel_sayilmaz(): void
    {
        $user = User::factory()->create();
        $firma = Firma::factory()->for($user)->create(['aktif' => true]);
        $this->planOlustur($firma, (int) now()->year - 1);

        $kriter = collect(PortfoyKarne::kriterler($user->id))->keyBy('anahtar');
        $this->assertSame(0, $kriter['yillik_calisma_plani']['tamam']);
        $this->assertSame(0, $kriter['yillik_egitim_plani']['tamam']);
    }

    public function test_bu_yilin_plani_sayilir(): void
    {
        $user = User::factory()->create();
        $firma = Firma::factory()->for($user)->create(['aktif' => true]);
        $this->planOlustur($firma, (int) now()->year);

        $kriter = collect(PortfoyKarne::kriterler($user->id))->keyBy('anahtar');
        $this->assertSame(1, $kriter['yillik_calisma_plani']['tamam']);
        $this->assertSame(1, $kriter['yillik_egitim_plani']['tamam']);
    }

    public function test_arsiv_karsiligi_belge_yokken_sifir_doner(): void
    {
        $user = User::factory()->create();
        $firma = Firma::factory()->for($user)->create(['aktif' => true]);
        $this->planOlustur($firma, (int) now()->year);

        $arsiv = PortfoyKarne::arsivKarsiligi($user->id);
        $this->assertSame(0, $arsiv['yillik_calisma_plani']['tamam']);
        $this->assertSame(1, $arsiv['yillik_calisma_plani']['kapsam']);
    }
}
