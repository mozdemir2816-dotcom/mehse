<?php

namespace Tests\Feature;

use App\Filament\Pages\ToolboxKonusmalari;
use App\Filament\Resources\Calisans\Pages\ViewCalisan;
use App\Models\Calisan;
use App\Models\Firma;
use App\Models\ToolboxKonusmasi;
use App\Models\ToolboxOturumu;
use App\Models\User;
use App\Support\KomutaFirma;
use App\Support\StorageErisimDenetleyici;
use App\Support\ToolboxKartlari;
use App\Support\ToolboxOturumUretici;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ToolboxKonusmalariTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
        Storage::fake('public');
    }

    public function test_konusma_yuklenir_ve_listelenir(): void
    {
        Livewire::test(ToolboxKonusmalari::class)
            ->callAction('konusmaYukle', data: [
                'baslik' => 'Yüksekte Çalışma Toolbox',
                'dosya' => UploadedFile::fake()->create('yukseklik.pdf', 10, 'application/pdf'),
            ]);

        $this->assertDatabaseHas('toolbox_konusmalari', ['baslik' => 'Yüksekte Çalışma Toolbox']);
    }

    public function test_baska_kullanicinin_konusmasini_goremez(): void
    {
        $baskaKullanici = User::factory()->create();
        ToolboxKonusmasi::create([
            'user_id' => $baskaKullanici->id,
            'baslik' => 'Başkasının Konuşması',
            'dosya_adi' => 'x.pdf',
            'dosya_yolu' => 'toolbox-konusmalari/x.pdf',
        ]);

        $konusmalar = Livewire::test(ToolboxKonusmalari::class)->instance()->konusmalar();

        $this->assertCount(0, $konusmalar);
    }

    public function test_konusma_silinir(): void
    {
        $konusma = ToolboxKonusmasi::create([
            'user_id' => auth()->id(),
            'baslik' => 'Silinecek',
            'dosya_adi' => 'x.pdf',
            'dosya_yolu' => 'toolbox-konusmalari/x.pdf',
        ]);
        Storage::disk('public')->put($konusma->dosya_yolu, 'içerik');

        Livewire::test(ToolboxKonusmalari::class)->call('konusmaSil', $konusma->id);

        $this->assertDatabaseMissing('toolbox_konusmalari', ['id' => $konusma->id]);
        Storage::disk('public')->assertMissing($konusma->dosya_yolu);
    }

    public function test_seed_komutu_hazir_kutuphaneyi_tum_kullanicilara_ekler(): void
    {
        $digerKullanici = User::factory()->create();

        $this->artisan('toolbox:seed-ornekler')->assertExitCode(0);

        $ornekSayisi = count(config('isg.toolbox_ornekleri'));
        $this->assertGreaterThan(15, $ornekSayisi);

        $this->assertSame($ornekSayisi, ToolboxKonusmasi::where('user_id', auth()->id())->count());
        $this->assertSame($ornekSayisi, ToolboxKonusmasi::where('user_id', $digerKullanici->id)->count());

        $ilkOrnek = config('isg.toolbox_ornekleri.0');
        $this->assertDatabaseHas('toolbox_konusmalari', [
            'user_id' => auth()->id(),
            'baslik' => $ilkOrnek['baslik'],
            'dosya_yolu' => 'toolbox-konusmalari/'.$ilkOrnek['dosya_adi'],
        ]);
    }

    public function test_seed_komutu_tekrar_calisinca_kopya_olusturmaz(): void
    {
        $this->artisan('toolbox:seed-ornekler');
        $ilkSayi = ToolboxKonusmasi::count();

        $this->artisan('toolbox:seed-ornekler');

        $this->assertSame($ilkSayi, ToolboxKonusmasi::count());
    }

    public function test_seed_edilen_konusmalarin_gercek_dosyalari_diskte_mevcut(): void
    {
        foreach (config('isg.toolbox_ornekleri') as $o) {
            $yol = base_path('storage/app/public/toolbox-konusmalari/'.$o['dosya_adi']);
            $this->assertFileExists($yol, "Dosya bulunamadı: {$o['dosya_adi']}");
        }
    }

    public function test_uclu_paket_zip_atanmis_uzman_firmasiyla_indirilir(): void
    {
        $sahip = User::factory()->create();
        $firma = Firma::factory()->for($sahip)->create();
        $uzman = User::factory()->kisitli()->create();
        $uzman->sayfaYetkileri()->create(['sayfa_anahtari' => \App\Support\SayfaKatalogu::anahtar('ToolboxKonusmalari')]);
        DB::table('kullanici_firmalar')->insert(['user_id' => $uzman->id, 'firma_id' => $firma->id]);
        $this->actingAs($uzman);
        KomutaFirma::sec($firma->id);

        Livewire::test(ToolboxKonusmalari::class)
            ->call('ucluPaketIndir', 'yuksekte_calisma')
            ->assertFileDownloaded();
    }

    public function test_hazir_sablondan_oturum_olusturma_toplu_calisan_ekleme_foto_pdf_ve_calisan_360(): void
    {
        $this->assertCount(12, ToolboxKartlari::oneCikanSablonlar());
        $this->assertCount(3, ToolboxKartlari::sorular('yuksekte_calisma'));

        $uzman = User::factory()->create(['rol' => 'sahip', 'aktif' => true]);
        $this->actingAs($uzman);
        $firma = Firma::factory()->for($uzman)->create(['unvan' => 'Atlas İnşaat A.Ş.', 'aktif' => true]);

        $c1 = Calisan::factory()->for($firma)->create(['ad_soyad' => 'Hasan Demir', 'gorev' => 'İskele Ustası', 'aktif' => true]);
        $c2 = Calisan::factory()->for($firma)->create(['ad_soyad' => 'Murat Çelik', 'gorev' => 'Kaynakçı', 'aktif' => true]);

        $foto = UploadedFile::fake()->create('saha-grup.jpg', 80, 'image/jpeg');

        Livewire::test(ToolboxKonusmalari::class)
            ->set('firmaId', $firma->id)
            ->call('sablonSec', 'yuksekte_calisma')
            ->set('oturumCalismaAlani', 'B Blok Çatı Hattı')
            ->call('tumCalisanlariEkle')
            ->set('manuelAdSoyad', 'Taşeron Ali')
            ->set('manuelGorev', 'Alt Yüklenici')
            ->call('manuelKatilimciEkle')
            ->set('oturumFoto', $foto)
            ->call('oturumKaydet');

        $oturum = ToolboxOturumu::where('firma_id', $firma->id)->with('katilimcilar')->sole();
        $this->assertSame('yuksekte_calisma', $oturum->sablon_anahtari);
        $this->assertCount(3, $oturum->katilimcilar);
        $this->assertNotEmpty($oturum->foto_yolu);
        $this->assertStringStartsWith('toolbox-fotograflari/'.$firma->id.'/', $oturum->foto_yolu);
        Storage::disk('public')->assertExists($oturum->foto_yolu);

        // A4 PDF Katılım Tutanağı üretimi
        ob_start();
        ToolboxOturumUretici::pdf($oturum)->sendContent();
        $pdf = ob_get_clean();
        $this->assertStringStartsWith('%PDF', $pdf);

        // Çalışan 360° Kartında katıldığı son Toolbox konuşması görünmeli
        Livewire::test(ViewCalisan::class, ['record' => $c1->getRouteKey()])
            ->assertOk()
            ->assertSee('Katıldığı Son Toolbox Konuşmaları')
            ->assertSee($oturum->baslik);
    }

    public function test_toolbox_oturum_ve_fotograf_firma_izolasyonu_ile_kurulum_komutu(): void
    {
        $uzmanA = User::factory()->create(['rol' => 'sahip', 'aktif' => true]);
        $uzmanB = User::factory()->kisitli()->create(['aktif' => true]);
        $uzmanB->sayfaYetkileri()->create(['sayfa_anahtari' => \App\Support\SayfaKatalogu::anahtar('ToolboxKonusmalari')]);

        $firmaA = Firma::factory()->for($uzmanA)->create(['unvan' => 'Firma A', 'aktif' => true]);
        $firmaB = Firma::factory()->for($uzmanA)->create(['unvan' => 'Firma B', 'aktif' => true]);
        DB::table('kullanici_firmalar')->insert(['user_id' => $uzmanB->id, 'firma_id' => $firmaB->id]);

        $oturumA = ToolboxOturumu::create([
            'firma_id' => $firmaA->id,
            'olusturan_id' => $uzmanA->id,
            'baslik' => 'Gizli Firma A Toolbox',
            'kategori' => 'insaat',
            'tarih' => now()->toDateString(),
            'egitimi_veren_ad_soyad' => 'Uzman A',
            'foto_yolu' => 'toolbox-fotograflari/'.$firmaA->id.'/grup.jpg',
        ]);

        // Uzman B, Firma A'nın oturumunu göremez ve fotoğrafına erişemez
        $this->actingAs($uzmanB);
        $lwB = Livewire::test(ToolboxKonusmalari::class)->set('firmaId', $firmaB->id);
        $this->assertArrayNotHasKey($firmaA->id, $lwB->instance()->firmalar);
        $this->assertCount(0, $lwB->instance()->oturumlar);

        $this->assertFalse(StorageErisimDenetleyici::erisebilirMi($oturumA->foto_yolu, $uzmanB, null, null));
        $this->assertTrue(StorageErisimDenetleyici::erisebilirMi($oturumA->foto_yolu, $uzmanA, null, null));

        // kurulum:toolbox komutu idempotent çalışır
        $this->artisan('kurulum:toolbox')
            ->expectsOutputToContain('KURULUM_TAMAM')
            ->assertSuccessful();
    }
}
