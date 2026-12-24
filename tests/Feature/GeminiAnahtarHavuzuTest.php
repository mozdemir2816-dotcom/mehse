<?php

namespace Tests\Feature;

use App\Models\Firma;
use App\Models\User;
use App\Services\AiDofAnalizServisi;
use App\Services\AiKurulOzetiServisi;
use App\Support\GeminiAnahtarHavuzu;
use App\Support\GeminiIstemci;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * Merkezi Gemini / AI İSG Çoklu API Anahtarı Havuzu (Key Rotation & Cooldown Fallback) testleri.
 */
class GeminiAnahtarHavuzuTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        GeminiAnahtarHavuzu::sogumalariTemizle();
    }

    public function test_birinci_anahtar_429_verince_sogumaya_alinir_logda_gizli_anahtar_yazmaz_ve_ikinciye_gecer(): void
    {
        config([
            'services.ai_isg.enabled' => true,
            'services.ai_isg.provider' => 'gemini',
            'services.ai_isg.api_key' => null,
            'services.ai_isg.api_keys' => ['GIZLI_KEY_AAA', 'GIZLI_KEY_BBB', 'GIZLI_KEY_CCC'],
            'services.ai_isg.model' => 'gemini-2.5-flash',
            'services.ai_isg.base_url' => 'https://generativelanguage.googleapis.com/v1beta',
        ]);

        $logKayitlari = [];
        Log::listen(function ($olay) use (&$logKayitlari): void {
            $logKayitlari[] = $olay->message.' '.json_encode($olay->context, JSON_UNESCAPED_UNICODE);
        });

        $denenenAnahtarlar = [];
        Http::fake([
            'generativelanguage.googleapis.com/*' => function (HttpClientRequest $req) use (&$denenenAnahtarlar) {
                $key = $req->header('x-goog-api-key')[0] ?? '';
                $denenenAnahtarlar[] = $key;

                if ($key === 'GIZLI_KEY_AAA') {
                    return Http::response(['error' => ['message' => 'Resource exhausted']], 429);
                }

                $kurulMu = str_contains((string) json_encode($req->data()), 'gundem_maddeleri');
                $payload = $kurulMu
                    ? [
                        'gundem_maddeleri' => ['Yedek anahtar ile kurul gündemi'],
                        'risk_egilimleri' => ['Dengeli'],
                        'sonraki_donem_onerileri' => ['Periyodik takip'],
                        'taslak_metin' => 'Kurul taslağı',
                    ]
                    : [
                        'tehlike_basligi' => '2. Anahtar ile Analiz Edilen Tehlike',
                        'mevzuat_dayanagi' => '6331 sayılı Kanun m.4',
                        'duzeltici_onleyici_faaliyet' => 'Korkuluk takılmalı.',
                        'fine_kinney' => ['olasilik' => 6, 'frekans' => 6, 'siddet' => 15],
                        'onerilen_termin_gun' => 1,
                    ];

                return Http::response([
                    'candidates' => [[
                        'content' => ['parts' => [['text' => json_encode($payload, JSON_UNESCAPED_UNICODE)]]],
                    ]],
                ], 200);
            },
        ]);

        // 1. çağrı: key#1 (429 -> 60 sn soğuma) -> anında key#2 (200 OK)
        $dof = app(AiDofAnalizServisi::class)->analizEt(null, 'İskele korkuluğu eksik');
        $this->assertTrue($dof['ai_aktif']);
        $this->assertSame('ai', $dof['kaynak']);
        $this->assertSame('2. Anahtar ile Analiz Edilen Tehlike', $dof['tehlike_basligi']);
        $this->assertSame(['GIZLI_KEY_AAA', 'GIZLI_KEY_BBB'], $denenenAnahtarlar);
        $this->assertTrue(GeminiAnahtarHavuzu::sogumadaMi('GIZLI_KEY_AAA'));
        $this->assertFalse(GeminiAnahtarHavuzu::sogumadaMi('GIZLI_KEY_BBB'));

        // Log güvenliği: yalnızca key#1 ve 429 yazılmalı; gerçek anahtar metni ASLA loglanmamalı!
        $tumLog = implode("\n", $logKayitlari);
        $this->assertStringContainsString('key#1', $tumLog);
        $this->assertStringContainsString('429', $tumLog);
        $this->assertStringNotContainsString('GIZLI_KEY_AAA', $tumLog);
        $this->assertStringNotContainsString('GIZLI_KEY_BBB', $tumLog);
        $this->assertStringNotContainsString('GIZLI_KEY_CCC', $tumLog);

        // 2. çağrı: soğumadaki key#1 hiç denenmeden sıradaki müsait anahtarla tek istekte başarıyla tamamlanır.
        $uzman = User::factory()->create();
        $firma = Firma::factory()->for($uzman)->create(['aktif' => true]);
        $kurul = app(AiKurulOzetiServisi::class)->ozetUret($firma, (int) now()->year);

        $this->assertTrue($kurul['ai_aktif']);
        $this->assertSame('ai', $kurul['kaynak']);
        $this->assertCount(3, $denenenAnahtarlar);
        $this->assertNotSame('GIZLI_KEY_AAA', $denenenAnahtarlar[2]);
    }

    public function test_503_yanitinda_da_sogumaya_alinir_ve_siradaki_anahtara_gecer(): void
    {
        config([
            'services.ai_isg.enabled' => true,
            'services.ai_isg.provider' => 'gemini',
            'services.ai_isg.api_key' => null,
            'services.ai_isg.api_keys' => ['KEY_503_BIR', 'KEY_503_IKI'],
            'services.ai_isg.model' => 'gemini-2.5-flash',
            'services.ai_isg.base_url' => 'https://generativelanguage.googleapis.com/v1beta',
        ]);

        Http::fake([
            'generativelanguage.googleapis.com/*' => function (HttpClientRequest $req) {
                $key = $req->header('x-goog-api-key')[0] ?? '';
                if ($key === 'KEY_503_BIR') {
                    return Http::response(['error' => ['message' => 'Service unavailable']], 503);
                }

                return Http::response([
                    'candidates' => [[
                        'content' => ['parts' => [['text' => json_encode([
                            'gundem_maddeleri' => ['503 sonrası 2. anahtar ile gündem'],
                            'risk_egilimleri' => ['Normal'],
                            'sonraki_donem_onerileri' => ['Takip'],
                            'taslak_metin' => '503 fallback başarılı.',
                        ], JSON_UNESCAPED_UNICODE)]]],
                    ]],
                ], 200);
            },
        ]);

        $uzman = User::factory()->create();
        $firma = Firma::factory()->for($uzman)->create(['aktif' => true]);

        $sonuc = app(AiKurulOzetiServisi::class)->ozetUret($firma, (int) now()->year);
        $this->assertTrue($sonuc['ai_aktif']);
        $this->assertSame('ai', $sonuc['kaynak']);
        $this->assertTrue(GeminiAnahtarHavuzu::sogumadaMi('KEY_503_BIR'));
        $this->assertFalse(GeminiAnahtarHavuzu::sogumadaMi('KEY_503_IKI'));
        Http::assertSentCount(2);
    }

    public function test_tum_anahtarlar_429_verince_temiz_turkce_uyari_doner_ve_soguma_boyunca_dis_istek_atmaz(): void
    {
        config([
            'services.ai_isg.enabled' => true,
            'services.ai_isg.provider' => 'gemini',
            'services.ai_isg.api_key' => null,
            'services.ai_isg.api_keys' => ['KOTA_BITIK_1', 'KOTA_BITIK_2'],
            'services.ai_isg.model' => 'gemini-2.5-flash',
            'services.ai_isg.base_url' => 'https://generativelanguage.googleapis.com/v1beta',
        ]);

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response(['error' => ['message' => 'Quota exceeded']], 429),
        ]);

        // İlk deneme: her iki anahtar 429 verir -> ikisi de soğumaya alınır -> temiz Türkçe uyarı + kural tabanlı yedek
        $dof1 = app(AiDofAnalizServisi::class)->analizEt(null, 'Elektrik panosu açık bırakılmış');
        $this->assertTrue($dof1['ok']);
        $this->assertFalse($dof1['ai_aktif']);
        $this->assertSame('kural_tabanli', $dof1['kaynak']);
        $this->assertSame(GeminiAnahtarHavuzu::TUM_ANAHTARLAR_SOGUMADA_MESAJI, $dof1['uyari']);
        $this->assertTrue(GeminiAnahtarHavuzu::tumAnahtarlarSogumadaMi());
        Http::assertSentCount(2);

        // İkinci çağrılar (hem DÖF hem Kurul): tüm anahtarlar soğumada olduğu için ZERO yeni HTTP isteği!
        $dof2 = app(AiDofAnalizServisi::class)->analizEt(null, 'Pres koruyucu eksik');
        $this->assertFalse($dof2['ai_aktif']);
        $this->assertSame(GeminiAnahtarHavuzu::TUM_ANAHTARLAR_SOGUMADA_MESAJI, $dof2['uyari']);

        $uzman = User::factory()->create();
        $firma = Firma::factory()->for($uzman)->create(['aktif' => true]);
        $kurul = app(AiKurulOzetiServisi::class)->ozetUret($firma, (int) now()->year);
        $this->assertFalse($kurul['ai_aktif']);
        $this->assertSame('kural_tabanli', $kurul['kaynak']);
        $this->assertSame(GeminiAnahtarHavuzu::TUM_ANAHTARLAR_SOGUMADA_MESAJI, $kurul['uyari']);

        // Toplam istek sayısı hâlâ 2 (soğuma sırasında boşa API isteği yapılmadı).
        Http::assertSentCount(2);
    }

    public function test_tekli_ai_isg_api_key_geriye_donuk_uyumlu_calisir_ve_gemini_istemci_havuzu_devralir(): void
    {
        config([
            'services.ai_isg.enabled' => true,
            'services.ai_isg.provider' => 'gemini',
            'services.ai_isg.api_key' => 'TEKLI_ESKI_ANAHTAR',
            'services.ai_isg.api_keys' => [],
            'services.gemini.key' => 'GEMINI_ANA',
            'services.gemini.yedek_anahtarlar' => [],
            'services.ai_isg.model' => 'gemini-2.5-flash',
            'services.ai_isg.base_url' => 'https://generativelanguage.googleapis.com/v1beta',
        ]);

        // Yalnız tekli AI_ISG_API_KEY tanımlıyken havuzda tek eleman olarak döner.
        $this->assertSame(['TEKLI_ESKI_ANAHTAR'], GeminiAnahtarHavuzu::tumAnahtarlar());

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [['text' => json_encode([
                        'tehlike_basligi' => 'Tekli Anahtar Testi',
                        'mevzuat_dayanagi' => '6331 s.K. m.4',
                        'duzeltici_onleyici_faaliyet' => 'Önlem al.',
                        'fine_kinney' => ['olasilik' => 3, 'frekans' => 3, 'siddet' => 7],
                        'onerilen_termin_gun' => 15,
                    ], JSON_UNESCAPED_UNICODE)]]],
                ]],
            ], 200),
        ]);

        $sonuc = app(AiDofAnalizServisi::class)->analizEt(null, 'Kablo dağınık');
        $this->assertTrue($sonuc['ai_aktif']);
        $this->assertSame('Tekli Anahtar Testi', $sonuc['tehlike_basligi']);
        Http::assertSent(fn (HttpClientRequest $r) => $r->hasHeader('x-goog-api-key', 'TEKLI_ESKI_ANAHTAR'));

        // Virgülle ayrılmış AI_ISG_API_KEYS tanımlandığında tekilleştirme ve GeminiIstemci devralması çalışır.
        config([
            'services.ai_isg.api_keys' => ['HAVUZ_1', 'HAVUZ_2'],
            'services.ai_isg.api_key' => 'HAVUZ_1',
        ]);
        $this->assertSame(['HAVUZ_1', 'HAVUZ_2'], GeminiAnahtarHavuzu::tumAnahtarlar());
        $this->assertSame(['GEMINI_ANA', 'HAVUZ_1', 'HAVUZ_2'], GeminiIstemci::anahtarlar());
    }
}
