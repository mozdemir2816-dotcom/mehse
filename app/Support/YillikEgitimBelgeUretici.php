<?php

namespace App\Support;

use App\Models\YillikPlan;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\SimpleType\Jc;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Yıllık Eğitim Planı (YEP) kurumsal A4 Yatay PDF ve düzenlenebilir Word (.docx) üreticisi.
 * İçerir: Firma künyesi, Belge No, 31 Aralık geçerlilik notu, 50+ Kurul onayı,
 * RG 02.04.2026 (33212) Online/Yüz Yüze/Karma saat kırılımı, İSGNET formatlı
 * Eğitim Yeri + Katılımcılar + Süre + 12 Aylık P/G matrisi, SHA-256 doğrulama özeti
 * ve İGU/İşyeri Hekimi belge numaralı imza/kaşe bloğu.
 */
class YillikEgitimBelgeUretici
{
    /** @return array<string, mixed> */
    public static function veri(YillikPlan $plan, bool $imzali = true, ?Carbon $hazirlanma = null): array
    {
        $plan->loadMissing(['firma.igu', 'firma.isyeriHekimi', 'firma.user']);
        $firma = $plan->firma;
        $igu = $firma?->igu;
        $hekim = $firma?->isyeriHekimi;
        $hesapSahibi = $firma?->user;

        $gorselUri = static function (?string $yol): ?string {
            if (! $yol) {
                return null;
            }
            $tam = storage_path('app/public/'.$yol);
            if (! is_file($tam)) {
                return null;
            }
            $ext = strtolower(pathinfo($tam, PATHINFO_EXTENSION));
            $mime = in_array($ext, ['jpg', 'jpeg'], true) ? 'image/jpeg' : 'image/png';

            return 'data:'.$mime.';base64,'.base64_encode((string) file_get_contents($tam));
        };

        $kaseUri = $imzali ? [
            'isveren' => $gorselUri($firma?->isveren_kase_gorseli ?: $firma?->isveren_imza_gorseli),
            'igu' => $gorselUri($igu?->kase_gorseli ?: ($igu?->imza_gorseli ?: ($hesapSahibi?->kase_gorseli ?: $hesapSahibi?->imza_gorseli))),
            'hekim' => $gorselUri($hekim?->kase_gorseli ?: $hekim?->imza_gorseli),
        ] : ['isveren' => null, 'igu' => null, 'hekim' => null];

        $egitimler = $plan->egitimler ?? [];
        $kategoriler = config('isg.yillik_plan.egitim_kategorileri', []);

        return [
            'plan' => $plan,
            'firma' => $firma,
            'hazirlanma' => ($hazirlanma ?? Carbon::today())->copy(),
            'imzali' => $imzali,
            'belgeNo' => $plan->belgeNo('egitim'),
            'belgeHash' => $plan->egitimBelgeHash(),
            'kurulOnay' => $plan->kurulOnayOzeti(),
            'analiz' => $plan->egitimAnalizi(),
            'ozet' => YillikEgitimPlanlayici::ozet($egitimler, $firma),
            'kategoriler' => $kategoriler,
            'sayfalar' => self::sayfalaraBol($egitimler, $kategoriler),
            'logoUri' => $gorselUri($firma?->logo),
            'isverenAdi' => $firma?->isveren_vekili ?: $firma?->isveren_ad,
            'iguAdi' => $igu?->ad_soyad ?: $hesapSahibi?->name,
            'iguBelge' => $igu?->sertifika_no,
            'hekimAdi' => $hekim?->ad_soyad,
            'hekimBelge' => $hekim?->sertifika_no,
            'kaseUri' => $kaseUri,
        ];
    }

