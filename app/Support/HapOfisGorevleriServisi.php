<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use RuntimeException;
use Throwable;

/**
 * HAP Ofisi personelinin (Yönetmelik RG 31072 + Kılavuz v2) yıllık, olaya bağlı ve dönemsel
 * görevlerini son tarihe göre gruplar; yapıldı/not kaydı ve ekip değişikliği kuyruğu (Md. 15/1) tutar.
 * Word şablonuna dokunmaz; veri HAP master JSON'unda `ofis_gorevleri` ve `bekleyen_ekip_degisiklikleri` anahtarlarındadır.
 */
class HapOfisGorevleriServisi
{
    public const GRUPLAR = [
        'gecikmis' => 'Gecikmiş',
        'bu_ay' => 'Önümüzdeki 30 gün',
        'yaklasan' => 'Yaklaşan',
        'surekli' => 'Sürekli / olaya bağlı',
        'tamamlanan' => 'Tamamlanan',
    ];

    /**
     * Görev tanımları. son: 'MM-DD' (plan yılı), '+1:MM-DD' (sonraki yıl), 'tatbikat:<alan>' (tarih − 5 gün) veya null.
     * takvim: mevzuat_takvimi satır sırası (işaretlenince senkronlanır).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function tanimlar(): array
    {
        $sekme = fn (string $etiket, string $hedef, string $ikon = 'heroicon-o-arrow-right') => ['etiket' => $etiket, 'tip' => 'sekme', 'hedef' => $hedef, 'arg' => null, 'ikon' => $ikon];
        $metod = fn (string $etiket, string $hedef, ?string $arg = null, string $ikon = 'heroicon-o-document-arrow-down') => ['etiket' => $etiket, 'tip' => 'metod', 'hedef' => $hedef, 'arg' => $arg, 'ikon' => $ikon];

        return [
            'tatbikat_tarih_bildirimi' => [
                'baslik' => 'Tatbikat tarihlerini belirle ve inceleme makamına bildir',
                'aciklama' => 'Masa başı + saha tatbikat tarihleri İl Sağlık Afet Birimi ile birlikte belirlenir, inceleme makamına yazıyla bildirilir.',
                'madde' => 'Yönetmelik Md. 16(1)', 'son' => '01-07', 'takvim' => 0,
                'eylemler' => [$sekme('Tatbikat tarihlerini gir', 'ayarlar'), $sekme('Tatbikat kayıtları', 'ekipler')],
            ],
            'hap_teslim' => [
                'baslik' => 'HAP + Yıllık Eylem Planını inceleme makamına gönder',
                'aciklama' => 'Komisyonca güncellenen plan ve yıllık HAP eylem planı HAP Başkanı onayıyla dijital olarak gönderilir.',
                'madde' => 'Yönetmelik Md. 10(4), 15(1)', 'son' => '01-15', 'takvim' => 1,
                'eylemler' => [$metod('Eylem Planı PDF', 'eylemPlaniPdfIndir'), $sekme('Word üret', 'cikti')],
            ],
            'egitim_form44' => [
                'baslik' => 'Yıllık eğitim ve tatbikat planını (Form 44) hazırla',
                'aciklama' => 'Yıl içinde yapılacak tüm afet/acil durum eğitimleri Form 44’e yazılır; plan ile birlikte teslim edilir.',
                'madde' => 'Kılavuz 7.1', 'son' => '01-15', 'takvim' => null,
                'eylemler' => [$sekme('Eğitim kayıtları', 'ekipler')],
            ],
            'word_yillik_formlar' => [
                'baslik' => 'Word’deki yıllık formların tarihlerini güncelle (Form 44, 45, 46, 48)',
                'aciklama' => 'Tablo 2 ve Form 44 tatbikat tarihleri mehse’den otomatik yazılır. Diğer tarihleri (KBRN eğitimi, geçen yılın eğitim/tatbikat raporu, Form 48 inceleme tarihi) Word Tablo Takibi’nde ilgili tabloyu takibe alıp güncelleyin.',
                'madde' => 'Yönetmelik Md. 16, Kılavuz 7.1', 'son' => '01-15', 'takvim' => null,
                'eylemler' => [$sekme('Word tablo takibi', 'word'), $sekme('Tatbikat tarihleri', 'ayarlar')],
            ],
            'inceleme_takip' => [
                'baslik' => 'İnceleme makamının planı il sağlığa onaya göndermesini takip et',
                'aciklama' => 'İncelenen HAP en geç 15 Şubat’ta Acil Sağlık Hizmetleri Başkanlığına gönderilir; Birim standart denetleme formuyla kontrol eder.',
                'madde' => 'Yönetmelik Md. 11(6), 15(1)', 'son' => '02-15', 'takvim' => 2,
                'eylemler' => [$sekme('Mevzuat takvimi', 'mevzuat')],
            ],
            'basili_dagitim' => [
                'baslik' => 'Onaylanan planı basılı hale getir ve dağıt',
                'aciklama' => 'Onay yazısı gelince plan basılır; OYM, HAP Ofisi ve Acil Serviste basılı + dijital bulunur, dağıtım çizelgesine işlenir.',
                'madde' => 'Md. 15(1) · Kılavuz 6.4', 'son' => null, 'takvim' => null,
                'eylemler' => [$sekme('Dağıtım çizelgesi', 'eylem'), $metod('Ana plan Word', 'anaCiktiIndir')],
            ],
            'tatbikat_duyuru_masabasi' => [
                'baslik' => 'Masa başı tatbikatını personele duyur',
                'aciklama' => 'Tatbikat tarih ve saati, aylık nöbet listesi yapılmadan en az 5 gün önce tüm personele ve birimlere duyurulur.',
                'madde' => 'Kılavuz 7.2', 'son' => 'tatbikat:tatbikat_masabasi_tarih', 'takvim' => null,
                'eylemler' => [$metod('Tatbikat form matrisi PDF', 'tatbikatFormMatrisiPdfIndir'), $sekme('Tatbikat tarihini gir', 'ayarlar')],
            ],
            'tatbikat_duyuru_saha' => [
                'baslik' => 'Saha (fonksiyonel) tatbikatını personele duyur',
                'aciklama' => 'Tatbikat tarih ve saati, aylık nöbet listesi yapılmadan en az 5 gün önce tüm personele ve birimlere duyurulur.',
                'madde' => 'Kılavuz 7.2', 'son' => 'tatbikat:tatbikat_saha_tarih', 'takvim' => null,
                'eylemler' => [$metod('Tatbikat form matrisi PDF', 'tatbikatFormMatrisiPdfIndir'), $sekme('Tatbikat tarihini gir', 'ayarlar')],
            ],
            'tatbikat_rapor' => [
                'baslik' => 'Tatbikat raporunu fotoğraf/video ile Birim’e gönder',
                'aciklama' => 'Her tatbikattan sonra değerlendirme yapılır; hastane raporu varsa görüntülerle birlikte Birim’e gönderilir, DÖF’ler açılır.',
                'madde' => 'Yönetmelik Md. 16(3)', 'son' => null, 'takvim' => null,
                'eylemler' => [$metod('Tatbikat raporu (Form 46)', 'ekipTatbikatPdfIndir', 'form46'), $metod('DÖF listesi', 'ekipTatbikatPdfIndir', 'dof')],
            ],
            'komisyon_tutanak' => [
                'baslik' => 'Komisyon toplantı tutanağını inceleme makamına gönder',
                'aciklama' => 'HAP hazırlama komisyonunun yaptığı her toplantı tutanak altına alınır ve inceleme makamına gönderilir.',
                'madde' => 'Yönetmelik Md. 10(5)', 'son' => null, 'takvim' => null,
                'eylemler' => [$metod('Tutanak PDF', 'komisyonTutanagiPdfIndir')],
            ],
            'olay_sonrasi' => [
                'baslik' => 'Yaşanan olaydan sonra planı gözden geçir',
                'aciklama' => 'Yıl içinde bir olay yaşanırsa komisyon planı gözden geçirir, 15 Ocak beklenmeden günceller; değişiklik çizelgesine işlenir.',
                'madde' => 'Yönetmelik Md. 15(2)', 'son' => null, 'takvim' => null,
                'eylemler' => [$sekme('Canlı OYM & kriz kayıtları', 'kriz')],
            ],
            'ofis_envanter' => [
                'baslik' => 'HAP Ofisi envanterini say (yelek, görev kartı, telsiz, basılı plan)',
                'aciklama' => 'Ofis, iletişim araçları ve planın bir örneğinin bulunduğu toplanma alanıdır. 6 ayda bir sayım mehse önerisidir (mevzuatta süre yok).',
                'madde' => 'Yönetmelik Md. 10(2)', 'son' => '06-30', 'takvim' => null,
                'eylemler' => [$sekme('OYM ekipmanları', 'altyapi')],
            ],
            'ekip_toplu_temmuz' => [
                'baslik' => 'Ekip değişikliklerini topluca plana işle (Temmuz)',
                'aciklama' => 'Stratejik olmayan ekip değişiklikleri Temmuz’a kadar toplanıp plana yansıtılır, değişiklik çizelgesiyle inceleme makamına bildirilir.',
                'madde' => 'Yönetmelik Md. 15(1)', 'son' => '07-31', 'takvim' => 5,
                'eylemler' => [$metod('Bekleyenleri Tablo 2’ye işle', 'ofisEkipDegisiklikleriniIsle', null, 'heroicon-o-check'), $metod('Tablo 1–2 PDF', 'eylemPlaniPdfIndir')],
            ],
            'egitim_form45' => [
                'baslik' => 'Yıl içi eğitimleri Form 45’e işle',
                'aciklama' => 'Yıl içinde gerçekleştirilen eğitimlerin bilgileri Form 45’e işlenir.',
                'madde' => 'Kılavuz 7.1', 'son' => '12-31', 'takvim' => null,
                'eylemler' => [$metod('Form 45 PDF', 'ekipTatbikatPdfIndir', 'form45'), $sekme('Eğitim kayıtları', 'ekipler')],
            ],
            'ekip_toplu_ocak' => [
                'baslik' => 'Ekip değişikliklerini topluca plana işle (Ocak)',
                'aciklama' => 'İkinci toplu güncelleme dönemi; değişiklikler çizelgeye işlenip inceleme makamına bildirilir.',
                'madde' => 'Yönetmelik Md. 15(1)', 'son' => '+1:01-31', 'takvim' => null,
                'eylemler' => [$metod('Bekleyenleri Tablo 2’ye işle', 'ofisEkipDegisiklikleriniIsle', null, 'heroicon-o-check'), $metod('Tablo 1–2 PDF', 'eylemPlaniPdfIndir')],
            ],
        ];
    }

    /** @return array<string, mixed> */
    public static function liste(array $veri, ?Carbon $bugun = null): array
    {
        $bugun = ($bugun ?? now())->copy()->timezone('Europe/Istanbul')->startOfDay();
        $py = self::planYili($veri);
        $kayitlar = is_array($veri['ofis_gorevleri'] ?? null) ? $veri['ofis_gorevleri'] : [];

        $gorevler = [];
        foreach (self::tanimlar() as $kod => $t) {
            $son = self::sonTarih($t['son'], $py, $veri);
            $kayit = is_array($kayitlar[$kod] ?? null) ? $kayitlar[$kod] : [];
            $gorevler[] = [
                'kod' => $kod,
                'baslik' => $t['baslik'],
                'aciklama' => $t['aciklama'],
                'madde' => $t['madde'],
                'son_tarih' => $son?->format('d.m.Y'),
                'kalan_gun' => $son ? (int) $bugun->diffInDays($son, false) : null,
                'yapildi' => (bool) ($kayit['yapildi'] ?? false),
                'yapildi_tarih' => (string) ($kayit['tarih'] ?? ''),
                'not' => (string) ($kayit['not'] ?? ''),
                'hesaplanan' => false,
                'eylemler' => $t['eylemler'],
            ];
        }

        foreach (self::hesaplananGorevler($veri) as $g) {
            $gorevler[] = $g;
        }

        $gruplar = array_fill_keys(array_keys(self::GRUPLAR), []);
        foreach ($gorevler as $g) {
            $grup = match (true) {
                $g['yapildi'] => 'tamamlanan',
                $g['kalan_gun'] === null => 'surekli',
                $g['kalan_gun'] < 0 => 'gecikmis',
                $g['kalan_gun'] <= 30 => 'bu_ay',
                default => 'yaklasan',
            };
            $gruplar[$grup][] = $g;
        }

        foreach (['gecikmis', 'bu_ay', 'yaklasan'] as $grup) {
            usort($gruplar[$grup], fn (array $a, array $b) => $a['kalan_gun'] <=> $b['kalan_gun']);
        }

        return [
            'gruplar' => $gruplar,
            'sayac' => array_map('count', $gruplar),
            'plan_yili' => $py,
        ];
    }

