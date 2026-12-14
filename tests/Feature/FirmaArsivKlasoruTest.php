<?php

namespace Tests\Feature;

use App\Filament\Resources\Firmas\Pages\EditFirma;
use App\Filament\Resources\Firmas\Schemas\FirmaForm;
use App\Models\Firma;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Firma arşiv klasörü (14.12.2026): basılı evrakın arşivdeki klasör adı firma kaydına yazılır. */
class FirmaArsivKlasoruTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uzman = User::factory()->create();
        $this->actingAs($this->uzman);
    }

    public function test_oneri_kisa_ad_yoksa_unvandan_sirket_eklerini_atar(): void
    {
        $this->assertSame('YILDIZ', FirmaForm::arsivKlasoruOnerisi('Yıldız', 'Yıldız Grup İnşaat Ltd. Şti.'));
        $this->assertSame('YILDIZ GRUP İNŞAAT', FirmaForm::arsivKlasoruOnerisi(null, 'Yıldız Grup İnşaat San. ve Tic. Ltd. Şti.'));
        $this->assertNull(FirmaForm::arsivKlasoruOnerisi('', ''));
    }

    public function test_buton_alani_doldurur_ve_kaydedilir(): void
    {
        $firma = Firma::factory()->for($this->uzman)->create(['unvan' => 'Meral Tekstil Ltd. Şti.', 'kisa_ad' => null]);

        Livewire::test(EditFirma::class, ['record' => $firma->getRouteKey()])
            ->callFormComponentAction('arsiv_klasoru', 'arsivKlasoruOner')
            ->assertSchemaStateSet(['arsiv_klasoru' => 'MERAL TEKSTİL'])
            ->fillForm(['arsiv_klasoru' => 'Raf 2 – Klasör 14'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Raf 2 – Klasör 14', $firma->fresh()->arsiv_klasoru);
    }
}
