<?php

namespace App\Support;

use GuzzleHttp\Psr7\Response as Psr7Response;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Tüm Gemini sınıflarının ortak generateContent çağrısı.
 *
 * Dayanıklılık katmanları (16.12.2026):
 *  1. Çoklu model havuzu (Flash-Lite + Flash): Her modelin Google tarafında ayrı dakikalık/günlük kotası vardır.
 *  2. Çoklu API anahtarı desteği (`GEMINI_YEDEK_ANAHTARLAR`): Ana anahtar kotaya takılınca yedek anahtarlar devreye girer.
 *  3. Model + anahtar bazlı soğuma (circuit breaker): 429/503/404/zaman aşımı veren model tekrar tekrar denenip süre yakmaz.
 *  4. Zaman aşımı (`ConnectionException`) ve bozuk/boş JSON durumunda sıradaki sağlıklı modele otomatik geçiş.
 *  5. Tekrar eden metin/JSON istemleri için yanıt önbelleği (fotoğraflı/PDF istekler önbelleklenmez).
 */
class GeminiIstemci
{
    /** Yedek modele/anahtara geçilen geçici HTTP hata kodları. */
    private const GECICI = [404, 429, 500, 502, 503, 504];

    /** Anahtar yetkisiz/geçersiz hata kodları — başka anahtar varsa ona geçilir. */
    private const ANAHTAR_HATASI = [401, 403];

    /** Testlerde önbellek davranışını özellikle sınamak için açılabilir (varsayılan: testlerde kapalı). */
    public static bool $testOnbellekAktif = false;

    /** Testlerde panel yedek anahtar deposu için geçici yol (boşsa varsayılan storage/app/private kullanılır). */
    public static ?string $testPanelDosyasi = null;

