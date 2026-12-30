<?php

namespace App\Support;

use App\Models\EkipmanAfisi;
use App\Models\Firma;
use App\Models\IsEkipmani;
use Barryvdh\DomPDF\Facade\Pdf;
use chillerlan\QRCode\Output\QRGdImagePNG;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use GdImage;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Tek Sayfa Birleşik "Makine Güvenlik Kartı" Üretici.
 *
 * Mevcut Afiş (A4) + QR Emniyet Pasaportu (A5) bilgilerini tek kompakt sayfada birleştirir:
 * - Künye + Periyodik Kontrol Vizesi + Otomatik Kırmızı Etiket (LOTO / Kullanılamaz)
 * - Gerçek yerel ISO 7010 SVG piktogramları (Mavi KKD + Sarı Uyarı + Kırmızı Yasak)
 * - Yapın / Yapmayın kuralları (özel afiş → EK-III şablonu → EK-III varsayılanı)
 * - Ekipman bazlı LOTO / Enerji İzolasyonu ve Yetkili Personel bloğu
 * - Canlı Operatör QR Kodu (`/ekipman/{qr_anahtar}`)
 * - Çoklu boyut (A4 / A5), çoklu dil (TR / EN / Çift Dilli) ve WhatsApp için sunucu taraflı PNG çıktısı.
 */
class MakineGuvenlikKartiUretici
{
    /**
     * Ekipman için tüm birleşik güvenlik kartı verilerini derler.
     *
     * @param  array{boyut?: 'a4'|'a5', dil?: 'tr'|'en'|'bi', loto_goster?: bool, qr_goster?: bool}  $secenek
     * @return array<string, mixed>
     */
    public static function veriler(IsEkipmani $e, array $secenek = []): array
    {
        $e->loadMissing('firma');
        $firma = $e->firma;
        $boyut = ($secenek['boyut'] ?? 'a4') === 'a5' ? 'a5' : 'a4';
        $hamDil = (string) ($secenek['dil'] ?? 'tr');
        $dil = in_array($hamDil, ['tr', 'en', 'bi'], true) ? $hamDil : 'tr';
        $lotoGoster = (bool) ($secenek['loto_goster'] ?? true);
        $qrGoster = (bool) ($secenek['qr_goster'] ?? true);

        $meta = EkipmanEk3Meta::oku($e);
        $kullanilamaz = EkipmanEk3Meta::kullanilamazMi($e, $meta);
        $vizeDurumu = $e->vizeDurumu();
        $kirmiziEtiket = $kullanilamaz || $vizeDurumu === 'dolmus';

        $afis = EkipmanAfisKutuphanesi::ekipmanAfisi($e);
        $sablon = static::sablonBul($e, $afis);
        $standartBilgi = EkipmanEk3Meta::ek3StandartBilgisi($meta['ek3_kalemi'] ?? null, $e->tip, $e->ekipman_adi);
        $standart = filled($e->yasal_standart)
            ? (string) $e->yasal_standart
            : (string) ($sablon['standart'] ?? $standartBilgi['standart']);

        $ek3Vars = static::ek3Varsayilan($standartBilgi['kod']);
        $profil = Iso7010PiktogramKutuphanesi::ekipmanProfili($e, $afis, $sablon);

        $kkdAdlari = filled($afis?->kkd) ? (array) $afis->kkd : $profil['kkd'];
        $isoKkd = array_slice(Iso7010PiktogramKutuphanesi::kkdOgeleri($kkdAdlari, $dil), 0, 5);
        $isoUyari = array_slice(Iso7010PiktogramKutuphanesi::ogeler($profil['uyari'], $dil), 0, 3);
        $isoYasak = array_slice(Iso7010PiktogramKutuphanesi::ogeler($profil['yasak'], $dil), 0, 3);

        if ($dil === 'en') {
            $yapin = $ek3Vars['yapin_en'] ?? [];
            $yapmayin = $ek3Vars['yapmayin_en'] ?? [];
        } else {
            $yapin = filled($afis?->yapin)
                ? (array) $afis->yapin
                : (filled($sablon['varsayilan_yapin'] ?? null) ? (array) $sablon['varsayilan_yapin'] : ($ek3Vars['yapin_tr'] ?? []));
            $yapmayin = filled($afis?->yapmayin)
                ? (array) $afis->yapmayin
                : (filled($sablon['varsayilan_yapmayin'] ?? null) ? (array) $sablon['varsayilan_yapmayin'] : ($ek3Vars['yapmayin_tr'] ?? []));
        }

        // Tek sayfaya temiz sığması için üst sınır (A5 daha kompakt)
        $yapin = array_slice(array_values($yapin), 0, $boyut === 'a5' ? 4 : 5);
        $yapmayin = array_slice(array_values($yapmayin), 0, $boyut === 'a5' ? 3 : 4);

        $loto = [
            'enerji_kaynaklari' => filled($meta['enerji_kaynaklari'] ?? null)
                ? (string) $meta['enerji_kaynaklari']
                : static::varsayilanEnerjiKaynagi($standartBilgi['kod'], $dil),
            'izolasyon_noktasi' => filled($meta['izolasyon_noktasi'] ?? null)
                ? (string) $meta['izolasyon_noktasi']
                : (string) ($sablon['varsayilan_loto'] ?? $ek3Vars['loto'] ?? static::cevir($dil, 'Ana güç şalteri / besleme vanası kapatılıp kilitlenir.', 'Isolate and lock main power disconnect / supply valve.')),
            'acil_durdurma' => filled($meta['acil_durdurma'] ?? null)
                ? (string) $meta['acil_durdurma']
                : static::cevir($dil, 'Makine ön paneli kırmızı mantar E-Stop butonu / Ana şalter', 'Red mushroom E-Stop button on front panel / Main switch'),
            'yetkili_operatorler' => filled($meta['yetkili_operatorler'] ?? null)
                ? (string) $meta['yetkili_operatorler']
                : static::cevir($dil, 'Yalnızca eğitimli ve yazılı görevlendirilmiş yetkili operatörler', 'Trained and formally authorized operators only'),
            'yetkili_bakim' => filled($meta['yetkili_bakim'] ?? null)
                ? (string) $meta['yetkili_bakim']
                : static::cevir($dil, 'Yetkili Teknik Bakım / LOTO Sorumlusu', 'Authorized Maintenance / LOTO Officer'),
        ];

        $gorsel = ($afis && $afis->gorselVarMi())
            ? Storage::disk('public')->path($afis->gorsel_yolu)
            : null;

        return [
            'e' => $e,
            'firma' => $firma,
            'logo' => TalimatUretici::firmaLogosu($firma),
            'afis' => $afis,
            'sablon' => $sablon,
            'gorsel' => $gorsel,
            'meta' => $meta,
            'baslik' => EkipmanAfisKutuphanesi::baslik((string) ($e->ekipman_adi ?: $e->tip ?: 'İŞ EKİPMANI')),
            'vizeDurumu' => $vizeDurumu,
            'kirmiziEtiket' => $kirmiziEtiket,
            'standartBilgi' => $standartBilgi,
            'standart' => $standart,
            'isoKkd' => $isoKkd,
            'isoUyari' => $isoUyari,
            'isoYasak' => $isoYasak,
            'yapin' => $yapin,
            'yapmayin' => $yapmayin,
            'loto' => $loto,
            'qr' => $qrGoster ? $e->qrDataUri() : null,
            'qrUrl' => $e->operatorAdresi(),
            'boyut' => $boyut,
            'dil' => $dil,
            'lotoGoster' => $lotoGoster,
            'qrGoster' => $qrGoster,
        ];
    }

