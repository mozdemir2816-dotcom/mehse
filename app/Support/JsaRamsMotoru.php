<?php

namespace App\Support;

/**
 * İş Yapım Metodu (Method Statement) ve İş Tehlike Analizi (JSA / RAMS) Motoru:
 * - 10 hazır yüksek riskli iş şablonu (İskele, Kaynak, Kapalı Alan, Elektrik, Vinç, Kazı, Makine Bakımı, Forklift, Kimyasal, Çatı)
 * - 5×5 Olasılık × Şiddet (Önlem Öncesi & Kalıntı Risk) hesaplayıcı + yüksek risk işe başlama kilidi
 * - 13 KKD canlı çalışan SVG silüeti + 6 İş İzni (MEHSE IsIzinFormu köprüsü)
 * - 3 belge çıktı modu (İkisi Birlikte / Yalnız İş Yapım Metodu / Yalnız JSA)
 */
class JsaRamsMotoru
{
    public const BELGE_TURLERI = [
        'ikisi' => 'İkisi Birlikte (İş Yapım Metodu + JSA)',
        'metot' => 'Yalnız İş Yapım Metodu (Method Statement)',
        'jsa' => 'Yalnız İş Tehlike Analizi (JSA)',
    ];

    public const OLASILIK_OLCEGI = [
        1 => '1 — Çok Az',
        2 => '2 — Az',
        3 => '3 — Orta',
        4 => '4 — Yüksek',
        5 => '5 — Çok Yüksek',
    ];

    public const SIDDET_OLCEGI = [
        1 => '1 — Çok Hafif',
        2 => '2 — Hafif',
        3 => '3 — Orta',
        4 => '4 — Ağır',
        5 => '5 — Ölüm / Kalıcı Hasar',
    ];

    /** @var array<string, string> */
    public const KKD_LISTESI = [
        'baret' => 'Baret',
        'gozluk' => 'Koruyucu Gözlük',
        'yuz_siperi' => 'Yüz Siperi',
        'kaynak_maskesi' => 'Kaynak Maskesi',
        'toz_maskesi' => 'Toz Maskesi (FFP2/3)',
        'gaz_maskesi' => 'Gaz / Kimyasal Maske',
        'kulaklik' => 'Kulaklık / Kulak Tıkacı',
        'reflektif_yelek' => 'Reflektif Yelek',
        'is_tulumu' => 'İş Tulumu / Koruyucu Kıyafet',
        'eldiven' => 'Koruyucu Eldiven',
        'emniyet_kemeri' => 'Paraşüt Tipi Emniyet Kemeri',
        'is_ayakkabisi' => 'Çelik/Kompozit Burunlu Ayakkabı',
        'cizme' => 'Kimyasal / Yalıtkan Çizme',
    ];

    /** @var array<string, array{ad: string, izin_turu: string}> */
    public const IZIN_LISTESI = [
        'yuksekte_calisma' => ['ad' => 'Yüksekte Çalışma İzni', 'izin_turu' => 'yukseklik'],
        'atesli_is' => ['ad' => 'Ateşli / Sıcak Çalışma İzni', 'izin_turu' => 'sicak_is'],
        'kapali_alan' => ['ad' => 'Kapalı Alan Giriş İzni', 'izin_turu' => 'kapali_alan'],
        'elektrik' => ['ad' => 'Elektrik Çalışma / LOTO İzni', 'izin_turu' => 'elektrik'],
        'kazi' => ['ad' => 'Kazı Çalışma İzni', 'izin_turu' => 'kazi'],
        'kaldirma' => ['ad' => 'Vinç / Kaldırma İzni', 'izin_turu' => 'kaldirma'],
    ];

    /** @var array<int, array{tehlike: string, sonuc: string, onlem: string, o: int, s: int}> */
    public const HIZLI_TEHLIKELER = [
        ['tehlike' => 'Kaygan / düzensiz zemin', 'sonuc' => 'Kayma, takılma, düşme', 'onlem' => 'Zemin temizlenir, döküntü hemen silinir, kaymaz iş ayakkabısı giyilir.', 'o' => 3, 's' => 3],
        ['tehlike' => 'Elle ağır yük kaldırma', 'sonuc' => 'Bel/sırt incinmesi, kas zorlanması', 'onlem' => '25 kg üzeri yükler iki kişi veya mekanik kaldırma aracıyla taşınır.', 'o' => 3, 's' => 3],
        ['tehlike' => 'Yüksekten düşme', 'sonuc' => 'Ağır yaralanma veya ölüm', 'onlem' => 'Korkuluk/platform kurulur, paraşüt tipi emniyet kemeri yaşam hattına bağlanır.', 'o' => 4, 's' => 5],
        ['tehlike' => 'Yukarıdan malzeme düşmesi', 'sonuc' => 'Baş yaralanması, ezilme', 'onlem' => 'Alt alan şeritle kapatılır, el aletleri bağlanır, baret takılır.', 'o' => 3, 's' => 4],
        ['tehlike' => 'Hareketli makine parçaları', 'sonuc' => 'Sıkışma, kesilme, uzuv kaybı', 'onlem' => 'Enerji kesilip kilitlenir (LOTO), koruyucu muhafazalar kapalı tutulur.', 'o' => 4, 's' => 5],
        ['tehlike' => 'Elektrik çarpması / ark', 'sonuc' => 'Elektrik yanığı, kalp durması', 'onlem' => 'Enerji kesilir, kilitle-etiketle (LOTO) ve gerilim yokluğu test edilir.', 'o' => 3, 's' => 5],
        ['tehlike' => 'Yüksek gürültü (>85 dB)', 'sonuc' => 'İşitme kaybı, iletişim aksaması', 'onlem' => 'CE belgeli kulaklık/tıkacı takılır, maruziyet süresi sınırlandırılır.', 'o' => 3, 's' => 3],
        ['tehlike' => 'Toz / kaynak dumanı / buhar', 'sonuc' => 'Solunum yolu tahrişi, meslek hastalığı', 'onlem' => 'Lokal havalandırma çalıştırılır, uygun FFP2/3 veya gaz maskesi takılır.', 'o' => 3, 's' => 3],
        ['tehlike' => 'Araç / forklift trafiği', 'sonuc' => 'Çarpma, ezilme', 'onlem' => 'Yaya yolu ayrılır, işaretçi görevlendirilir, reflektif yelek giyilir.', 'o' => 3, 's' => 5],
        ['tehlike' => 'Sıcak yüzey / kıvılcım / yangın', 'sonuc' => 'Termal yanık, yangın çıkması', 'onlem' => 'Yanıcılar 10 m uzaklaştırılır, yangın tüpü hazır tutulur, yanmaz eldiven giyilir.', 'o' => 3, 's' => 4],
    ];