    /** @return array<int, string> denenecek modeller, sırasıyla */
    public static function modeller(): array
    {
        return collect([config('services.gemini.model', 'gemini-3.5-flash-lite')])
            ->concat((array) config('services.gemini.yedek_modeller', []))
            ->map(fn ($m) => trim((string) $m))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Kullanılacak API anahtarları (ana + .env yedekleri + Ayarlar panelinden şifreli eklenenler).
     * Panel anahtarları "öncelikli" işaretliyse (ör. ücretli anahtar) 1. sıraya alınır.
     *
     * @return array<int, string>
     */
    public static function anahtarlar(): array
    {
        $aiHavuz = strtolower((string) config('services.ai_isg.provider', 'gemini')) === 'gemini'
            ? (array) config('services.ai_isg.api_keys', [])
            : [];

        $envAnahtarlar = collect([config('services.gemini.key')])
            ->concat((array) config('services.gemini.yedek_anahtarlar', []))
            ->concat($aiHavuz)
            ->map(fn ($k) => trim((string) $k))
            ->filter();

        $panel = self::panelDepoOku();
        $panelAnahtarlar = collect($panel['anahtarlar'])->map(fn ($k) => trim((string) $k))->filter();

        $sirali = $panel['oncelikli']
            ? $panelAnahtarlar->concat($envAnahtarlar)
            : $envAnahtarlar->concat($panelAnahtarlar);

        return $sirali->unique()->values()->all();
    }

    /** En az bir Gemini API anahtarı tanımlı mı? */
    public static function anahtarVarMi(): bool
    {
        return self::anahtarlar() !== [];
    }

    /** Panelden şifreli kaydedilmiş anahtarları ve öncelik bayrağını okur (birim testlerinde özel yol verilmedikçe boş döner). */
    /** @return array{anahtarlar: array<int, string>, oncelikli: bool} */
    public static function panelDepoOku(): array
    {
        if (app()->runningUnitTests() && self::$testPanelDosyasi === null) {
            return ['anahtarlar' => [], 'oncelikli' => true];
        }

        $yol = self::panelDepoYolu();
        if (! is_file($yol)) {
            return ['anahtarlar' => [], 'oncelikli' => true];
        }

        try {
            $ham = (string) file_get_contents($yol);
            if ($ham === '') {
                return ['anahtarlar' => [], 'oncelikli' => true];
            }

            $cozulmus = json_decode(Crypt::decryptString($ham), true);
            if (! is_array($cozulmus)) {
                return ['anahtarlar' => [], 'oncelikli' => true];
            }

            return [
                'anahtarlar' => array_values(array_unique(array_filter(array_map(
                    fn ($k) => trim((string) $k),
                    (array) ($cozulmus['anahtarlar'] ?? []),
                )))),
                'oncelikli' => (bool) ($cozulmus['oncelikli'] ?? true),
            ];
        } catch (Throwable $e) {
            Log::warning('Panel Gemini yedek anahtar deposu okunamadı', ['hata' => $e->getMessage()]);

            return ['anahtarlar' => [], 'oncelikli' => true];
        }
    }

    /**
     * Panelden girilen yedek/ücretli Gemini API anahtarlarını şifreli olarak kaydeder.
     *
     * @param  array<int, string>  $anahtarlar
     */
    public static function panelDepoKaydet(array $anahtarlar, bool $oncelikli = true): int
    {
        $temiz = array_values(array_unique(array_filter(array_map(
            fn ($k) => trim((string) $k),
            $anahtarlar,
        ))));

        $yol = self::panelDepoYolu();
        $dizin = dirname($yol);
        if (! is_dir($dizin)) {
            @mkdir($dizin, 0750, true);
        }

        if ($temiz === []) {
            if (is_file($yol)) {
                @unlink($yol);
            }
            self::sogumalariTemizle();

            return 0;
        }

        $sifreli = Crypt::encryptString((string) json_encode([
            'anahtarlar' => $temiz,
            'oncelikli' => $oncelikli,
            'guncellendi_at' => now()->toIso8601String(),
        ], JSON_UNESCAPED_UNICODE));

        file_put_contents($yol, $sifreli, LOCK_EX);
        @chmod($yol, 0600);
        self::sogumalariTemizle();

        return count($temiz);
    }

    /** Arayüzde tam anahtar göstermemek için maskeli önizleme döndürür (ör. AIza••••9x2Q). */
    public static function anahtarMaskele(string $anahtar): string
    {
        $anahtar = trim($anahtar);
        $uzunluk = strlen($anahtar);
        if ($uzunluk <= 8) {
            return str_repeat('•', max(4, $uzunluk));
        }

        return substr($anahtar, 0, 4).'••••'.substr($anahtar, -4);
    }

    /**
     * Tek bir API anahtarını hızlı (8 token) canlı ping ile test eder.
     *
     * @return array{ok: bool, durum: int, model: string, ms: int, mesaj: string}
     */
    public static function anahtarTestEt(string $anahtar): array
    {
        $anahtar = trim($anahtar);
        if ($anahtar === '') {
            return ['ok' => false, 'durum' => 0, 'model' => '', 'ms' => 0, 'mesaj' => 'Anahtar boş.'];
        }

        $testModelleri = array_values(array_unique(array_merge(
            ['gemini-3.5-flash-lite', 'gemini-3.1-flash-lite', 'gemini-flash-lite-latest'],
            self::modeller(),
        )));

        $govde = [
            'contents' => [['role' => 'user', 'parts' => [['text' => 'Sadece OK yaz.']]]],
            'generationConfig' => ['maxOutputTokens' => 8, 'temperature' => 0],
        ];

        $son = ['ok' => false, 'durum' => 0, 'model' => $testModelleri[0] ?? '', 'ms' => 0, 'mesaj' => 'Bağlanılamadı.'];

        foreach (array_slice($testModelleri, 0, 3) as $model) {
            $t0 = microtime(true);
            try {
                $yanit = Http::timeout(12)
                    ->withHeaders(['x-goog-api-key' => $anahtar])
                    ->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent", $govde);
                $ms = (int) round((microtime(true) - $t0) * 1000);

                if ($yanit->successful()) {
                    return [
                        'ok' => true,
                        'durum' => 200,
                        'model' => $model,
                        'ms' => $ms,
                        'mesaj' => "{$model} modeli {$ms} ms içinde başarıyla yanıt verdi.",
                    ];
                }

                $hata = (string) data_get($yanit->json(), 'error.message', 'HTTP '.$yanit->status());
                $son = [
                    'ok' => false,
                    'durum' => $yanit->status(),
                    'model' => $model,
                    'ms' => $ms,
                    'mesaj' => mb_substr($hata, 0, 180),
                ];

                // Geçersiz / yetkisiz anahtar (400/401/403) diğer modellerde de aynıdır, hemen dön.
                if (in_array($yanit->status(), [400, 401, 403], true)) {
                    return $son;
                }
            } catch (Throwable $e) {
                $son = [
                    'ok' => false,
                    'durum' => 0,
                    'model' => $model,
                    'ms' => (int) round((microtime(true) - $t0) * 1000),
                    'mesaj' => mb_substr($e->getMessage(), 0, 160),
                ];
            }
        }

        return $son;
    }

    private static function panelDepoYolu(): string
    {
        return self::$testPanelDosyasi ?: storage_path('app/private/gemini-yedek-anahtarlar.enc');
    }

    /** Tüm (anahtar, model) soğuma kayıtlarını temizler (test ve bakım için). */
    public static function sogumalariTemizle(): void
    {
        foreach (self::anahtarlar() as $anahtar) {
            foreach (self::modeller() as $model) {
                Cache::forget(self::sogumaAnahtari($anahtar, $model));
            }
        }
    }

    /** @param  array<string, mixed>  $govde */
    public static function post(array $govde, int $timeout, ?int $connectTimeout = null, bool $onbellekKullan = true): Response
    {
        // "Gemini'de elle yap" ile yapıştırılmış yanıt varsa API'ye gidilmez (GeminiElleMod, 12.11.2026).
        if ($elle = GeminiElleMod::kayitliYanit($govde)) {
            return $elle;
        }

        // Aynı metin/JSON istemi yakın zamanda başarıyla yanıtlandıysa kota harcamadan önbellekten döndür.
        if ($onbellekKullan && self::onbellekUygunMu($govde)) {
            if ($onbellekli = self::onbellektenOku($govde)) {
                self::sayacArtir('onbellek_isabet');

                return $onbellekli;
            }
        }

        try {
            $yanit = self::gonder($govde, $timeout, $connectTimeout);

            // [O8 · 10.12.2026] Token sınırında kesilen yanıt (finishReason=MAX_TOKENS) yarım JSON demektir:
            // çıktı sınırı tanımlıysa iki katıyla (en çok 65536) bir kez yeniden istenir.
            if ($yanit->successful() && self::kesildiMi($yanit)) {
                $sinir = (int) data_get($govde, 'generationConfig.maxOutputTokens', 0);
                Log::warning('Gemini yanıtı token sınırında kesildi', ['sinir' => $sinir ?: 'model varsayılanı']);

                if ($sinir > 0 && $sinir < 65536) {
                    data_set($govde, 'generationConfig.maxOutputTokens', min(65536, $sinir * 2));
                    $yanit = self::gonder($govde, $timeout, $connectTimeout);
                }
            }
        } catch (ConnectionException $e) {
            GeminiElleMod::hazirla($govde);

            throw $e;
        }

        if ($yanit->failed()) {
            GeminiElleMod::hazirla($govde, $yanit->status());
        } elseif ($onbellekKullan && self::onbellekUygunMu($govde) && self::yanitOnbelleklenebilirMi($govde, $yanit)) {
            self::onbellegeYaz($govde, $yanit);
        }

        return $yanit;
    }

    public static function kesildiMi(Response $yanit): bool
    {
        return strtoupper((string) data_get($yanit->json(), 'candidates.0.finishReason')) === 'MAX_TOKENS';
    }

    /** Yanıtın düz metni (birden çok parça varsa birleştirilir). */
    public static function metin(Response $yanit): string
    {
        return collect((array) data_get($yanit->json(), 'candidates.0.content.parts', []))
            ->map(fn ($p) => (string) ($p['text'] ?? ''))
            ->implode('');
    }

    /** Yanıt metnini JSON olarak çözer (kod çiti / ön-arka açıklama toleranslı); çözülemezse null. */
    public static function json(Response $yanit): mixed
    {
        $sonuc = self::jsonCoz(self::metin($yanit));

        if ($sonuc === null && self::kesildiMi($yanit)) {
            Log::warning('Gemini yanıtı kesik olduğu için JSON çözülemedi');
        }

        return $sonuc;
    }

    /**
     * "```json … ```" çitlerini ve JSON öncesi/sonrası açıklama metnini temizleyip çözer.
     * Bozuk veya yarım JSON'da null döner (çağıran sessizce boş sonuç yerine bunu hata sayar).
     */
    public static function jsonCoz(?string $metin): mixed
    {
        $metin = trim((string) $metin);
        if ($metin === '') {
            return null;
        }

        $dogrudan = json_decode($metin, true);
        if ($dogrudan !== null) {
            return $dogrudan;
        }

        if (preg_match('/```(?:json)?\s*(.+?)\s*```/is', $metin, $m)) {
            $citli = json_decode($m[1], true);
            if ($citli !== null) {
                return $citli;
            }
            $metin = $m[1];
        }

        $bas = strcspn($metin, '{[');
        $son = max((int) strrpos($metin, '}'), (int) strrpos($metin, ']'));
        if ($bas < strlen($metin) && $son > $bas) {
            return json_decode(substr($metin, $bas, $son - $bas + 1), true);
        }

        return null;
    }

    /** Yönetici/tanı ekranları için gün içi API kullanım ve soğuma özeti. */
    public static function durumOzeti(): array
    {
        $anahtarlar = self::anahtarlar();
        $modeller = self::modeller();
        $sogumada = [];

        foreach ($modeller as $model) {
            $aktifAnahtar = 0;
            foreach ($anahtarlar as $anahtar) {
                if (! self::sogumadaMi($anahtar, $model)) {
                    $aktifAnahtar++;
                }
            }
            if ($aktifAnahtar === 0 && $anahtarlar !== []) {
                $sogumada[] = $model;
            }
        }

        $gun = now()->format('Y-m-d');

        return [
            'anahtar_sayisi' => count($anahtarlar),
            'modeller' => $modeller,
            'sogumada_modeller' => $sogumada,
            'bugun_api_cagri' => (int) Cache::get("gemini-sayac:{$gun}:api_cagri", 0),
            'bugun_basarili' => (int) Cache::get("gemini-sayac:{$gun}:basarili", 0),
            'bugun_onbellek_isabet' => (int) Cache::get("gemini-sayac:{$gun}:onbellek_isabet", 0),
            'bugun_kota_429' => (int) Cache::get("gemini-sayac:{$gun}:hata_429", 0),
        ];
    }

    /** @param  array<string, mixed>  $govde */
    private static function gonder(array $govde, int $timeout, ?int $connectTimeout): Response
    {
        $modeller = self::modeller();
        $anahtarlar = self::anahtarlar();

        if ($modeller === []) {
            throw new ConnectionException('Gemini modeli tanımlı değil');
        }

        // Anahtar boşsa da tek bir boş string ile ilerle (testlerde veya üst katmanda 400/403 yakalanır).
        if ($anahtarlar === []) {
            $anahtarlar = [''];
        }

        // Tüm (model, anahtar) kombinasyonlarını kur: önce soğumada olmayanlar, hepsi soğumadaysa ilk 2 çift son çare denenir.
        $tumCiftler = [];
        foreach ($modeller as $model) {
            foreach ($anahtarlar as $anahtar) {
                $tumCiftler[] = [$anahtar, $model];
            }
        }

        $saglikli = array_values(array_filter(
            $tumCiftler,
            fn (array $cift) => ! self::sogumadaMi($cift[0], $cift[1])
        ));

        $denenecekler = $saglikli !== [] ? $saglikli : array_slice($tumCiftler, 0, min(2, count($tumCiftler)));

        // Yedekli deneme paylaşımlı sunucunun 30 sn PHP sınırını aşabilir.
        $dosyaVarMi = self::dosyaIceriyorMu($govde);
        $jsonBekleniyor = data_get($govde, 'generationConfig.responseMimeType') === 'application/json';
        @set_time_limit(app()->runningInConsole() ? 0 : min(180, $timeout * min(3, count($denenecekler)) + 30));

        $sonYanit = null;
        $sonBaglantiHatasi = null;
        $toplam = count($denenecekler);

        foreach ($denenecekler as $i => [$anahtar, $model]) {
            $sonMu = $i === $toplam - 1;
            // Yedek model varken tek bir asılı kalan model tüm isteği kilitlemesin.
            $denemeTimeout = $sonMu ? $timeout : min($timeout, $dosyaVarMi ? 45 : 25);

            // [K4 · 10.12.2026] Anahtar adres yerine başlıkta: bağlantı hatası iletisi (cURL "... for <url>")
            // laravel.log'a yazıldığında API anahtarı artık günlüğe düşmez.
            $istek = Http::timeout($denemeTimeout)->withHeaders(['x-goog-api-key' => $anahtar]);
            if ($connectTimeout) {
                $istek = $istek->connectTimeout($connectTimeout);
            }

            self::sayacArtir('api_cagri');

            try {
                $yanit = $istek->post(
                    "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent",
                    $govde
                );
            } catch (ConnectionException $e) {
                $sonBaglantiHatasi = $e;
                self::sogumayaAl($anahtar, $model, 180);

                if ($sonMu) {
                    if ($sonYanit !== null) {
                        return $sonYanit;
                    }

                    throw $e;
                }

                Log::info('Gemini modeli zaman aşımına uğradı, yedek modele geçiliyor', [
                    'model' => $model,
                    'timeout' => $denemeTimeout,
                ]);

                continue;
            }

            $durum = $yanit->status();
            $sonYanit = $yanit;

            if ($yanit->successful()) {
                // Model 200 dönmesine rağmen boş metin veya geçersiz JSON ürettiyse (ör. thinking token kesmesi),
                // MAX_TOKENS olup maxOutputTokens büyütülebiliyorsa üst katmana bırak; aksi halde yedek modele geç.
                $metin = trim(self::metin($yanit));
                $buyutulebilirKesik = self::kesildiMi($yanit) && (int) data_get($govde, 'generationConfig.maxOutputTokens', 0) > 0 && (int) data_get($govde, 'generationConfig.maxOutputTokens', 0) < 65536;
                $bozukJson = $jsonBekleniyor && ! $buyutulebilirKesik && self::jsonCoz($metin) === null;
                $bosMetin = $metin === '' && ! $buyutulebilirKesik;

                if (($bozukJson || $bosMetin) && ! $sonMu) {
                    self::sogumayaAl($anahtar, $model, 180);
                    Log::info('Gemini modeli boş/bozuk yanıt döndü, yedek modele geçiliyor', [
                        'model' => $model,
                        'finish' => data_get($yanit->json(), 'candidates.0.finishReason'),
                    ]);

                    continue;
                }

                self::sayacArtir('basarili');

                return $yanit;
            }

            if ($durum === 429) {
                self::sayacArtir('hata_429');
            }

            // Anahtar geçersiz/yetkisizse (401/403) başka anahtar varsa sıradakine geç; yoksa hemen dön.
            if (in_array($durum, self::ANAHTAR_HATASI, true)) {
                self::sogumayaAl($anahtar, $model, 3600);
                if (! $sonMu && count($anahtarlar) > 1) {
                    Log::warning('Gemini API anahtarı yetki hatası verdi, yedek anahtara geçiliyor', ['durum' => $durum]);

                    continue;
                }

                return $yanit;
            }

            // Kalıcı istemci hatasında (ör. 400 geçersiz şema) yedek model denenmez.
            if (! in_array($durum, self::GECICI, true)) {
                return $yanit;
            }

            self::sogumayaAl($anahtar, $model, self::sogumaSuresi($durum, $yanit));

            if ($sonMu) {
                return $yanit;
            }

            Log::info('Gemini modeli geçici hata verdi, yedek modele geçiliyor', ['model' => $model, 'durum' => $durum]);
        }

        if ($sonYanit !== null) {
            return $sonYanit;
        }

        throw $sonBaglantiHatasi ?? new ConnectionException('Gemini modeli tanımlı değil');
    }

    private static function sogumaAnahtari(string $anahtar, string $model): string
    {
        return 'gemini-soguma:'.substr(md5($anahtar), 0, 8).':'.$model;
    }

    private static function sogumadaMi(string $anahtar, string $model): bool
    {
        return Cache::has(self::sogumaAnahtari($anahtar, $model));
    }

    private static function sogumayaAl(string $anahtar, string $model, int $saniye): void
    {
        if ($saniye <= 0) {
            return;
        }

        Cache::put(self::sogumaAnahtari($anahtar, $model), now()->addSeconds($saniye)->timestamp, now()->addSeconds($saniye));
    }

    private static function sogumaSuresi(int $durum, Response $yanit): int
    {
        if ($durum === 404) {
            return 86400; // 24 saat — model Google tarafından kaldırılmış
        }

        if ($durum === 429) {
            $govde = (string) $yanit->body();

            // Günlük kota (RPD) dolduysa 60 dk soğuma — her tıklamada tekrar 429 vurmasın.
            if (preg_match('/PerDay|RequestsPerDay|daily/i', $govde)) {
                return 3600;
            }

            // Google'ın döndüğü retryDelay ("42s") veya Retry-After başlığını uygula.
            if (preg_match('/"retryDelay"\s*:\s*"(\d+)s"/i', $govde, $m)) {
                return max(60, min(600, (int) $m[1] + 5));
            }

            $retryAfter = (int) $yanit->header('Retry-After');
            if ($retryAfter > 0) {
                return max(60, min(600, $retryAfter));
            }

            return 90; // Dakikalık kota (RPM) — 90 sn bekle
        }

        return 180; // 500/502/503/504 yoğunluk — 3 dk
    }

    /** @param  array<string, mixed>  $govde */
    private static function onbellekUygunMu(array $govde): bool
    {
        if ((int) config('services.gemini.onbellek_saat', 24) <= 0) {
            return false;
        }

        if (app()->runningUnitTests() && ! self::$testOnbellekAktif) {
            return false;
        }

        return ! self::dosyaIceriyorMu($govde);
    }

    /** @param  array<string, mixed>  $govde */
    private static function dosyaIceriyorMu(array $govde): bool
    {
        return collect($govde['contents'] ?? [])
            ->flatMap(fn ($c) => is_array($c) ? ($c['parts'] ?? []) : [])
            ->contains(fn ($p) => is_array($p) && (isset($p['inlineData']) || isset($p['inline_data']) || isset($p['fileData'])));
    }

    /** @param  array<string, mixed>  $govde */
    private static function onbellekAnahtari(array $govde): string
    {
        return 'gemini-yanit:'.hash('sha256', (string) json_encode($govde));
    }

    /** @param  array<string, mixed>  $govde */
    private static function onbellektenOku(array $govde): ?Response
    {
        $kayitli = Cache::get(self::onbellekAnahtari($govde));

        if (! is_string($kayitli) || $kayitli === '') {
            return null;
        }

        return new Response(new Psr7Response(200, ['Content-Type' => 'application/json', 'X-Gemini-Cache' => 'HIT'], $kayitli));
    }

    /** @param  array<string, mixed>  $govde */
    private static function yanitOnbelleklenebilirMi(array $govde, Response $yanit): bool
    {
        if (! $yanit->successful() || self::kesildiMi($yanit)) {
            return false;
        }

        $metin = trim(self::metin($yanit));
        if ($metin === '') {
            return false;
        }

        if (data_get($govde, 'generationConfig.responseMimeType') === 'application/json' && self::jsonCoz($metin) === null) {
            return false;
        }

        return true;
    }

    /** @param  array<string, mixed>  $govde */
    private static function onbellegeYaz(array $govde, Response $yanit): void
    {
        $saat = max(1, (int) config('services.gemini.onbellek_saat', 24));
        Cache::put(self::onbellekAnahtari($govde), (string) $yanit->body(), now()->addHours($saat));
    }

    private static function sayacArtir(string $ad): void
    {
        $anahtar = 'gemini-sayac:'.now()->format('Y-m-d').':'.$ad;
        $mevcut = (int) Cache::get($anahtar, 0);
        Cache::put($anahtar, $mevcut + 1, now()->addDays(2));
    }
}