    /**
     * Ekipmana veya afişe karşılık gelen config('ekipman_afis.tipler') şablonunu bulur.
     *
     * @return array<string, mixed>|null
     */
    public static function sablonBul(IsEkipmani $e, ?EkipmanAfisi $afis = null): ?array
    {
        $tipler = config('ekipman_afis.tipler', []);
        if ($afis && isset($tipler[$afis->anahtar])) {
            return $tipler[$afis->anahtar];
        }

        $adaylar = array_filter([
            $e->katalogAnahtari(),
            $e->tip,
            $e->ekipman_adi,
        ]);

        foreach ($adaylar as $aday) {
            $slug = Str::slug((string) $aday);
            if (isset($tipler[$slug])) {
                return $tipler[$slug];
            }
            $sade = EkipmanKatalogu::sade((string) $aday);
            foreach ($tipler as $sablon) {
                $sablonSade = EkipmanKatalogu::sade((string) ($sablon['ad'] ?? ''));
                if ($sablonSade !== '' && ($sablonSade === $sade || str_contains($sade, $sablonSade) || str_contains($sablonSade, $sade))) {
                    return $sablon;
                }
            }
        }

        return null;
    }

    /**
     * Tek sayfa Makine Güvenlik Kartı PDF ikili içeriği.
     *
     * @param  array{boyut?: 'a4'|'a5', dil?: 'tr'|'en'|'bi', loto_goster?: bool, qr_goster?: bool}  $secenek
     */
    public static function pdfIcerik(IsEkipmani $e, array $secenek = []): string
    {
        $veri = static::veriler($e, $secenek);

        return Pdf::loadView('pdf.ekipman.guvenlik-karti', $veri)
            ->setPaper($veri['boyut'], 'portrait')
            ->output();
    }

    /**
     * Tek sayfa Makine Güvenlik Kartı PDF indirme yanıtı.
     *
     * @param  array{boyut?: 'a4'|'a5', dil?: 'tr'|'en'|'bi', loto_goster?: bool, qr_goster?: bool}  $secenek
     */
    public static function pdf(IsEkipmani $e, array $secenek = []): StreamedResponse
    {
        $boyut = ($secenek['boyut'] ?? 'a4') === 'a5' ? 'a5' : 'a4';
        $hamDil = (string) ($secenek['dil'] ?? 'tr');
        $dil = in_array($hamDil, ['tr', 'en', 'bi'], true) ? $hamDil : 'tr';
        $icerik = static::pdfIcerik($e, $secenek);

        return response()->streamDownload(
            fn () => print ($icerik),
            static::dosyaAdi($e, 'pdf', $boyut, $dil),
            ['Content-Type' => 'application/pdf'],
        );
    }

