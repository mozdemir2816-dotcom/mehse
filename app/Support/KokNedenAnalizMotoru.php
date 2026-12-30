<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * İş Kazası Kök Neden Analizi (RCA) Motoru:
 * - 5 Basamaklı Kontrol Hiyerarşisi (Eliminasyon → İkame → Mühendislik → İdari → KKD) + canlı koçluk
 * - Canlı & PDF uyumlu SVG Balık Kılçığı (Ishikawa 6M) diyagram üreticisi
 * - 11 Bölgeli Tıklanabilir SVG İnsan Vücudu Haritası tanımları
 * - Kronolojik Zaman Çizelgesi sıralayıcı
 * - 4 Hazır Eğitim / Demo Kaza Senaryosu (Pres, Merdiven, Kimyasal, Forklift Ramak Kala)
 */
class KokNedenAnalizMotoru
{
    /**
     * 5 Basamaklı Önlem / Kontrol Hiyerarşisi (ISO 45001 / 6331 s.K. m.5).
     *
     * @var array<string, array{seviye: int, ad: string, kisa: string, ornek: string, renk: string, genislik: int}>
     */
    public const KONTROL_HIYERARSISI = [
        'ortadan_kaldirma' => [
            'seviye' => 1,
            'ad' => 'Tehlikeyi Ortadan Kaldırma (Eliminasyon)',
            'kisa' => '1. Ortadan Kaldır',
            'ornek' => 'İşi yerde yapmak, tehlikeli süreci kaldırmak',
            'renk' => '#15803d',
            'genislik' => 100,
        ],
        'ikame' => [
            'seviye' => 2,
            'ad' => 'İkame (Daha Az Tehlikelisiyle Değiştirme)',
            'kisa' => '2. İkame Et',
            'ornek' => 'Su bazlı ürün kullanmak, 24V ekipmana geçmek',
            'renk' => '#0d9488',
            'genislik' => 86,
        ],
        'teknik' => [
            'seviye' => 3,
            'ad' => 'Mühendislik / Teknik Önlem',
            'kisa' => '3. Teknik Önlem',
            'ornek' => 'Işık perdesi, koruyucu muhafaza, korkuluk, LOTO',
            'renk' => '#2563eb',
            'genislik' => 72,
        ],
        'yonetsel' => [
            'seviye' => 4,
            'ad' => 'İdari / Yönetsel Önlem, Kural & Eğitim',
            'kisa' => '4. İdari & Eğitim',
            'ornek' => 'İş talimatı, iş izni, ikaz levhası, toolbox eğitimi',
            'renk' => '#d97706',
            'genislik' => 58,
        ],
        'kkd' => [
            'seviye' => 5,
            'ad' => 'Kişisel Koruyucu Donanım (KKD)',
            'kisa' => '5. KKD (Son Çare)',
            'ornek' => 'Kesilmeye dayanıklı eldiven, gözlük, baret',
            'renk' => '#dc2626',
            'genislik' => 44,
        ],
    ];

    /**
     * Eski (`egitim`, `idari`) ve yeni DÖF önlem tiplerini 5 basamaklı anahtara normalize eder.
     */
    public static function hiyerarsiAnahtari(?string $tip): string
    {
        return match ($tip) {
            'ortadan_kaldirma' => 'ortadan_kaldirma',
            'ikame' => 'ikame',
            'teknik' => 'teknik',
            'kkd' => 'kkd',
            default => 'yonetsel', // yonetsel, egitim, idari
        };
    }

