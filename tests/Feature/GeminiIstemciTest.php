<?php

namespace Tests\Feature;

use App\Filament\Pages\Ayarlar;
use App\Models\User;
use App\Support\GeminiIstemci;
use App\Support\GeminiTalimatUretici;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * GeminiIstemci dayanıklılık testleri:
 *  - 503/429/404 geçici hatalarında yedek modele geçiş
 *  - Zaman aşımında (ConnectionException) yedek modele geçiş
 *  - Model+anahtar bazlı soğuma (circuit breaker) ile kotası dolan modeli atlama
 *  - Çoklu API anahtarı rotasyonu (GEMINI_YEDEK_ANAHTARLAR + Ayarlar paneli şifreli depo)
 *  - Tekrar eden metin/JSON istemlerinde önbellek (fotoğraflı isteklerde önbellek kapalı)
 *  - Bozuk/boş JSON yanıtında yedek modele geçiş
 */
class GeminiIstemciTest extends TestCase
{
    use RefreshDatabase;

    private ?string $geciciPanelDosyasi = null;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        GeminiIstemci::$testOnbellekAktif = false;
        GeminiIstemci::$testPanelDosyasi = null;
        config([
            'services.gemini.key' => 'test',
            'services.gemini.yedek_anahtarlar' => [],
            'services.gemini.model' => 'ana',
            'services.gemini.yedek_modeller' => ['yedek1', 'yedek2'],
            'services.gemini.onbellek_saat' => 24,
        ]);
    }

    protected function tearDown(): void
    {
        GeminiIstemci::$testOnbellekAktif = false;
        GeminiIstemci::$testPanelDosyasi = null;
        if ($this->geciciPanelDosyasi && is_file($this->geciciPanelDosyasi)) {
            @unlink($this->geciciPanelDosyasi);
        }
        parent::tearDown();
    }

    public function test_ana_model_yogunsa_yedek_modelle_uretilir(): void
    {
        Http::fake([
            '*models/ana:*' => Http::response(['error' => ['code' => 503, 'message' => 'high demand']], 503),
            '*models/yedek1:*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => '["Madde 1","Madde 2"]']]]]]]),
        ]);

        $this->assertSame(['Madde 1', 'Madde 2'], GeminiTalimatUretici::uret('Forklift', 'Makine', []));
        Http::assertSentCount(2);
    }

    public function test_kalici_hatada_yedek_denenmez(): void
    {
        Http::fake(['*' => Http::response(['error' => 'gecersiz'], 400)]);

        $this->assertSame(400, GeminiIstemci::post(['contents' => []], 10)->status());
        Http::assertSentCount(1);
    }

    public function test_kapatilmis_modelde_yedek_denenir(): void
    {
        Http::fake([
            '*models/ana:*' => Http::response(['error' => ['code' => 404, 'message' => 'no longer available']], 404),
            '*models/yedek1:*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => '["Madde 1"]']]]]]]),
        ]);

        $this->assertSame(['Madde 1'], GeminiTalimatUretici::uret('Forklift', 'Makine', []));
    }

    public function test_tum_modeller_yogunsa_son_yanit_doner(): void
    {
        Http::fake(['*' => Http::response(['error' => 'yogun'], 503)]);

        $this->assertSame([], GeminiTalimatUretici::uret('Forklift', 'Makine', []));
        Http::assertSentCount(3);
    }

    public function test_zaman_asiminda_yedek_modele_gecer(): void
    {
        $denenen = [];
        Http::fake(function ($request) use (&$denenen) {
            $denenen[] = $request->url();
            if (str_contains($request->url(), 'models/ana:')) {
                throw new ConnectionException('cURL error 28: Operation timed out');
            }

            return Http::response(['candidates' => [['content' => ['parts' => [['text' => '["Kural 1"]']]]]]]);
        });

        $this->assertSame(['Kural 1'], GeminiTalimatUretici::uret('Vinç', 'Kaldırma', []));
        $this->assertCount(2, $denenen);
        $this->assertStringContainsString('models/ana:', $denenen[0]);
        $this->assertStringContainsString('models/yedek1:', $denenen[1]);
    }

    public function test_kota_dolan_model_sogumaya_alinir_ve_sonraki_istekte_atlanir(): void
    {
        Http::fake([
            '*models/ana:*' => Http::response(['error' => ['code' => 429, 'message' => 'Quota exceeded for GenerateRequestsPerDay']], 429),
            '*models/yedek1:*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => '["Kural A"]']]]]]]),
        ]);

        // İlk çağrı: ana (429 -> soğumaya alınır) + yedek1 (200) = 2 istek
        $this->assertSame(['Kural A'], GeminiTalimatUretici::uret('Kaynak', 'Metal', []));
        // İkinci çağrı: ana soğumada olduğu için doğrudan yedek1'e gider = +1 istek (toplam 3)
        $this->assertSame(['Kural A'], GeminiTalimatUretici::uret('Torna', 'Metal', []));

        Http::assertSentCount(3);
        $ozet = GeminiIstemci::durumOzeti();
        $this->assertContains('ana', $ozet['sogumada_modeller']);
    }

    public function test_yedek_api_anahtari_429_durumunda_devreye_girer(): void
    {
        config([
            'services.gemini.key' => 'anahtar-1',
            'services.gemini.yedek_anahtarlar' => ['anahtar-2'],
            'services.gemini.model' => 'tek-model',
            'services.gemini.yedek_modeller' => [],
        ]);

        Http::fake(function ($request) {
            if ($request->header('x-goog-api-key')[0] === 'anahtar-1') {
                return Http::response(['error' => ['code' => 429, 'message' => 'quota']], 429);
            }

            return Http::response(['candidates' => [['content' => ['parts' => [['text' => '["Yedek Anahtar Yanıtı"]']]]]]]);
        });

        $this->assertSame(['Yedek Anahtar Yanıtı'], GeminiTalimatUretici::uret('Pres', 'Metal', []));
        Http::assertSentCount(2);
    }

    public function test_metin_istemleri_onbelleklenir_fotografli_istemler_onbelleklenmez(): void
    {
        GeminiIstemci::$testOnbellekAktif = true;

        Http::fake([
            '*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => '["Önbellekli Kural"]']]], 'finishReason' => 'STOP']]]),
        ]);

        $metinGovde = [
            'contents' => [['role' => 'user', 'parts' => [['text' => 'Aynı metin istemi']]]],
            'generationConfig' => ['responseMimeType' => 'application/json'],
        ];

        $this->assertSame(200, GeminiIstemci::post($metinGovde, 15)->status());
        $ikinci = GeminiIstemci::post($metinGovde, 15);
        $this->assertSame(200, $ikinci->status());
        $this->assertSame('HIT', $ikinci->header('X-Gemini-Cache'));
        Http::assertSentCount(1);

        // Fotoğraflı (inlineData) istekler önbelleklenmez — her seferinde API'ye gider
        $fotoGovde = [
            'contents' => [['role' => 'user', 'parts' => [
                ['text' => 'Fotoğrafı incele'],
                ['inlineData' => ['mimeType' => 'image/jpeg', 'data' => base64_encode('img')]],
            ]]],
        ];

        GeminiIstemci::post($fotoGovde, 15);
        GeminiIstemci::post($fotoGovde, 15);
        Http::assertSentCount(3);
    }

    public function test_bozuk_json_donen_modelden_yedek_modele_gecer(): void
    {
        Http::fake([
            '*models/ana:*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => 'Here is the JSON requested: ```json']]], 'finishReason' => 'STOP']]]),
            '*models/yedek1:*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => '["Temiz JSON"]']]], 'finishReason' => 'STOP']]]),
        ]);

        $this->assertSame(['Temiz JSON'], GeminiTalimatUretici::uret('Boya', 'Kimya', []));
        Http::assertSentCount(2);
    }

    public function test_panel_yedek_anahtari_sifreli_saklanir_ve_oncelik_sirasina_gore_kullanilir(): void
    {
        $this->geciciPanelDosyasi = tempnam(sys_get_temp_dir(), 'gem-enc-');
        @unlink($this->geciciPanelDosyasi);
        GeminiIstemci::$testPanelDosyasi = $this->geciciPanelDosyasi;

        config(['services.gemini.key' => 'env-anahtar-1']);

        $this->assertSame(1, GeminiIstemci::panelDepoKaydet(['AIzaSyUcretliAnahtar9999'], true));
        $hamDosya = (string) file_get_contents($this->geciciPanelDosyasi);
        $this->assertStringNotContainsString('AIzaSyUcretliAnahtar9999', $hamDosya);
        $this->assertSame(['AIzaSyUcretliAnahtar9999', 'env-anahtar-1'], GeminiIstemci::anahtarlar());

        // Öncelik kapatılırsa .env anahtarı 1. sırada, panel yedek anahtarı 2. sırada olur
        GeminiIstemci::panelDepoKaydet(['AIzaSyUcretliAnahtar9999'], false);
        $this->assertSame(['env-anahtar-1', 'AIzaSyUcretliAnahtar9999'], GeminiIstemci::anahtarlar());
    }

    public function test_ayarlar_ekranindan_sadece_sahip_yedek_anahtar_ekleyebilir_ve_gecersiz_anahtar_reddedilir(): void
    {
        $this->geciciPanelDosyasi = tempnam(sys_get_temp_dir(), 'gem-ui-');
        @unlink($this->geciciPanelDosyasi);
        GeminiIstemci::$testPanelDosyasi = $this->geciciPanelDosyasi;

        $sahip = User::factory()->create(['rol' => 'sahip', 'aktif' => true]);
        $uzman = User::factory()->create(['rol' => 'uzman', 'aktif' => true]);

        // Sahip olmayan kullanıcı Gemini anahtar aksiyonunu göremez
        $this->actingAs($uzman);
        Livewire::test(Ayarlar::class)->assertActionHidden('geminiAyarlari');

        // Sahip kullanıcı geçersiz anahtar girerse test başarısız olur ve kaydedilmez; geçerli anahtar kaydedilir
        $this->actingAs($sahip);
        Http::fake(function ($request) {
            if (($request->header('x-goog-api-key')[0] ?? '') === 'AIzaSyGecerliYeniAnahtar7777') {
                return Http::response(['candidates' => [['content' => ['parts' => [['text' => 'OK']]]]]]);
            }

            return Http::response(['error' => ['message' => 'API key not valid']], 400);
        });

        Livewire::test(Ayarlar::class)
            ->assertActionVisible('geminiAyarlari')
            ->callAction('geminiAyarlari', data: [
                'yeni_anahtarlar' => 'BOZUK_ANAHTAR_12345',
                'oncelikli' => true,
                'test_et' => true,
                'mevcutlari_temizle' => false,
            ])
            ->assertNotified();

        $this->assertSame([], GeminiIstemci::panelDepoOku()['anahtarlar']);

        // Geçerli anahtar canlı testten geçip şifreli olarak kaydedilir
        Livewire::test(Ayarlar::class)
            ->callAction('geminiAyarlari', data: [
                'yeni_anahtarlar' => 'AIzaSyGecerliYeniAnahtar7777',
                'oncelikli' => true,
                'test_et' => true,
                'mevcutlari_temizle' => false,
            ])
            ->assertHasNoActionErrors()
            ->assertNotified();

        $this->assertSame(['AIzaSyGecerliYeniAnahtar7777'], GeminiIstemci::panelDepoOku()['anahtarlar']);
    }
}