    /**
     * WhatsApp / mobil paylaşım için yüksek çözünürlüklü PNG çıktısı (sunucu taraflı PHP GD).
     *
     * @param  array{boyut?: 'a4'|'a5', dil?: 'tr'|'en'|'bi', loto_goster?: bool, qr_goster?: bool}  $secenek
     */
    public static function pngIcerik(IsEkipmani $e, array $secenek = []): string
    {
        $v = static::veriler($e, $secenek);

        return static::renderKartPng($v);
    }

    /**
     * Makine Güvenlik Kartı PNG indirme yanıtı.
     *
     * @param  array{boyut?: 'a4'|'a5', dil?: 'tr'|'en'|'bi', loto_goster?: bool, qr_goster?: bool}  $secenek
     */
    public static function png(IsEkipmani $e, array $secenek = []): StreamedResponse
    {
        $boyut = ($secenek['boyut'] ?? 'a4') === 'a5' ? 'a5' : 'a4';
        $hamDil = (string) ($secenek['dil'] ?? 'tr');
        $dil = in_array($hamDil, ['tr', 'en', 'bi'], true) ? $hamDil : 'tr';
        $icerik = static::pngIcerik($e, $secenek);

        return response()->streamDownload(
            fn () => print ($icerik),
            static::dosyaAdi($e, 'png', $boyut, $dil),
            ['Content-Type' => 'image/png'],
        );
    }

    /**
     * Bağımsız Ekipman Afişi için WhatsApp / mobil paylaşım PNG çıktısı.
     *
     * @param  array{boyut?: 'a4'|'a5', dil?: 'tr'|'en'|'bi'}  $secenek
     */
    public static function afisPngIcerik(EkipmanAfisi $afis, ?IsEkipmani $e = null, ?Firma $firma = null, array $secenek = []): string
    {
        if ($e) {
            return static::pngIcerik($e, $secenek);
        }

        $boyut = ($secenek['boyut'] ?? 'a4') === 'a5' ? 'a5' : 'a4';
        $hamDil = (string) ($secenek['dil'] ?? 'tr');
        $dil = in_array($hamDil, ['tr', 'en', 'bi'], true) ? $hamDil : 'tr';
        $sablon = config('ekipman_afis.tipler.'.$afis->anahtar, []);
        $profil = Iso7010PiktogramKutuphanesi::ekipmanProfili(null, $afis, $sablon);
        $kkdAdlari = filled($afis->kkd) ? (array) $afis->kkd : $profil['kkd'];

        $veri = [
            'e' => null,
            'firma' => $firma,
            'baslik' => EkipmanAfisKutuphanesi::baslik($afis->ad),
            'vizeDurumu' => 'muaf',
            'kirmiziEtiket' => false,
            'standartBilgi' => EkipmanEk3Meta::ek3StandartBilgisi($sablon['ek3'] ?? null, $afis->ad),
            'standart' => (string) ($sablon['standart'] ?? 'TS EN ISO 12100'),
            'meta' => [],
            'isoKkd' => array_slice(Iso7010PiktogramKutuphanesi::kkdOgeleri($kkdAdlari, $dil), 0, 5),
            'isoUyari' => array_slice(Iso7010PiktogramKutuphanesi::ogeler($profil['uyari'], $dil), 0, 3),
            'isoYasak' => array_slice(Iso7010PiktogramKutuphanesi::ogeler($profil['yasak'], $dil), 0, 3),
            'yapin' => array_slice((array) ($afis->yapin ?: ($sablon['varsayilan_yapin'] ?? [])), 0, 5),
            'yapmayin' => array_slice((array) ($afis->yapmayin ?: ($sablon['varsayilan_yapmayin'] ?? [])), 0, 4),
            'loto' => [
                'enerji_kaynaklari' => static::varsayilanEnerjiKaynagi($sablon['ek3'] ?? 'T4_TEZGAHLAR', $dil),
                'izolasyon_noktasi' => (string) ($sablon['varsayilan_loto'] ?? static::cevir($dil, 'Ana güç şalteri kapatılıp kilitlenir.', 'Lock out main disconnect switch.')),
                'acil_durdurma' => static::cevir($dil, 'Makine ön paneli E-Stop butonu', 'Front panel E-Stop button'),
                'yetkili_operatorler' => static::cevir($dil, 'Yalnızca eğitimli yetkili operatörler', 'Authorized operators only'),
                'yetkili_bakim' => static::cevir($dil, 'Yetkili Teknik Bakım', 'Authorized Maintenance'),
            ],
            'qrUrl' => null,
            'boyut' => $boyut,
            'dil' => $dil,
            'lotoGoster' => true,
            'qrGoster' => false,
        ];

        return static::renderKartPng($veri);
    }