    /**
     * DÖF aksiyonlarını 5 Basamaklı Kontrol Hiyerarşisine göre analiz eder ve koçluk mesajı üretir.
     *
     * @param  array<int, array<string, mixed>>  $dofMaddeleri
     * @return array{
     *     toplam: int,
     *     guclu_sayisi: int,
     *     zayif_sayisi: int,
     *     basamaklar: array<int, array{anahtar: string, seviye: int, ad: string, kisa: string, ornek: string, renk: string, genislik: int, adet: int}>,
     *     durum: 'bos'|'guclu'|'zayif',
     *     baslik: string,
     *     mesaj: string
     * }
     */
    public static function kontrolHiyerarsisiAnalizi(array $dofMaddeleri): array
    {
        $sayac = array_fill_keys(array_keys(self::KONTROL_HIYERARSISI), 0);
        $toplam = 0;

        foreach ($dofMaddeleri as $d) {
            if (blank(trim((string) ($d['aciklama'] ?? '')))) {
                continue;
            }
            $k = static::hiyerarsiAnahtari($d['tip'] ?? null);
            $sayac[$k]++;
            $toplam++;
        }

        $guclu = $sayac['ortadan_kaldirma'] + $sayac['ikame'] + $sayac['teknik'];
        $zayif = $sayac['yonetsel'] + $sayac['kkd'];

        $basamaklar = [];
        foreach (self::KONTROL_HIYERARSISI as $anahtar => $b) {
            $basamaklar[] = [
                'anahtar' => $anahtar,
                ...$b,
                'adet' => $sayac[$anahtar],
            ];
        }

        if ($toplam === 0) {
            $durum = 'bos';
            $baslik = 'Henüz önlem tanımlanmadı';
            $mesaj = 'Öncelikle tehlikeyi kaynakta ortadan kaldıran (1–3. basamak) teknik/mühendislik aksiyonları eklemeniz önerilir.';
        } elseif ($guclu > 0) {
            $durum = 'guclu';
            $baslik = 'Güçlü Kontrol Hiyerarşisi — Doğru Yoldasınız';
            $mesaj = "{$toplam} DÖF aksiyonunun {$guclu} adedi kaynakta / mühendislik (1–3. basamak) seviyesindedir. Kalıcı önleme gücü yüksektir.";
        } else {
            $durum = 'zayif';
            $baslik = 'Yalnızca İdari / KKD Önlemi Tanımlanmış!';
            $mesaj = 'Tüm önlemler 4–5. basamakta (talimat/eğitim/KKD). İnsan hatasına bağımlılığı azaltmak için en az bir mühendislik / teknik veya kaynakta önlem (1–3. basamak) ekleyin.';
        }

        return [
            'toplam' => $toplam,
            'guclu_sayisi' => $guclu,
            'zayif_sayisi' => $zayif,
            'basamaklar' => $basamaklar,
            'durum' => $durum,
            'baslik' => $baslik,
            'mesaj' => $mesaj,
        ];
    }

    /**
     * Zaman çizelgesi satırlarını saate (HH:MM) göre kronolojik sıralar.
     *
     * @param  array<int, array<string, mixed>>  $adimlar
     * @return array<int, array{saat: string, aciklama: string, olay_ani: bool}>
     */
    public static function zamanCizelgesiSirala(array $adimlar): array
    {
        $temiz = [];
        foreach ($adimlar as $idx => $a) {
            $saat = trim((string) ($a['saat'] ?? ''));
            $aciklama = trim((string) ($a['aciklama'] ?? ''));
            if ($saat === '' && $aciklama === '') {
                continue;
            }
            $temiz[] = [
                'saat' => $saat,
                'aciklama' => $aciklama,
                'olay_ani' => (bool) ($a['olay_ani'] ?? false),
                '_sira' => $idx,
            ];
        }

        usort($temiz, function (array $x, array $y): int {
            $sx = $x['saat'] !== '' ? $x['saat'] : '99:99';
            $sy = $y['saat'] !== '' ? $y['saat'] : '99:99';

            return ($sx <=> $sy) ?: ($x['_sira'] <=> $y['_sira']);
        });

        return array_map(fn (array $a) => [
            'saat' => $a['saat'],
            'aciklama' => $a['aciklama'],
            'olay_ani' => $a['olay_ani'],
        ], $temiz);
    }

    /**
     * 11 Bölgeli Tıklanabilir SVG İnsan Vücudu Haritası tanımları (`config('isg.is_kazasi.vucut_bolgeleri')` uyumlu).
     *
     * @return array<string, array{etiket: string, kisa: string}>
     */
    public static function vucutHaritasiBolgeleri(): array
    {
        return [
            'bas' => ['etiket' => 'Baş / Kafa', 'kisa' => 'Baş'],
            'goz' => ['etiket' => 'Göz', 'kisa' => 'Göz'],
            'yuz' => ['etiket' => 'Yüz', 'kisa' => 'Yüz'],
            'boyun' => ['etiket' => 'Boyun', 'kisa' => 'Boyun'],
            'omuz' => ['etiket' => 'Omuz', 'kisa' => 'Omuz'],
            'govde_karin' => ['etiket' => 'Göğüs / Karın', 'kisa' => 'Göğüs-Karın'],
            'sirt_bel' => ['etiket' => 'Sırt / Bel', 'kisa' => 'Sırt-Bel'],
            'kol' => ['etiket' => 'Kol / Dirsek / Bilek', 'kisa' => 'Kol'],
            'el_parmak' => ['etiket' => 'El / Parmak', 'kisa' => 'El-Parmak'],
            'bacak' => ['etiket' => 'Bacak / Diz', 'kisa' => 'Bacak-Diz'],
            'ayak_parmak' => ['etiket' => 'Ayak / Ayak Parmağı', 'kisa' => 'Ayak'],
        ];
    }

