<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 4mm 5mm 4mm 5mm; }
    * { font-family: DejaVu Sans, sans-serif; }
    body { margin: 0; color: #0f172a; font-size: 8.4px; line-height: 1.24; }
    .sayfa-kapsa { position: relative; height: 199mm; margin: 0; padding: 0; }
    .sayfa-kir { page-break-before: always; }
    .sayfa-alt-imza { position: absolute; left: 0; right: 0; bottom: 0; }
    .ust-serit { width: 100%; border-collapse: collapse; margin-bottom: 5px; border: 1px solid #cbd5e1; }
    .ust-serit td { padding: 4.5px 7px; vertical-align: middle; }
    .ust-logo { width: 16%; text-align: center; border-right: 1px solid #cbd5e1; }
    .ust-logo img { max-height: 32px; max-width: 122px; }
    .ust-baslik { text-align: center; border-right: 1px solid #cbd5e1; }
    .ust-baslik h1 { margin: 0; font-size: 13px; color: #1e3a8a; letter-spacing: .2px; }
    .ust-baslik .alt { font-size: 8.8px; color: #334155; margin-top: 2px; font-weight: bold; }
    .ust-firma-logo { width: 11%; text-align: center; border-right: 1px solid #cbd5e1; }
    .ust-firma-logo img { max-height: 32px; max-width: 86px; }
    .ust-meta { width: 25%; font-size: 7.4px; line-height: 1.42; }
    .kunye { width: 100%; border-collapse: collapse; margin-bottom: 5px; font-size: 7.8px; }
    .kunye td { border: 1px solid #cbd5e1; padding: 3.2px 6px; }
    .kunye td.e { background: #f1f5f9; font-weight: bold; color: #334155; width: 12%; }
    .ozet-serit { width: 100%; border-collapse: collapse; margin-bottom: 5px; font-size: 7.5px; }
    .ozet-serit th { background: #1e3a8a; color: #fff; padding: 3px 5px; border: 1px solid #1e3a8a; font-weight: bold; text-align: center; }
    .ozet-serit td { border: 1px solid #cbd5e1; padding: 3.5px 5px; text-align: center; font-weight: bold; }
    table.matris { width: 100%; border-collapse: collapse; font-size: 7.6px; line-height: 1.24; table-layout: fixed; }
    table.matris th, table.matris td { border: 1px solid #94a3b8; padding: 3.2px 2.8px; vertical-align: middle; word-wrap: break-word; }
    table.matris thead th { background: #1e3a8a; color: #fff; text-align: center; font-weight: bold; font-size: 7.1px; padding: 3.5px 1.8px; }
    table.matris thead tr.alt-baslik th { background: #e2e8f0; color: #0f172a; font-size: 5.9px; padding: 1.8px 0; width: 1.275%; white-space: nowrap; overflow: hidden; }
    table.matris tr { page-break-inside: avoid; }
    table.matris tr.kat-baslik td { background: #eff6ff; color: #1e3a8a; font-weight: bold; font-size: 7.8px; text-align: left; padding: 3.8px 6px; }
    table.matris td.no { text-align: center; font-weight: bold; color: #475569; }
    table.matris td.konu { text-align: left; }
    table.matris td.yontem { text-align: center; font-weight: bold; font-size: 7px; }
    table.matris td.y-uzaktan { background: #dbeafe; color: #1d4ed8; }
    table.matris td.y-yuz_yuze { background: #dcfce7; color: #15803d; }
    table.matris td.y-karma { background: #ede9fe; color: #6d28d9; }
    table.matris td.pg { text-align: center; font-weight: bold; font-size: 6.3px; padding: 1.5px 0; width: 1.275%; white-space: nowrap; overflow: hidden; }
    table.matris td.p-dolu { background: #fef3c7; color: #92400e; }
    table.matris td.g-dolu { background: #dcfce7; color: #166534; }
    table.matris td.g-gecik { background: #fee2e2; color: #b91c1c; }
    table.matris td.durum { text-align: center; font-weight: bold; font-size: 6.9px; }
    .yasal-not { margin-bottom: 5px; padding: 4px 8px; background: #f8fafc; border: 1px solid #cbd5e1; font-size: 7.1px; color: #334155; line-height: 1.34; }
    table.imza { width: 100%; border-collapse: collapse; margin-top: 0; page-break-inside: avoid; }
    table.imza td { width: 33.33%; border: 1px solid #94a3b8; padding: 4.5px 8px; text-align: center; vertical-align: top; height: 62px; font-size: 7.8px; }
    table.imza .rol { font-weight: bold; color: #1e3a8a; display: block; margin-bottom: 2px; }
    table.imza .ad { font-weight: bold; color: #0f172a; display: block; }
    table.imza .belge { font-size: 6.9px; color: #475569; display: block; margin-bottom: 3px; }
    table.imza img { max-height: 32px; max-width: 112px; display: block; margin: 1px auto 0; }
    .hash-alt { margin-top: 4px; font-size: 6.8px; color: #64748b; text-align: right; font-family: DejaVu Sans Mono, monospace; }
</style>
</head>
<body>
@php
    $ayKisa = ['OCA', 'ŞUB', 'MAR', 'NİS', 'MAY', 'HAZ', 'TEM', 'AĞU', 'EYL', 'EKİ', 'KAS', 'ARA'];
    $sinir = $plan->gecikmeAyIndeksi();
    $mehseLogo = \App\Support\MarkaLogosu::logoDataUri();
    $mehseSembol = \App\Support\MarkaLogosu::sembolDataUri();
    $sayfaGruplari = $sayfalar ?? \App\Support\YillikEgitimBelgeUretici::sayfalaraBol($plan->egitimler ?? [], $kategoriler);
    $sayfaAdet = count($sayfaGruplari);
@endphp

@foreach ($sayfaGruplari as $sayfaIdx => $sayfa)
    @php
        $sayfaNo = $sayfaIdx + 1;
        $sonSayfa = $sayfaNo === $sayfaAdet;
        $katAdet = count($sayfa['bolumler']);
        $satirAdet = max(1, (int) ($sayfa['satir_sayisi'] ?? 0));
        $tahminiMetinSatir = 0;
        foreach ($sayfa['bolumler'] as $b) {
            foreach ($b['satirlar'] as $st) {
                $v = $st['veri'] ?? [];
                $yTmp = (string) ($v['yontem'] ?? 'yuz_yuze');
                $yerTmp = filled($v['egitim_yeri'] ?? null)
                    ? (string) $v['egitim_yeri']
                    : \App\Support\YillikEgitimPlanlayici::varsayilanEgitimYeri($yTmp, $b['kod']);
                $s1 = max(1, (int) ceil(mb_strlen((string) ($v['konu'] ?? ''), 'UTF-8') / 48));
                $s2 = max(1, (int) ceil(mb_strlen($yerTmp, 'UTF-8') / 26));
                $s3 = max(1, (int) ceil(mb_strlen((string) ($v['egitici'] ?? ''), 'UTF-8') / 22));
                $s4 = max(1, (int) ceil(mb_strlen((string) ($v['hedef_kitle'] ?? 'Tüm Çalışanlar'), 'UTF-8') / 15));
                $tahminiMetinSatir += max($s1, $s2, $s3, $s4);
            }
        }
        $matrisFontPx = match (true) {
            $tahminiMetinSatir <= 14 => 8.8,
            $tahminiMetinSatir <= 21 => 8.2,
            $tahminiMetinSatir <= 25 => 7.7,
            default => 7.1,
        };
        // DejaVu Sans DomPDF satır kutusu + tablo kenarlığı payı
        $satirYukPx = $matrisFontPx * 1.38;
        $kullanilabilirMm = 199 - ($sayfaIdx === 0 ? 41.5 : 28.0) - ($sonSayfa ? 34.5 : 23.5) - 5.0;
        $kullanilabilirPx = $kullanilabilirMm * 3.7795;
        $theadPx = 38.0;
        $katSatirBasePx = $katAdet * (($matrisFontPx + 0.4) * 1.38 + 10.0);
        $veriMetinPx = ($tahminiMetinSatir * $satirYukPx) + ($satirAdet * 1.4);
        $boslukPx = max(0.0, $kullanilabilirPx - $theadPx - $katSatirBasePx - $veriMetinPx);
        $hucrePadY = round(min(11.0, max(2.0, ($boslukPx * 0.88) / ($satirAdet * 2))), 2);
        $katPadY = round(min(7.5, max(3.5, $hucrePadY * 0.82)), 2);
        $kucukFontPx = round($matrisFontPx - 0.5, 2);
        $pgFontPx = round($matrisFontPx - 1.3, 2);
        $katFontPx = round($matrisFontPx + 0.4, 2);
    @endphp
    <div class="sayfa-kapsa {{ $sayfaIdx > 0 ? 'sayfa-kir' : '' }}">
        <table class="ust-serit">
            <tr>
                <td class="ust-logo">
                    @if ($mehseLogo)
                        <img src="{{ $mehseLogo }}" alt="MEHSE">
                    @endif
                </td>
                <td class="ust-baslik" style="width:{{ ! empty($logoUri) ? '48%' : '59%' }}">
                    <h1>İŞ SAĞLIĞI VE GÜVENLİĞİ YILLIK EĞİTİM PLANI — {{ $plan->yil }}</h1>
                    <div class="alt">{{ $firma?->unvan }}</div>
                </td>
                @if (! empty($logoUri))
                    <td class="ust-firma-logo">
                        <img src="{{ $logoUri }}" alt="Firma Logosu">
                    </td>
                @endif
                <td class="ust-meta">
                    <strong>Belge No:</strong> {{ $belgeNo }} &nbsp;·&nbsp; <strong>Sayfa:</strong> {{ $sayfaNo }} / {{ $sayfaAdet }}<br>
                    <strong>Hazırlanma:</strong> {{ $matbuTarih ?? $hazirlanma->format('d.m.Y') }} &nbsp;·&nbsp; <strong>Geçerlilik:</strong> 31.12.{{ $plan->yil }}<br>
                    <strong>Durum:</strong> {{ $imzali ? 'Kaşeli / İmzalı Nüsha' : 'Islak İmza Nüshası' }}
                </td>
            </tr>
        </table>

        <table class="kunye">
            <tr>
                <td class="e">SGK Sicil No</td><td style="width:19%">{{ $firma?->sgk_sicil_no ?: '—' }}</td>
                <td class="e">NACE / Faaliyet</td><td style="width:29%">{{ trim(($firma?->nace_kodu ? $firma->nace_kodu.' · ' : '').($firma?->nace_aciklama ?? '')) ?: '—' }}</td>
                <td class="e">Tehlike / Çalışan</td><td>{{ $firma?->tehlikeSinifiEtiketi() ?: '—' }} / {{ $firma?->calisan_sayisi ?? '—' }} kişi</td>
            </tr>
            <tr>
                <td class="e">İşyeri Adresi</td><td colspan="3">{{ $firma?->adres ?: '—' }}</td>
                <td class="e">İSG Kurulu Onayı</td><td>{{ $kurulOnay ?: '50 çalışan altı (Zorunlu değil)' }}</td>
            </tr>
        </table>

        @if ($sayfaIdx === 0)
            <table class="ozet-serit">
                <tr>
                    <th>RG 02.04.2026 İlk Defa</th>
                    <th>RG 02.04.2026 Tekrar</th>
                    <th>Konu / Yöntem Kırılımı</th>
                    <th>Planlı (P) / Gerçekleşen (G)</th>
                    <th>Vadesi Gelen Oran</th>
                    <th>SHA-256 Bütünlük</th>
                </tr>
                <tr>
                    <td style="color:#1e3a8a">
                        {{ \App\Support\YillikEgitimPlanlayici::saatMetni($ozet['ilk_toplam']) }}
                        ({{ \App\Support\YillikEgitimPlanlayici::saatMetni($ozet['ilk_online']) }} Online + {{ \App\Support\YillikEgitimPlanlayici::saatMetni($ozet['ilk_yuz_yuze']) }} YY)
                    </td>
                    <td style="color:#0f766e">
                        {{ \App\Support\YillikEgitimPlanlayici::saatMetni($ozet['tekrar_toplam']) }}
                        ({{ \App\Support\YillikEgitimPlanlayici::saatMetni($ozet['tekrar_online']) }} Online + {{ \App\Support\YillikEgitimPlanlayici::saatMetni($ozet['tekrar_yuz_yuze']) }} YY)
                    </td>
                    <td>
                        {{ $analiz['satir_sayisi'] }} Konu ·
                        {{ $analiz['yontemler']['uzaktan']['satir'] }} Online ·
                        {{ $analiz['yontemler']['yuz_yuze']['satir'] }} YY ·
                        {{ $analiz['yontemler']['karma']['satir'] }} Karma
                    </td>
                    <td>
                        <span style="color:#92400e">{{ $analiz['planlanan_toplam'] }} P</span> /
                        <span style="color:#166534">{{ $analiz['gerceklesen'] }} G</span>
                        @if ($analiz['geciken'] > 0) · <span style="color:#b91c1c">{{ $analiz['geciken'] }} Geciken</span>@endif
                    </td>
                    <td style="color:#1e3a8a">{{ $analiz['oran'] !== null ? '%'.$analiz['oran'] : '—' }}</td>
                    <td style="font-family:DejaVu Sans Mono, monospace;font-size:6.4px;color:#334155">{{ strtoupper(substr($belgeHash, 0, 20)) }}…</td>
                </tr>
            </table>
        @endif

        <table class="matris" style="font-size:{{ $matrisFontPx }}px">
            <thead>
                <tr>
                    <th rowspan="2" style="width:2.2%">No</th>
                    <th rowspan="2" style="width:23.8%">Eğitim Konusu / Hedef</th>
                    <th rowspan="2" style="width:6.0%">Yöntem</th>
                    <th rowspan="2" style="width:11.2%">Eğitim Yeri</th>
                    <th rowspan="2" style="width:4.4%">Süre</th>
                    <th rowspan="2" style="width:9.6%">Eğitici</th>
                    <th rowspan="2" style="width:6.7%">Katılımcılar</th>
                    @foreach ($ayKisa as $ay)
                        <th colspan="2" style="width:2.55%">{{ $ay }}</th>
                    @endforeach
                    <th rowspan="2" style="width:5.5%">Durum</th>
                </tr>
                <tr class="alt-baslik">
                    @foreach (range(0, 11) as $_)
                        <th style="width:1.275%;white-space:nowrap;overflow:hidden;color:#92400e">P</th>
                        <th style="width:1.275%;white-space:nowrap;overflow:hidden;color:#166534">G</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($sayfa['bolumler'] as $bolum)
                    <tr class="kat-baslik">
                        <td colspan="32" style="font-size:{{ $katFontPx }}px;padding:{{ $katPadY }}px 6px">
                            {{ $bolum['baslik'] }}{{ $bolum['devam'] ? ' (devam)' : '' }} ({{ $bolum['toplam'] }} konu)
                        </td>
                    </tr>
                    @foreach ($bolum['satirlar'] as $satir)
                        @php
                            $siraNo = $satir['sira'];
                            $e = $satir['veri'];
                            $aylar = $e['aylar'] ?? array_fill(0, 12, 'bos');
                            $yontem = (string) ($e['yontem'] ?? 'yuz_yuze');
                            $yontemEtiket = \App\Support\YillikEgitimPlanlayici::YONTEM_KISA[$yontem] ?? 'Yüz Yüze';
                            $yer = filled($e['egitim_yeri'] ?? null)
                                ? (string) $e['egitim_yeri']
                                : \App\Support\YillikEgitimPlanlayici::varsayilanEgitimYeri($yontem, $bolum['kod']);
                            $durumMetin = \App\Models\YillikPlan::faaliyetDurumu($aylar);
                            $durumRenk = match ($durumMetin) {
                                'Gerçekleşti' => '#166534',
                                'Devam Ediyor' => '#1d4ed8',
                                'Planlandı' => '#92400e',
                                default => '#64748b',
                            };
                        @endphp
                        <tr>
                            <td class="no" style="padding:{{ $hucrePadY }}px 2px">{{ $siraNo }}</td>
                            <td class="konu" style="padding:{{ $hucrePadY }}px 3.5px"><strong>{{ $e['konu'] ?? '' }}</strong></td>
                            <td class="yontem y-{{ $yontem }}" style="font-size:{{ $kucukFontPx }}px;padding:{{ $hucrePadY }}px 2px">{{ $yontemEtiket }}</td>
                            <td style="text-align:left;padding:{{ $hucrePadY }}px 3px">{{ $yer }}</td>
                            <td style="text-align:center;padding:{{ $hucrePadY }}px 2px">{{ \App\Support\YillikEgitimPlanlayici::saatMetni($e['sure_saat'] ?? null) }}</td>
                            <td style="text-align:left;padding:{{ $hucrePadY }}px 3px">{{ $e['egitici'] ?? '—' }}</td>
                            <td style="text-align:left;padding:{{ $hucrePadY }}px 3px">{{ $e['hedef_kitle'] ?? 'Tüm Çalışanlar' }}</td>
                            @foreach (range(0, 11) as $ai)
                                @php
                                    $d = $aylar[$ai] ?? 'bos';
                                    $pVar = $d !== 'bos';
                                    $gVar = $d === 'tamamlandi';
                                    $gecikti = $d === 'planlandi' && $ai < $sinir;
                                @endphp
                                <td class="pg {{ $pVar ? 'p-dolu' : '' }}" style="width:1.275%;white-space:nowrap;overflow:hidden;font-size:{{ $pgFontPx }}px;padding:{{ $hucrePadY }}px 0">{{ $pVar ? 'P' : '' }}</td>
                                <td class="pg {{ $gVar ? 'g-dolu' : ($gecikti ? 'g-gecik' : '') }}" style="width:1.275%;white-space:nowrap;overflow:hidden;font-size:{{ $pgFontPx }}px;padding:{{ $hucrePadY }}px 0">{{ $gVar ? 'G' : ($gecikti ? '!' : '') }}</td>
                            @endforeach
                            <td class="durum" style="color:{{ $durumRenk }};font-size:{{ $kucukFontPx }}px;padding:{{ $hucrePadY }}px 2px">{{ $durumMetin }}</td>
                        </tr>
                    @endforeach
                @endforeach
            </tbody>
        </table>

        <div class="sayfa-alt-imza">
            @if ($sonSayfa)
                <div class="yasal-not">
                    <strong>Yasal Dayanak (6331 s.K. md.17 · Çalışanların İSG Eğitimlerinin Usul ve Esasları Hakkında Yönetmelik, RG 02.04.2026 / 33212):</strong>
                    İşe başlama eğitimi (en az 2 saat) ve tehlikeli/çok tehlikeli sınıfta 4. Bölüm (İşe ve İşyerine Özgü Riskler) ile uygulamalı eğitimler <strong>yüz yüze</strong> verilir (Md.7, Md.12/3).
                    Bu plan <strong>31 Aralık {{ $plan->yil }}</strong> tarihine kadar geçerlidir. <strong>P</strong> = Planlandı · <strong>G</strong> = Gerçekleşti · <strong>!</strong> = Geciken.
                </div>
            @endif

            <table class="imza">
                <tr>
                    <td>
                        <span class="rol">İŞVEREN / İŞVEREN VEKİLİ</span>
                        <span class="ad">{{ $isverenAdi ?: '........................................' }}</span>
                        <span class="belge">Onay / Kaşe / İmza</span>
                        @if (! empty($kaseUri['isveren']))
                            <img src="{{ $kaseUri['isveren'] }}" alt="İşveren Kaşe">
                        @endif
                    </td>
                    <td>
                        <span class="rol">İŞ GÜVENLİĞİ UZMANI</span>
                        <span class="ad">{{ $iguAdi ?: '........................................' }}</span>
                        <span class="belge">{{ $iguBelge ? 'Belge No: '.$iguBelge : 'Kaşe / İmza' }}</span>
                        @if (! empty($kaseUri['igu']))
                            <img src="{{ $kaseUri['igu'] }}" alt="İGU Kaşe">
                        @endif
                    </td>
                    <td>
                        <span class="rol">İŞYERİ HEKİMİ</span>
                        <span class="ad">{{ $hekimAdi ?: '........................................' }}</span>
                        <span class="belge">{{ $hekimBelge ? 'Belge No: '.$hekimBelge : 'Kaşe / İmza' }}</span>
                        @if (! empty($kaseUri['hekim']))
                            <img src="{{ $kaseUri['hekim'] }}" alt="İşyeri Hekimi Kaşe">
                        @endif
                    </td>
                </tr>
            </table>

            <div class="hash-alt">
                @if ($mehseSembol)
                    <img src="{{ $mehseSembol }}" alt="MEHSE" style="height:10px;vertical-align:middle;margin-right:6px">&nbsp;·&nbsp;
                @endif
                {{ $belgeNo }} · Sayfa {{ $sayfaNo }}/{{ $sayfaAdet }} · SHA-256: {{ strtoupper($belgeHash) }}
            </div>
        </div>
    </div>
@endforeach
</body>
</html>
