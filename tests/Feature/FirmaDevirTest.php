<?php

namespace Tests\Feature;

use App\Filament\Pages\EgitimKatilim;
use App\Filament\Pages\KullaniciYonetimi;
use App\Models\CanliImza;
use App\Models\Firma;
use App\Models\IsgProfesyoneli;
use App\Models\User;
use App\Support\FirmaDevirServisi;
use App\Support\SayfaKatalogu;
use App\Support\StorageErisimDenetleyici;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Livewire\Livewire;
use Tests\TestCase;

/** 22.12.2026: firma devri — yeni uzman tüm evrakı görür, eski uzman erişemez. */
class FirmaDevirTest extends TestCase
{
    use RefreshDatabase;

    private User $sahip;

    private User $eski;

    private User $yeni;

    private Firma $firma;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sahip = User::factory()->create();
        $this->eski = User::factory()->kisitli()->create(['name' => 'Eski Uzman']);
        $this->yeni = User::factory()->kisitli()->create(['name' => 'Yeni Uzman']);
        foreach ([$this->eski, $this->yeni] as $u) {
            $u->sayfaYetkileri()->create(['sayfa_anahtari' => SayfaKatalogu::anahtar('EgitimKatilim')]);
        }
        $this->firma = Firma::factory()->for($this->eski)->create(['unvan' => 'Devir Metal A.Ş.']);
    }

    public function test_devir_sonrasi_yeni_uzman_gorur_eski_uzman_goremez(): void
    {
        DB::table('kullanici_firmalar')->insert(['user_id' => $this->eski->id, 'firma_id' => $this->firma->id]);

        FirmaDevirServisi::devret($this->firma, $this->yeni, $this->sahip);

        $this->assertSame($this->yeni->id, $this->firma->fresh()->user_id);
        $this->assertDatabaseMissing('kullanici_firmalar', ['user_id' => $this->eski->id, 'firma_id' => $this->firma->id]);
        $this->assertNotContains($this->firma->id, $this->eski->erisilebilirFirmaIdleri()->all());
        $this->assertContains($this->firma->id, $this->yeni->calismaFirmaIdleri());

        $this->actingAs($this->yeni);
        $sayfa = Livewire::test(EgitimKatilim::class)->instance();
        $this->assertArrayHasKey($this->firma->id, $sayfa->firmalar());

        $this->actingAs($this->eski);
        $sayfa = Livewire::test(EgitimKatilim::class)->instance();
        $this->assertArrayNotHasKey($this->firma->id, $sayfa->firmalar());
        $this->assertNull(Firma::query()->find($this->firma->id));
        $this->assertFalse(StorageErisimDenetleyici::erisebilirMi('arsiv/'.$this->firma->id.'/belge.pdf', $this->eski, null, null));
    }

    public function test_eski_uzmanin_olusturdugu_canli_imza_pdfi_eski_uzmana_kapanir_yeniye_acilir(): void
    {
        $imza = CanliImza::create([
            'user_id' => $this->eski->id,
            'firma_id' => $this->firma->id,
            'belge_turu' => 'egitim',
            'belge_baslik' => 'Temel İSG Eğitimi',
            'imza_token' => str_repeat('a', 40),
        ]);

        FirmaDevirServisi::devret($this->firma, $this->yeni, $this->sahip);

        $this->actingAs($this->eski)->get(route('canli-imza.pdf', $imza->id))->assertNotFound();
        $this->actingAs($this->yeni)->get(route('canli-imza.pdf', $imza->id))->assertOk();
    }

    public function test_eski_uzmanin_igu_kaydi_temizlenir(): void
    {
        $igu = IsgProfesyoneli::create(['user_id' => $this->eski->id, 'tip' => 'igu', 'ad_soyad' => 'Eski Uzman', 'aktif' => true]);
        $this->firma->update(['igu_id' => $igu->id]);

        $sonuc = FirmaDevirServisi::devret($this->firma, $this->yeni, $this->sahip);

        $this->assertTrue($sonuc['igu_temizlendi']);
        $this->assertNull($this->firma->fresh()->igu_id);
    }

    public function test_yalniz_sahip_devreder_ve_hekime_devredilemez(): void
    {
        $hekim = User::factory()->create(['rol' => User::ROL_ISYERI_HEKIMI]);

        try {
            FirmaDevirServisi::devret($this->firma, $this->yeni, $this->eski);
            $this->fail('Sahip olmayan devredebildi');
        } catch (InvalidArgumentException) {
        }

        $this->expectException(InvalidArgumentException::class);
        FirmaDevirServisi::devret($this->firma, $hekim, $this->sahip);
    }

    public function test_kullanici_yonetimi_devret_dugmesi_calisir(): void
    {
        $this->actingAs($this->sahip);

        Livewire::test(KullaniciYonetimi::class)
            ->callAction('firmaDevret', ['firma_id' => $this->firma->id, 'yeni_user_id' => $this->yeni->id])
            ->assertHasNoActionErrors()
            ->assertNotified();

        $this->assertSame($this->yeni->id, $this->firma->fresh()->user_id);
        $this->assertDatabaseHas('denetim_kayitlari', ['modul' => 'Firma Devri']);
    }
}