    /**
     * 6M Balık Kılçığı (Ishikawa) için canlı ve DomPDF uyumlu SVG diyagram üretir.
     *
     * @param  array<string, array<int, string>>  $balikKilcigi
     */
    public static function balikKilcigiSvg(array $balikKilcigi, ?string $problemBaslik = null): string
    {
        $baslik = trim((string) $problemBaslik);
        if ($baslik === '') {
            $baslik = 'İŞ KAZASI / OLAY';
        }
        $baslikSatir = static::satirBol(Str::limit($baslik, 66), 16, 4);

        $ustKategoriler = [
            ['anahtar' => 'insan', 'ad' => 'İNSAN', 'renk' => '#2563eb', 'xBas' => 115, 'xOmurga' => 210],
            ['anahtar' => 'makine', 'ad' => 'MAKİNE', 'renk' => '#dc2626', 'xBas' => 330, 'xOmurga' => 425],
            ['anahtar' => 'metot', 'ad' => 'METOT', 'renk' => '#d97706', 'xBas' => 545, 'xOmurga' => 640],
        ];
        $altKategoriler = [
            ['anahtar' => 'malzeme', 'ad' => 'MALZEME', 'renk' => '#7c3aed', 'xBas' => 115, 'xOmurga' => 210],
            ['anahtar' => 'olcum', 'ad' => 'ÖLÇÜM / DENETİM', 'renk' => '#0f766e', 'xBas' => 330, 'xOmurga' => 425],
            ['anahtar' => 'cevre', 'ad' => 'ÇEVRE / ORTAM', 'renk' => '#15803d', 'xBas' => 545, 'xOmurga' => 640],
        ];

        $svg = [];
        $svg[] = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 880 400" width="880" height="400" style="width:100%;max-width:880px;height:auto;display:block;margin:0 auto">';
        $svg[] = '<rect x="0" y="0" width="880" height="400" rx="10" fill="#f8fafc" stroke="#cbd5e1" stroke-width="1"/>';

        // Ana yatay omurga + ok ucu
        $svg[] = '<line x1="28" y1="200" x2="725" y2="200" stroke="#1e293b" stroke-width="4" stroke-linecap="round"/>';
        $svg[] = '<polygon points="725,192 742,200 725,208" fill="#b91c1c"/>';
        $svg[] = '<circle cx="28" cy="200" r="5" fill="#1e293b"/>';

        // Balık başı (Kaza / Problem kutusu)
        $svg[] = '<rect x="742" y="148" width="126" height="104" rx="10" fill="#fef2f2" stroke="#b91c1c" stroke-width="2.5"/>';
        $svg[] = '<text x="805" y="167" text-anchor="middle" font-family="DejaVu Sans, Arial, sans-serif" font-size="10" font-weight="bold" fill="#991b1b">SONUÇ / OLAY</text>';
        foreach ($baslikSatir as $idx => $sat) {
            $y = 185 + ($idx * 14);
            $svg[] = '<text x="805" y="'.$y.'" text-anchor="middle" font-family="DejaVu Sans, Arial, sans-serif" font-size="9.2" font-weight="600" fill="#0f172a">'.htmlspecialchars($sat, ENT_XML1 | ENT_QUOTES, 'UTF-8').'</text>';
        }

        // Üst 3 kılçık
        foreach ($ustKategoriler as $k) {
            $nedenler = array_values(array_filter(array_map('trim', (array) ($balikKilcigi[$k['anahtar']] ?? [])), fn ($v) => $v !== ''));
            $svg[] = '<line x1="'.$k['xBas'].'" y1="42" x2="'.$k['xOmurga'].'" y2="200" stroke="'.$k['renk'].'" stroke-width="2.5"/>';
            $svg[] = '<rect x="'.($k['xBas'] - 64).'" y="14" width="128" height="26" rx="5" fill="'.$k['renk'].'"/>';
            $svg[] = '<text x="'.$k['xBas'].'" y="31" text-anchor="middle" font-family="DejaVu Sans, Arial, sans-serif" font-size="10" font-weight="bold" fill="#ffffff">'.$k['ad'].' ('.count($nedenler).')</text>';

            if ($nedenler === []) {
                $svg[] = '<text x="'.($k['xBas'] + 28).'" y="122" text-anchor="middle" font-family="DejaVu Sans, Arial, sans-serif" font-size="8.5" font-style="italic" fill="#94a3b8">Neden eklenmedi</text>';
            } else {
                foreach (array_slice($nedenler, 0, 4) as $i => $n) {
                    $t = 0.22 + ($i * 0.21);
                    $xOnBone = (int) round($k['xBas'] + ($k['xOmurga'] - $k['xBas']) * $t);
                    $y = (int) round(42 + (200 - 42) * $t);
                    $xStart = max(14, $xOnBone - 125);
                    $svg[] = '<line x1="'.$xStart.'" y1="'.$y.'" x2="'.$xOnBone.'" y2="'.$y.'" stroke="'.$k['renk'].'" stroke-width="1.2" stroke-dasharray="3,2"/>';
                    $etiket = Str::limit($n, 25);
                    $svg[] = '<text x="'.($xOnBone - 4).'" y="'.($y - 4).'" text-anchor="end" font-family="DejaVu Sans, Arial, sans-serif" font-size="8.5" fill="#1e293b">'.htmlspecialchars($etiket, ENT_XML1 | ENT_QUOTES, 'UTF-8').'</text>';
                }
                if (count($nedenler) > 4) {
                    $svg[] = '<text x="'.($k['xOmurga'] - 10).'" y="191" text-anchor="end" font-family="DejaVu Sans, Arial, sans-serif" font-size="8" font-weight="bold" fill="'.$k['renk'].'">+'.(count($nedenler) - 4).' neden daha</text>';
                }
            }
        }

        // Alt 3 kılçık
        foreach ($altKategoriler as $k) {
            $nedenler = array_values(array_filter(array_map('trim', (array) ($balikKilcigi[$k['anahtar']] ?? [])), fn ($v) => $v !== ''));
            $svg[] = '<line x1="'.$k['xBas'].'" y1="358" x2="'.$k['xOmurga'].'" y2="200" stroke="'.$k['renk'].'" stroke-width="2.5"/>';
            $svg[] = '<rect x="'.($k['xBas'] - 64).'" y="360" width="128" height="26" rx="5" fill="'.$k['renk'].'"/>';
            $svg[] = '<text x="'.$k['xBas'].'" y="377" text-anchor="middle" font-family="DejaVu Sans, Arial, sans-serif" font-size="10" font-weight="bold" fill="#ffffff">'.$k['ad'].' ('.count($nedenler).')</text>';

            if ($nedenler === []) {
                $svg[] = '<text x="'.($k['xBas'] + 28).'" y="284" text-anchor="middle" font-family="DejaVu Sans, Arial, sans-serif" font-size="8.5" font-style="italic" fill="#94a3b8">Neden eklenmedi</text>';
            } else {
                foreach (array_slice($nedenler, 0, 4) as $i => $n) {
                    $t = 0.22 + ($i * 0.21);
                    $xOnBone = (int) round($k['xOmurga'] - ($k['xOmurga'] - $k['xBas']) * $t);
                    $y = (int) round(200 + (358 - 200) * $t);
                    $xStart = max(14, $xOnBone - 125);
                    $svg[] = '<line x1="'.$xStart.'" y1="'.$y.'" x2="'.$xOnBone.'" y2="'.$y.'" stroke="'.$k['renk'].'" stroke-width="1.2" stroke-dasharray="3,2"/>';
                    $etiket = Str::limit($n, 25);
                    $svg[] = '<text x="'.($xOnBone - 4).'" y="'.($y - 4).'" text-anchor="end" font-family="DejaVu Sans, Arial, sans-serif" font-size="8.5" fill="#1e293b">'.htmlspecialchars($etiket, ENT_XML1 | ENT_QUOTES, 'UTF-8').'</text>';
                }
                if (count($nedenler) > 4) {
                    $svg[] = '<text x="'.($k['xBas'] + 10).'" y="352" text-anchor="start" font-family="DejaVu Sans, Arial, sans-serif" font-size="8" font-weight="bold" fill="'.$k['renk'].'">+'.(count($nedenler) - 4).' neden daha</text>';
                }
            }
        }

        $svg[] = '</svg>';

        return implode("\n", $svg);
    }

