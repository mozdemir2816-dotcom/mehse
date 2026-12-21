<?php

namespace App\Support;

use Barryvdh\DomPDF\Facade\Pdf;
use RuntimeException;
use ZipArchive;

/**
 * EK 1-C Resmi HAP Formları (Form-01 .. Form-55 / HAP.FR.01 .. HAP.FR.55)
 * Tek tıkla resmi başlık, sorumlu OYE yöneticisi ve doldurulabilir boş satırlarla
 * PDF indirme + yönetici bazlı toplu form ZIP paketi servisi.
 */
class HapFormIndirmeServisi
{
    /** @var array<string, array<string, mixed>>|null */
    private static ?array $katalogOnbellek = null;

    /** @return array<string, array<string, mixed>> */
    public static function katalog(): array
    {
        if (self::$katalogOnbellek !== null) {
            return self::$katalogOnbellek;
        }

        $yol = resource_path('data/hap_ek1c_formlar.json');
        if (! is_file($yol)) {
            return self::$katalogOnbellek = [];
        }

        $ham = json_decode((string) file_get_contents($yol), true);

        return self::$katalogOnbellek = is_array($ham) ? $ham : [];
    }

    /** "Form-22", "form 2", "22" -> "Form-22" / "Form-02" */
    public static function koduNormallestir(string $hamKod): string
    {
        if (preg_match('/(\d{1,2})/', $hamKod, $m)) {
            return sprintf('Form-%02d', (int) $m[1]);
        }

        return trim($hamKod);
    }

    /** @return array<string, mixed> */
    public static function formTanimi(string $formKodu, ?string $yedekBaslik = null): array
    {
        $kod = self::koduNormallestir($formKodu);
        $katalog = self::katalog();
        $num = preg_match('/(\d{1,2})/', $kod, $m) ? (int) $m[1] : 0;
        $dokKodu = $num > 0 ? sprintf('HAP.FR.%02d', $num) : 'HAP.FR.00';

        if (isset($katalog[$kod])) {
            $t = $katalog[$kod];
            $t['kod'] = $kod;
            $t['dokuman_kodu'] = $t['dokuman_kodu'] ?? $dokKodu;

            return $t;
        }

        return [
            'kod' => $kod,
            'dokuman_kodu' => $dokKodu,
            'baslik' => $yedekBaslik ?: "HAP {$kod} Resmi Kayıt Formu",
            'tablolar' => [
                [['Sıra No', 'Konu / Talep / İşlem Açıklaması', 'Birim / Miktar', 'Sorumlu', 'Tarih / Saat', 'Sonuç / Açıklama']],
            ],
            'notlar' => [],
        ];
    }

    /**
     * Seçilen EK 1-C formunu (örn. Form-22) hastane anteti, HAP.FR.XX kodu, sorumlu OYE
     * yöneticisi ve doldurulabilir resmi tablo yapısıyla A4 PDF olarak üretir.
     *
     * @return array{yol: string, indir_ad: string, kod: string, dokuman_kodu: string}
     */
    public static function formPdfUret(
        array $veri,
        string $formKodu,
        ?string $oyeId = null,
        ?string $senaryoKodu = null,
        ?string $yedekBaslik = null
    ): array {
        $form = self::formTanimi($formKodu, $yedekBaslik);
        $py = (string) ($veri['yillik_ayarlar']['plan_yili'] ?? '2027');

        $oye = null;
        if ($oyeId !== null && $oyeId !== '') {
            foreach ((array) ($veri['oye_ekibi'] ?? []) as $m) {
                if (($m['id'] ?? '') === $oyeId) {
                    $oye = $m;
                    break;
                }
            }
        }

        $senaryoAd = null;
        if ($senaryoKodu !== null && $senaryoKodu !== '' && $senaryoKodu !== 'tumu') {
            $senList = HapOyeTebligServisi::senaryolar();
            $senaryoAd = $senList[$senaryoKodu]['ad'] ?? null;
        }

        $pdf = Pdf::loadView('pdf.hap-ek1c-bos-form', [
            'veri' => $veri,
            'form' => $form,
            'oye' => $oye,
            'senaryoAd' => $senaryoAd,
            'tarih' => now()->timezone('Europe/Istanbul')->format('d.m.Y'),
        ])->setPaper('a4', 'portrait');

        $tmp = sys_get_temp_dir().DIRECTORY_SEPARATOR.'hap_ek1c_'.uniqid('', true).'.pdf';
        file_put_contents($tmp, $pdf->output());

        $temizKod = preg_replace('/[^A-Za-z0-9._-]/', '_', $form['kod']);
        $temizDok = preg_replace('/[^A-Za-z0-9._-]/', '_', (string) $form['dokuman_kodu']);

        return [
            'yol' => $tmp,
            'indir_ad' => "HAP_{$py}_EK1C_{$temizKod}_{$temizDok}.pdf",
            'kod' => $form['kod'],
            'dokuman_kodu' => (string) $form['dokuman_kodu'],
        ];
    }

    /**
     * Bir OYE yöneticisinin seçili senaryoda doldurması gereken TÜM EK 1-C formlarını
     * tek bir ZIP paketi olarak üretir.
     *
     * @return array{yol: string, indir_ad: string, adet: int}
     */
    public static function uyeFormlariZipUret(array $veri, string $oyeId, string $senaryoKodu = 'tumu'): array
    {
        $kart = HapOyeTebligServisi::gorevKartiHazirla($veri, $oyeId, $senaryoKodu);
        $formlar = (array) ($kart['formlar'] ?? []);
        if ($formlar === []) {
            throw new RuntimeException('Bu yönetici için tanımlı form bulunamadı.');
        }

        $py = (string) ($veri['yillik_ayarlar']['plan_yili'] ?? '2027');
        $zipYol = sys_get_temp_dir().DIRECTORY_SEPARATOR.'hap_form_paket_'.uniqid('', true).'.zip';
        $zip = new ZipArchive;
        if ($zip->open($zipYol, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Form ZIP paketi oluşturulamadı.');
        }

        $gecici = [];
        try {
            $eklenen = [];
            foreach ($formlar as $f) {
                $kod = self::koduNormallestir((string) ($f['kod'] ?? ''));
                if ($kod === '' || isset($eklenen[$kod])) {
                    continue;
                }
                $eklenen[$kod] = true;
                $res = self::formPdfUret($veri, $kod, $oyeId, $senaryoKodu, (string) ($f['ad'] ?? ''));
                $gecici[] = $res['yol'];
                $zip->addFile($res['yol'], $res['indir_ad']);
            }
            $zip->close();
        } finally {
            foreach ($gecici as $g) {
                @unlink($g);
            }
        }

        $senEk = strtoupper($senaryoKodu);

        return [
            'yol' => $zipYol,
            'indir_ad' => "HAP_{$py}_Form_Paketi_{$oyeId}_{$senEk}.zip",
            'adet' => count($eklenen),
        ];
    }
}