    public static function isaretle(array $veri, string $kod, string $not = '', string $isleyen = 'HAP Ofisi'): array
    {
        $tanimlar = self::tanimlar();
        if (! isset($tanimlar[$kod])) {
            throw new RuntimeException('Bu görev veriden hesaplanır; elle işaretlenemez.');
        }

        $mevcut = (bool) ($veri['ofis_gorevleri'][$kod]['yapildi'] ?? false);
        $yeni = ! $mevcut;
        $veri['ofis_gorevleri'][$kod] = [
            'yapildi' => $yeni,
            'tarih' => $yeni ? now()->timezone('Europe/Istanbul')->format('d.m.Y') : '',
            'not' => trim($not),
            'isleyen' => $yeni ? $isleyen : '',
        ];

        $takvim = $tanimlar[$kod]['takvim'];
        if ($takvim !== null && isset($veri['mevzuat_takvimi'][$takvim])) {
            $veri['mevzuat_takvimi'][$takvim]['durum'] = $yeni ? 'Tamamlandı' : 'Bekliyor';
        }

        return $veri;
    }

    /** @param array<string, mixed> $kayit */
    public static function ekipDegisikligiEkle(array $veri, array $kayit): array
    {
        $kisi = trim((string) ($kayit['kisi'] ?? ''));
        if ($kisi === '') {
            throw new RuntimeException('Personelin adını girin.');
        }

        $liste = is_array($veri['bekleyen_ekip_degisiklikleri'] ?? null) ? $veri['bekleyen_ekip_degisiklikleri'] : [];
        $liste[] = [
            'kisi' => $kisi,
            'eski_gorev' => trim((string) ($kayit['eski_gorev'] ?? '')),
            'yeni_gorev' => trim((string) ($kayit['yeni_gorev'] ?? '')),
            'neden' => trim((string) ($kayit['neden'] ?? '')),
            'bildirim_tarihi' => now()->timezone('Europe/Istanbul')->format('d.m.Y'),
        ];
        $veri['bekleyen_ekip_degisiklikleri'] = $liste;

        return $veri;
    }