    public static function dosyaAdi(IsEkipmani $e, string $uzanti = 'pdf', string $boyut = 'a4', string $dil = 'tr'): string
    {
        $ek = ($boyut !== 'a4' ? '-'.$boyut : '').($dil !== 'tr' ? '-'.$dil : '');

        return 'makine-guvenlik-karti-'.Str::slug($e->ekipman_adi ?: 'ekipman-'.$e->id).$ek.'.'.$uzanti;
    }

    /**
     * PHP GD + DejaVuSans TTF ile WhatsApp / mobil paylaşımına hazır net PNG kart üretir.
     *
     * @param  array<string, mixed>  $v
     */
    private static function renderKartPng(array $v): string
    {
        $a5 = ($v['boyut'] ?? 'a4') === 'a5';
        $dil = $v['dil'] ?? 'tr';
        $w = $a5 ? 874 : 1240;
        $h = $a5 ? 1240 : 1754;
        $sc = $w / 1240.0;
        $px = fn (float $n): int => (int) round($n * $sc);

        $img = imagecreatetruecolor($w, $h);
        imageantialias($img, true);

        $fontReg = base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSans.ttf');
        $fontBold = base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSans-Bold.ttf');
        $ttfVar = function_exists('imagettftext') && is_file($fontReg) && is_file($fontBold);

        // Renk paleti (TS EN ISO 7010)
        $cWhite = imagecolorallocate($img, 255, 255, 255);
        $cDark = imagecolorallocate($img, 15, 23, 42);
        $cSlate = imagecolorallocate($img, 71, 85, 105);
        $cSoftBg = imagecolorallocate($img, 248, 250, 252);
        $cBorder = imagecolorallocate($img, 203, 213, 225);
        $cYellow = imagecolorallocate($img, 255, 199, 44);
        $cIsoWarn = imagecolorallocate($img, 247, 198, 0);
        $cIsoBlue = imagecolorallocate($img, 0, 82, 165);
        $cGreen = imagecolorallocate($img, 0, 132, 61);
        $cRed = imagecolorallocate($img, 200, 16, 46);
        $cRedDark = imagecolorallocate($img, 185, 28, 28);
        $cRedSoft = imagecolorallocate($img, 254, 226, 226);
        $cAmberBg = imagecolorallocate($img, 254, 243, 199);
        $cAmberBrd = imagecolorallocate($img, 180, 83, 9);
        $cAmberTxt = imagecolorallocate($img, 120, 53, 15);
        $cBlack = imagecolorallocate($img, 17, 17, 17);

        imagefilledrectangle($img, 0, 0, $w, $h, $cWhite);

        $kirmizi = (bool) ($v['kirmiziEtiket'] ?? false);
        $pad = $px(38);
        $y = 0;

        // 1. ÜST BAŞLIK BANDI
        $hdrH = $px(160);
        imagefilledrectangle($img, 0, 0, $w, $hdrH, $kirmizi ? $cRedDark : $cDark);
        imagefilledrectangle($img, 0, $hdrH - $px(10), $w, $hdrH, $kirmizi ? $cRedSoft : $cYellow);

        $ustEtiket = $kirmizi
            ? static::cevir($dil, 'KIRMIZI ETİKET · KULLANIM DIŞI / LOTO', 'RED TAG · OUT OF SERVICE / LOCKED OUT')
            : static::cevir($dil, 'MAKİNE GÜVENLİK KARTI · MEHSE İSG', 'MACHINE SAFETY CARD · MEHSE HSE');
        static::metinYaz($img, $ttfVar, $fontBold, $px(16), $pad, $px(42), $kirmizi ? $cRedSoft : $cYellow, $ustEtiket);
        static::metinYaz($img, $ttfVar, $fontBold, $px(34), $pad, $px(96), $cWhite, Str::limit((string) $v['baslik'], 34));
        if ($v['firma']) {
            static::metinYaz($img, $ttfVar, $fontReg, $px(17), $pad, $px(134), $cBorder, Str::limit((string) $v['firma']->unvan, 65));
        }

        // 2. DURUM ŞERİDİ
        $y = $hdrH;
        $durumH = $px(50);
        $durumRenk = match ($v['vizeDurumu'] ?? 'bekliyor') {
            'gecerli', 'muaf' => $cGreen,
            'yaklasan' => $cAmberBrd,
            'uygun_degil', 'dolmus' => $cRed,
            default => $cSlate,
        };
        imagefilledrectangle($img, 0, $y, $w, $y + $durumH, $durumRenk);
        $durumYazi = match ($v['vizeDurumu'] ?? 'bekliyor') {
            'gecerli' => static::cevir($dil, 'VİZESİ GEÇERLİ · KULLANILABİLİR', 'INSPECTION VALID · SAFE TO USE'),
            'muaf' => static::cevir($dil, 'KULLANIMA UYGUN', 'SAFE TO OPERATE'),
            'yaklasan' => static::cevir($dil, 'VİZE YAKLAŞIYOR', 'INSPECTION DUE SOON'),
            'dolmus' => static::cevir($dil, 'VİZE SÜRESİ DOLMUŞ · KULLANILAMAZ', 'EXPIRED · DO NOT OPERATE'),
            'uygun_degil' => static::cevir($dil, 'AĞIR KUSUR · KULLANILAMAZ', 'DEFECTIVE · LOCKED OUT'),
            default => static::cevir($dil, 'PERİYODİK KONTROL BEKLİYOR', 'PENDING INSPECTION'),
        };
        $standartMetin = ($v['standartBilgi']['kisa'] ?? 'EK-III').' · '.($v['standart'] ?? '');
        static::metinYaz($img, $ttfVar, $fontBold, $px(17), $pad, $y + $px(33), $cWhite, $durumYazi);
        static::metinYaz($img, $ttfVar, $fontReg, $px(14), (int) ($w * 0.54), $y + $px(33), $cWhite, Str::limit($standartMetin, 44));
        $y += $durumH + $px(20);

        // 3. KÜNYE + PERİYODİK VİZE TABLOSU (ekipman varsa)
        /** @var IsEkipmani|null $e */
        $e = $v['e'] ?? null;
        if ($e) {
            $kutuH = $px(156);
            imagefilledrectangle($img, $pad, $y, $w - $pad, $y + $kutuH, $cSoftBg);
            imagerectangle($img, $pad, $y, $w - $pad, $y + $kutuH, $cBorder);
            imageline($img, $pad, $y + (int) ($kutuH / 2), $w - $pad, $y + (int) ($kutuH / 2), $cBorder);

            $sutunW = (int) (($w - 2 * $pad) / 4);
            $meta = $v['meta'] ?? [];
            $hucreler = [
                [
                    [static::cevir($dil, 'MARKA / MODEL', 'MAKE / MODEL'), $e->marka_model ?: '—'],
                    [static::cevir($dil, 'SERİ / DEMİRBAŞ NO', 'SERIAL NO'), $e->seri_no ?: '—'],
                    [static::cevir($dil, 'BÖLÜM / LOKASYON', 'LOCATION'), $e->konum ?: '—'],
                    [static::cevir($dil, 'KAPASİTE / BASINÇ', 'CAPACITY'), $e->kapasite ?: ($meta['azami_basinc'] ?? '—')],
                ],
                [
                    [static::cevir($dil, 'SON MUAYENE', 'LAST INSPECTION'), ($e->son_muayene_tarihi?->format('d.m.Y') ?? '—').' ('.$e->muayene_periyodu_ay.' ay)'],
                    [static::cevir($dil, 'SONRAKİ VİZE', 'NEXT DUE'), $e->sonraki_vize_tarihi?->format('d.m.Y') ?? '—'],
                    [static::cevir($dil, 'MUAYENE KURULUŞU', 'INSPECTION BODY'), $e->muayene_yapan ?: '—'],
                    [static::cevir($dil, 'EKİPNET / RAPOR NO', 'EKIPNET NO'), ($meta['ekipnet_no'] ?? '') ?: ($e->rapor_no ?: '—')],
                ],
            ];

            foreach ($hucreler as $rIdx => $satir) {
                $ry = $y + $rIdx * (int) ($kutuH / 2);
                foreach ($satir as $cIdx => [$k, $val]) {
                    $cx = $pad + $cIdx * $sutunW;
                    if ($cIdx > 0) {
                        imageline($img, $cx, $ry, $cx, $ry + (int) ($kutuH / 2), $cBorder);
                    }
                    static::metinYaz($img, $ttfVar, $fontBold, $px(12), $cx + $px(12), $ry + $px(26), $cSlate, $k);
                    static::metinYaz($img, $ttfVar, $fontBold, $px(15), $cx + $px(12), $ry + $px(56), $cDark, Str::limit((string) $val, 22));
                }
            }
            $y += $kutuH + $px(22);
        }

        // 4. ISO 7010 PİKTOGRAM ŞERİDİ (Mavi KKD · Sarı Uyarı · Kırmızı Yasak)
        $isoH = $px(195);
        imagefilledrectangle($img, $pad, $y, $w - $pad, $y + $isoH, $cSoftBg);
        imagerectangle($img, $pad, $y, $w - $pad, $y + $isoH, $cBorder);

        static::metinYaz($img, $ttfVar, $fontBold, $px(14), $pad + $px(14), $y + $px(28), $cIsoBlue, static::cevir($dil, 'ISO 7010 PİKTOGRAMLAR: ZORUNLU KKD · TEHLİKE UYARILARI · YASAKLAR', 'ISO 7010 SAFETY SIGNS: MANDATORY PPE · WARNINGS · PROHIBITIONS'));

        $tumPikt = array_merge(
            array_slice($v['isoKkd'] ?? [], 0, 4),
            array_slice($v['isoUyari'] ?? [], 0, 2),
            array_slice($v['isoYasak'] ?? [], 0, 2),
        );
        $adet = max(1, count($tumPikt));
        $slotW = (int) (($w - 2 * $pad - $px(20)) / $adet);
        $rIkon = $px(38);
        $ikonCy = $y + $px(95);

        foreach ($tumPikt as $idx => $p) {
            $cx = $pad + $px(10) + $idx * $slotW + (int) ($slotW / 2);
            $grup = $p['grup'] ?? 'kkd';
            $kod = (string) ($p['kod'] ?? '');

            if ($grup === 'kkd') {
                imagefilledellipse($img, $cx, $ikonCy, $rIkon * 2, $rIkon * 2, $cIsoBlue);
                static::metinOrtala($img, $ttfVar, $fontBold, $px(15), $cx, $ikonCy + $px(6), $cWhite, $kod);
            } elseif ($grup === 'uyari') {
                $pts = [
                    $cx, $ikonCy - $rIkon,
                    $cx + $rIkon, $ikonCy + (int) ($rIkon * 0.85),
                    $cx - $rIkon, $ikonCy + (int) ($rIkon * 0.85),
                ];
                imagefilledpolygon($img, $pts, $cIsoWarn);
                imagesetthickness($img, max(2, $px(4)));
                imagepolygon($img, $pts, $cBlack);
                imagesetthickness($img, 1);
                static::metinOrtala($img, $ttfVar, $fontBold, $px(13), $cx, $ikonCy + $px(18), $cBlack, $kod);
            } else {
                imagefilledellipse($img, $cx, $ikonCy, $rIkon * 2, $rIkon * 2, $cRed);
                imagefilledellipse($img, $cx, $ikonCy, (int) ($rIkon * 1.56), (int) ($rIkon * 1.56), $cWhite);
                imagesetthickness($img, max(2, $px(6)));
                imageline($img, $cx - (int) ($rIkon * 0.58), $ikonCy - (int) ($rIkon * 0.58), $cx + (int) ($rIkon * 0.58), $ikonCy + (int) ($rIkon * 0.58), $cRed);
                imagesetthickness($img, 1);
                static::metinOrtala($img, $ttfVar, $fontBold, $px(13), $cx, $ikonCy + $px(5), $cBlack, $kod);
            }

            $lbl = Str::limit((string) ($p['etiket'] ?? $kod), 17);
            static::metinOrtala($img, $ttfVar, $fontBold, $px(11), $cx, $y + $px(164), $cDark, $lbl);
        }
        $y += $isoH + $px(22);

        // 5. YAPIN / YAPMAYIN İKİ SÜTUN
        $colGap = $px(22);
        $colW = (int) (($w - 2 * $pad - $colGap) / 2);
        $kuralH = $px(470);
        $barH = $px(46);

        // Sol: YAPIN
        imagefilledrectangle($img, $pad, $y, $pad + $colW, $y + $barH, $cGreen);
        static::metinYaz($img, $ttfVar, $fontBold, $px(18), $pad + $px(16), $y + $px(31), $cWhite, static::cevir($dil, 'YAPIN · Güvenli Kullanım', 'DO · Safe Operation'));
        imagerectangle($img, $pad, $y + $barH, $pad + $colW, $y + $kuralH, $cBorder);
        imagefilledrectangle($img, $pad, $y + $barH, $pad + $px(6), $y + $kuralH, $cGreen);
        static::listeYaz($img, $ttfVar, $fontReg, $px(15), $pad + $px(20), $y + $barH + $px(30), $colW - $px(32), $y + $kuralH - $px(12), $cDark, $v['yapin'] ?? [], '+');

        // Sağ: YAPMAYIN
        $rx = $pad + $colW + $colGap;
        imagefilledrectangle($img, $rx, $y, $rx + $colW, $y + $barH, $cRed);
        static::metinYaz($img, $ttfVar, $fontBold, $px(18), $rx + $px(16), $y + $px(31), $cWhite, static::cevir($dil, 'YAPMAYIN · Yasak Davranışlar', "DON'T · Prohibited Actions"));
        imagerectangle($img, $rx, $y + $barH, $rx + $colW, $y + $kuralH, $cBorder);
        imagefilledrectangle($img, $rx, $y + $barH, $rx + $px(6), $y + $kuralH, $cRed);
        static::listeYaz($img, $ttfVar, $fontReg, $px(15), $rx + $px(20), $y + $barH + $px(30), $colW - $px(32), $y + $kuralH - $px(12), $cDark, $v['yapmayin'] ?? [], 'x');
        $y += $kuralH + $px(22);

        // 6. LOTO / ENERJİ İZOLASYONU BLOĞU
        if ($v['lotoGoster'] ?? true) {
            $lotoH = $px(285);
            imagefilledrectangle($img, $pad, $y, $w - $pad, $y + $lotoH, $cWhite);
            imagerectangle($img, $pad, $y, $w - $pad, $y + $lotoH, $cAmberBrd);
            imagefilledrectangle($img, $pad, $y, $w - $pad, $y + $px(42), $cAmberBg);
            static::metinYaz($img, $ttfVar, $fontBold, $px(16), $pad + $px(16), $y + $px(28), $cAmberTxt, static::cevir($dil, 'LOTO · ENERJİ İZOLASYONU, ACİL DURDURMA VE YETKİLİ PERSONEL', 'LOTO · ENERGY ISOLATION, E-STOP & AUTHORIZED PERSONNEL'));

            $loto = $v['loto'] ?? [];
            $ly = $y + $px(68);
            foreach ([
                [static::cevir($dil, 'Enerji Kaynakları', 'Energy Sources'), $loto['enerji_kaynaklari'] ?? '—'],
                [static::cevir($dil, 'İzolasyon / Şalter', 'Isolation Point'), $loto['izolasyon_noktasi'] ?? '—'],
                [static::cevir($dil, 'Acil Durdurma', 'Emergency Stop'), $loto['acil_durdurma'] ?? '—'],
                [static::cevir($dil, 'Yetkili Operatörler', 'Authorized Ops'), $loto['yetkili_operatorler'] ?? '—'],
                [static::cevir($dil, 'Yetkili Bakım', 'Maintenance'), $loto['yetkili_bakim'] ?? '—'],
            ] as [$lk, $lv]) {
                static::metinYaz($img, $ttfVar, $fontBold, $px(13), $pad + $px(16), $ly, $cAmberBrd, $lk.':');
                static::metinYaz($img, $ttfVar, $fontReg, $px(14), $pad + $px(225), $ly, $cDark, Str::limit((string) $lv, 78));
                $ly += $px(34);
            }

            // Acil 112 şeridi
            imagefilledrectangle($img, $pad, $y + $lotoH - $px(42), $w - $pad, $y + $lotoH, $cRedSoft);
            static::metinOrtala($img, $ttfVar, $fontBold, $px(14), (int) ($w / 2), $y + $lotoH - $px(15), $cRedDark, static::cevir($dil, 'ACİL DURUMDA 112 · ARIZA HALİNDE MAKİNEYİ DURDURUN VE İSG BİRİMİNE BİLDİRİN', 'EMERGENCY CALL 112 · STOP MACHINE ON FAULT AND NOTIFY HSE'));
        }

        // 7. ALT CANLI QR VE MEHSE BANDI
        $footY = $h - $px(210);
        imagesetthickness($img, max(2, $px(3)));
        imageline($img, $pad, $footY, $w - $pad, $footY, $cDark);
        imagesetthickness($img, 1);

        $qrSize = $px(160);
        if (($v['qrGoster'] ?? true) && filled($v['qrUrl'] ?? null)) {
            $qrPng = static::qrPngBinary((string) $v['qrUrl']);
            if ($qrPng !== null) {
                $qrImg = @imagecreatefromstring($qrPng);
                if ($qrImg !== false) {
                    imagecopyresampled($img, $qrImg, $pad, $footY + $px(22), 0, 0, $qrSize, $qrSize, imagesx($qrImg), imagesy($qrImg));
                    imagedestroy($qrImg);
                }
            }
            $tx = $pad + $qrSize + $px(24);
            static::metinYaz($img, $ttfVar, $fontBold, $px(19), $tx, $footY + $px(62), $cDark, static::cevir($dil, 'Canlı Operatör QR Kodu — Kullanmadan Önce Okutun', 'Live Operator QR — Scan Before Use'));
            static::metinYaz($img, $ttfVar, $fontReg, $px(15), $tx, $footY + $px(96), $cSlate, static::cevir($dil, 'Güncel vize durumu, günlük kontrol formu ve çalışma talimatı mobilde açılır.', 'Opens live inspection status, daily checklist & instructions on mobile.'));
            static::metinYaz($img, $ttfVar, $fontReg, $px(12), $tx, $footY + $px(130), $cSlate, Str::limit((string) $v['qrUrl'], 74));
        } else {
            static::metinYaz($img, $ttfVar, $fontBold, $px(19), $pad, $footY + $px(68), $cDark, static::cevir($dil, 'Kullanmadan önce günlük emniyet kontrolünü tamamlayın', 'Complete daily safety check before use'));
        }

        static::metinYaz($img, $ttfVar, $fontBold, $px(14), $pad + (($v['qrGoster'] ?? true) ? $qrSize + $px(24) : 0), $footY + $px(168), $cDark, 'MEHSE · '.now()->format('d.m.Y').' · '.strtoupper($v['boyut'] ?? 'a4'));

        ob_start();
        imagepng($img, null, 6);
        $png = (string) ob_get_clean();
        imagedestroy($img);

        return $png;
    }

