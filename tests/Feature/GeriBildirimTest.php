<?php

namespace Tests\Feature;

use App\Filament\Resources\GeriBildirims\Pages\ListGeriBildirims;
use App\Livewire\GeriBildirimPenceresi;
use App\Models\GeriBildirim;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class GeriBildirimTest extends TestCase
{
    use RefreshDatabase;

    public function test_ust_cubukta_dugme_ve_pencere_vardir(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/admin')->assertOk()
            ->assertSee('mehse-geri-bildirim-dugme', false)
            ->assertSee('Görüş bildir');
    }

    public function test_bildirim_kaydedilir_sayfa_adresi_eklenir(): void
    {
        Mail::fake();
        $user = User::factory()->create();
        $this->actingAs($user);

        Livewire::test(GeriBildirimPenceresi::class)
            ->callAction('bildir', data: ['tur' => 'hata', 'mesaj' => 'PDF imza alanı kayıyor'], arguments: ['adres' => url('/admin/firmas?x=1')])
            ->assertHasNoErrors();

        $kayit = GeriBildirim::sole();
        $this->assertSame($user->id, $kayit->user_id);
        $this->assertSame('hata', $kayit->tur);
        $this->assertSame('PDF imza alanı kayıyor', $kayit->mesaj);
        $this->assertSame(url('/admin/firmas?x=1'), $kayit->sayfa_adresi);
        $this->assertSame('yeni', $kayit->durum);
    }

    public function test_baska_siteden_adres_kabul_edilmez(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test(GeriBildirimPenceresi::class)
            ->callAction('bildir', data: ['tur' => 'oneri', 'mesaj' => 'Güzel olmuş, teşekkürler'], arguments: ['adres' => 'https://kotu.example/x'])
            ->assertHasNoErrors();

        $this->assertStringStartsNotWith('https://kotu.example', (string) GeriBildirim::sole()->sayfa_adresi);
    }

    public function test_mesaj_zorunludur(): void
    {
        $this->actingAs(User::factory()->create());

        Livewire::test(GeriBildirimPenceresi::class)
            ->callAction('bildir', data: ['tur' => 'hata', 'mesaj' => ''])
            ->assertHasActionErrors(['mesaj' => 'required']);

        $this->assertSame(0, GeriBildirim::count());
    }

    public function test_ekran_goruntusu_ozel_diske_kaydedilir(): void
    {
        Storage::fake(GeriBildirim::DISK);
        $this->actingAs(User::factory()->create());

        Livewire::test(GeriBildirimPenceresi::class)
            ->callAction('bildir', data: [
                'tur' => 'hata',
                'mesaj' => 'Ekran görüntüsü ekli',
                'ekran_goruntusu' => UploadedFile::fake()->image('ekran.png', 400, 300),
            ])
            ->assertHasNoErrors();

        $yol = GeriBildirim::sole()->ekran_goruntusu;
        $this->assertNotNull($yol);
        $this->assertStringStartsWith(GeriBildirim::KLASOR.'/', $yol);
        Storage::disk(GeriBildirim::DISK)->assertExists($yol);

        GeriBildirim::sole()->delete();
        Storage::disk(GeriBildirim::DISK)->assertMissing($yol);
    }

    public function test_saatlik_sinir_asilinca_kayit_acilmaz(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        for ($i = 0; $i < GeriBildirim::SAATLIK_SINIR; $i++) {
            RateLimiter::hit('geri-bildirim:'.$user->id, 3600);
        }

        Livewire::test(GeriBildirimPenceresi::class)
            ->callAction('bildir', data: ['tur' => 'soru', 'mesaj' => 'Bir sorum var']);

        $this->assertSame(0, GeriBildirim::count());
    }

    public function test_kullanici_menusu_ile_acilir(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/admin?geri_bildirim=1')->assertOk()->assertSee("mountAction('bildir'", false);
    }

    public function test_liste_yalniz_sahip_hesaba_acik(): void
    {
        $uzman = User::factory()->kisitli()->create();
        GeriBildirim::create(['user_id' => $uzman->id, 'tur' => 'oneri', 'mesaj' => 'Excel çıktısı da olsun']);

        $this->actingAs($uzman)->get('/admin/geri-bildirimler')->assertForbidden();

        $sahip = User::factory()->create(['rol' => 'sahip']);
        $this->actingAs($sahip)->get('/admin/geri-bildirimler')->assertOk()->assertSee('Excel çıktısı da olsun');

        Livewire::actingAs($sahip)->test(ListGeriBildirims::class)
            ->assertCanSeeTableRecords(GeriBildirim::all());
    }
}
