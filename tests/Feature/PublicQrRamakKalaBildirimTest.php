<?php

namespace Tests\Feature;

use App\Filament\Pages\QrBildirimNoktalari;
use App\Models\Bildirim;
use App\Models\Firma;
use App\Models\IsyeriHesabi;
use App\Models\QrBildirimNoktasi;
use App\Models\SahaBulgusu;
use App\Models\User;
use App\Support\WhatsAppCloudServisi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class PublicQrRamakKalaBildirimTest extends TestCase
{
    use RefreshDatabase;

    private User $uzman;

    private Firma $firma;

    private IsyeriHesabi $isyeriHesap;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Mail::fake();

        $this->uzman = User::factory()->create([
            'name' => 'Mehmet Özdemir',
            'email' => 'uzman@mehse.test',
            'telefon' => '0532 111 22 33',
        ]);

        $this->firma = Firma::factory()->for($this->uzman)->create([
            'unvan' => 'Anadolu Metal Sanayi A.Ş.',
            'eposta' => 'isveren@anadolumetal.test',
            'telefon' => '0542 444 55 66',
            'aktif' => true,
        ]);

        $this->isyeriHesap = IsyeriHesabi::firmaIcin($this->firma);
    }

    public function test_admin_ekrani_firma_ve_bolum_icin_benzersiz_token_ve_svg_png_qr_uretir(): void
    {
        $this->actingAs($this->uzman);

        Livewire::test(QrBildirimNoktalari::class)
            ->set('firmaId', $this->firma->id)
            ->set('bolum', 'Pres Hattı')
            ->set('aciklama', 'Giriş panosu yanı')
            ->call('noktaOlustur')
            ->assertHasNoErrors();

        $nokta = QrBildirimNoktasi::sole();
        $this->assertSame('Pres Hattı', $nokta->bolum);
        $this->assertSame(24, strlen($nokta->token));
        $this->assertStringContainsString('/bildir/'.$nokta->token, $nokta->bildirimUrl());

        // SVG ve PNG QR kodları indirilebilir ve geçerli formatta döner
        $svgYanit = $this->get(route('mehse.qr-bildirim.svg', $nokta))->assertOk();
        $this->assertStringContainsString('image/svg+xml', (string) $svgYanit->headers->get('Content-Type'));
        $this->assertStringContainsString('<svg', $svgYanit->getContent());

        $pngYanit = $this->get(route('mehse.qr-bildirim.png', $nokta))->assertOk();
        $this->assertStringContainsString('image/png', (string) $pngYanit->headers->get('Content-Type'));
        $this->assertStringStartsWith("\x89PNG", $pngYanit->getContent());

        // Başka bir kullanıcı bu QR görsellerini indiremez (403)
        $baska = User::factory()->kisitli()->create();
        $this->actingAs($baska);
        $this->get(route('mehse.qr-bildirim.svg', $nokta))->assertForbidden();
        $this->get(route('mehse.qr-bildirim.png', $nokta))->assertForbidden();
    }

    public function test_public_bildirim_formu_db_eposta_ve_whatsapp_cloud_api_bildirimi_gonderir(): void
    {
        config([
            'services.whatsapp.enabled' => true,
            'services.whatsapp.api_version' => 'v21.0',
            'services.whatsapp.phone_number_id' => '109876543210',
            'services.whatsapp.access_token' => 'test-wa-token-secret',
            'services.whatsapp.base_url' => 'https://graph.facebook.com',
            'services.whatsapp.template_name' => '',
        ]);

        Http::fake([
            'https://graph.facebook.com/v21.0/109876543210/messages' => Http::response([
                'messaging_product' => 'whatsapp',
                'messages' => [['id' => 'wamid.test123']],
            ], 200),
        ]);

        // Firmaya atanmış ikinci bir İSG uzmanı ekleyelim (kullanici_firmalar)
        $atananUzman = User::factory()->kisitli()->create([
            'name' => 'Ayşe Kaya',
            'email' => 'ayse.kaya@mehse.test',
            'telefon' => '0555 777 88 99',
        ]);
        DB::table('kullanici_firmalar')->insert([
            'user_id' => $atananUzman->id,
            'firma_id' => $this->firma->id,
        ]);

        $nokta = QrBildirimNoktasi::create([
            'firma_id' => $this->firma->id,
            'bolum' => 'B Blok İskele',
            'aciklama' => '3. kat merdiven girişi',
            'aktif' => true,
        ]);

        // Giriş yapmadan (public) form açılır
        $this->get(route('qr.bildir.goster', ['token' => $nokta->token]))
            ->assertOk()
            ->assertSee('Anadolu Metal Sanayi A.Ş.')
            ->assertSee('B Blok İskele')
            ->assertSee('Ramak Kala')
            ->assertSee('Tehlikeli Durum')
            ->assertSee('Anonim Bildirim');

        // Giriş yapmadan fotoğraflı ve anonim Tehlikeli Durum bildirimi gönderilir
        $this->withServerVariables(['HTTP_CF_CONNECTING_IP' => '185.90.10.20'])
            ->post(route('qr.bildir.kaydet', ['token' => $nokta->token]), [
                'bildirim_turu' => 'tehlikeli_durum',
                'aciliyet' => 'kritik',
                'aciklama' => 'İskele kenarında korkuluk borusu gevşemiş, düşme tehlikesi oluşturuyor.',
                'anonim' => '1',
                'foto' => UploadedFile::fake()->image('iskele.jpg'),
            ])
            ->assertRedirect(route('qr.bildir.goster', ['token' => $nokta->token]))
            ->assertSessionHas('basarili');

        // 1. Saha Bulgusu kaydedildi ve sayaç arttı
        $bulgu = SahaBulgusu::sole();
        $this->assertSame($this->firma->id, $bulgu->firma_id);
        $this->assertSame('B Blok İskele', $bulgu->bolum);
        $this->assertSame('qr', $bulgu->kaynak);
        $this->assertStringContainsString('Anonim bildirim', $bulgu->uygunsuzluk);
        $this->assertCount(1, $bulgu->fotograflar);
        Storage::disk('public')->assertExists($bulgu->fotograflar[0]);
        $this->assertSame(1, $nokta->fresh()->bildirim_sayisi);

        // 2. (a) Sistem içi bildirim (database notifications): İşveren + Firma sahibi uzman + Atanan uzman
        $this->assertSame(1, $this->isyeriHesap->notifications()->count());
        $this->assertSame(1, $this->uzman->notifications()->count());
        $this->assertSame(1, $atananUzman->notifications()->count());
        $this->assertSame($bulgu->bulgu_no, $this->uzman->notifications()->first()->data['bulgu_no']);

        // MEHSE üst çubuk bildirim ziline de (bildirimler tablosu) kayıt düştü
        $this->assertSame(2, Bildirim::query()->where('anahtar', 'qr-bildirim-'.$bulgu->id)->count());

        // 3. (c) WhatsApp Cloud API üzerinden İşveren (905424445566), Sahip Uzman (905321112233) ve Atanan Uzman (905557778899) mesaj aldı
        Http::assertSentCount(3);
        Http::assertSent(fn ($req) => $req->hasHeader('Authorization', 'Bearer test-wa-token-secret') && $req['to'] === '905424445566');
        Http::assertSent(fn ($req) => $req['to'] === '905321112233');
        Http::assertSent(fn ($req) => $req['to'] === '905557778899');
    }

    public function test_rate_limit_ve_pasif_token_ve_honeypot_korumasi(): void
    {
        $nokta = QrBildirimNoktasi::create([
            'firma_id' => $this->firma->id,
            'bolum' => 'Kaynak Atölyesi',
            'aktif' => true,
        ]);

        // Honeypot doluysa sessizce yutar, kayıt açmaz
        $this->withServerVariables(['HTTP_CF_CONNECTING_IP' => '198.51.100.44'])
            ->post(route('qr.bildir.kaydet', ['token' => $nokta->token]), [
                'website_url' => 'https://spam.example',
                'bildirim_turu' => 'ramak_kala',
                'aciklama' => 'Bot spam denemesi metni burada yer alıyor.',
                'anonim' => '1',
            ])
            ->assertRedirect();
        $this->assertSame(0, SahaBulgusu::count());

        // 5 dakikada/1 dakikada 5 limit → 6. istek 429 Too Many Requests döner
        for ($i = 1; $i <= 5; $i++) {
            $this->withServerVariables(['HTTP_CF_CONNECTING_IP' => '203.0.113.55'])
                ->post(route('qr.bildir.kaydet', ['token' => $nokta->token]), [
                    'bildirim_turu' => 'ramak_kala',
                    'aciklama' => "Ramak kala deneme #{$i} — kablo geçişi takılma riski.",
                    'anonim' => '1',
                ])
                ->assertRedirect();
        }

        $this->withServerVariables(['HTTP_CF_CONNECTING_IP' => '203.0.113.55'])
            ->post(route('qr.bildir.kaydet', ['token' => $nokta->token]), [
                'bildirim_turu' => 'ramak_kala',
                'aciklama' => 'Altıncı istek rate limit nedeniyle engellenmelidir.',
                'anonim' => '1',
            ])
            ->assertStatus(429);

        // Pasif token 404 döner
        $nokta->update(['aktif' => false]);
        $this->get(route('qr.bildir.goster', ['token' => $nokta->token]))->assertNotFound();

        // Telefon normalizasyonu doğrulaması
        $this->assertSame('905321112233', WhatsAppCloudServisi::telefonNormalize('0 (532) 111 22 33'));
        $this->assertSame('905424445566', WhatsAppCloudServisi::telefonNormalize('+90 542-444-5566'));
    }
}