    private static function qrPngBinary(string $url): ?string
    {
        try {
            $opts = [
                'outputBase64' => false,
                'addQuietzone' => true,
                'scale' => 6,
            ];
            if (class_exists(QRGdImagePNG::class)) {
                $opts['outputInterface'] = QRGdImagePNG::class;
            } else {
                $opts['outputType'] = QROutputInterface::GDIMAGE_PNG;
            }

            $out = (new QRCode(new QROptions($opts)))->render($url);

            return is_string($out) && str_starts_with($out, "\x89PNG") ? $out : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private static function metinYaz(GdImage $img, bool $ttfVar, string $font, int $size, int $x, int $y, int $color, string $text): void
    {
        if ($ttfVar) {
            imagettftext($img, max(8, $size), 0, $x, $y, $color, $font, $text);
        } else {
            imagestring($img, 4, $x, max(0, $y - 12), $text, $color);
        }
    }

    private static function metinOrtala(GdImage $img, bool $ttfVar, string $font, int $size, int $cx, int $y, int $color, string $text): void
    {
        if ($ttfVar) {
            $box = imagettfbbox(max(8, $size), 0, $font, $text);
            $tw = $box ? abs($box[2] - $box[0]) : 0;
            imagettftext($img, max(8, $size), 0, (int) ($cx - $tw / 2), $y, $color, $font, $text);
        } else {
            $tw = strlen($text) * 8;
            imagestring($img, 3, (int) ($cx - $tw / 2), max(0, $y - 10), $text, $color);
        }
    }

    /** @param  array<int, string>  $maddeler */
    private static function listeYaz(GdImage $img, bool $ttfVar, string $font, int $size, int $x, int $y, int $maxW, int $maxY, int $color, array $maddeler, string $isaret): void
    {
        $lineH = (int) round($size * 1.55);
        $chars = max(24, (int) floor($maxW / max(6.5, $size * 0.62)));

        foreach ($maddeler as $m) {
            $satirlar = explode("\n", static::kelimeKir($isaret.' '.trim((string) $m), $chars));
            foreach ($satirlar as $s) {
                if ($y > $maxY) {
                    return;
                }
                static::metinYaz($img, $ttfVar, $font, $size, $x, $y, $color, $s);
                $y += $lineH;
            }
            $y += (int) round($lineH * 0.45);
        }
    }

    private static function kelimeKir(string $metin, int $genislik): string
    {
        $kelimeler = preg_split('/\s+/u', trim($metin)) ?: [];
        $satirlar = [];
        $aktif = '';
        foreach ($kelimeler as $k) {
            if ($aktif === '') {
                $aktif = $k;
            } elseif (mb_strlen($aktif.' '.$k, 'UTF-8') <= $genislik) {
                $aktif .= ' '.$k;
            } else {
                $satirlar[] = $aktif;
                $aktif = $k;
            }
        }
        if ($aktif !== '') {
            $satirlar[] = $aktif;
        }

        return implode("\n", $satirlar);
    }

    /** @return array<string, mixed> */
    private static function ek3Varsayilan(string $ek3Kod): array
    {
        $hepsi = config('ekipman_afis.ek3_varsayilan', []);
        if (isset($hepsi[$ek3Kod])) {
            return $hepsi[$ek3Kod];
        }
        if (str_starts_with($ek3Kod, 'T2_')) {
            return $hepsi['T2_KALDIRMA_ILETME'] ?? $hepsi['T0_DIGER'] ?? [];
        }
        if (str_starts_with($ek3Kod, 'T3_')) {
            return $hepsi['T3_ELEKTRIK_TOPRAKLAMA'] ?? $hepsi['T0_DIGER'] ?? [];
        }

        return $hepsi['T0_DIGER'] ?? [];
    }

    private static function varsayilanEnerjiKaynagi(string $ek3Kod, string $dil): string
    {
        return match (true) {
            $ek3Kod === 'T1_BASINCLI_KAP' => static::cevir($dil, 'Basınçlı Akışkan / Buhar + Elektrik (380V/220V)', 'Pressurized Fluid / Steam + Electric (380V/220V)'),
            str_starts_with($ek3Kod, 'T2_') => static::cevir($dil, 'Elektrik / Hidrolik / Yakıt + Yerçekimi (Asılı Yük)', 'Electric / Hydraulic / Fuel + Gravity (Suspended Load)'),
            $ek3Kod === 'T3_ELEKTRIK_TOPRAKLAMA' => static::cevir($dil, 'Elektrik Enerjisi (AG 380V/220V veya OG)', 'Electrical Energy (LV 380V/220V or MV)'),
            $ek3Kod === 'T3_YANGIN_TESISATI' => static::cevir($dil, 'Basınçlı Yangın Suyu + Elektrik / Dizel Motor', 'Pressurized Fire Water + Electric / Diesel Drive'),
            $ek3Kod === 'T4_TEZGAHLAR' => static::cevir($dil, 'Elektrik (380V) + Mekanik / Pnömatik / Hidrolik', 'Electric (380V) + Mechanical / Pneumatic / Hydraulic'),
            default => static::cevir($dil, 'Elektrik (380V / 220V) ve Yardımcı Enerji', 'Electric (380V / 220V) & Auxiliary Energy'),
        };
    }

    private static function cevir(string $dil, string $tr, string $en): string
    {
        return match ($dil) {
            'en' => $en,
            'bi' => "{$tr} / {$en}",
            default => $tr,
        };
    }
}