    /**
     * 5×5 Olasılık × Şiddet risk hesabı.
     * 1–6: Düşük, 8–12: Orta, 15–25: Yüksek (Yüksek risk varken işe başlanmaz).
     *
     * @return array{o: ?int, s: ?int, skor: ?int, duzey: string, etiket: string, renk: string, baslanamaz: bool}
     */
    public static function riskHesapla(?int $o, ?int $s): array
    {
        if (! $o || ! $s || $o < 1 || $o > 5 || $s < 1 || $s > 5) {
            return ['o' => $o, 's' => $s, 'skor' => null, 'duzey' => '', 'etiket' => '', 'renk' => '#64748b', 'baslanamaz' => false];
        }

        $skor = $o * $s;
        if ($skor >= 15) {
            return ['o' => $o, 's' => $s, 'skor' => $skor, 'duzey' => 'Yüksek', 'etiket' => "{$skor} (Yüksek)", 'renk' => '#dc2626', 'baslanamaz' => true];
        }
        if ($skor >= 8) {
            return ['o' => $o, 's' => $s, 'skor' => $skor, 'duzey' => 'Orta', 'etiket' => "{$skor} (Orta)", 'renk' => '#d97706', 'baslanamaz' => false];
        }

        return ['o' => $o, 's' => $s, 'skor' => $skor, 'duzey' => 'Düşük', 'etiket' => "{$skor} (Düşük)", 'renk' => '#16a34a', 'baslanamaz' => false];
    }

    /**
     * Seçili KKD'leri çalışan silüeti üzerinde canlı gösteren DomPDF uyumlu SVG üretir.
     *
     * @param  array<int, string>  $seciliKkd
     */
    public static function kkdCalisanSvg(array $seciliKkd): string
    {
        $var = fn (string $k): bool => in_array($k, $seciliKkd, true);

        $svg = [];
        $svg[] = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 200 290" width="180" height="260" style="display:block;margin:0 auto">';
        $svg[] = '<rect x="0" y="0" width="200" height="290" rx="10" fill="#f8fafc" stroke="#cbd5e1" stroke-width="1"/>';

        // Temel çalışan silüeti (nötr gri)
        $tulumRenk = $var('is_tulumu') ? '#1d4ed8' : '#cbd5e1';
        $tulumStroke = $var('is_tulumu') ? '#1e3a8a' : '#94a3b8';

        // Baş & boyun
        $svg[] = '<circle cx="100" cy="48" r="20" fill="#fde68a" stroke="#94a3b8" stroke-width="1.4"/>';
        $svg[] = '<rect x="92" y="67" width="16" height="10" fill="#fde68a" stroke="#94a3b8" stroke-width="1"/>';

        // Gövde + Kollar + Bacaklar
        $svg[] = '<rect x="66" y="77" width="68" height="82" rx="10" fill="'.$tulumRenk.'" stroke="'.$tulumStroke.'" stroke-width="1.5"/>';
        $svg[] = '<rect x="38" y="80" width="24" height="72" rx="10" fill="'.$tulumRenk.'" stroke="'.$tulumStroke.'" stroke-width="1.4"/>';
        $svg[] = '<rect x="138" y="80" width="24" height="72" rx="10" fill="'.$tulumRenk.'" stroke="'.$tulumStroke.'" stroke-width="1.4"/>';
        $svg[] = '<rect x="70" y="159" width="26" height="92" rx="9" fill="'.$tulumRenk.'" stroke="'.$tulumStroke.'" stroke-width="1.4"/>';
        $svg[] = '<rect x="104" y="159" width="26" height="92" rx="9" fill="'.$tulumRenk.'" stroke="'.$tulumStroke.'" stroke-width="1.4"/>';

        // 1. Baret
        if ($var('baret')) {
            $svg[] = '<path d="M 78 44 A 22 20 0 0 1 122 44 Z" fill="#facc15" stroke="#a16207" stroke-width="1.8"/>';
            $svg[] = '<rect x="73" y="42" width="54" height="5" rx="2.5" fill="#eab308" stroke="#a16207" stroke-width="1.2"/>';
        }
        // 2. Kulaklık
        if ($var('kulaklik')) {
            $svg[] = '<rect x="74" y="43" width="7" height="15" rx="3" fill="#dc2626" stroke="#7f1d1d" stroke-width="1.2"/>';
            $svg[] = '<rect x="119" y="43" width="7" height="15" rx="3" fill="#dc2626" stroke="#7f1d1d" stroke-width="1.2"/>';
        }
        // 3. Koruyucu Gözlük
        if ($var('gozluk')) {
            $svg[] = '<rect x="85" y="44" width="13" height="8" rx="3" fill="#38bdf8" fill-opacity="0.85" stroke="#0369a1" stroke-width="1.3"/>';
            $svg[] = '<rect x="102" y="44" width="13" height="8" rx="3" fill="#38bdf8" fill-opacity="0.85" stroke="#0369a1" stroke-width="1.3"/>';
            $svg[] = '<line x1="98" y1="48" x2="102" y2="48" stroke="#0369a1" stroke-width="1.5"/>';
        }
        // 4. Yüz Siperi
        if ($var('yuz_siperi')) {
            $svg[] = '<rect x="81" y="41" width="38" height="27" rx="6" fill="#bae6fd" fill-opacity="0.45" stroke="#0284c7" stroke-width="1.5" stroke-dasharray="3,2"/>';
        }
        // 5. Kaynak Maskesi
        if ($var('kaynak_maskesi')) {
            $svg[] = '<rect x="81" y="34" width="38" height="35" rx="6" fill="#1e293b" stroke="#0f172a" stroke-width="1.5"/>';
            $svg[] = '<rect x="87" y="44" width="26" height="10" rx="2" fill="#22c55e" stroke="#14532d" stroke-width="1"/>';
        }
        // 6. Toz Maskesi
        if ($var('toz_maskesi')) {
            $svg[] = '<ellipse cx="100" cy="59" rx="11" ry="7" fill="#ffffff" stroke="#0f766e" stroke-width="1.5"/>';
        }
        // 7. Gaz Maskesi
        if ($var('gaz_maskesi')) {
            $svg[] = '<ellipse cx="100" cy="59" rx="12" ry="8" fill="#334155" stroke="#0f172a" stroke-width="1.4"/>';
            $svg[] = '<circle cx="88" cy="61" r="5" fill="#f59e0b" stroke="#78350f" stroke-width="1.2"/>';
            $svg[] = '<circle cx="112" cy="61" r="5" fill="#f59e0b" stroke="#78350f" stroke-width="1.2"/>';
        }
        // 8. Reflektif Yelek
        if ($var('reflektif_yelek')) {
            $svg[] = '<rect x="68" y="79" width="64" height="66" rx="7" fill="#a3e635" stroke="#4d7c0f" stroke-width="1.5"/>';
            $svg[] = '<rect x="68" y="102" width="64" height="7" fill="#e2e8f0" stroke="#64748b" stroke-width="0.8"/>';
            $svg[] = '<rect x="68" y="120" width="64" height="7" fill="#e2e8f0" stroke="#64748b" stroke-width="0.8"/>';
        }
        // 9. Paraşüt Tipi Emniyet Kemeri
        if ($var('emniyet_kemeri')) {
            $svg[] = '<line x1="78" y1="79" x2="90" y2="158" stroke="#dc2626" stroke-width="4"/>';
            $svg[] = '<line x1="122" y1="79" x2="110" y2="158" stroke="#dc2626" stroke-width="4"/>';
            $svg[] = '<rect x="68" y="132" width="64" height="7" rx="2" fill="#dc2626"/>';
            $svg[] = '<circle cx="100" cy="112" r="5" fill="#fbbf24" stroke="#991b1b" stroke-width="1.5"/>';
        }
        // 10. Koruyucu Eldiven
        $elRenk = $var('eldiven') ? '#f97316' : '#fde68a';
        $elStroke = $var('eldiven') ? '#9a3412' : '#94a3b8';
        $svg[] = '<ellipse cx="50" cy="160" rx="11" ry="13" fill="'.$elRenk.'" stroke="'.$elStroke.'" stroke-width="1.5"/>';
        $svg[] = '<ellipse cx="150" cy="160" rx="11" ry="13" fill="'.$elRenk.'" stroke="'.$elStroke.'" stroke-width="1.5"/>';

        // 11 & 12. İş Ayakkabısı / Çizme
        if ($var('cizme')) {
            $svg[] = '<rect x="68" y="218" width="29" height="44" rx="5" fill="#0f766e" stroke="#134e4a" stroke-width="1.5"/>';
            $svg[] = '<rect x="103" y="218" width="29" height="44" rx="5" fill="#0f766e" stroke="#134e4a" stroke-width="1.5"/>';
        } elseif ($var('is_ayakkabisi')) {
            $svg[] = '<rect x="66" y="246" width="32" height="17" rx="6" fill="#1e293b" stroke="#0f172a" stroke-width="1.5"/>';
            $svg[] = '<rect x="102" y="246" width="32" height="17" rx="6" fill="#1e293b" stroke="#0f172a" stroke-width="1.5"/>';
            $svg[] = '<rect x="66" y="254" width="12" height="9" rx="3" fill="#94a3b8"/>';
            $svg[] = '<rect x="122" y="254" width="12" height="9" rx="3" fill="#94a3b8"/>';
        } else {
            $svg[] = '<ellipse cx="82" cy="256" rx="14" ry="8" fill="#cbd5e1" stroke="#94a3b8" stroke-width="1.2"/>';
            $svg[] = '<ellipse cx="118" cy="256" rx="14" ry="8" fill="#cbd5e1" stroke="#94a3b8" stroke-width="1.2"/>';
        }

        $sayi = count($seciliKkd);
        $svg[] = '<text x="100" y="280" text-anchor="middle" font-family="DejaVu Sans, Arial, sans-serif" font-size="9.5" font-weight="bold" fill="#0f766e">'.$sayi.' KKD Seçili</text>';
        $svg[] = '</svg>';

        return implode("\n", $svg);
    }

