<?php

namespace Tests\Feature;

use App\Models\Firma;
use App\Models\IsyeriHesabi;
use App\Models\SahaBulgusu;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PwaOfflineSahaTest extends TestCase
{
    use RefreshDatabase;

    private function sahtePng(string $ad = 'saha-kanit.png'): UploadedFile
    {
        $gd = imagecreatetruecolor(32, 32);
        ob_start();
        imagepng($gd);
        $icerik = (string) ob_get_clean();
        imagedestroy($gd);

        return UploadedFile::fake()->createWithContent($ad, $icerik)->mimeType('image/png');
    }

    public function test_manifest_sw_ve_offline_html_gecerli_icerik_ve_mime_ile_doner(): void
    {
        $manifestYanit = $this->get('/manifest.webmanifest');
        $manifestYanit->assertOk();
        $this->assertStringContainsString('application/manifest+json', (string) $manifestYanit->headers->get('Content-Type'));

        $manifest = json_decode(file_get_contents(public_path('manifest.webmanifest')), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('MEHSE İSG Saha', $manifest['name']);
        $this->assertSame('MEHSE', $manifest['short_name']);
        $this->assertSame('standalone', $manifest['display']);
        $this->assertSame('#0F172A', $manifest['theme_color']);
        $this->assertSame('#F8FAFC', $manifest['background_color']);
        $this->assertSame('/admin', $manifest['start_url']);

        $swYanit = $this->get('/sw.js');
        $swYanit->assertOk();
        $this->assertStringContainsString('javascript', (string) $swYanit->headers->get('Content-Type'));
        $swIcerik = file_get_contents(public_path('sw.js'));
        $this->assertStringContainsString("if (istek.method !== 'GET') return;", $swIcerik);
        $this->assertStringContainsString('HASSAS_YOL', $swIcerik);
        $this->assertStringContainsString('saglik|muayene|tahlil|ek-2', $swIcerik);
        $this->assertStringContainsString('offline.html', $swIcerik);

        $offlineYanit = $this->get('/offline.html');
        $offlineYanit->assertOk();
        $this->assertStringContainsString('text/html', (string) $offlineYanit->headers->get('Content-Type'));
        $offlineIcerik = file_get_contents(public_path('offline.html'));
        $this->assertStringContainsString('#0F172A', $offlineIcerik);
        $this->assertStringContainsString('#EA580C', $offlineIcerik);
        $this->assertStringContainsString('mehse_offline_dof', $offlineIcerik);
    }

    public function test_head_ayarlar_manifest_theme_color_ve_guvenli_sw_kaydi_icerir(): void
    {
        $blade = file_get_contents(resource_path('views/filament/components/head-ayarlar.blade.php'));
        $this->assertStringContainsString('rel="manifest"', $blade);
        $this->assertStringContainsString('manifest.webmanifest', $blade);
        $this->assertStringContainsString('<meta name="theme-color" content="#0F172A">', $blade);
        $this->assertStringContainsString("serviceWorker", $blade);
        $this->assertStringContainsString("asset('sw.js')", $blade);

        $this->get('/admin/login')
            ->assertOk()
            ->assertSee('<meta name="theme-color" content="#0F172A">', false)
            ->assertSee('rel="manifest"', false)
            ->assertSee(asset('manifest.webmanifest'), false)
            ->assertSee('navigator.serviceWorker.register', false);
    }

    public function test_offline_saha_js_modulu_ve_sayfa_baglanti_cubugu_mevcuttur(): void
    {
        $js = file_get_contents(resource_path('js/offline-saha.js'));
        $this->assertStringContainsString("const DB_ADI = 'mehse_offline_dof'", $js);
        $this->assertStringContainsString('navigator.onLine', $js);
        $this->assertStringContainsString("window.addEventListener('online'", $js);
        $this->assertStringContainsString('X-CSRF-TOKEN', $js);

        $uzman = User::factory()->create(['rol' => 'uzman', 'aktif' => true]);
        $uzman->sayfaYetkileri()->create(['sayfa_anahtari' => 'hizli-saha-bulgusu']);
        Firma::factory()->for($uzman)->create(['aktif' => true]);

        $this->actingAs($uzman, 'web');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->get('/admin/hizli-saha-bulgusu')
            ->assertOk()
            ->assertSee('id="mehse-offline-saha"', false)
            ->assertSee(route('mehse.saha-bulgulari.offline-kaydet'), false)
            ->assertSee('Çevrimiçi')
            ->assertSee('data-offline-gonder-btn', false);
    }

    public function test_cevrimdisi_bulgu_gonderim_ucu_yalnizca_yetkili_uzmana_aciktir_ve_tenant_izolasyonunu_korur(): void
    {
        Storage::fake('public');

        $uzmanA = User::factory()->create(['rol' => 'uzman', 'aktif' => true]);
        $uzmanA->sayfaYetkileri()->create(['sayfa_anahtari' => 'hizli-saha-bulgusu']);
        $yetkisizUzman = User::factory()->create(['rol' => 'uzman', 'aktif' => true]);
        $uzmanB = User::factory()->create(['rol' => 'uzman', 'aktif' => true]);
        $hekim = User::factory()->create(['rol' => 'isyeri_hekimi', 'aktif' => true]);

        $firmaA = Firma::factory()->for($uzmanA)->create(['aktif' => true]);
        $firmaB = Firma::factory()->for($uzmanB)->create(['aktif' => true]);
        $isverenA = IsyeriHesabi::firmaIcin($firmaA);
        $isverenA->forceFill(['aktif' => true, 'sifre_degistirmeli' => false])->save();

        $uc = route('mehse.saha-bulgulari.offline-kaydet');

        // 1) Misafir kullanıcı reddedilir (401 JSON)
        $this->postJson($uc, [
            'firma_id' => $firmaA->id,
            'uygunsuzluk' => 'Misafir bulgu denemesi',
        ])->assertUnauthorized();

        // 2) Sayfa yetkisi olmayan kısıtlı uzman reddedilir (403)
        $this->actingAs($yetkisizUzman, 'web')
            ->postJson($uc, [
                'firma_id' => $firmaA->id,
                'uygunsuzluk' => 'Yetkisiz uzman saha bulgusu',
            ])
            ->assertForbidden();

        // 2) İşyeri hekimi bu saha bulgusu ucuna erişemez (403 — rol/KVKK sınırı)
        $this->actingAs($hekim, 'web')
            ->postJson($uc, [
                'firma_id' => $firmaA->id,
                'uygunsuzluk' => 'Hekim yetkisiz saha bulgusu',
            ])
            ->assertForbidden();

        // 3) İşveren (isyeri guard) uzman saha bulgusu ucuna erişemez (403)
        auth('web')->logout();
        $this->actingAs($isverenA, 'isyeri')
            ->postJson($uc, [
                'firma_id' => $firmaA->id,
                'uygunsuzluk' => 'İşveren yetkisiz saha bulgusu',
            ])
            ->assertForbidden();

        // 4) Uzman A başka kiracının firmasına (Firma B) bulgu gönderemez (403 tenant izolasyonu)
        auth('isyeri')->logout();
        $this->actingAs($uzmanA, 'web');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->postJson($uc, [
            'firma_id' => $firmaB->id,
            'uygunsuzluk' => 'Çapraz kiracı saha bulgusu denemesi',
        ])->assertForbidden();

        // 5) Uzman A kendi firmasına fotoğraflı çevrimdışı taslağı başarıyla kaydeder (201)
        $yanit = $this->post($uc, [
            'firma_id' => $firmaA->id,
            'uygunsuzluk' => 'Bodrum kat elektrik panosu önünde yalıtkan paspas yok',
            'bolum' => 'Bodrum Kat',
            'gozlem_konumu' => 'Ana Pano Odası',
            'olasilik' => 4,
            'siddet' => 5,
            'oncelik' => 'kritik',
            'aksiyon' => 'TS EN 61111 yalıtkan paspas serilecek',
            'olusturma_zamani' => now()->toIso8601String(),
            'fotograflar' => [$this->sahtePng('pano-offline.png')],
        ], ['Accept' => 'application/json']);

        $yanit->assertCreated()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('skor', 20)
            ->assertJsonPath('foto_sayisi', 1);

        $bulgu = SahaBulgusu::query()->findOrFail($yanit->json('id'));
        $this->assertSame($firmaA->id, $bulgu->firma_id);
        $this->assertSame('cevrimdisi', $bulgu->kaynak);
        $this->assertSame('Bodrum Kat', $bulgu->bolum);
        $this->assertCount(1, $bulgu->fotograflar ?? []);
        Storage::disk('public')->assertExists($bulgu->fotograflar[0]);
    }
}
