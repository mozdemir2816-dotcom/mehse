<?php

namespace App\Support;

use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * HAP Modül 5 & 6:
 * - Dış Kurum & TAMP Acil İletişim Rehberi (EK 1-C Form-47 / HAP.FR.47) + 6 Aylık Teyit & PDF
 * - Islak İmzalı Evrak & Kroki/Harita Arşiv Kasası (EK 4-D / EK 4-R / EK 3-A/3-B / EK 4-H)
 * - Tek Tıkla OYE Yönetici Değişikliği Sihirbazı (Yön. Md. 15/1: OYE Güncelle + Tablo 2 + Tebliğ Sıfırla + İl Sağlık EBYS Yazısı)
 */
class HapRehberVeArsivServisi
{
    public const EVRAK_KATEGORILERI = [
        'Kroki & Harita (EK 4-D / EK 4-R)',
        'EK 3-A / 3-B Islak İmzalı Onay',
        '15 Ocak / 15 Şubat EBYS & Onay',
        'Komisyon Toplantı Tutanağı (Md. 10/5)',
        'EK 4-H Islak İmzalı Protokol',
        'Tatbikat Raporu / BRS Yapısal Rapor',
        'OYE Görev Tebliği (Islak İmzalı)',
    ];

    public static function evrakKlasoru(): string
    {
        return HapYonetimServisi::anaKlasor().DIRECTORY_SEPARATOR.'evrak_kasasi';
    }

    /** @return array{toplam: int, teyit_bekleyen: int, uydu_sayisi: int, satirlar: array<int, array<string, mixed>>} */
    public static function rehberAnalizi(array $veri): array
    {
        $bugun = Carbon::now('Europe/Istanbul')->startOfDay();
        $satirlar = [];
        $bekleyen = 0;
        $uydu = 0;

        foreach ((array) ($veri['dis_kurum_rehberi'] ?? []) as $idx => $r) {
            $oz = (string) ($r['ozellik'] ?? '');
            if (str_contains(mb_strtolower($oz), 'uydu')) {
                $uydu++;
            }
            $teyitStr = trim((string) ($r['son_teyit'] ?? ''));
            $eskiMi = true;
            if ($teyitStr !== '') {
                try {
                    $eskiMi = Carbon::parse($teyitStr, 'Europe/Istanbul')->diffInDays($bugun, false) > 180;
                } catch (\Throwable) {
                    $eskiMi = true;
                }
            }
            if ($eskiMi) {
                $bekleyen++;
            }
            $satirlar[] = $r + ['index' => $idx, 'teyit_gerekli' => $eskiMi];
        }

        return [
            'toplam' => count($satirlar),
            'teyit_bekleyen' => $bekleyen,
            'uydu_sayisi' => $uydu,
            'satirlar' => $satirlar,
        ];
    }

    /** @return array{yol: string, indir_ad: string} */
    public static function form47PdfUret(array $veri): array
    {
        $py = (string) ($veri['yillik_ayarlar']['plan_yili'] ?? '2027');
        $pdf = Pdf::loadView('pdf.hap-form47-rehber', [
            'veri' => $veri,
            'rehber' => (array) ($veri['dis_kurum_rehberi'] ?? []),
            'tarih' => now()->timezone('Europe/Istanbul')->format('d.m.Y'),
        ])->setPaper('a4', 'portrait');

        $tmp = sys_get_temp_dir().DIRECTORY_SEPARATOR.'hap_f47_'.uniqid('', true).'.pdf';
        file_put_contents($tmp, $pdf->output());

        return [
            'yol' => $tmp,
            'indir_ad' => "HAP_{$py}_EK1C_Form47_Acil_Iletisim_Rehberi.pdf",
        ];
    }

