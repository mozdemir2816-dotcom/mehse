<?php

namespace App\Services;

use App\Models\EgitimAtamasi;
use App\Models\EgitimKatilim;
use App\Models\Firma;
use App\Models\IsEkipmani;
use App\Models\IsEkipmaniKontrolu;
use App\Models\IsKazasiRaporu;
use App\Models\MuayeneFormu;
use App\Models\OlayKaydi;
use App\Models\RamakKalaBildirimi;
use App\Models\SahaBulgusu;
use App\Support\GeminiAnahtarHavuzu;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Yıllık İSG Değerlendirme & Kurul Gündemi AI Özet Servisi.
 *
 * KVKK GÜVENCESİ:
 * - Yalnızca anonim sayısal istatistikler (DÖF sayıları, kaza/ramak kala sayısı, eğitim ve
 *   periyodik kontrol oranları, tehlike sınıfı) toplanır.
 * - Çalışan ad-soyad, T.C. kimlik no, tıbbi tanı, EK-2 içeriği, tetkik sonucu veya meslek
 *   hastalığı kişisel detayları KESİNLİKLE okunmaz ve dış AI API'ye gönderilmez.
 */
class AiKurulOzetiServisi
{
    public static function aktifMi(): bool
    {
        return AiDofAnalizServisi::aktifMi();
    }