    /**
     * DomPDF için base64 SVG data-URI döndürür.
     *
     * @param  array<string, array<int, string>>  $balikKilcigi
     */
    public static function balikKilcigiDataUri(array $balikKilcigi, ?string $problemBaslik = null): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode(static::balikKilcigiSvg($balikKilcigi, $problemBaslik));
    }

    /**
     * 4 Hazır Örnek İş Kazası / Ramak Kala Kök Neden Senaryosu.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function ornekSenaryolar(): array
    {
        $tarih14 = now()->addDays(14)->toDateString();
        $tarih30 = now()->addDays(30)->toDateString();

        return [
            'pres_sikisma' => [
                'etiket' => 'Pres Makinesinde El Sıkışması',
                'kisa' => 'İş Kazası · 15 Kayıp Gün · Işık Perdesi Baypas',
                'kaza_saati' => '10:35',
                'kaza_yeri' => 'Metal Şekillendirme / 40 Ton Eksantrik Pres #3',
                'kazazede_gorev' => 'Pres Operatörü',
                'kazazede_kidem' => '2 yıl',
                'kaza_turu' => 'sikisma',
                'agirlik_derecesi' => 'yarali',
                'kayip_gun_sayisi' => 15,
                'kaza_tanimi' => 'Sac parça sıkışmasını gidermek isteyen operatör presi enerjiden ayırmadan kalıp arasına uzanmış; devre dışı bırakılan ışık perdesi nedeniyle ayak pedalına istemsiz basılması sonucu sağ el işaret parmağı kalıpta sıkışmıştır.',
                'yaralanmalar' => [
                    ['bolge' => 'el_parmak', 'tur' => 'ezilme_sikisma', 'aciklama' => 'Sağ el işaret parmağında ezilme'],
                ],
                'kinney' => ['olasilik' => 6.0, 'frekans' => 6.0, 'siddet' => 7.0],
                'zaman_cizelgesi' => [
                    ['saat' => '08:00', 'aciklama' => 'Sabah vardiyası başladı; ışık perdesinde aralıklı hata uyarısı görüldü.', 'olay_ani' => false],
                    ['saat' => '09:40', 'aciklama' => 'Üretim hızının düşmemesi için ışık perdesi anahtarla baypas edildi.', 'olay_ani' => false],
                    ['saat' => '10:33', 'aciklama' => 'Kalıp içinde sac parça sıkıştı; operatör makineyi durdurmadan elle düzeltmeye yöneldi.', 'olay_ani' => false],
                    ['saat' => '10:35', 'aciklama' => 'Ayak pedalına istemsiz basıldı ve sağ el işaret parmağı kalıp arasında sıkıştı.', 'olay_ani' => true],
                    ['saat' => '10:38', 'aciklama' => 'Acil stopa basıldı, ilkyardım uygulandı ve 112 ile hastaneye sevk edildi.', 'olay_ani' => false],
                ],
                'bes_neden' => [
                    'Operatörün sağ eli pres kalıbı kapanırken operasyon bölgesinde kaldığı için sıkıştı.',
                    'Sıkışan sac parçayı çıkarmak için makine enerjisi kesilmeden ve el aparatı kullanılmadan müdahale edildi.',
                    'Işık perdesi (emniyet fotoseli) arızalandığı hâlde anahtarla baypas edilerek üretime devam edildi.',
                    'Vardiya başı emniyet tertibatı kontrol listesi uygulanmadı ve arızalı makineyi durdurma yetkisi işletilmedi.',
                    'Makine emniyet baypas kilitleme (LOTO) prosedürü ve günlük fotosel doğrulama denetim sistemi bulunmamaktadır.',
                ],
                'ek_zincirler' => [
                    [
                        'baslangic' => 'Sıkışan parçayı almak için maşa/el aparatı kullanılmadı',
                        'adimlar' => [
                            'Tezgâh başında manyetik parça alma maşası kırılmış ve yenisi temin edilmemişti.',
                            'Arızalı el aparatlarının talep ve yenileme takibi vardiya kontrolünde yer almıyordu.',
                        ],
                    ],
                ],
                'kok_neden_kategorileri' => ['mek_sikisma', 'dvr_guvenlik_baypas', 'kos_emniyet_arizali', 'kos_loto_eksik', 'yon_denetim_eksik'],
                'balik_kilcigi' => [
                    'insan' => ['Işık perdesini baypas ederek çalışma', 'Acelecilik / üretim baskısı'],
                    'makine' => ['Arızalı ışık perdesi (fotosel)', 'Koruyucusuz ayak pedalı'],
                    'metot' => ['Sıkışma gidermede LOTO uygulanmaması', 'El aparatı kullanım talimatı eksik'],
                    'malzeme' => ['Manyetik parça alma maşasının eksik olması'],
                    'olcum' => ['Vardiya başı emniyet svici kontrolü yapılmaması'],
                    'cevre' => ['Üretim hedefi nedeniyle duruş baskısı'],
                ],
                'dof_maddeleri' => [
                    ['tip' => 'teknik', 'sorumlu' => 'Bakım Müdürü', 'aciklama' => 'Pres #3 ışık perdesi yenilenecek, baypas anahtarı sökülüp yalnızca bakım kilidine alınacak ve koruyuculu ayak pedalı takılacak.', 'hedef_tarih' => $tarih14, 'durum' => 'acik'],
                    ['tip' => 'ortadan_kaldirma', 'sorumlu' => 'Üretim Mühendisi', 'aciklama' => 'Kalıp besleme/boşaltma için otomatik pnömatik parça itici eklenerek elin tehlike bölgesine girmesi tamamen ortadan kaldırılacak.', 'hedef_tarih' => $tarih30, 'durum' => 'acik'],
                    ['tip' => 'yonetsel', 'sorumlu' => 'İSG Uzmanı / Üretim Amiri', 'aciklama' => 'Tüm preslerde vardiya başı fotosel test çubuğu kontrol formu başlatılacak ve operatörlere LOTO pratik eğitimi verilecek.', 'hedef_tarih' => $tarih14, 'durum' => 'acik'],
                ],
            ],
            'merdiven_dusme' => [
                'etiket' => 'Depo Merdiveninden Düşme',
                'kisa' => 'İş Kazası · 30 Kayıp Gün · Yüksekte Çalışma',
                'kaza_saati' => '14:20',
                'kaza_yeri' => 'Mamul Deposu C-Koridoru',
                'kazazede_gorev' => 'Depo Görevlisi',
                'kazazede_kidem' => '1 yıl',
                'kaza_turu' => 'dusme',
                'agirlik_derecesi' => 'yarali',
                'kayip_gun_sayisi' => 30,
                'kaza_tanimi' => '3. raf seviyesinden (2,6 m) koli indirmek için kaymaz pabuçları aşınmış A-tipi seyyar merdivene çıkan çalışan, yan rafa uzanırken merdivenin kayması sonucu beton zemine düşmüş ve sol bacağında kırık oluşmuştur.',
                'yaralanmalar' => [
                    ['bolge' => 'bacak', 'tur' => 'kirik_catlak', 'aciklama' => 'Sol bacak tibia kırığı'],
                    ['bolge' => 'sirt_bel', 'tur' => 'morarma_catlak', 'aciklama' => 'Bel bölgesinde künt travma'],
                ],
                'kinney' => ['olasilik' => 6.0, 'frekans' => 3.0, 'siddet' => 15.0],
                'zaman_cizelgesi' => [
                    ['saat' => '14:10', 'aciklama' => 'Acil sevkiyat için C-koridoru 3. raftan koli istendi.', 'olay_ani' => false],
                    ['saat' => '14:16', 'aciklama' => 'Platformlu depo merdiveni diğer koridorda olduğu için seyyar alüminyum merdiven alındı.', 'olay_ani' => false],
                    ['saat' => '14:20', 'aciklama' => 'Üst basamaktan yana uzanırken merdiven kaydı ve çalışan 2,6 m yüksekten düştü.', 'olay_ani' => true],
                    ['saat' => '14:24', 'aciklama' => 'Depo ekibi tarafından 112 arandı, ambulansla acil servise kaldırıldı.', 'olay_ani' => false],
                ],
                'bes_neden' => [
                    'Çalışan 2,6 m yükseklikteki merdivenden beton zemine düştü.',
                    'Aşınmış pabuçlu seyyar merdiven üzerinde yan rafa uzanıldığı için merdiven kayarak devrildi.',
                    'Korkuluklu tekerlekli depo platformu yerine seyyar el merdiveni kullanıldı.',
                    'Depo koridoru başına yeterli korkuluklu platform merdiven temin edilmemiş ve merdivenler periyodik kontrol edilmemişti.',
                    'Yüksek raflara erişim standardı ve merdiven/platform periyodik muayene sistemi oluşturulmamıştır.',
                ],
                'ek_zincirler' => [],
                'kok_neden_kategorileri' => ['mek_yukseklik', 'kos_ariza_yipranma', 'yon_prosedur_tanimsiz', 'yon_denetim_eksik'],
                'balik_kilcigi' => [
                    'insan' => ['Üst basamakta yana uzanma', 'Acele sevkiyat baskısı'],
                    'makine' => ['Kaymaz pabuçları aşınmış seyyar merdiven', 'Platformlu merdiven yetersizliği'],
                    'metot' => ['Yüksek raf erişim talimatı olmaması'],
                    'malzeme' => ['Ağır/hacimli kolinin üst rafa yerleştirilmesi'],
                    'olcum' => ['Merdivenlerin aylık kontrol edilmemesi'],
                    'cevre' => ['Tozlu/kaygan epoksi depo zemini'],
                ],
                'dof_maddeleri' => [
                    ['tip' => 'ikame', 'sorumlu' => 'Depo Müdürü', 'aciklama' => 'Depodaki tüm seyyar el merdivenleri kaldırılacak; her koridora frenli ve korkuluklu platform merdiven temin edilecek.', 'hedef_tarih' => $tarih14, 'durum' => 'acik'],
                    ['tip' => 'ortadan_kaldirma', 'sorumlu' => 'Lojistik Sorumlusu', 'aciklama' => 'Sık sevkiyat gören ağır koliler alt raf (bel seviyesi) yerleşimine alınarak yüksekten elle indirme ihtiyacı kaldırılacak.', 'hedef_tarih' => $tarih30, 'durum' => 'acik'],
                    ['tip' => 'yonetsel', 'sorumlu' => 'İSG Uzmanı', 'aciklama' => 'Merdiven ve platformlar için aylık renk kodlu kontrol etiketi sistemi kurulacak.', 'hedef_tarih' => $tarih14, 'durum' => 'acik'],
                ],
            ],
            'kimyasal_sicrama' => [
                'etiket' => 'Göze Kimyasal Sıçraması',
                'kisa' => 'İş Kazası · 3 Kayıp Gün · Aktarım Pompası Eksik',
                'kaza_saati' => '11:10',
                'kaza_yeri' => 'Kimyasal Hazırlama & Temizlik Odası',
                'kazazede_gorev' => 'Temizlik / Proses Operatörü',
                'kazazede_kidem' => '8 ay',
                'kaza_turu' => 'kimyasal',
                'agirlik_derecesi' => 'yarali',
                'kayip_gun_sayisi' => 3,
                'kaza_tanimi' => '25 litrelik bidondan alkali temizlik kimyasalını küçük kaba elle eğerek boşaltan çalışanın sağ gözüne sıvı sıçramış, kimyasal koruyucu gözlük takılı olmadığı için kornea tahrişi meydana gelmiştir.',
                'yaralanmalar' => [
                    ['bolge' => 'goz', 'tur' => 'yanik', 'aciklama' => 'Sağ gözde alkali kimyasal tahriş'],
                ],
                'kinney' => ['olasilik' => 6.0, 'frekans' => 6.0, 'siddet' => 3.0],
                'zaman_cizelgesi' => [
                    ['saat' => '11:05', 'aciklama' => '25 L alkali bidonundan 2 L seyreltme kovasına manuel aktarım başlatıldı.', 'olay_ani' => false],
                    ['saat' => '11:10', 'aciklama' => 'Bidon ani hava yapıp fokurdadı ve kimyasal çalışanın sağ gözüne sıçradı.', 'olay_ani' => true],
                    ['saat' => '11:11', 'aciklama' => 'Çalışan göz duşu bulunmadığı için lavaboda gözünü 15 dk yıkadı ve hastaneye götürüldü.', 'olay_ani' => false],
                ],
                'bes_neden' => [
                    'Çalışanın sağ gözüne kostik/alkali temizlik kimyasalı sıçradı.',
                    '25 litrelik ağır bidon aktarım pompası olmadan elle eğilerek döküldü ve tam kapalı gözlük/yüz siperi takılmamıştı.',
                    'Kimyasal odasında el pompası/musluklu aktarım düzeneği ve asılı koruyucu gözlük-yüz siperi bulunmuyordu.',
                    'Kimyasal aktarım noktası için GBF Bölüm 8 KKD ve acil göz duşu kontrolü yapılmamıştı.',
                    'Kimyasal madde aktarım ve acil göz duşu standart donanım prosedürü işletilmemektedir.',
                ],
                'ek_zincirler' => [],
                'kok_neden_kategorileri' => ['mek_yangin_kimyasal', 'kkd_kullanilmamasi', 'kos_koruma_eksik', 'talimat_eksikligi'],
                'balik_kilcigi' => [
                    'insan' => ['Kimyasal gözlüğü / yüz siperi takmama'],
                    'makine' => ['Bidon aktarım pompası / dozaj musluğu olmaması', 'Acil göz duşunun bulunmaması'],
                    'metot' => ['Kimyasal aktarım talimatı eksikliği'],
                    'malzeme' => ['25 L ağır bidondan doğrudan dökme', 'Kapalı gözlük temin edilmemiş'],
                    'olcum' => ['Kimyasal oda KKD & göz duşu kontrolü yapılmaması'],
                    'cevre' => ['Dar ve tezgâhsız aktarım alanı'],
                ],
                'dof_maddeleri' => [
                    ['tip' => 'teknik', 'sorumlu' => 'Bakım & Satın Alma', 'aciklama' => 'Tüm 25 L kimyasal bidonlarına kimyasala dayanıklı aktarım pompası ve odaya standart acil göz duşu monte edilecek.', 'hedef_tarih' => $tarih14, 'durum' => 'acik'],
                    ['tip' => 'kkd', 'sorumlu' => 'İSG Sorumlusu', 'aciklama' => 'Aktarım tezgâhı yanına EN 166 tam kapalı gözlük, yüz siperi ve nitril eldiven istasyonu kurulacak.', 'hedef_tarih' => $tarih14, 'durum' => 'acik'],
                    ['tip' => 'yonetsel', 'sorumlu' => 'İSG Uzmanı', 'aciklama' => 'Kimyasal GBF özeti ve aktarım talimatı duvara asılacak, ilgili personele eğitim verilecek.', 'hedef_tarih' => $tarih30, 'durum' => 'acik'],
                ],
            ],
            'forklift_ramak_kala' => [
                'etiket' => 'Forklift Yaya Çarpma Tehlikesi (Ramak Kala)',
                'kisa' => 'Ramak Kala · 0 Kayıp Gün · Ortak Trafik Yolu',
                'kaza_saati' => '15:45',
                'kaza_yeri' => 'Yükleme Rampası Çıkış Kapısı',
                'kazazede_gorev' => 'Sevkiyat Personeli',
                'kazazede_kidem' => '3 yıl',
                'kaza_turu' => 'trafik',
                'agirlik_derecesi' => 'hafif',
                'kayip_gun_sayisi' => 0,
                'kaza_tanimi' => 'Yüklü paletle geri manevra yapan forklift, kör nokta bulunan kapı çıkışında yürüyen sevkiyat personeline 50 cm kala ani fren yaparak durmuş; yaralanma olmadan ramak kala atlatılmıştır.',
                'yaralanmalar' => [],
                'kinney' => ['olasilik' => 6.0, 'frekans' => 6.0, 'siddet' => 15.0],
                'zaman_cizelgesi' => [
                    ['saat' => '15:42', 'aciklama' => 'Forklift operatörü yüksek palet nedeniyle görüşü kısıtlı hâlde geri manevra başlattı.', 'olay_ani' => false],
                    ['saat' => '15:45', 'aciklama' => 'Kapı köşesinden çıkan yaya ile forklift 50 cm mesafede karşılaştı; ani frenle çarpışma önlendi.', 'olay_ani' => true],
                    ['saat' => '15:48', 'aciklama' => 'Olay amire bildirildi ve ramak kala incelemesi başlatıldı.', 'olay_ani' => false],
                ],
                'bes_neden' => [
                    'Forklift ile yaya yükleme kapısında çarpışma noktasına geldi.',
                    'Yaya ve forklift aynı kapıyı ve aynı geçiş güzergâhını paylaşıyordu; köşede ayna veya bariyer yoktu.',
                    'Forkliftte mavi zemin uyarı spotu bulunmuyor ve geri vites ikaz sesi gürültüde duyulmuyordu.',
                    'Tesis içi trafik planında yaya–araç ayrımı fiziksel olarak yapılmamıştı.',
                    'İşyeri içi araç-yaya trafik yönetim planı ve kör nokta mühendislik önlemleri kurulmamıştır.',
                ],
                'ek_zincirler' => [],
                'kok_neden_kategorileri' => ['calisma_ortami', 'kos_koruma_eksik', 'kos_isaret_levha', 'yon_prosedur_tanimsiz'],
                'balik_kilcigi' => [
                    'insan' => ['Kör noktada korna/dur-bak kuralına uyulmaması'],
                    'makine' => ['Forklift mavi LED uyarı ışığı olmaması', 'Geri vites sesli ikazın yetersizliği'],
                    'metot' => ['Tesis içi trafik planı eksikliği'],
                    'malzeme' => ['Görüşü kapatan yüksek palet istifi'],
                    'olcum' => ['Hız ve trafik kuralı denetimi yapılmaması'],
                    'cevre' => ['Ortak yaya-forklift kapısı', 'Kör nokta aynası ve bariyer eksikliği'],
                ],
                'dof_maddeleri' => [
                    ['tip' => 'ortadan_kaldirma', 'sorumlu' => 'Tesis Müdürü', 'aciklama' => 'Yayalar için ayrı personel geçiş kapısı ve koruyucu çelik bariyerli yaya yürüyüş yolu oluşturulacak.', 'hedef_tarih' => $tarih30, 'durum' => 'acik'],
                    ['tip' => 'teknik', 'sorumlu' => 'Bakım Sorumlusu', 'aciklama' => 'Tüm forkliftlere ön/arka mavi zemin spot lambası, kapı köşelerine bombeli güvenlik aynası takılacak.', 'hedef_tarih' => $tarih14, 'durum' => 'acik'],
                    ['tip' => 'yonetsel', 'sorumlu' => 'İSG Uzmanı', 'aciklama' => 'Tesis içi hız limiti (10 km/s) ve forklift-yaya geçiş kuralları levhalanıp tüm personele duyurulacak.', 'hedef_tarih' => $tarih14, 'durum' => 'acik'],
                ],
            ],
        ];
    }

    /** @return array<int, string> */
    private static function satirBol(string $metin, int $genislik, int $maxSatir): array
    {
        $kelimeler = preg_split('/\s+/u', trim($metin)) ?: [];
        $satirlar = [];
        $mevcut = '';

        foreach ($kelimeler as $k) {
            $aday = $mevcut === '' ? $k : $mevcut.' '.$k;
            if (mb_strlen($aday, 'UTF-8') <= $genislik) {
                $mevcut = $aday;
            } else {
                if ($mevcut !== '') {
                    $satirlar[] = $mevcut;
                }
                $mevcut = $k;
                if (count($satirlar) >= $maxSatir - 1) {
                    break;
                }
            }
        }
        if ($mevcut !== '' && count($satirlar) < $maxSatir) {
            $satirlar[] = Str::limit($mevcut, $genislik + 2);
        }

        return $satirlar ?: ['İŞ KAZASI'];
    }
}