    /**
     * Eğitim satırlarını A4 yatay sayfalarına dengeli böler.
     * Tek sayfaya sığan planlarda 1 sayfa; taşan planlarda (ör. standart 34 konu → tam 2 dengeli sayfa)
     * her sayfaya üst başlık + firma künyesi + imza bloğu sığacak biçimde dengeli dilimler üretir.
     *
     * @param  array<int, array<string, mixed>>  $egitimler
     * @param  array<string, string>  $kategoriler
     * @return array<int, array{bolumler: array<int, array{kod: string, baslik: string, toplam: int, devam: bool, satirlar: array<int, array{sira: int, veri: array<string, mixed>}>}>, satir_sayisi: int}>
     */
    public static function sayfalaraBol(array $egitimler, array $kategoriler, float $sayfaKapasite = 25.0): array
    {
        $gecerliKatlar = array_keys($kategoriler);
        $varsayilanKat = array_key_exists('diger', $kategoriler) ? 'diger' : ($gecerliKatlar[0] ?? 'diger');

        $gruplu = collect($egitimler)->groupBy(function ($e) use ($gecerliKatlar, $varsayilanKat): string {
            $k = (string) ($e['kategori'] ?? $varsayilanKat);

            return in_array($k, $gecerliKatlar, true) ? $k : $varsayilanKat;
        });

        $ogeler = [];
        $siraNo = 0;

        foreach ($gecerliKatlar as $katKod) {
            $satirlar = $gruplu->get($katKod, collect())->values();
            if ($satirlar->isEmpty()) {
                continue;
            }
            $katToplam = $satirlar->count();

            foreach ($satirlar as $e) {
                $siraNo++;
                $yontem = (string) ($e['yontem'] ?? 'yuz_yuze');
                $yer = filled($e['egitim_yeri'] ?? null)
                    ? (string) $e['egitim_yeri']
                    : YillikEgitimPlanlayici::varsayilanEgitimYeri($yontem, $katKod);

                $konuSatir = max(1, (int) ceil(mb_strlen((string) ($e['konu'] ?? ''), 'UTF-8') / 62));
                $yerSatir = max(1, (int) ceil(mb_strlen($yer, 'UTF-8') / 26));
                $egiticiSatir = max(1, (int) ceil(mb_strlen((string) ($e['egitici'] ?? ''), 'UTF-8') / 23));
                $hedefSatir = max(1, (int) ceil(mb_strlen((string) ($e['hedef_kitle'] ?? 'Tüm Çalışanlar'), 'UTF-8') / 22));
                $satirYuk = max($konuSatir, $yerSatir, $egiticiSatir, $hedefSatir);

                $ogeler[] = [
                    'sira' => $siraNo,
                    'katKod' => $katKod,
                    'katBaslik' => (string) ($kategoriler[$katKod] ?? $katKod),
                    'katToplam' => $katToplam,
                    'veri' => $e,
                    'agirlik' => 1.0 + ($satirYuk - 1) * 0.55,
                ];
            }
        }

        if ($ogeler === []) {
            return [['bolumler' => [], 'satir_sayisi' => 0]];
        }

        $dilimAgirligi = static function (array $dilim): float {
            $toplam = 0.0;
            $oncekiKat = null;
            foreach ($dilim as $oge) {
                if ($oge['katKod'] !== $oncekiKat) {
                    $toplam += 1.05; // Kategori başlık satırı
                    $oncekiKat = $oge['katKod'];
                }
                $toplam += $oge['agirlik'];
            }

            return $toplam;
        };

        $tumAgirlik = $dilimAgirligi($ogeler);

        // Tek sayfaya rahatça sığıyorsa bölme.
        if ($tumAgirlik <= $sayfaKapasite) {
            return [self::dilimdenSayfaOlustur($ogeler, [])];
        }

        // Dengeli sayfa sayısını belirle (her sayfa $sayfaKapasite sınırını aşmayacak en küçük N).
        $n = count($ogeler);
        $sayfaSayisi = max(2, (int) ceil($tumAgirlik / $sayfaKapasite));

        while (true) {
            $dilimler = self::dengeliBol($ogeler, $sayfaSayisi, $dilimAgirligi, $sayfaKapasite);
            $maxAgirlik = max(array_map($dilimAgirligi, $dilimler));
            if ($maxAgirlik <= $sayfaKapasite || $sayfaSayisi >= $n) {
                break;
            }
            $sayfaSayisi++;
        }

        $sayfalar = [];
        $gorulenKatlar = [];
        foreach ($dilimler as $dilim) {
            $sayfa = self::dilimdenSayfaOlustur($dilim, $gorulenKatlar);
            foreach ($sayfa['bolumler'] as $b) {
                $gorulenKatlar[$b['kod']] = true;
            }
            $sayfalar[] = $sayfa;
        }

        return $sayfalar;
    }