    /**
     * 10 Hazır Sektörel İş Yapım Metodu + JSA (RAMS) Şablonu.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function hazirSablonlar(): array
    {
        $adim = function (int $sira, string $ad, string $nasil, string $tehlike, string $sonuc, int $bO, int $bS, string $onlem, int $kO, int $kS, string $sorumlu): array {
            $bas = static::riskHesapla($bO, $bS);
            $kal = static::riskHesapla($kO, $kS);

            return [
                'sira' => (string) $sira,
                'is_adimi' => $ad,
                'nasil_yapilir' => $nasil,
                'tehlikeler' => $tehlike,
                'sonuclar' => $sonuc,
                'bas_o' => $bO,
                'bas_s' => $bS,
                'bas_skor' => $bas['skor'],
                'baslangic_risk' => $bas['etiket'],
                'kontrol_tedbirleri' => $onlem,
                'kal_o' => $kO,
                'kal_s' => $kS,
                'kal_skor' => $kal['skor'],
                'kalinti_risk' => $kal['etiket'],
                'sorumlu' => $sorumlu,
            ];
        };

        return [
            'iskele_cephe' => [
                'kod' => 'RAMS-ISK-01',
                'baslik' => 'İskelede Cephe Çalışması (RAMS / JSA)',
                'kisa' => '5 adım · Yüksekte çalışma · Cephe/sıva/boya',
                'kapsam' => 'TS EN 12810-12811 standartlarına uygun cephe iskelesinde çalışma öncesi kontrol, malzeme çıkarımı, çalışma ve söküm faaliyetlerini kapsar.',
                'yer' => 'Dış Cephe / İskele Çalışma Alanı',
                'ekip_sayisi' => '4',
                'kkd' => ['baret', 'gozluk', 'eldiven', 'emniyet_kemeri', 'is_ayakkabisi', 'reflektif_yelek'],
                'izinler' => ['yuksekte_calisma'],
                'ekipman' => 'TS EN 12810 cephe iskelesi, çift lanyardlı paraşüt kemer, dikey yaşam hattı, alet bağlama ipi, güvenlik bariyeri ve ikaz levhaları.',
                'acil_durum' => 'Yüksekten düşme veya kemerde askıda kalma hâlinde 112 aranır, yüksekte kurtarma kiti ile en geç 15 dk içinde indirme yapılır, bölge güvenlik şeridiyle korunur.',
                'adimlar' => [
                    $adim(1, 'Alan güvenliği ve iş izni kontrolü', 'İskele çevresi en az 2 m güvenlik şeridiyle kapatılır, yeşil iskele onay etiketi ve hava durumu (rüzgâr <40 km/s) kontrol edilir.', 'Yetkisiz giriş, rüzgârlı hava, onaysız iskele', 'İskele devrilmesi, yaya yaralanması', 4, 5, 'Yüksekte çalışma izni alınır, iskele kontrol formu imzalanır, alt geçiş kapatılır.', 1, 5, 'Saha Mühendisi / İGU'),
                    $adim(2, 'İskeleye çıkış ve bağlantı', 'İç merdivenden üç nokta temasıyla çıkılır, çıkış kapakları kapatılır.', 'Merdivenden kayma, kapak açık bırakma', 'Yüksekten düşme, kırık', 4, 4, 'Kaymaz tabanlı ayakkabı giyilir, malzeme elde taşınmaz, kapak kapalı tutulur.', 1, 4, 'Formen'),
                    $adim(3, 'Malzeme ve el aleti çıkarımı', 'Malzemeler sertifikalı halatlı makara veya yük asansörü ile çıkarılır.', 'Malzeme düşmesi, aşırı yükleme', 'Alttaki çalışana çarpma, platform çökmesi', 4, 4, 'Platform yük kapasitesi aşılmaz, el aletleri kemere bağlanır, tekmelik kontrol edilir.', 1, 4, 'Ekip Başı'),
                    $adim(4, 'Cephe uygulaması (sıva/boya/montaj)', 'Korkuluk içinde kalarak çalışma yapılır; dışa uzanma gerektiren noktalarda kemer ankraja bağlanır.', 'Korkuluktan sarkma, göz sıçraması', 'Düşme, kimyasal göz tahrişi', 4, 5, 'Ana/ara korkuluk sökülmez, emniyet kemeri yaşam hattına takılır, gözlük kullanılır.', 1, 5, 'Usta / Operatör'),
                    $adim(5, 'İş bitimi ve alan temizliği', 'Artık malzeme ve el aletleri indirilir, çalışma alanı temizlenip izin kapatılır.', 'Platformda bırakılan malzeme rüzgârla düşmesi', 'Baş yaralanması', 3, 4, 'Gün sonu platform tamamen boşaltılır, alt bariyerler kontrol edilir.', 1, 4, 'Formen'),
                ],
            ],
            'kaynak_kesme' => [
                'kod' => 'RAMS-KAY-02',
                'baslik' => 'Kaynak ve Kesme İşi (Sıcak Çalışma)',
                'kisa' => '4 adım · Ateşli iş · Yangın & duman kontrolü',
                'kapsam' => 'Elektrik ark, gazaltı (MIG/MAG/TIG) kaynak ve spiral kesme-taşlama işlerindeki yangın, elektrik, duman ve yanık tehlikelerini kapsar.',
                'yer' => 'Kaynak Atölyesi / Saha Sıcak Çalışma Alanı',
                'ekip_sayisi' => '2',
                'kkd' => ['kaynak_maskesi', 'yuz_siperi', 'toz_maskesi', 'eldiven', 'is_ayakkabisi', 'kulaklik'],
                'izinler' => ['atesli_is'],
                'ekipman' => 'Kaynak makinesi (VRD/topraklamalı), spiral kesici (koruyuculu), yanmaz kaynak battaniyesi, 2×6 kg KKT yangın söndürücü, seyyar duman emici.',
                'acil_durum' => 'Yangın durumunda enerji kesilip 6 kg KKT tüple müdahale edilir, 112 aranır; elektrik çarpmasında önce şalter kapatılır; yanıkta 15 dk soğuk su uygulanır.',
                'adimlar' => [
                    $adim(1, 'Sıcak çalışma izni ve yangın hazırlığı', '10 m yarıçapındaki yanıcı/parlayıcılar kaldırılır, kaldırılamayanlar yanmaz örtüyle kapatılır.', 'Kıvılcımın yanıcı malzemeyi tutuşturması', 'Yangın ve patlama', 4, 5, 'Ateşli çalışma izni alınır, 2 adet dolu yangın tüpü ve yangın gözcüsü hazır bulundurulur.', 1, 5, 'İSG Uzmanı / Formen'),
                    $adim(2, 'Ekipman ve kablo kontrolü', 'Kaynak penseleri, topraklama maşası, spiral muhafazası ve kablolar kontrol edilir.', 'Kaçak akım, koruyucusuz disk kırılması', 'Elektrik çarpması, parça fırlaması', 4, 5, '30 mA kaçak akım röleli pano kullanılır, hasarlı kablo ve son kullanma tarihi geçmiş disk kullanılmaz.', 1, 5, 'Kaynakçı'),
                    $adim(3, 'Kesme, taşlama ve kaynak uygulaması', 'Lokal duman emiş çalıştırılarak kaynak paravanı arkasında çalışma yapılır.', 'UV/IR ark ışını, kaynak dumanı, sıcak cüruf yanığı', 'Göz kamaşması, solunum tahrişi, yanık', 4, 4, 'Otomatik kararan kaynak maskesi, deri önlük/eldiven, FFP2 maske ve paravan kullanılır.', 1, 4, 'Kaynakçı'),
                    $adim(4, 'İş bitimi 30–60 dk yangın gözetimi', 'Enerji kesilir, sıcak parçalar işaretlenir ve en az 30 dk içten yanma kontrolü yapılır.', 'Gizli közlenme sonucu geç başlayan yangın', 'Tesis yangını', 3, 5, 'Termal/görsel kontrol sonrası sıcak çalışma izni kapatılır.', 1, 5, 'Yangın Gözcüsü'),
                ],
            ],
            'kapali_alan_tank' => [
                'kod' => 'RAMS-KAP-03',
                'baslik' => 'Kapalı Alanda (Tank / Kuyu) Çalışma',
                'kisa' => '5 adım · Gaz ölçümü · Gözcü & kurtarma tripodu',
                'kapsam' => 'Tank, silo, menhol, kuyu ve boru içi bakım/temizlik faaliyetlerinde oksijen yetersizliği, zehirli/patlayıcı gaz ve kurtarma adımlarını kapsar.',
                'yer' => 'Tank / Silo / Menhol İçi',
                'ekip_sayisi' => '3',
                'kkd' => ['baret', 'gaz_maskesi', 'emniyet_kemeri', 'eldiven', 'cizme', 'is_tulumu'],
                'izinler' => ['kapali_alan', 'elektrik'],
                'ekipman' => 'Kalibrasyonlu 4-gaz dedektörü (O₂, LEL, CO, H₂S), cebri fan, kurtarma tripodu & vinç, ATEX 24V el feneri, telsiz, LOTO kilit seti.',
                'acil_durum' => 'Gaz alarmı veya bayılmada gözcü ASLA tek başına içeri girmez; tripodla dışarıdan kurtarma başlatılır, 112 ve kurtarma ekibi çağrılır.',
                'adimlar' => [
                    $adim(1, 'Hat izolasyonu ve LOTO', 'Tanka bağlı tüm sıvı/gaz hatları kör flanşla ayrılır, karıştırıcı/pompa şalterleri kilitlenir.', 'İçeri akışkan/gaz gelmesi, karıştırıcı çalışması', 'Boğulma, kimyasal yanık, ezilme', 4, 5, 'Çift blok-tahliye veya kör flanş takılır, kişisel LOTO kilidi vurulur.', 1, 5, 'Bakım Sorumlusu'),
                    $adim(2, 'Havalandırma ve 4-gaz ölçümü', 'Cebri havalandırma ile temiz hava verilir; üst-orta-alt seviyede O₂ (%19,5–23,5), LEL (<%10), CO, H₂S ölçülür.', 'Oksijen eksikliği, zehirli veya patlayıcı atmosfer', 'Bilinç kaybı, ölüm, patlama', 5, 5, 'Kalibrasyonlu gaz dedektörü ile giriş öncesi ve sürekli ölçüm yapılır; limit dışı giriş yasaktır.', 1, 5, 'Yetkili Ölçümcü / İGU'),
                    $adim(3, 'Kurtarma düzeneği ve gözcü yerleşimi', 'Giriş ağzına kurtarma tripodu kurulur, eğitilmiş gözcü telsizle kapıda sabitlenir.', 'Acil durumda tahliye edilememe', 'Gecikmiş müdahale sonucu ölüm', 4, 5, 'Çalışan tripod halatına bağlı kemer giyer, gözcü görev yerini terk etmez.', 1, 5, 'Gözcü'),
                    $adim(4, 'Kapalı alan içi bakım/temizlik', '24V ATEX aydınlatma ve kıvılcımsız el aleti ile kısa periyotlarla çalışılır.', 'Elektrik çarpması, ısı stresi, kıvılcım', 'Çarpılma, parlama', 4, 5, 'Yalnız 24V/ATEX ekipman kullanılır, 20–30 dk aralıklarla mola verilir.', 1, 5, 'Operatör'),
                    $adim(5, 'Çıkış, personel sayımı ve izin kapama', 'Tüm personel ve el aletleri çıkarılır, menhol kapağı kapatılıp LOTO çözülür.', 'İçeride personel/malzeme unutulması', 'Mahsur kalma', 3, 5, 'Giriş-çıkış imza föyü tam sayımla kontrol edilip izin kapatılır.', 1, 5, 'Saha Sorumlusu'),
                ],
            ],
            'elektrik_pano' => [
                'kod' => 'RAMS-ELK-04',
                'baslik' => 'Elektrik Panosunda Bakım ve LOTO',
                'kisa' => '5 adım · 5 Altın Kural · Ark flaşı & LOTO',
                'kapsam' => 'AG/OG elektrik dağıtım panolarında bakım, arıza giderme ve şalter değişiminde 5 Altın Kural ve LOTO uygulamasını kapsar.',
                'yer' => 'Ana Dağıtım / Kompanzasyon Panosu',
                'ekip_sayisi' => '2',
                'kkd' => ['baret', 'yuz_siperi', 'eldiven', 'is_ayakkabisi', 'is_tulumu'],
                'izinler' => ['elektrik'],
                'ekipman' => 'LOTO asma kilit & etiket seti, CAT IV gerilim kontrol dedektörü, 1000V izole el aletleri, yalıtkan paspas (EN 61111), yalıtkan eldiven (Class 0).',
                'acil_durum' => 'Elektrik çarpmasında şalter kapatılır veya yalıtkan kurtarma kancasıyla ayrılır, 112 aranır, gerekirse KPR başlatılır; elektrik yangınında yalnız CO₂ tüp kullanılır.',
                'adimlar' => [
                    $adim(1, 'Elektrik izni ve yetki doğrulaması', 'Yalnız EKAT/elektrik yetkili personel görevlendirilir, pano önü yalıtkan paspasla hazırlanır.', 'Yetkisiz müdahale', 'Elektrik çarpması, ark flaşı', 4, 5, 'Elektrik çalışma izni açılır, ikinci gözcü bulundurulur.', 1, 5, 'Elektrik Mühendisi'),
                    $adim(2, 'Enerji kesme ve kilitleme-etiketleme (LOTO)', 'Ana kesici açılır, kesiciye kişisel LOTO kilidi ve uyarı etiketi takılır.', 'Başkası tarafından yanlışlıkla enerji verilmesi', 'Ölümcül elektrik çarpması', 5, 5, 'Her çalışan kendi kilidini takar, anahtar yalnız kendisinde kalır.', 1, 5, 'Elektrik Teknisyeni'),
                    $adim(3, 'Gerilim yokluğu testi (Test-Ölç-Test)', 'Dedektör canlı kaynakta test edilir, panoda faz-faz ve faz-toprak 0V doğrulanır.', 'Gizli besleme, kondansatör yükü', 'Çarpılma, kısa devre arkı', 4, 5, 'Kompanzasyon kondansatörleri deşarj edilir, 0V test edilmeden dokunulmaz.', 1, 5, 'Elektrik Teknisyeni'),
                    $adim(4, 'Topraklama ve bakım işlemi', '1000V izole el aletleri ve ark koruyucu yüz siperi ile sıkılaştırma/değişim yapılır.', 'Kısa devre, metal alet düşmesi', 'Ark yanığı', 4, 5, 'Saat/yüzük çıkarılır, izole eldiven ve 1000V alet kullanılır.', 1, 5, 'Elektrik Teknisyeni'),
                    $adim(5, 'Kontrol ve kontrollü enerjilendirme', 'Pano içinde alet kalmadığı kontrol edilir, kapak kapatılıp kilitler sökülür ve enerji verilir.', 'Pano içinde unutulan alet nedeniyle patlama', 'Ark patlaması', 3, 5, 'Çift kişi son kontrolü sonrası kapak kapalıyken enerji verilir.', 1, 5, 'Elektrik Mühendisi'),
                ],
            ],
            'vinc_kaldirma' => [
                'kod' => 'RAMS-VNC-05',
                'baslik' => 'Vinçle Ağır Yük Kaldırma Operasyonu',
                'kisa' => '5 adım · Sapan kontrolü · İşaretçi & yasak bölge',
                'kapsam' => 'Mobil vinç, kule vinç veya gezer köprülü tavan vinci ile yük kaldırma, taşıma ve indirme operasyonlarını kapsar.',
                'yer' => 'Yükleme Sahası / Üretim Holü',
                'ekip_sayisi' => '3',
                'kkd' => ['baret', 'reflektif_yelek', 'eldiven', 'is_ayakkabisi'],
                'izinler' => ['kaldirma'],
                'ekipman' => 'Periyodik kontrollü vinç, sertifikalı bez/çelik sapan ve mapalar, 2 adet kılavuz halat (tag-line), alan bariyerleri ve ikaz konileri.',
                'acil_durum' => 'Yük salınımı veya sapan hasarında alan derhâl boşaltılır, yük kontrollü yere indirilir; sıkışma/ezilmede 112 aranır.',
                'adimlar' => [
                    $adim(1, 'Kaldırma planı, zemin ve belge kontrolü', 'Yük ağırlığı, vinç kapasite diyagramı, periyodik muayene ve operatör belgesi doğrulanır.', 'Zemin çökmesi, kapasite aşımı', 'Vinç devrilmesi', 4, 5, 'Destek ayakları altına geniş takoz konur, rüzgâr hızı kontrol edilir, kaldırma izni alınır.', 1, 5, 'Kaldırma Sorumlusu'),
                    $adim(2, 'Sapan ve kanca emniyet mandalı kontrolü', 'Sapan dikişleri, mapa pimleri ve kanca emniyet mandalı incelenir.', 'Yırtık sapan kopması, yükün kancadan kurtulması', 'Yük düşmesi, ölüm', 4, 5, 'Etiketsiz/hasarlı sapan imha edilir, keskin köşelere koruyucu ped konur.', 1, 5, 'Sapancı / İşaretçi'),
                    $adim(3, 'Kaldırma bölgesinin bariyerlenmesi', 'Yük güzergâhı şeritle kapatılır, yetkisiz kişiler uzaklaştırılır.', 'Askıdaki yük altına girme', 'Ezilme, ölüm', 4, 5, 'Yük altından geçiş kesinlikle yasaklanır, sesli uyarı verilir.', 1, 5, 'İşaretçi'),
                    $adim(4, 'Deneme kaldırma ve yönlendirme', 'Yük 20 cm kaldırılıp denge ve fren testi yapılır; kılavuz halatla taşınır.', 'Yükün dönmesi, ele sıkışma, enerji hattına temas', 'Uzuv ezilmesi, elektrik çarpması', 4, 5, 'Yük elle tutulmaz kılavuz halat kullanılır; tek işaretçi komut verir.', 1, 5, 'Vinç Operatörü'),
                    $adim(5, 'Yükün indirilmesi ve sapan çözme', 'Yük düz takozlar üzerine indirilir, gerginlik tamamen alındıktan sonra sapanlar çözülür.', 'Yükün kayması, ayak/el sıkışması', 'Ezilme, kırık', 3, 4, 'Takozlama tamamlanmadan sapan çözülmez, ayaklar yük altından uzak tutulur.', 1, 4, 'Sapancı'),
                ],
            ],
            'kazi_calismasi' => [
                'kod' => 'RAMS-KAZ-06',
                'baslik' => 'Kazı ve Hendek Çalışması',
                'kisa' => '4 adım · Altyapı tespiti · İksa & şev güvenliği',
                'kapsam' => '1,25 m ve üzeri derinlikteki temel, altyapı ve kanal kazılarında göçük, yeraltı hattı hasarı ve kenar düşme risklerini kapsar.',
                'yer' => 'Şantiye Kazı / Altyapı Hattı',
                'ekip_sayisi' => '4',
                'kkd' => ['baret', 'reflektif_yelek', 'eldiven', 'is_ayakkabisi', 'cizme'],
                'izinler' => ['kazi'],
                'ekipman' => 'Yeraltı kablo/boru dedektörü, iksa panelleri, çıkış merdiveni, kenar korkuluk/bariyer, dalgıç su pompası.',
                'acil_durum' => 'Göçük durumunda iş makinesiyle rastgele kazı yapılmaz; elle ve kurtarma ekibiyle müdahale edilir, 112/AFAD aranır; doğalgaz kaçağında 187 aranıp bölge boşaltılır.',
                'adimlar' => [
                    $adim(1, 'Altyapı hat tespiti ve kazı izni', 'Elektrik, doğalgaz, su ve fiber hat projeleri incelenir, dedektörle tarama yapılır.', 'Yeraltı elektrik/doğalgaz hattının kopması', 'Patlama, elektrik çarpması', 4, 5, 'Kazı izni alınır, hat yakınlarında son 1 m elle kazılır.', 1, 5, 'Şantiye Şefi'),
                    $adim(2, 'Mekanik kazı ve hafriyat depolama', 'İş makinesi manevra alanında işaretçi bulunur; çıkan toprak kenardan en az 1 m uzağa yığılır.', 'Kepçe çarpması, kenar yüküyle göçük', 'Ezilme, toprak altında kalma', 4, 5, 'Makine çalışma yarıçapına girilmez, kenara malzeme/araç yaklaştırılmaz.', 1, 5, 'Operatör / İşaretçi'),
                    $adim(3, 'Şev / iksa ve hendek içi çalışma', '1,5 m üzeri kazılarda uygun şev açısı veya iksa kurulur, her 15 m’de çıkış merdiveni konur.', 'Toprak kayması / göçük, merdivensiz mahsur kalma', 'Boğulma, ağır yaralanma', 5, 5, 'İksasız/şevsiz hendeğe girilmez; yağmur sonrası ve her sabah zemin kontrol edilir.', 1, 5, 'Formen'),
                    $adim(4, 'Kenar bariyerleme ve gece işaretleme', 'Kazı çevresi rijit korkuluk ve ışıklı reflektörlerle kapatılır.', 'Gece/dalgınlıkla çukura düşme', 'Kırık, kafa travması', 3, 4, 'Tüm kenarlar sürekli bariyerlenir, geçitlerde korkuluklu köprü kullanılır.', 1, 4, 'Saha Sorumlusu'),
                ],
            ],
            'makine_bakim' => [
                'kod' => 'RAMS-BAK-07',
                'baslik' => 'Makine Bakım ve Arıza Müdahalesi (LOTO)',
                'kisa' => '4 adım · Enerji izolasyonu · Artık enerji tahliyesi',
                'kapsam' => 'Üretim makineleri, konveyörler, presler ve döner ekipmanlarda planlı bakım veya sıkışma giderme müdahalelerini kapsar.',
                'yer' => 'Üretim Hattı / Bakım Alanı',
                'ekip_sayisi' => '2',
                'kkd' => ['gozluk', 'eldiven', 'is_ayakkabisi', 'kulaklik', 'is_tulumu'],
                'izinler' => ['elektrik'],
                'ekipman' => 'LOTO kilit & çoklayıcı mandal seti, basınç boşaltma vanası kilidi, kalıp emniyet takozu, izole el aletleri.',
                'acil_durum' => 'Sıkışma/ezilmede acil stopa basılır, makine ters yönde çalıştırılmadan kurtarma ve 112 sevk süreci başlatılır.',
                'adimlar' => [
                    $adim(1, 'Duruş bildirimi ve enerji kesme (LOTO)', 'Makine durdurulur; elektrik, pnömatik ve hidrolik ana vanaları kapatılıp kilitlenir.', 'Makinenin beklenmedik çalışması', 'Sıkışma, uzuv kaybı, ölüm', 5, 5, 'Kişisel LOTO kilidi + etiket takılır, başlatma butonuna basarak 0 enerji doğrulanır.', 1, 5, 'Bakım Teknisyeni'),
                    $adim(2, 'Artık enerjinin tahliyesi ve mekanik blokaj', 'Hava/yağ basıncı sıfırlanır, asılı kalıp/parça altına mekanik emniyet takozu yerleştirilir.', 'Basınçlı yağ fışkırması, üst kalıbın düşmesi', 'Ağır ezilme, göz yaralanması', 4, 5, 'Manometre sıfır görülür, mekanik takoz konmadan gövde altına girilmez.', 1, 5, 'Bakım Teknisyeni'),
                    $adim(3, 'Parça sökme, yağlama ve onarım', 'Uygun el aleti ve kaldırma ekipmanıyla arızalı parça değiştirilir.', 'Keskin kenar, sıcak parça, ağır parça düşmesi', 'Kesik, yanık, burkulma', 3, 4, 'Kesilmez eldiven, gözlük ve caraskal kullanılır; sıcak parçanın soğuması beklenir.', 1, 4, 'Bakım Ekibi'),
                    $adim(4, 'Koruyucu montajı, test ve teslim', 'Tüm muhafaza ve emniyet sviçleri takılır, alan kontrol edilip LOTO kaldırılır ve test edilir.', 'Koruyucusuz makinenin üretime verilmesi', 'Operatör kazası', 4, 5, 'Muhafaza ve acil stop testi yapılmadan makine üretime teslim edilmez.', 1, 5, 'Bakım / Üretim Amiri'),
                ],
            ],
            'forklift_yukleme' => [
                'kod' => 'RAMS-FRK-08',
                'baslik' => 'Forkliftle Yükleme ve Boşaltma',
                'kisa' => '4 adım · Yaya ayrımı · Kamyon takozlama',
                'kapsam' => 'Depo, yükleme rampası ve sevkiyat sahasında forklift ile palet yükleme, istifleme ve araç boşaltma işlerini kapsar.',
                'yer' => 'Sevkiyat Rampası / Depo Koridoru',
                'ekip_sayisi' => '2',
                'kkd' => ['reflektif_yelek', 'is_ayakkabisi', 'baret', 'eldiven'],
                'izinler' => [],
                'ekipman' => 'Periyodik kontrollü forklift (mavi spot, tepe lambası, geri vites alarmı), tekerlek takozları, rampa emniyet kilitleri.',
                'acil_durum' => 'Forklift devrilmesinde operatör atlamaz, emniyet kemeri takılı direksiyona tutunur; çarpma hâlinde 112 aranır.',
                'adimlar' => [
                    $adim(1, 'Günlük forklift ve rampa kontrolü', 'Fren, direksiyon, çatal kilidi, ikaz lambaları kontrol edilir; kamyon tekerleklerine takoz konur.', 'Arızalı fren, kamyonun rampadan erken ayrılması', 'Forkliftin rampadan düşmesi', 4, 5, 'Günlük kontrol formu doldurulur, sürücü anahtarı alınır ve tekerlek takozu yerleştirilir.', 1, 5, 'Forklift Operatörü'),
                    $adim(2, 'Yük alma ve denge kontrolü', 'Yük ağırlığı kapasite diyagramına göre doğrulanır, çatallar tam girip hafif geriye yatırılır.', 'Dengesiz yük devrilmesi, aşırı yük', 'Malzeme düşmesi, devrilme', 4, 4, 'Hasarlı palet streçlenir/değiştirilir, çatallar yerden 15 cm yükseklikte taşınır.', 1, 4, 'Forklift Operatörü'),
                    $adim(3, 'Koridor ve rampa içi seyir', '10 km/s hız sınırıyla, görüşü kapatan yükte geri geri ve köşelerde korna çalarak ilerlenir.', 'Yayaya çarpma, raf çarpması', 'Ağır yaralanma, raf çökmesi', 4, 5, 'Emniyet kemeri takılır, yaya-forklift yolları ayrılır, mavi uyarı ışığı aktif tutulur.', 1, 5, 'Forklift Operatörü'),
                    $adim(4, 'İstifleme ve park etme', 'Yük rafa düzgün yerleştirilir; iş bitiminde çatallar yere indirilir, el freni çekilip kontak kapatılır.', 'Yüksekten palet kayması, yetkisiz kullanım', 'Ezilme, kaza', 3, 4, 'Kontak anahtarı üzerinde bırakılmaz, forklift belirlenen park/şarj alanına alınır.', 1, 4, 'Depo Sorumlusu'),
                ],
            ],
            'kimyasal_aktarma' => [
                'kod' => 'RAMS-KIM-09',
                'baslik' => 'Kimyasal Madde Aktarma ve Dozajlama',
                'kisa' => '4 adım · GBF kontrolü · Sıçrama & döküntü kiti',
                'kapsam' => 'Asit, baz, solvent ve proses kimyasallarının IBC/varil/bidonlardan aktarım pompasıyla transferini kapsar.',
                'yer' => 'Kimyasal Depo / Dozajlama Alanı',
                'ekip_sayisi' => '2',
                'kkd' => ['gozluk', 'yuz_siperi', 'gaz_maskesi', 'eldiven', 'is_tulumu', 'cizme'],
                'izinler' => [],
                'ekipman' => 'Kimyasala uyumlu aktarım pompası, %110 taşma tavası, statik topraklama pensesi (yanıcılar için), acil göz/vücut duşu, kimyasal döküntü kiti.',
                'acil_durum' => 'Göz/cilt temasında en az 15–20 dk acil göz/vücut duşu uygulanır, GBF ile 112/hastaneye sevk edilir; döküntüde alan kapatılıp döküntü kitiyle toplanır.',
                'adimlar' => [
                    $adim(1, 'GBF, etiket ve uyumluluk kontrolü', 'Türkçe GBF Bölüm 7–8–10 incelenir; aktarım kabının temiz ve maddeyle uyumlu olduğu doğrulanır.', 'Uyumsuz kimyasalların karışması (örn. asit + hipoklorit)', 'Zehirli gaz çıkışı, ekzotermik patlama', 4, 5, 'TRGS 510 uyumluluk matrisi kontrol edilir, etiketsiz kap kullanılmaz.', 1, 5, 'Kimya / Proses Sorumlusu'),
                    $adim(2, 'Havalandırma, topraklama ve göz duşu testi', 'Lokal emiş açılır, yanıcı sıvılarda iki kap arası eşpotansiyel topraklama bağlanır, göz duşu kontrol edilir.', 'Buhar birikimi, statik kıvılcım parlaması', 'Yangın, zehirlenme', 4, 5, 'ATEX pompa ve topraklama pensesi kullanılır, ateşleme kaynakları uzaklaştırılır.', 1, 5, 'Operatör'),
                    $adim(3, 'Pompa ile kapalı aktarım', 'Elle bidon eğmeden aktarım pompası ve taşma tavası üzerinde transfer yapılır.', 'Sıvı sıçraması, taşma, soluma', 'Kimyasal göz/cilt yanığı', 4, 4, 'Tam kapalı gözlük + yüz siperi + kimyasal eldiven + uygun filtreli maske takılır.', 1, 4, 'Operatör'),
                    $adim(4, 'Kapak kapama, etiketleme ve atık yönetimi', 'Yeni kap GHS etiketiyle etiketlenir, pompa temizlenip kontamine emiciler tehlikeli atığa atılır.', 'Etiketsiz kimyasalın yanlış kullanımı', 'Zehirlenme, yanlış karışım', 3, 4, 'Her aktarım kabına madde adı ve GHS uyarı etiketi yapıştırılır.', 1, 4, 'Operatör'),
                ],
            ],
            'cati_calismasi' => [
                'kod' => 'RAMS-CAT-10',
                'baslik' => 'Çatıda Çalışma, Bakım ve Panel Montajı',
                'kisa' => '4 adım · Kırılgan çatı / ışıklık · Yaşam hattı',
                'kapsam' => 'Endüstriyel çatı, sandviç panel, oluk temizliği ve güneş paneli (GES) bakım/montaj işlerindeki düşme ve ışıklık kırılma risklerini kapsar.',
                'yer' => 'Fabrika / Bina Çatısı',
                'ekip_sayisi' => '3',
                'kkd' => ['baret', 'emniyet_kemeri', 'eldiven', 'is_ayakkabisi', 'gozluk', 'reflektif_yelek'],
                'izinler' => ['yuksekte_calisma'],
                'ekipman' => 'Yatay yaşam hattı (EN 795), şok emicili lanyard, ışıklık koruma kafesi/yürüme yolu kalası, kenar korkuluk, anemometre.',
                'acil_durum' => 'Çatıdan düşme veya askıda kalmada 112 aranır, kurtarma planı devreye alınır; ani rüzgâr/yağmur/şimşekte çalışma derhâl durdurulup çatı boşaltılır.',
                'adimlar' => [
                    $adim(1, 'Hava durumu, çatı dayanımı ve izin kontrolü', 'Rüzgâr (<35 km/s), ıslaklık/buzlanma ve ışıklık (polikarbon) bölgeleri kontrol edilir.', 'Kaygan çatı, şiddetli rüzgâr', 'Yüksekten düşme', 4, 5, 'Yüksekte çalışma izni alınır, olumsuz hava koşullarında çatıya çıkılmaz.', 1, 5, 'Saha Sorumlusu / İGU'),
                    $adim(2, 'Güvenli erişim ve yaşam hattı bağlantısı', 'Kafesli/sabit çatı merdiveni veya manlift ile çıkılır, çatıya adım atmadan yaşam hattına bağlanılır.', 'Çıkış anında korumasız kenar', 'Yüksekten düşme, ölüm', 5, 5, 'EN 795 sertifikalı yaşam hattı ve çift kancalı emniyet kemeri kesintisiz bağlı tutulur.', 1, 5, 'Ekip Başı'),
                    $adim(3, 'Işıklık koruması ve çatı üzeri çalışma', 'Kırılgan ışıklıkların üzerine basılmaz; yürüme yolları ve koruma kafesleri kullanılır.', 'Işıklığın kırılması sonucu bina içine düşme', 'Ölümcül düşme', 5, 5, 'Tüm ışıklıklar bariyer/kafesle kapatılır, aşık hizasından ve yürüme kalasından yürünür.', 1, 5, 'Teknisyen'),
                    $adim(4, 'Malzeme sabitleme ve iş bitimi', 'Sökülen sac/vidalar rüzgârla uçmayacak şekilde toplanıp çatıdan indirilir.', 'Rüzgârla malzeme uçması', 'Aşağıdaki kişilerin yaralanması', 3, 4, 'Tüm serbest malzeme bağlanır, iş bitimi çatı temizlenip erişim kilitlenir.', 1, 4, 'Ekip Başı'),
                ],
            ],
        ];
    }
}
