<?php

namespace App\Support;

/**
 * Talimat Oluştur hazır şablon kütüphanesi: `isg.talimat.sablonlar` (genel,
 * düz maddeli) + `talimat_insaat` (kullanıcının kendi inşaat talimatları,
 * birebir; Kalıp/Demir bölümlü). İndeksler birleşik listedeki sıradır —
 * genel şablonlar önde olduğundan eski 'hazir' anahtarları değişmez.
 */
class TalimatKutuphanesi
{
    /** @return array<int, array<string, mixed>> */
    public static function hazirSablonlar(): array
    {
        // Ekipman talimatları sona eklenir — mevcut 'hazir' indeksleri değişmez.
        // config/talimat_ekipman.php ve talimat_insaat.php kullanıcının kendi metinleridir; dosyaları
        // değiştirilmez, eksik adımlar burada kütüphaneden verilirken eklenir.
        return array_map([static::class, 'eksikleriTamamla'], array_values([
            ...IsgVerisi::al('talimat.sablonlar', []),
            ...config('talimat_insaat', []),
            ...array_map([static::class, 'yetkiSartiEkle'], config('talimat_ekipman', [])),
        ]));
    }

    public const YETKI_MADDESI = 'Bu ekipmanı yalnızca eğitim almış ve işverence yetkilendirilmiş çalışan kullanır.';

    public const ARIZA_KAZA_MADDELERI = [
        'Arıza veya anormal bir durumda iş durdurulur, varsa enerji güvenli şekilde kesilir ve amire haber verilir.',
        'Yaralanma veya kazada ilkyardımcıya haber verilir ve 112 aranır; ramak kala olaylar da amire bildirilir.',
    ];

    private static function yetkiSartiEkle(array $sablon): array
    {
        if (preg_match('/yetki|ehil|eğitim|belge|görevlendir/iu', static::tumMetin($sablon))) {
            return $sablon;
        }

        foreach ($sablon['bolumler'] ?? [] as $i => $bolum) {
            if (str_contains($bolum['baslik'], 'ÖNCESİ')) {
                array_unshift($sablon['bolumler'][$i]['maddeler'], static::YETKI_MADDESI);

                return $sablon;
            }
        }

        $sablon['maddeler'] = [static::YETKI_MADDESI, ...($sablon['maddeler'] ?? [])];

        return $sablon;
    }

    /** 112 adımı olmayan şablona arıza/kaza maddeleri: varsa ACİL bölümüne, yoksa yeni bölüme / listenin sonuna. */
    private static function eksikleriTamamla(array $sablon): array
    {
        if (str_contains(static::tumMetin($sablon), '112')) {
            return $sablon;
        }

        if (empty($sablon['bolumler'])) {
            $sablon['maddeler'] = [...($sablon['maddeler'] ?? []), ...static::ARIZA_KAZA_MADDELERI];

            return $sablon;
        }

        foreach ($sablon['bolumler'] as $i => $bolum) {
            if (str_contains($bolum['baslik'], 'ACİL')) {
                $sablon['bolumler'][$i]['maddeler'] = [...($bolum['maddeler'] ?? []), ...static::ARIZA_KAZA_MADDELERI];

                return $sablon;
            }
        }

        $sablon['bolumler'][] = ['baslik' => 'ARIZA VEYA KAZA OLURSA', 'aciklama' => '', 'maddeler' => static::ARIZA_KAZA_MADDELERI];

        return $sablon;
    }

    private static function tumMetin(array $sablon): string
    {
        return implode("\n", [
            ...($sablon['maddeler'] ?? []),
            ...array_merge([], ...array_map(fn (array $b) => $b['maddeler'] ?? [], $sablon['bolumler'] ?? [])),
        ]);
    }

    /** Şablondan firmaya kaydedilecek talimat alanları. */
    public static function talimatAlanlari(array $sablon): array
    {
        return [
            'baslik' => $sablon['baslik'],
            'kategori' => $sablon['kategori'] ?? null,
            'aciklama' => $sablon['aciklama'] ?? null,
            'dokuman_no' => $sablon['dokuman_no'] ?? null,
            'kkdler' => $sablon['kkdler'] ?? [],
            'maddeler' => $sablon['maddeler'] ?? [],
            'bolumler' => $sablon['bolumler'] ?? null,
            'taahhut' => $sablon['taahhut'] ?? null,
        ];
    }

    /**
     * Düz talimatı kullanıcının bölümlü yapısına çevirir (Kalıp/Demir talimatı
     * düzeni). Mevcut maddeler "Genel Kurallar"a, KKD'ler KKD bölümüne gider;
     * acil durum ve çalışan yükümlülükleri kullanıcının talimatlarındaki
     * ortak maddelerle dolar. Boş kalan bölümler çıktıya basılmaz.
     *
     * @param  array<int, string>  $maddeler
     * @param  array<int, string>  $kkdler
     * @return array<int, array{baslik: string, aciklama: string, maddeler: array<int, string>}>
     */
    public static function bolumIskeleti(string $baslik, array $maddeler = [], array $kkdler = []): array
    {
        $konu = trim(preg_replace('/\s*(güvenli\s+)?(çalışma\s+)?talimatı$/iu', '', $baslik)) ?: $baslik;

        return [
            ['baslik' => 'AMAÇ', 'aciklama' => 'Bu talimatın amacı; '.$konu.' sırasında çalışanların sağlık ve güvenliğini sağlamak, iş kazalarını ve meslek hastalıklarını önlemektir.', 'maddeler' => []],
            ['baslik' => 'KAPSAM', 'aciklama' => 'Bu talimat; '.$konu.' ile ilgili tüm faaliyetlerde çalışan personeli kapsar.', 'maddeler' => []],
            ['baslik' => 'GENEL KURALLAR', 'aciklama' => '', 'maddeler' => array_values($maddeler)],
            ['baslik' => 'KİŞİSEL KORUYUCU DONANIMLAR (KKD)', 'aciklama' => $kkdler ? 'Çalışanlar aşağıdaki ekipmanları kullanmak zorundadır:' : '', 'maddeler' => array_values($kkdler)],
            ['baslik' => 'YASAKLAR', 'aciklama' => '', 'maddeler' => []],
            ['baslik' => 'ACİL DURUM VE BİLDİRİM', 'aciklama' => '', 'maddeler' => [
                'Tehlike durumları derhal yetkililere bildirilmelidir.',
                'İş kazaları anında rapor edilmelidir.',
                'Acil durum prosedürlerine uyulmalıdır.',
            ]],
            ['baslik' => 'ÇALIŞAN YÜKÜMLÜLÜKLERİ', 'aciklama' => '', 'maddeler' => [
                'Tüm iş güvenliği kurallarına uymak zorunludur.',
                'KKD kullanımı ihmal edilmemelidir.',
                'İş güvenliği ekipmanları izinsiz kaldırılmamalıdır.',
                'Güvenli olmayan durumlarda çalışma durdurulmalıdır.',
            ]],
        ];
    }
}