    /**
     * @param  array<int, array<string, mixed>>  $ogeler
     * @param  callable(array<int, array<string, mixed>>): float  $dilimAgirligi
     * @return array<int, array<int, array<string, mixed>>>
     */
    private static function dengeliBol(array $ogeler, int $sayfaSayisi, callable $dilimAgirligi, float $kapasite): array
    {
        $n = count($ogeler);
        $dilimler = [];
        $bas = 0;

        for ($p = 0; $p < $sayfaSayisi; $p++) {
            $kalanSayfa = $sayfaSayisi - $p;
            if ($kalanSayfa === 1) {
                $dilimler[] = array_slice($ogeler, $bas);
                break;
            }

            $kalanOgeler = array_slice($ogeler, $bas);
            $kalanAgirlik = $dilimAgirligi($kalanOgeler);
            $hedef = $kalanAgirlik / $kalanSayfa;

            // En az 1 öğe al, sonraki her sayfaya en az 1 öğe bırak.
            $enFazlaSon = $n - ($kalanSayfa - 1);
            $enIyiSon = $bas + 1;
            $enIyiFark = PHP_FLOAT_MAX;

            for ($son = $bas + 1; $son <= $enFazlaSon; $son++) {
                $aday = array_slice($ogeler, $bas, $son - $bas);
                $ag = $dilimAgirligi($aday);

                if ($ag > $kapasite && $son > $bas + 1) {
                    break;
                }

                $fark = abs($ag - $hedef);
                // Kategori sınırında bitirmek aynı yakınsa hafifçe tercih edilir.
                $sinirMi = $son < $n && $ogeler[$son - 1]['katKod'] !== $ogeler[$son]['katKod'];
                $skor = $fark - ($sinirMi ? 1.2 : 0.0);

                if ($skor < $enIyiFark) {
                    $enIyiFark = $skor;
                    $enIyiSon = $son;
                }
            }

            $dilimler[] = array_slice($ogeler, $bas, $enIyiSon - $bas);
            $bas = $enIyiSon;
        }

        return array_values(array_filter($dilimler, fn (array $d) => $d !== []));
    }

    /**
     * @param  array<int, array<string, mixed>>  $dilim
     * @param  array<string, bool>  $gorulenKatlar
     * @return array{bolumler: array<int, array{kod: string, baslik: string, toplam: int, devam: bool, satirlar: array<int, array{sira: int, veri: array<string, mixed>}>}>, satir_sayisi: int}
     */
    private static function dilimdenSayfaOlustur(array $dilim, array $gorulenKatlar): array
    {
        $bolumler = [];
        $sonIdx = -1;

        foreach ($dilim as $oge) {
            $kod = $oge['katKod'];
            if ($sonIdx < 0 || $bolumler[$sonIdx]['kod'] !== $kod) {
                $bolumler[] = [
                    'kod' => $kod,
                    'baslik' => $oge['katBaslik'],
                    'toplam' => $oge['katToplam'],
                    'devam' => isset($gorulenKatlar[$kod]),
                    'satirlar' => [],
                ];
                $sonIdx++;
            }
            $bolumler[$sonIdx]['satirlar'][] = [
                'sira' => $oge['sira'],
                'veri' => $oge['veri'],
            ];
        }

        return [
            'bolumler' => $bolumler,
            'satir_sayisi' => count($dilim),
        ];
    }

    public static function pdfIcerik(YillikPlan $plan, bool $imzali = true, ?Carbon $hazirlanma = null): string
    {
        $veri = self::veri($plan, $imzali, $hazirlanma);

        return Pdf::loadView('pdf.yillik-egitim-plani', $veri)
            ->setPaper('a4', 'landscape')
            ->output();
    }

    public static function pdf(YillikPlan $plan, bool $imzali = true, ?Carbon $hazirlanma = null): StreamedResponse
    {
        $icerik = self::pdfIcerik($plan, $imzali, $hazirlanma);
        $ad = 'yillik-egitim-plani-'.Str::slug($plan->firma?->unvan ?? 'firma').'-'.$plan->yil.($imzali ? '' : '-imzasiz').'.pdf';

        return response()->streamDownload(fn () => print ($icerik), $ad, ['Content-Type' => 'application/pdf']);
    }