    /** @return array{veri: array<string, mixed>, sayi: int} */
    public static function ekipDegisiklikleriniIsle(array $veri, string $isleyen): array
    {
        $bekleyen = is_array($veri['bekleyen_ekip_degisiklikleri'] ?? null) ? $veri['bekleyen_ekip_degisiklikleri'] : [];
        $cizelge = is_array($veri['degisiklik_kayitlari'] ?? null) ? $veri['degisiklik_kayitlari'] : [];
        $tarih = now()->timezone('Europe/Istanbul')->format('d.m.Y');

        foreach ($bekleyen as $b) {
            $gorev = trim(($b['eski_gorev'] ?? '').' → '.($b['yeni_gorev'] ?? ''), ' →');
            $cizelge[] = [
                'no' => count($cizelge) + 1,
                'konu' => 'Ekip Değişikliği: '.$b['kisi'].($gorev !== '' ? " ({$gorev})" : '').(($b['neden'] ?? '') !== '' ? ' — '.$b['neden'] : ''),
                'tarih' => $tarih,
                'isleyen' => $isleyen,
            ];
        }

        $veri['degisiklik_kayitlari'] = $cizelge;
        $veri['bekleyen_ekip_degisiklikleri'] = [];

        return ['veri' => $veri, 'sayi' => count($bekleyen)];
    }

