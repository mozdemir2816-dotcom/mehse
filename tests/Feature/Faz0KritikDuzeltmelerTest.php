<?php

namespace Tests\Feature;

use App\Models\Firma;
use App\Models\KkdMatrisi;
use App\Models\SahaBulgusu;
use App\Models\User;
use App\Support\WhatsAppCloudServisi;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class Faz0KritikDuzeltmelerTest extends TestCase
{
    use RefreshDatabase;

    /** 1. Queue database retry_after değeri worker timeout (180 sn) değerinden büyük (240 sn) olmalı. */
    public function test_queue_database_retry_after_240_saniye(): void
    {
        $retryAfter = config('queue.connections.database.retry_after');

        $this->assertSame(240, $retryAfter);
        $this->assertGreaterThan(180, $retryAfter);
    }

    /** 2. WhatsAppCloudServisi geçici 5xx / bağlantı hatalarında exception fırlatır; 4xx / not_configured'da ['ok'=>false] döner. */
    public function test_whatsapp_5xx_ve_ag_hatasinda_exception_firlatir_4xx_ve_yapilandirilmamista_false_doner(): void
    {
        // a) Yapılandırılmamış (not_configured) -> exception yok, ok=false
        config([
            'services.whatsapp.enabled' => false,
            'services.whatsapp.phone_number_id' => null,
            'services.whatsapp.access_token' => null,
        ]);
        $bosSonuc = WhatsAppCloudServisi::gonder('05551234567', 'Test');
        $this->assertFalse($bosSonuc['ok']);
        $this->assertSame('not_configured', $bosSonuc['reason']);

        // Aktif yapılandırma
        config([
            'services.whatsapp.enabled' => true,
            'services.whatsapp.phone_number_id' => '1234567890',
            'services.whatsapp.access_token' => 'test-token',
            'services.whatsapp.template_name' => '',
        ]);

        // b) Kalıcı HTTP 400 -> exception yok, ok=false, reason=api_error
        Http::fake([
            'https://graph.facebook.com/*' => Http::response(['error' => ['message' => 'Bad Request']], 400),
        ]);
        $dortYuz = WhatsAppCloudServisi::gonder('05551234567', 'Test 400');
        $this->assertFalse($dortYuz['ok']);
        $this->assertSame(400, $dortYuz['status']);
        $this->assertSame('api_error', $dortYuz['reason']);

        // c) Geçici HTTP 503 -> RuntimeException fırlatır (KuyrukDayanikli retry tetiklensin)
        Http::fake([
            'https://graph.facebook.com/*' => Http::response(['error' => 'Service Unavailable'], 503),
        ]);
        try {
            WhatsAppCloudServisi::gonder('05551234567', 'Test 503');
            $this->fail('HTTP 503 yanıtında RuntimeException fırlatılmalıydı.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('503', $e->getMessage());
        }

        // d) Geçici bağlantı/timeout hatası -> RuntimeException fırlatır
        Http::fake([
            'https://graph.facebook.com/*' => fn () => throw new ConnectionException('Connection timed out'),
        ]);
        try {
            WhatsAppCloudServisi::gonder('05551234567', 'Test timeout');
            $this->fail('Bağlantı/timeout hatasında RuntimeException fırlatılmalıydı.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('bağlantı hatası', $e->getMessage());
        }
    }

    /** 3. DÖF onay/ret uçları başka firmanın AÇIK kaydında dahi 422 yerine önce 403 Forbidden döner (IDOR bilgi sızıntısı önlenir). */
    public function test_dof_onay_ve_ret_yetki_kontrolu_status_kontrolunden_once_calisir(): void
    {
        $sahip = User::factory()->create(['rol' => 'sahip']);
        $yetkisizUzman = User::factory()->kisitli()->create(['rol' => 'uzman', 'aktif' => true]);

        $firma = Firma::factory()->for($sahip)->create(['aktif' => true]);
        $bulgu = SahaBulgusu::create([
            'firma_id' => $firma->id,
            'user_id' => $sahip->id,
            'bulgu_no' => 'DOF-2026-9901',
            'bolum' => 'Atölye A',
            'uygunsuzluk' => 'Korkuluk eksikliği.',
            'durum' => 'acik', // Onay beklemiyor — eski sırada 422 dönüp durumu sızdırırdı!
        ]);

        $this->actingAs($yetkisizUzman, 'web');

        $this->postJson(route('mehse.dof.kapat', $bulgu))
            ->assertForbidden();

        $this->postJson(route('mehse.dof.reddet', $bulgu), [
            'rejection_reason' => 'Fotoğraf yetersiz',
        ])->assertForbidden();
    }

    /** 4. Firma NACE normalizasyonu ve KkdMatrisi rakam bazlı önek karşılaştırması. */
    public function test_firma_nace_kayitta_normalize_edilir_ve_kkd_matrisi_rakam_bazli_eslesir(): void
    {
        $sahip = User::factory()->create(['rol' => 'sahip']);

        $firma = Firma::factory()->for($sahip)->create([
            'nace_kodu' => '02.10 01',
        ]);
        $this->assertSame('02.10.01', $firma->fresh()->nace_kodu);

        $firma2 = Firma::factory()->for($sahip)->create([
            'nace_kodu' => '412002',
        ]);
        $this->assertSame('41.20.02', $firma2->fresh()->nace_kodu);

        // KkdMatrisi boşluklu / noktasız / standart NACE kodlarında aynı önerilen bölümleri üretmeli
        $standart = KkdMatrisi::onerilenBolumler('41.20.02');
        $bosluklu = KkdMatrisi::onerilenBolumler('41.20 02');
        $noktasiz = KkdMatrisi::onerilenBolumler('412002');

        $this->assertNotEmpty($standart);
        $this->assertSame($standart, $bosluklu);
        $this->assertSame($standart, $noktasiz);
    }

    /** 5. İşyeri Hekimi Profilim sayfasına ve kendi kaşe/imza görsel ucuna erişebilir; tıbbi belge mesajı doğru. */
    public function test_isyeri_hekimi_profilim_erisimi_ve_tibbi_belge_mesaji(): void
    {
        $hekim = User::factory()->create(['rol' => 'isyeri_hekimi', 'aktif' => true]);
        $this->actingAs($hekim, 'web');

        $this->get('/admin/profilim')->assertOk();

        // Kaşe dosyası henüz yoksa 404 dönmeli, kesinlikle 403 Forbidden olmamalı
        $yanit = $this->get(route('mehse.uzman-gorsel', ['tur' => 'kase']));
        $this->assertNotSame(403, $yanit->getStatusCode());

        // Profilim.php kaynak kodunda eski "Hekim veya DSP erişebilir" ifadesi kalmamış olmalı
        $profilimKod = file_get_contents(app_path('Filament/Pages/Profilim.php'));
        $this->assertStringNotContainsString('Hekim veya DSP', (string) $profilimKod);
        $this->assertStringContainsString('yalnızca İşyeri Hekimi erişebilir', (string) $profilimKod);
    }

    /** 6. Sidebar kısaltılmış grup ve öğe etiketleri Admin panelinde eksiksiz görünür. */
    public function test_sidebar_kisaltilmis_etiketler(): void
    {
        $sahip = User::factory()->create(['rol' => 'sahip']);
        $this->actingAs($sahip, 'web');
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $nav = collect(Filament::getNavigation());
        $gruplar = $nav->map(fn ($g) => (string) $g->getLabel())->all();
        $etiketler = $nav->flatMap(fn ($g) => $g->getItems())->map(fn ($i) => $i->getLabel())->all();

        $this->assertContains('2. Plan ve Dokümanlar', $gruplar);
        $this->assertNotContains('2. Zorunlu Plan ve Dokümanlar', $gruplar);

        foreach ([
            'Yıllık Planlar',
            'QR Ramak Kala',
            'Periyodik Kontroller',
            'Sağlık Muayeneleri',
            'Kurul, Temsilci & Atamalar',
        ] as $etiket) {
            $this->assertContains($etiket, $etiketler);
        }
    }
}