    public static function word(YillikPlan $plan, bool $imzali = true, ?Carbon $hazirlanma = null): StreamedResponse
    {
        $v = self::veri($plan, $imzali, $hazirlanma);
        $firma = $v['firma'];
        $analiz = $v['analiz'];
        $ozet = $v['ozet'];
        $kategoriler = $v['kategoriler'];
        $sayfalar = $v['sayfalar'];
        $sayfaAdet = count($sayfalar);

        $phpWord = new PhpWord;
        $phpWord->setDefaultFontName('Calibri');
        $phpWord->setDefaultFontSize(8.5);

        $section = $phpWord->addSection([
            'orientation' => 'landscape',
            'marginTop' => 380,
            'marginBottom' => 380,
            'marginLeft' => 420,
            'marginRight' => 420,
        ]);

        $tabloStil = ['borderSize' => 4, 'borderColor' => '94A3B8', 'cellMargin' => 35];
        $aylar = ['Oca', 'Şub', 'Mar', 'Nis', 'May', 'Haz', 'Tem', 'Ağu', 'Eyl', 'Eki', 'Kas', 'Ara'];
        $logoYolu = MarkaLogosu::firmaVeyaMehseYolu($firma);

        foreach ($sayfalar as $sayfaIdx => $sayfa) {
            $sayfaNo = $sayfaIdx + 1;
            $sonSayfa = $sayfaNo === $sayfaAdet;

            if ($sayfaIdx > 0) {
                $section->addPageBreak();
            }

            $ustTablo = $section->addTable(['borderSize' => 4, 'borderColor' => 'CBD5E1', 'cellMargin' => 50]);
            $ustRow = $ustTablo->addRow();
            $logoCell = $ustRow->addCell(2600, ['valign' => 'center']);
            if ($logoYolu) {
                $logoCell->addImage($logoYolu, ['height' => 26, 'alignment' => Jc::CENTER]);
            }
            $baslikCell = $ustRow->addCell(10300, ['valign' => 'center']);
            $baslikCell->addText(
                'İŞ SAĞLIĞI VE GÜVENLİĞİ YILLIK EĞİTİM PLANI — '.$plan->yil,
                ['bold' => true, 'size' => 12, 'color' => '1E3A8A'],
                ['alignment' => Jc::CENTER, 'spaceAfter' => 25]
            );
            $baslikCell->addText(
                (string) ($firma?->unvan ?: '—'),
                ['bold' => true, 'size' => 9, 'color' => '334155'],
                ['alignment' => Jc::CENTER, 'spaceAfter' => 0]
            );
            $metaCell = $ustRow->addCell(2600, ['valign' => 'center']);
            $metaCell->addText($v['belgeNo'].' · Sayfa '.$sayfaNo.'/'.$sayfaAdet, ['bold' => true, 'size' => 7.5, 'color' => '1E3A8A'], ['alignment' => Jc::RIGHT, 'spaceAfter' => 15]);
            $metaCell->addText('Tarih: '.$v['hazirlanma']->format('d.m.Y'), ['size' => 7.2, 'color' => '475569'], ['alignment' => Jc::RIGHT, 'spaceAfter' => 0]);
            $section->addTextBreak(1, ['size' => 3]);

            $kunye = $section->addTable($tabloStil);
            $kunyeSatirlari = [
                ['Belge No', $v['belgeNo'], 'Hazırlanma / Geçerlilik', $v['hazirlanma']->format('d.m.Y').' / 31.12.'.$plan->yil],
                ['SGK Sicil No', $firma?->sgk_sicil_no ?: '—', 'Tehlike Sınıfı / Çalışan', ($firma?->tehlikeSinifiEtiketi() ?: '—').' / '.($firma?->calisan_sayisi ?? '—').' kişi'],
                ['Adres', $firma?->adres ?: '—', 'İSG Kurulu / Bütünlük', ($v['kurulOnay'] ?: '50 çalışan altı').' · SHA-256: '.strtoupper(substr($v['belgeHash'], 0, 14))],
            ];
            foreach ($kunyeSatirlari as [$e1, $d1, $e2, $d2]) {
                $row = $kunye->addRow();
                $row->addCell(2000, ['bgColor' => 'F1F5F9'])->addText($e1, ['bold' => true, 'size' => 7.5]);
                $row->addCell(5400)->addText((string) $d1, ['size' => 7.5]);
                $row->addCell(2400, ['bgColor' => 'F1F5F9'])->addText($e2, ['bold' => true, 'size' => 7.5]);
                $row->addCell(5700)->addText((string) $d2, ['size' => 7.5]);
            }

            if ($sayfaIdx === 0) {
                $section->addText(
                    sprintf(
                        'RG 02.04.2026 (33212) Özeti (%s): İlk Defa %s (%s Online + %s Yüz Yüze) · Tekrar %s (%s Online + %s Yüz Yüze) · %d Konu · Gerçekleşme: %s',
                        $ozet['tehlike_etiketi'],
                        YillikEgitimPlanlayici::saatMetni($ozet['ilk_toplam']),
                        YillikEgitimPlanlayici::saatMetni($ozet['ilk_online']),
                        YillikEgitimPlanlayici::saatMetni($ozet['ilk_yuz_yuze']),
                        YillikEgitimPlanlayici::saatMetni($ozet['tekrar_toplam']),
                        YillikEgitimPlanlayici::saatMetni($ozet['tekrar_online']),
                        YillikEgitimPlanlayici::saatMetni($ozet['tekrar_yuz_yuze']),
                        $analiz['satir_sayisi'],
                        $analiz['oran'] !== null ? '%'.$analiz['oran'] : '—'
                    ),
                    ['bold' => true, 'size' => 7.8, 'color' => '1E3A8A'],
                    ['spaceBefore' => 70, 'spaceAfter' => 70]
                );
            } else {
                $section->addTextBreak(1, ['size' => 3]);
            }

            $tablo = $section->addTable($tabloStil);
            $baslik = $tablo->addRow(null, ['tblHeader' => true]);
            $baslikHucre = ['bgColor' => '1E3A8A'];
            $baslikYazi = ['bold' => true, 'size' => 7, 'color' => 'FFFFFF'];

            $baslik->addCell(400, $baslikHucre)->addText('No', $baslikYazi, ['alignment' => Jc::CENTER]);
            $baslik->addCell(1350, $baslikHucre)->addText('Bölüm', $baslikYazi);
            $baslik->addCell(3100, $baslikHucre)->addText('Eğitim Konusu', $baslikYazi);
            $baslik->addCell(1050, $baslikHucre)->addText('Yöntem', $baslikYazi, ['alignment' => Jc::CENTER]);
            $baslik->addCell(1350, $baslikHucre)->addText('Eğitim Yeri', $baslikYazi);
            $baslik->addCell(750, $baslikHucre)->addText('Süre', $baslikYazi, ['alignment' => Jc::CENTER]);
            $baslik->addCell(1250, $baslikHucre)->addText('Eğitici', $baslikYazi);
            $baslik->addCell(1150, $baslikHucre)->addText('Katılımcılar', $baslikYazi);
            foreach ($aylar as $ay) {
                $baslik->addCell(370, $baslikHucre)->addText($ay, $baslikYazi, ['alignment' => Jc::CENTER]);
            }
            $baslik->addCell(720, $baslikHucre)->addText('Durum', $baslikYazi, ['alignment' => Jc::CENTER]);

            foreach ($sayfa['bolumler'] as $bolum) {
                foreach ($bolum['satirlar'] as $satir) {
                    $e = $satir['veri'];
                    $row = $tablo->addRow();
                    $satirAylari = $e['aylar'] ?? array_fill(0, 12, 'bos');
                    $yontem = (string) ($e['yontem'] ?? 'yuz_yuze');
                    $yontemEtiket = YillikEgitimPlanlayici::YONTEM_KISA[$yontem] ?? 'Yüz Yüze';
                    $yer = filled($e['egitim_yeri'] ?? null)
                        ? (string) $e['egitim_yeri']
                        : YillikEgitimPlanlayici::varsayilanEgitimYeri($yontem, $bolum['kod']);

                    $row->addCell(400)->addText((string) $satir['sira'], ['size' => 7], ['alignment' => Jc::CENTER]);
                    $row->addCell(1350)->addText((string) ($kategoriler[$bolum['kod']] ?? $bolum['baslik']), ['bold' => true, 'size' => 6.6]);
                    $row->addCell(3100)->addText((string) ($e['konu'] ?? ''), ['size' => 7]);
                    $row->addCell(1050, ['bgColor' => $yontem === 'uzaktan' ? 'DBEAFE' : ($yontem === 'karma' ? 'EDE9FE' : 'DCFCE7')])
                        ->addText($yontemEtiket, ['bold' => true, 'size' => 6.6], ['alignment' => Jc::CENTER]);
                    $row->addCell(1350)->addText($yer, ['size' => 6.6]);
                    $row->addCell(750)->addText(YillikEgitimPlanlayici::saatMetni($e['sure_saat'] ?? null), ['size' => 6.8], ['alignment' => Jc::CENTER]);
                    $row->addCell(1250)->addText((string) ($e['egitici'] ?? '—'), ['size' => 6.6]);
                    $row->addCell(1150)->addText((string) ($e['hedef_kitle'] ?? 'Tüm Çalışanlar'), ['size' => 6.6]);

                    foreach (range(0, 11) as $ai) {
                        $d = $satirAylari[$ai] ?? 'bos';
                        $kod = $d === 'tamamlandi' ? 'P/G' : ($d === 'planlandi' ? 'P' : '');
                        $bg = $d === 'tamamlandi' ? 'DCFCE7' : ($d === 'planlandi' ? 'FEF3C7' : null);
                        $row->addCell(370, $bg ? ['bgColor' => $bg] : [])->addText($kod, ['bold' => true, 'size' => 6.4], ['alignment' => Jc::CENTER]);
                    }

                    $row->addCell(720)->addText(YillikPlan::faaliyetDurumu($satirAylari), ['bold' => true, 'size' => 6.6], ['alignment' => Jc::CENTER]);
                }
            }

            if ($sonSayfa) {
                $section->addText(
                    '6331 s.K. md.17 ve Çalışanların İSG Eğitimlerinin Usul ve Esasları Hakkında Yönetmelik (RG 02.04.2026 / 33212) uyarınca hazırlanmıştır; 31.12.'.$plan->yil.' tarihinde sona erer.',
                    ['italic' => true, 'size' => 7.2, 'color' => '475569'],
                    ['spaceBefore' => 80, 'spaceAfter' => 80]
                );
            } else {
                $section->addTextBreak(1, ['size' => 4]);
            }

            $imzaTablo = $section->addTable($tabloStil);
            $imzaSatir = $imzaTablo->addRow(820);
            foreach ([
                ['İŞVEREN / İŞVEREN VEKİLİ', $v['isverenAdi'] ?: '............................', 'Kaşe / İmza'],
                ['İŞ GÜVENLİĞİ UZMANI', $v['iguAdi'] ?: '............................', $v['iguBelge'] ? 'Belge No: '.$v['iguBelge'] : 'Kaşe / İmza'],
                ['İŞYERİ HEKİMİ', $v['hekimAdi'] ?: '............................', $v['hekimBelge'] ? 'Belge No: '.$v['hekimBelge'] : 'Kaşe / İmza'],
            ] as [$rol, $ad, $alt]) {
                $cell = $imzaSatir->addCell(5160);
                $cell->addText($rol, ['bold' => true, 'size' => 7.8, 'color' => '1E3A8A'], ['alignment' => Jc::CENTER]);
                $cell->addText($ad, ['bold' => true, 'size' => 7.8], ['alignment' => Jc::CENTER]);
                $cell->addText($alt, ['size' => 7.2, 'color' => '64748B'], ['alignment' => Jc::CENTER]);
            }
        }

        $gecici = tempnam(sys_get_temp_dir(), 'yepw');
        IOFactory::createWriter($phpWord, 'Word2007')->save($gecici);
        $ad = 'yillik-egitim-plani-'.Str::slug($firma?->unvan ?? 'firma').'-'.$plan->yil.'.docx';

        return response()->streamDownload(function () use ($gecici) {
            echo file_get_contents($gecici);
            @unlink($gecici);
        }, $ad, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document']);
    }
}