    /**
     * Seçilen firma ve yıl için yalnızca anonim/sayısal İSG metriklerini toplar.
     *
     * @return array<string, mixed>
     */
    public function anonimVeriTopla(Firma $firma, int $yil): array
    {
        $bas = Carbon::create($yil, 1, 1)->startOfDay();
        $son = Carbon::create($yil, 12, 31)->endOfDay();

        // 1) Saha Bulguları & DÖF (yalnızca sayılar ve anonim kategori dağılımı)
        $toplamDof = 0;
        $acikDof = 0;
        $kapaliDof = 0;
        $kritikAcikDof = 0;
        $kategoriDagilimi = [];

        if (Schema::hasTable('saha_bulgulari')) {
            $bulgular = SahaBulgusu::query()
                ->where('firma_id', $firma->id)
                ->whereBetween('created_at', [$bas, $son])
                ->get(['id', 'durum', 'oncelik', 'olasilik', 'siddet', 'kategori']);

            $toplamDof = $bulgular->count();
            foreach ($bulgular as $b) {
                if ($b->durum === 'kapandi') {
                    $kapaliDof++;
                } else {
                    $acikDof++;
                    if ($b->oncelikAnahtari() === 'kritik') {
                        $kritikAcikDof++;
                    }
                }
                if (filled($b->kategori)) {
                    $kat = (string) $b->kategori;
                    $kategoriDagilimi[$kat] = ($kategoriDagilimi[$kat] ?? 0) + 1;
                }
            }
            arsort($kategoriDagilimi);
            $kategoriDagilimi = array_slice($kategoriDagilimi, 0, 5, true);
        }

        $dofKapanisOrani = $toplamDof > 0 ? (int) round(($kapaliDof / $toplamDof) * 100) : 100;

        // 2) Ramak Kala & İş Kazası sayıları (sıfır kişisel veri)
        $ramakKalaSayisi = 0;
        if (Schema::hasTable('ramak_kala_bildirimleri')) {
            $ramakKalaSayisi += RamakKalaBildirimi::query()
                ->where('company_id', $firma->id)
                ->whereBetween('created_at', [$bas, $son])
                ->count();
        }
        if (Schema::hasTable('olay_kayitlari')) {
            $ramakKalaSayisi += OlayKaydi::query()
                ->where('firma_id', $firma->id)
                ->where('tur', 'ramak_kala')
                ->whereBetween('olay_tarihi', [$bas->toDateString(), $son->toDateString()])
                ->count();
        }

        $isKazasiSayisi = 0;
        if (Schema::hasTable('is_kazasi_raporlari')) {
            $isKazasiSayisi += IsKazasiRaporu::query()
                ->where('firma_id', $firma->id)
                ->whereBetween('kaza_tarihi', [$bas->toDateString(), $son->toDateString()])
                ->count();
        }
        if (Schema::hasTable('olay_kayitlari')) {
            $isKazasiSayisi += OlayKaydi::query()
                ->where('firma_id', $firma->id)
                ->where('tur', 'is_kazasi')
                ->whereBetween('olay_tarihi', [$bas->toDateString(), $son->toDateString()])
                ->count();
        }

        // 3) Eğitim oranları (anonim toplu sayı)
        $egitimOturumu = 0;
        if (Schema::hasTable('egitim_katilimlari')) {
            $egitimOturumu = EgitimKatilim::query()
                ->where('firma_id', $firma->id)
                ->whereBetween('belge_tarihi', [$bas->toDateString(), $son->toDateString()])
                ->count();
        }

        $egitimTamamlanmaOrani = null;
        if (Schema::hasTable('egitim_atamalari')) {
            $toplamAtama = EgitimAtamasi::query()
                ->where('firma_id', $firma->id)
                ->whereBetween('created_at', [$bas, $son])
                ->count();
            if ($toplamAtama > 0) {
                $tamamlananAtama = EgitimAtamasi::query()
                    ->where('firma_id', $firma->id)
                    ->whereBetween('created_at', [$bas, $son])
                    ->where('durum', 'tamamlandi')
                    ->count();
                $egitimTamamlanmaOrani = (int) round(($tamamlananAtama / $toplamAtama) * 100);
            }
        }

        // 4) Periyodik Kontrol oranları (anonim ekipman sayısı)
        $toplamEkipman = 0;
        $guncelEkipman = 0;
        $yillikKontrolSayisi = 0;
        if (Schema::hasTable('is_ekipmanlari')) {
            $toplamEkipman = IsEkipmani::query()
                ->where('firma_id', $firma->id)
                ->where('aktif', true)
                ->count();
            $guncelEkipman = IsEkipmani::query()
                ->where('firma_id', $firma->id)
                ->where('aktif', true)
                ->whereNotNull('sonraki_vize_tarihi')
                ->whereDate('sonraki_vize_tarihi', '>=', now()->toDateString())
                ->count();
        }
        if (Schema::hasTable('is_ekipmani_kontrolleri')) {
            $yillikKontrolSayisi = IsEkipmaniKontrolu::query()
                ->whereHas('ekipman', fn ($q) => $q->where('firma_id', $firma->id))
                ->whereBetween('kontrol_tarihi', [$bas->toDateString(), $son->toDateString()])
                ->count();
        }
        $periyodikOran = $toplamEkipman > 0 ? (int) round(($guncelEkipman / $toplamEkipman) * 100) : 100;

        // 5) Genel muayene sayısı (KVKK m.6: SADECE COUNT(*), tıbbi tanı / EK-2 / T.C. ASLA okunmaz!)
        $genelMuayeneSayisi = 0;
        if (Schema::hasTable('muayene_formlari')) {
            $genelMuayeneSayisi = MuayeneFormu::query()
                ->where('firma_id', $firma->id)
                ->whereBetween('created_at', [$bas, $son])
                ->count();
        }

        return [
            'yil' => $yil,
            'tehlike_sinifi' => (string) ($firma->tehlike_sinifi ?: 'tehlikeli'),
            'calisan_sayisi' => (int) ($firma->calisan_sayisi ?? 0),
            'dof' => [
                'toplam' => $toplamDof,
                'acik' => $acikDof,
                'kapali' => $kapaliDof,
                'kritik_acik' => $kritikAcikDof,
                'kapanis_orani_yuzde' => $dofKapanisOrani,
                'one_cikan_kategoriler' => $kategoriDagilimi,
            ],
            'olay' => [
                'ramak_kala' => $ramakKalaSayisi,
                'is_kazasi' => $isKazasiSayisi,
            ],
            'egitim' => [
                'oturum_sayisi' => $egitimOturumu,
                'tamamlanma_orani_yuzde' => $egitimTamamlanmaOrani,
            ],
            'periyodik_kontrol' => [
                'toplam_ekipman' => $toplamEkipman,
                'guncel_ekipman' => $guncelEkipman,
                'yillik_kontrol_sayisi' => $yillikKontrolSayisi,
                'uygunluk_orani_yuzde' => $periyodikOran,
            ],
            'genel_saglik_gozetimi' => [
                'toplam_muayene_kaydi' => $genelMuayeneSayisi,
            ],
        ];
    }

