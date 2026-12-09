<?php

namespace Tests\Feature;

use App\Filament\Pages\ErisimDefteri;
use App\Filament\Pages\FirmaCalisanlari;
use App\Filament\Portal\Pages\Egitimlerim;
use App\Models\AcilEkip;
use App\Models\AcilEkipUyesi;
use App\Models\Calisan;
use App\Models\CanliImza;
use App\Models\EgitimAtamasi;
use App\Models\EgitimPaketi;
use App\Models\Firma;
use App\Models\SahaBulgusu;
use App\Models\User;
use App\Support\CanliImzaYonetici;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Livewire\Livewire;
use Tests\TestCase;

class GuvenlikPaket2Test extends TestCase
{
    use RefreshDatabase;

    public function test_security_headers_and_https_hsts_are_applied(): void
    {
        $http = $this->get('/kvkk');
        $http->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(self)');
        $this->assertNull($http->headers->get('Strict-Transport-Security'));

        $https = $this->get('https://mehse.test/kvkk');
        $https->assertOk()
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    }

    public function test_canli_imza_rejects_fake_png_payload_and_accepts_valid_png(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $firma = Firma::factory()->create(['user_id' => $user->id]);
        $imza = CanliImza::create([
            'user_id' => $user->id,
            'firma_id' => $firma->id,
            'belge_turu' => 'egitim_katilim',
            'belge_baslik' => 'Eğitim İmza',
            'imza_token' => Str::random(32),
        ]);

        // Sahte PNG (PHP/HTML metni data:image/png;base64 olarak gizlenmiş)
        $sahtePayload = 'data:image/png;base64,'.base64_encode(str_repeat('<?php echo "xss"; ?>', 20));
        $istek = Request::create('/imza/'.$imza->imza_token, 'POST');

        try {
            CanliImzaYonetici::imzaKaydet($imza, 'Ali Veli', '12345678901', $sahtePayload, $istek);
            $this->fail('Sahte PNG yükü reddedilmeliydi.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('PNG', $e->getMessage());
        }

        // Gerçek PNG görseli oluştur (240x100, >200 bayt imza çizgisi)
        $gd = imagecreatetruecolor(240, 100);
        imagefill($gd, 0, 0, imagecolorallocate($gd, 255, 255, 255));
        $murekkep = imagecolorallocate($gd, 15, 23, 42);
        for ($i = 10; $i < 220; $i += 7) {
            imageline($gd, $i, 20 + ($i % 40), $i + 15, 70 - ($i % 30), $murekkep);
        }
        ob_start();
        imagepng($gd, null, 0);
        $pngBayt = (string) ob_get_clean();
        imagedestroy($gd);

        $gercekPayload = 'data:image/png;base64,'.base64_encode($pngBayt);
        $guncel = CanliImzaYonetici::imzaKaydet($imza, 'Ali Veli', '12345678901', $gercekPayload, $istek);

        $this->assertNotNull($guncel->imza_gorseli);
        Storage::disk('public')->assertExists($guncel->imza_gorseli);
    }

    public function test_acil_ekip_tebellug_blade_escapes_tc_field(): void
    {
        $user = User::factory()->create();
        $firma = Firma::factory()->create(['user_id' => $user->id]);
        $calisan = Calisan::create([
            'firma_id' => $firma->id,
            'ad_soyad' => 'Zeynep Kaya',
            'tc' => '<script>alert(1)</script>',
            'aktif' => true,
        ]);
        $ekip = AcilEkip::create([
            'firma_id' => $firma->id,
            'tur' => 'sondurme',
            'ad' => 'Söndürme Ekibi',
        ]);
        $uye = AcilEkipUyesi::create([
            'acil_ekip_id' => $ekip->id,
            'calisan_id' => $calisan->id,
            'ad_soyad' => 'Zeynep Kaya',
        ]);
        $uye->load(['ekip', 'calisan']);

        $html = view('pdf.acil-ekip-tebellug', [
            'firma' => $firma,
            'uyeler' => collect([$uye]),
            'isveren' => 'İşveren',
            'uzman' => ['ad' => 'Uzman', 'sinif' => 'A'],
            'tarih' => now()->format('d.m.Y'),
        ])->render();

        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
    }

    public function test_restricted_user_cannot_bypass_erisim_defteri_and_firma_calisanlari(): void
    {
        $sahip = User::factory()->create(['rol' => 'sahip', 'aktif' => true]);
        $kisitli = User::factory()->create(['rol' => 'kullanici', 'aktif' => true]);

        $this->actingAs($sahip);
        $this->assertTrue(ErisimDefteri::canAccess());
        $this->assertTrue(FirmaCalisanlari::canAccess());

        $this->actingAs($kisitli);
        $this->assertFalse(ErisimDefteri::canAccess());
        $this->assertFalse(FirmaCalisanlari::canAccess());
    }

    public function test_portal_employee_cannot_submit_dof_proof_for_another_employee(): void
    {
        $user = User::factory()->create();
        $firma = Firma::factory()->create(['user_id' => $user->id]);

        $calisanA = Calisan::create([
            'firma_id' => $firma->id,
            'ad_soyad' => 'Mehmet Aydın',
            'aktif' => true,
            'sifre' => Hash::make('123456'),
            'kvkk_onay_at' => now(),
        ]);
        $paket = EgitimPaketi::create([
            'user_id' => $user->id,
            'ad' => 'Temel İSG',
            'tehlike_sinifi' => 'tehlikeli',
            'gecme_puani' => 70,
            'aktif' => true,
        ]);
        EgitimAtamasi::create([
            'egitim_paketi_id' => $paket->id,
            'calisan_id' => $calisanA->id,
            'atayan_user_id' => $user->id,
            'atandi_at' => now(),
            'durum' => 'atandi',
        ]);

        // Başka bir çalışana atanmış DÖF
        $baskasininDofu = SahaBulgusu::create([
            'firma_id' => $firma->id,
            'bolum' => 'Depo',
            'uygunsuzluk' => 'Raf sabitlemesi eksik',
            'sorumlu' => 'Hasan Demir',
            'durum' => 'acik',
            'oncelik' => 'yuksek',
        ]);

        Filament::setCurrentPanel(Filament::getPanel('portal'));
        $this->actingAs($calisanA, 'calisan');

        Livewire::test(Egitimlerim::class)
            ->callAction('calisanDofKanit', data: [
                'not' => 'Yetkisiz kapatma denemesi',
            ], arguments: [
                'id' => $baskasininDofu->id,
            ]);

        $baskasininDofu->refresh();
        $this->assertNull($baskasininDofu->isveren_kapanis_talebi_at);
        $this->assertSame('acik', $baskasininDofu->durum);
    }
}