    /** Yeni plan yılı: görev işaretleri sıfırlanır (eski yıl arşiv JSON'unda kalır); işlenmemiş ekip değişiklikleri taşınır. */
    public static function yeniYilaSifirla(array $veri): array
    {
        $veri['ofis_gorevleri'] = [];

        return $veri;
    }

    /** @return array<int, array<string, mixed>> */
    private static function hesaplananGorevler(array $veri): array
    {
        $eksik = count(array_filter((array) ($veri['eksikler_listesi'] ?? []), fn ($e) => empty($e['tamamlandi'])));

        $teblig = 0;
        foreach ((array) ($veri['oye_teblig_kayitlari'] ?? []) as $oyeId => $k) {
            foreach (['asil', 'yedek'] as $rol) {
                if (($k["{$rol}_durum"] ?? '') === 'Tebliğ Edilmedi'
                    || HapOyeTebligServisi::yenidenTebligGerekli((array) $k, $rol, (string) $oyeId)) {
                    $teblig++;
                }
            }
        }

        $ekip = count((array) ($veri['bekleyen_ekip_degisiklikleri'] ?? []));
        $wordTablo = count(array_filter(HapWordTabloServisi::takipOku()['tablolar'], [HapWordTabloServisi::class, 'suresiDoldu']));

        $sekme = fn (string $etiket, string $hedef) => ['etiket' => $etiket, 'tip' => 'sekme', 'hedef' => $hedef, 'arg' => null, 'ikon' => 'heroicon-o-arrow-right'];
        $yap = fn (string $kod, string $baslik, string $aciklama, string $madde, int $sayi, array $eylemler) => [
            'kod' => $kod, 'baslik' => $baslik, 'aciklama' => $aciklama, 'madde' => $madde,
            'son_tarih' => null, 'kalan_gun' => null, 'yapildi' => $sayi === 0, 'yapildi_tarih' => '',
            'not' => $sayi === 0 ? 'Bekleyen yok' : "{$sayi} kayıt bekliyor", 'hesaplanan' => true, 'eylemler' => $eylemler,
        ];

        return [
            $yap('acik_eksikler', "Açık eksikleri kapat ({$eksik})", 'Denetimde tespit edilen, birim teyidi bekleyen maddeler.', 'HAP denetim listesi', $eksik,
                [$sekme('Eksikler & teyit', 'eksikler'), $sekme('Birim talep yazısı', 'eylem')]),
            $yap('teblig_bekleyen', "Tebliği yapılmayan OYE görevlerini tebliğ et ({$teblig})", 'Yeni atanan, yeni yılda yenilenmesi gereken veya imzalandıktan sonra görev içeriği değiştiği için yeniden tebliğ edilmesi gereken asil/yedek tebliğler.', 'Yönetmelik Md. 15(1)', $teblig,
                [['etiket' => 'Toplu tebliğ ZIP', 'tip' => 'metod', 'hedef' => 'topluTebligZipIndir', 'arg' => null, 'ikon' => 'heroicon-o-archive-box-arrow-down'], $sekme('Tebliğ merkezi', 'teblig')]),
            $yap('ekip_bekleyen', "Bekleyen ekip değişiklikleri ({$ekip})", 'Ekip içi (stratejik olmayan) değişiklikler Temmuz/Ocak toplu güncellemesinde plana işlenir.', 'Yönetmelik Md. 15(1)', $ekip,
                [['etiket' => 'Bekleyenleri Tablo 2’ye işle', 'tip' => 'metod', 'hedef' => 'ofisEkipDegisiklikleriniIsle', 'arg' => null, 'ikon' => 'heroicon-o-check']]),
            $yap('word_tablolari', "Güncelleme zamanı gelen Word tabloları ({$wordTablo})", 'Takibe alınan HAP tablolarının (72 saat, ekipman, biyomedikal …) periyodu doldu veya hiç gözden geçirilmedi.', 'Yönetmelik Md. 15 — plan güncel tutulur', $wordTablo,
                [$sekme('Word tablo takibi', 'word')]),
        ];
    }

    private static function planYili(array $veri): int
    {
        $py = (int) trim((string) ($veri['yillik_ayarlar']['plan_yili'] ?? ''));

        return ($py >= 2020 && $py <= 2100) ? $py : (int) now()->timezone('Europe/Istanbul')->format('Y');
    }

    private static function sonTarih(?string $kural, int $py, array $veri): ?Carbon
    {
        if ($kural === null) {
            return null;
        }

        if (str_starts_with($kural, 'tatbikat:')) {
            $metin = trim((string) ($veri['yillik_ayarlar'][substr($kural, 9)] ?? ''));
            if (! preg_match('/^(\d{1,2})[.\/](\d{1,2})[.\/](\d{4})/', $metin, $m)) {
                return null;
            }
            try {
                return Carbon::create((int) $m[3], (int) $m[2], (int) $m[1], 0, 0, 0, 'Europe/Istanbul')->subDays(5);
            } catch (Throwable) {
                return null;
            }
        }

        $yil = $py;
        if (str_starts_with($kural, '+1:')) {
            $yil++;
            $kural = substr($kural, 3);
        }

        return Carbon::parse("{$yil}-{$kural}", 'Europe/Istanbul')->startOfDay();
    }
}