    /**
     * @return array{
     *     ok: bool,
     *     ai_aktif: bool,
     *     kaynak: string,
     *     uyari: ?string,
     *     yil: int,
     *     istatistikler: array<string, mixed>,
     *     gundem_maddeleri: array<int, string>,
     *     risk_egilimleri: array<int, string>,
     *     sonraki_donem_onerileri: array<int, string>,
     *     taslak_metin: string
     * }
     */
    public function ozetUret(Firma $firma, int $yil): array
    {
        $istatistikler = $this->anonimVeriTopla($firma, $yil);

        if (! self::aktifMi()) {
            return $this->kuralTabanliOzet(
                $istatistikler,
                'AI özet servisi devre dışı (AI_ISG_ENABLED=false). Anonim sayısal verilerden kural tabanlı kurul gündemi ve yıllık özet taslağı oluşturuldu.',
            );
        }

        if (GeminiAnahtarHavuzu::tumAnahtarlarSogumadaMi()) {
            return $this->kuralTabanliOzet($istatistikler, GeminiAnahtarHavuzu::TUM_ANAHTARLAR_SOGUMADA_MESAJI);
        }

        try {
            $ham = $this->saglayicidanOzetAl($istatistikler);
            if (is_array($ham) && ! empty($ham['gundem_maddeleri'])) {
                $gundem = array_values(array_filter(array_map('strval', (array) ($ham['gundem_maddeleri'] ?? []))));
                $egilim = array_values(array_filter(array_map('strval', (array) ($ham['risk_egilimleri'] ?? []))));
                $oneri = array_values(array_filter(array_map('strval', (array) ($ham['sonraki_donem_onerileri'] ?? []))));
                $ozetMetin = filled($ham['taslak_metin'] ?? null)
                    ? trim((string) $ham['taslak_metin'])
                    : $this->metinBirlestir($yil, $gundem, $egilim, $oneri);

                return [
                    'ok' => true,
                    'ai_aktif' => true,
                    'kaynak' => 'ai',
                    'uyari' => null,
                    'yil' => $yil,
                    'istatistikler' => $istatistikler,
                    'gundem_maddeleri' => $gundem,
                    'risk_egilimleri' => $egilim,
                    'sonraki_donem_onerileri' => $oneri,
                    'taslak_metin' => $ozetMetin,
                ];
            }

            if (GeminiAnahtarHavuzu::tumAnahtarlarSogumadaMi()) {
                return $this->kuralTabanliOzet($istatistikler, GeminiAnahtarHavuzu::TUM_ANAHTARLAR_SOGUMADA_MESAJI);
            }

            Log::warning('AiKurulOzetiServisi: AI yanıtı geçersiz, kural tabanlı özete düşüldü.');
        } catch (Throwable $e) {
            Log::warning('AiKurulOzetiServisi: AI çağrısı başarısız, kural tabanlı özete düşüldü.', [
                'hata' => $e->getMessage(),
            ]);
        }

        return $this->kuralTabanliOzet(
            $istatistikler,
            'AI servisine ulaşılamadı; anonim sayısal verilerden kural tabanlı kurul gündemi taslağı üretildi.',
        );
    }