    /**
     * Yönetmelik Md. 15(1) — Tek tıkla OYE Yönetici Değişikliği:
     * 1) OYE Asil veya Yedek bilgilerini günceller (eski_degerler korunur -> Word çıktısı otomatik değişir),
     * 2) Yeni kişinin tebliğ durumunu 'Tebliğ Edilmedi' olarak sıfırlar,
     * 3) Kılavuz Tablo 2 Değişiklik Çizelgesine otomatik satır ekler,
     * 4) Bursa İl Sağlık Müdürlüğü (KHHB) için hazır EBYS bildirim metni üretir.
     *
     * @param  array<string, mixed>  $veri
     * @param  array{oye_id: string, rol: string, yeni_ad: string, yeni_unvan: string, yeni_tel: string, yeni_email: string, neden: string}  $girdi
     * @return array{veri: array<string, mixed>, ebys_metin: string, ozet: string}
     */
    public static function yoneticiDegisikligiUygula(array $veri, array $girdi): array
    {
        $oyeId = trim((string) ($girdi['oye_id'] ?? ''));
        $rol = ($girdi['rol'] ?? 'asil') === 'yedek' ? 'yedek' : 'asil';
        $yeniAd = trim((string) ($girdi['yeni_ad'] ?? ''));
        $yeniUnvan = trim((string) ($girdi['yeni_unvan'] ?? ''));
        $yeniTel = trim((string) ($girdi['yeni_tel'] ?? ''));
        $yeniEmail = trim((string) ($girdi['yeni_email'] ?? ''));
        $neden = trim((string) ($girdi['neden'] ?? 'İdari görev değişikliği (Yönetmelik Md. 15/1)'));

        if ($yeniAd === '') {
            throw new RuntimeException('Yeni görevlendirilen yöneticinin Ad Soyad bilgisi zorunludur.');
        }

        $hedefIdx = null;
        foreach ((array) ($veri['oye_ekibi'] ?? []) as $i => $m) {
            if (($m['id'] ?? '') === $oyeId) {
                $hedefIdx = $i;
                break;
            }
        }
        if ($hedefIdx === null) {
            throw new RuntimeException("Seçilen OYE pozisyonu bulunamadı: {$oyeId}");
        }

        $eskiAd = (string) ($veri['oye_ekibi'][$hedefIdx]["{$rol}_ad"] ?? '');
        $gorev = (string) ($veri['oye_ekibi'][$hedefIdx]['gorev'] ?? $oyeId);

        // Güncelle (eski_degerler korunur!)
        $veri['oye_ekibi'][$hedefIdx]["{$rol}_ad"] = $yeniAd;
        if ($yeniUnvan !== '') {
            $veri['oye_ekibi'][$hedefIdx]["{$rol}_unvan"] = $yeniUnvan;
        }
        if ($yeniTel !== '') {
            $veri['oye_ekibi'][$hedefIdx]["{$rol}_tel"] = $yeniTel;
        }
        if ($yeniEmail !== '') {
            $veri['oye_ekibi'][$hedefIdx]["{$rol}_email"] = $yeniEmail;
        }
        $veri['oye_ekibi'][$hedefIdx]['uyari'] = '';

        // Yeni atanan kişinin tebliğ kaydını sıfırla (tekrar imzalı tebliğ alınsın)
        $veri['oye_teblig_kayitlari'][$oyeId]["{$rol}_durum"] = 'Tebliğ Edilmedi';
        $veri['oye_teblig_kayitlari'][$oyeId]["{$rol}_tarih"] = '';

        // Kılavuz Tablo 2 Değişiklik Çizelgesine otomatik satır ekle
        $tarih = now()->timezone('Europe/Istanbul')->format('d.m.Y');
        $degListe = is_array($veri['degisiklik_kayitlari'] ?? null) ? $veri['degisiklik_kayitlari'] : [];
        $rolEtiket = strtoupper($rol);
        $degListe[] = [
            'no' => count($degListe) + 1,
            'konu' => "OYE Değişikliği: {$gorev} ({$rolEtiket}) — {$eskiAd} → {$yeniAd}",
            'tarih' => $tarih,
            'isleyen' => auth()->user()?->name ?? 'HAP Ofisi',
        ];
        $veri['degisiklik_kayitlari'] = $degListe;

        $py = (string) ($veri['yillik_ayarlar']['plan_yili'] ?? '2027');
        $hastane = (string) ($veri['hastane_adi'] ?? 'T.C. Sağlık Bakanlığı Bursa Şehir Hastanesi');
        $inceleme = (string) ($veri['yillik_ayarlar']['inceleme_makami'] ?? 'Bursa İl Sağlık Müdürlüğü — Kamu Hastaneleri Hizmetleri Başkanlığı');

        $ebys = implode("\n", [
            "T.C.\nSAĞLIK BAKANLIĞI\n{$hastane}\nHAP Ofisi / Başhekimlik",
            '',
            "Sayı: HAP-{$py}/Md.15-{$oyeId}",
            "Tarih: {$tarih}",
            "Konu: HAP {$py} Olay Yönetim Ekibi (OYE) Görev Değişikliği Bildirimi (Yönetmelik Md. 15/1)",
            "Dağıtım: {$inceleme}",
            '',
            "18 Mart 2020 tarih ve 31072 sayılı Resmî Gazete'de yayımlanan Hastane Afet ve Acil Durum Planları (HAP) Uygulama Yönetmeliği'nin 15 inci maddesinin 1 inci fıkrası uyarınca hastanemiz Olay Yönetim Ekibinde meydana gelen idari görev değişikliği aşağıda bilgilerinize sunulmuştur:",
            '',
            "- HAP Görevi: {$gorev} ({$oyeId} · {$rolEtiket})",
            "- Önceki Görevli: {$eskiAd}",
            "- Yeni Görevlendirilen: {$yeniAd}".($yeniUnvan !== '' ? " ({$yeniUnvan})" : ''),
            '- İletişim: '.($yeniTel ?: '—').($yeniEmail !== '' ? " / {$yeniEmail}" : ''),
            "- Değişiklik Nedeni: {$neden}",
            "- İşlem: HAP {$py} Tablo 2 Değişiklik Çizelgesine işlenmiş olup yeni görevliye görev ve form tebliği yapılmaktadır.",
            '',
            'Bilgilerinize arz ederim.',
            ($veri['oye_ekibi'][0]['asil_ad'] ?? 'Doç. Dr. Salih METİN')."\nHAP Başkanı / Başhekim",
        ]);

        return [
            'veri' => $veri,
            'ebys_metin' => $ebys,
            'ozet' => "{$gorev} ({$rolEtiket}): {$eskiAd} → {$yeniAd} olarak güncellendi ve Tablo 2'ye işlendi.",
        ];
    }

    /** Güvenli dosya yolu doğrulama (path traversal korumalı). */
    public static function guvenliEvrakYolu(string $dosyaAdi): string
    {
        $temiz = basename($dosyaAdi);
        $yol = self::evrakKlasoru().DIRECTORY_SEPARATOR.$temiz;
        if (! is_file($yol)) {
            throw new RuntimeException("Arşiv dosyası bulunamadı: {$temiz}");
        }

        return $yol;
    }

    public static function evrakSil(string $dosyaAdi): void
    {
        $yol = self::evrakKlasoru().DIRECTORY_SEPARATOR.basename($dosyaAdi);
        if (is_file($yol)) {
            File::delete($yol);
        }
    }
}