    /** @param array<string, mixed> $istatistikler */
    private function saglayicidanOzetAl(array $istatistikler): ?array
    {
        $provider = strtolower((string) config('services.ai_isg.provider', 'gemini'));
        $adaylar = GeminiAnahtarHavuzu::musaitAnahtarlar();
        if ($adaylar === []) {
            return null;
        }

        $model = trim((string) config('services.ai_isg.model', 'gemini-3.5-flash-lite'));
        $timeout = max(5, (int) config('services.ai_isg.timeout', 20));
        $baseUrl = rtrim((string) config('services.ai_isg.base_url', 'https://generativelanguage.googleapis.com/v1beta'), '/');

        $veriJson = json_encode($istatistikler, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        $istem = <<<TXT
Aşağıdaki ANONİM yıllık İSG istatistiklerine dayanarak 6331 sayılı Kanun ve İSG Kurulları Yönetmeliği kapsamında Türkçe kurul gündemi ve yıllık faaliyet özeti taslağı hazırla.

ANONİM İSTATİSTİKLER:
{$veriJson}

Yalnızca aşağıdaki anahtarlara sahip GEÇERLİ JSON döndür:
{
  "gundem_maddeleri": ["Madde 1", "Madde 2", "Madde 3", "Madde 4", "Madde 5"],
  "risk_egilimleri": ["Eğilim 1", "Eğilim 2"],
  "sonraki_donem_onerileri": ["Öneri 1", "Öneri 2", "Öneri 3"],
  "taslak_metin": "Toplantı tutanağına veya yıllık değerlendirme raporuna eklenebilecek özet metin"
}
Kurallar: Kişi adı, T.C. kimlik no veya tıbbi tanı uydurma/yazma.
TXT;

        if ($provider === 'openai') {
            foreach ($adaylar as $aday) {
                $indeks = $aday['indeks'];
                $apiKey = $aday['anahtar'];
                try {
                    $yanit = Http::timeout($timeout)
                        ->withToken($apiKey)
                        ->acceptJson()
                        ->post($baseUrl.'/chat/completions', [
                            'model' => $model,
                            'response_format' => ['type' => 'json_object'],
                            'messages' => [
                                ['role' => 'system', 'content' => 'Türk İSG mevzuatına hâkim kıdemli İSG danışmanısın. Yalnızca geçerli JSON döndür.'],
                                ['role' => 'user', 'content' => $istem],
                            ],
                        ]);

                    if ($yanit->successful()) {
                        $cozulmus = $this->jsonCoz((string) data_get($yanit->json(), 'choices.0.message.content', ''));
                        if (is_array($cozulmus) && ! empty($cozulmus['gundem_maddeleri'])) {
                            return $cozulmus;
                        }
                    } elseif (GeminiAnahtarHavuzu::geciciSogumaDurumuMu($yanit->status())) {
                        GeminiAnahtarHavuzu::sogumayaAl($apiKey, $indeks, $yanit->status(), servis: 'AiKurulOzetiServisi');
                    } else {
                        Log::warning("AiKurulOzetiServisi: {$aday['etiket']} başarısız, sıradaki anahtar deneniyor.", [
                            'key' => $aday['etiket'],
                            'status' => $yanit->status(),
                        ]);
                    }
                } catch (Throwable $e) {
                    Log::warning("AiKurulOzetiServisi: {$aday['etiket']} bağlantı/zaman aşımı, sıradaki anahtar deneniyor.", [
                        'key' => $aday['etiket'],
                        'hata' => $e->getMessage(),
                    ]);
                }
            }

            return null;
        }

        foreach ($adaylar as $aday) {
            $indeks = $aday['indeks'];
            $apiKey = $aday['anahtar'];
            try {
                $yanit = Http::timeout($timeout)
                    ->withHeaders(['x-goog-api-key' => $apiKey])
                    ->acceptJson()
                    ->post("{$baseUrl}/models/{$model}:generateContent", [
                        'contents' => [['parts' => [['text' => $istem]]]],
                        'generationConfig' => [
                            'temperature' => 0.25,
                            'responseMimeType' => 'application/json',
                        ],
                    ]);

                if ($yanit->successful()) {
                    $cozulmus = $this->jsonCoz((string) data_get($yanit->json(), 'candidates.0.content.parts.0.text', ''));
                    if (is_array($cozulmus) && ! empty($cozulmus['gundem_maddeleri'])) {
                        return $cozulmus;
                    }
                } elseif (GeminiAnahtarHavuzu::geciciSogumaDurumuMu($yanit->status())) {
                    GeminiAnahtarHavuzu::sogumayaAl($apiKey, $indeks, $yanit->status(), servis: 'AiKurulOzetiServisi');
                } else {
                    Log::warning("AiKurulOzetiServisi: {$aday['etiket']} başarısız, sıradaki anahtar deneniyor.", [
                        'key' => $aday['etiket'],
                        'status' => $yanit->status(),
                    ]);
                }
            } catch (Throwable $e) {
                Log::warning("AiKurulOzetiServisi: {$aday['etiket']} bağlantı/zaman aşımı, sıradaki anahtar deneniyor.", [
                    'key' => $aday['etiket'],
                    'hata' => $e->getMessage(),
                ]);
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $i
     * @return array<string, mixed>
     */
    private function kuralTabanliOzet(array $i, string $uyari): array
    {
        $yil = (int) $i['yil'];
        $dof = $i['dof'];
        $olay = $i['olay'];
        $egitim = $i['egitim'];
        $periyodik = $i['periyodik_kontrol'];

        $gundem = [
            "Açılış, önceki kurul kararlarının gözden geçirilmesi ve {$yil} yılı İSG performans sunumu.",
            "Saha bulguları ve DÖF değerlendirmesi: Toplam {$dof['toplam']} bulgunun {$dof['kapali']} adedi kapatıldı (%{$dof['kapanis_orani_yuzde']}), {$dof['acik']} açık ({$dof['kritik_acik']} kritik) bulgu termin takibi.",
            "İş kazası ({$olay['is_kazasi']}) ve ramak kala ({$olay['ramak_kala']}) bildirimlerinin kök neden değerlendirmesi ve önleyici tedbirler.",
            "İş ekipmanları periyodik kontrol durumu ({$periyodik['guncel_ekipman']}/{$periyodik['toplam_ekipman']} güncel, %{$periyodik['uygunluk_orani_yuzde']}) ve bakım planlaması.",
            "Çalışan İSG eğitimleri ({$egitim['oturum_sayisi']} oturum) ve genel sağlık gözetimi periyotlarının (tıbbi detay olmaksızın genel takvim) gözden geçirilmesi.",
        ];

        $egilimler = [];
        if ($dof['kritik_acik'] > 0) {
            $egilimler[] = "{$dof['kritik_acik']} adet kritik öncelikli açık DÖF bulunuyor; öncelikli kaynak ve termin yönetimi gerekiyor.";
        } else {
            $egilimler[] = 'Kritik öncelikli açık DÖF bulunmuyor; mevcut saha denetim disiplini sürdürülmelidir.';
        }

        if (! empty($dof['one_cikan_kategoriler'])) {
            $katMetin = collect($dof['one_cikan_kategoriler'])
                ->map(fn (int $s, string $k) => "{$k} ({$s})")
                ->implode(', ');
            $egilimler[] = "En sık tespit edilen tehlike kategorileri: {$katMetin}.";
        }

        if ($olay['is_kazasi'] > 0 || $olay['ramak_kala'] > 0) {
            $egilimler[] = "{$yil} yılında {$olay['is_kazasi']} iş kazası ve {$olay['ramak_kala']} ramak kala kaydı oluştu; ramak kala bildirim kültürünün güçlendirilmesi önerilir.";
        }

        $oneriler = [
            $dof['acik'] > 0
                ? "Açık kalan {$dof['acik']} DÖF maddesi için sorumlu ve net termin ataması yapılarak kapanış oranı %90 üzerine çıkarılmalıdır."
                : 'DÖF kapanış oranı yüksek seviyede; yeni dönem saha turlarında proaktif kontrol listeleri genişletilmelidir.',
            $periyodik['uygunluk_orani_yuzde'] < 100
                ? "Periyodik kontrol uygunluk oranı (%{$periyodik['uygunluk_orani_yuzde']}) eksiksiz %100 seviyesine getirilmelidir."
                : 'Tüm aktif iş ekipmanlarının periyodik kontrolleri güncel; vize bitiminden 30 gün önce hatırlatma akışı korunmalıdır.',
            'Bir sonraki dönem için yıllık çalışma planı, acil durum tatbikat takvimi ve yenileme eğitimleri kurul kararıyla onaylanmalıdır.',
        ];

        return [
            'ok' => true,
            'ai_aktif' => false,
            'kaynak' => 'kural_tabanli',
            'uyari' => $uyari,
            'yil' => $yil,
            'istatistikler' => $i,
            'gundem_maddeleri' => $gundem,
            'risk_egilimleri' => $egilimler,
            'sonraki_donem_onerileri' => $oneriler,
            'taslak_metin' => $this->metinBirlestir($yil, $gundem, $egilimler, $oneriler),
        ];
    }

    /**
     * @param  array<int, string>  $gundem
     * @param  array<int, string>  $egilimler
     * @param  array<int, string>  $oneriler
     */
    private function metinBirlestir(int $yil, array $gundem, array $egilimler, array $oneriler): string
    {
        $satirlar = ["{$yil} YILI İSG KURULU GÜNDEMİ VE YILLIK FAALİYET ÖZETİ TASLAĞI", ''];
        $satirlar[] = '1. ÖNERİLEN TOPLANTI GÜNDEMİ:';
        foreach ($gundem as $idx => $m) {
            $satirlar[] = '   '.($idx + 1).'. '.$m;
        }
        $satirlar[] = '';
        $satirlar[] = '2. ÖNE ÇIKAN RİSK EĞİLİMLERİ:';
        foreach ($egilimler as $e) {
            $satirlar[] = '   - '.$e;
        }
        $satirlar[] = '';
        $satirlar[] = '3. SONRAKİ DÖNEM ÖNERİLERİ:';
        foreach ($oneriler as $o) {
            $satirlar[] = '   - '.$o;
        }

        return implode("\n", $satirlar);
    }

    /** @return array<string, mixed>|null */
    private function jsonCoz(string $metin): ?array
    {
        $temiz = trim($metin);
        if ($temiz === '') {
            return null;
        }

        $temiz = (string) preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $temiz);
        $cozulmus = json_decode($temiz, true);
        if (is_array($cozulmus)) {
            return $cozulmus;
        }

        if (preg_match('/\{.*\}/s', $temiz, $m)) {
            $cozulmus = json_decode($m[0], true);
            if (is_array($cozulmus)) {
                return $cozulmus;
            }
        }

        return null;
    }
}
