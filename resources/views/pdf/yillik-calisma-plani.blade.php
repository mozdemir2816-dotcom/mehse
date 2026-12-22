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
    table.matris { width: 100%; border-collapse: collapse; font-size: 7.2px; line-height: 1.22; table-layout: fixed; }
    table.matris th, table.matris td { border: 1px solid #94a3b8; padding: 2.5px 2.5px; vertical-align: middle; word-wrap: break-word; }
    table.matris thead th { background: #1e3a8a; color: #fff; text-align: center; font-weight: bold; font-size: 7px; padding: 3.5px 1.8px; }
    table.matris thead tr.alt-baslik th { background: #e2e8f0; color: #0f172a; font-size: 5.8px; padding: 1.8px 0; width: 1.275%; white-space: nowrap; overflow: hidden; }
    table.matris tr { page-break-inside: avoid; }
    table.matris td.no { text-align: center; font-weight: bold; color: #475569; }
    table.matris td.konu { font-weight: bold; color: #1e3a8a; }
    table.matris td.faaliyet { text-align: left; }
    table.matris td.pg { text-align: center; font-weight: bold; padding: 1.5px 0; width: 1.275%; white-space: nowrap; overflow: hidden; }
    table.matris td.p-dolu { background: #fef3c7; color: #92400e; }
    table.matris td.g-dolu { background: #dcfce7; color: #166534; }
    table.matris td.g-gecik { background: #fee2e2; color: #b91c1c; }
    table.matris td.mevzuat { line-height: 1.18; color: #334155; text-align: left; }
    table.matris td.durum { text-align: center; font-weight: bold; }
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
    $tumFaaliyetler = array_values($plan->faaliyetler ?? []);
    $toplamSatir = count($tumFaaliyetler);
    // A4 yatay 2 sayfaya dengeli dağılım: 18+ satırda tam ortadan 2 eşit sayfaya bölünür.
    $sayfaGruplari = $toplamSatir > 20
        ? [
            ['baslangic' => 0, 'satirlar' => array_slice($tumFaaliyetler, 0, (int) ceil($toplamSatir / 2))],
            ['baslangic' => (int) ceil($toplamSatir / 2), 'satirlar' => array_slice($tumFaaliyetler, (int) ceil($toplamSatir / 2))],
        ]
        : [
            ['baslangic' => 0, 'satirlar' => $tumFaaliyetler],
        ];
    $sayfaAdet = count($sayfaGruplari);
@endphp

@foreach ($sayfaGruplari as $sayfaIdx => $grup)
    @php
        $sayfaNo = $sayfaIdx + 1;
        $sonSayfa = $sayfaNo === $sayfaAdet;
        $satirAdet = max(1, count($grup['satirlar']));
        $tahminiMetinSatir = 0;
        foreach ($grup['satirlar'] as $fTmp) {
            $kMuaf = \App\Models\YillikPlan::kurulMuafMi($fTmp, $firma);
            $mevMetin = (string) ($fTmp['yasal_gereklilik'] ?? '');
            if (filled($fTmp['kayit_notu'] ?? null)) {
                $mevMetin .= ' · Not: '.$fTmp['kayit_notu'];
            }
            $sKonu = max(1, (int) ceil(mb_strlen((string) ($fTmp['ana_konu'] ?? ''), 'UTF-8') / 15));
            $sFaal = max(1, (int) ceil(mb_strlen((string) ($fTmp['faaliyet'] ?? ''), 'UTF-8') / 40));
            $sFrek = max(1, (int) ceil(mb_strlen((string) ($fTmp['frekans'] ?? ''), 'UTF-8') / 13));
            $sSor = max(1, (int) ceil(mb_strlen((string) ($fTmp['sorumlu'] ?? ''), 'UTF-8') / 18));
            $sMev = max(1, (int) ceil(mb_strlen($mevMetin, 'UTF-8') / 53)) + ($kMuaf ? 2 : 0);
            $tahminiMetinSatir += max($sKonu, $sFaal, $sFrek, $sSor, $sMev);
        }
        $matrisFontPx = match (true) {
            $tahminiMetinSatir <= 24 => 8.1,
            $tahminiMetinSatir <= 35 => 7.45,
            $tahminiMetinSatir <= 45 => 7.0,
            default => 6.5,
        };
        $konuFontPx = round($matrisFontPx - 0.45, 2);
        $mevzuatFontPx = round($matrisFontPx - 0.6, 2);
        $pgFontPx = round($matrisFontPx - 1.05, 2);
        $durumFontPx = round($matrisFontPx - 0.35, 2);
        $satirYukPx = $matrisFontPx * 1.35;
        $kullanilabilirMm = 199 - ($sayfaIdx === 0 ? 41.0 : 27.5) - ($sonSayfa ? 34.5 : 23.0) - 3.0;
        $kullanilabilirPx = $kullanilabilirMm * 3.7795;
        $theadPx = 37.0;
        $veriMetinPx = ($tahminiMetinSatir * $satirYukPx) + ($satirAdet * 1.3);
        $boslukPx = max(0.0, $kullanilabilirPx - $theadPx - $veriMetinPx);
        $hucrePadY = round(min(11.0, max(1.8, ($boslukPx * 0.90) / ($satirAdet * 2))), 2);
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
                    <h1>İŞ SAĞLIĞI VE GÜVENLİĞİ YILLIK ÇALIŞMA PLANI — {{ $plan->yil }}</h1>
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
                <td class="e">NACE / Faaliyet</td><td style="width:31%">{{ trim(($firma?->nace_kodu ? $firma->nace_kodu.' · ' : '').($firma?->nace_aciklama ?? '')) ?: '—' }}</td>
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
                    <th>Toplam Faaliyet</th>
                    <th>Yıllık Planlı (P)</th>
                    <th>Gerçekleşen (G)</th>
                    <th>Geciken (P &gt; Vade)</th>
                    <th>Vadesi Gelen Gerçekleşme</th>
                    <th>Belge Bütünlük Özeti (SHA-256)</th>
                </tr>
                <tr>
                    <td>{{ $analiz['satir_sayisi'] }}</td>
                    <td style="color:#92400e">{{ $analiz['planlanan_toplam'] }}</td>
                    <td style="color:#166534">{{ $analiz['gerceklesen'] }}</td>
                    <td style="color:{{ $analiz['geciken'] > 0 ? '#b91c1c' : '#166534' }}">{{ $analiz['geciken'] }}</td>
                    <td style="color:#1e3a8a">{{ $analiz['oran'] !== null ? '%'.$analiz['oran'] : '—' }}</td>
                    <td style="font-family:DejaVu Sans Mono, monospace;font-size:6.8px;color:#334155">{{ strtoupper(substr($belgeHash, 0, 24)) }}…</td>
                </tr>
            </table>
        @endif

        <table class="matris" style="font-size:{{ $matrisFontPx }}px">
            <thead>
                <tr>
                    <th rowspan="2" style="width:2.1%">No</th>
                    <th rowspan="2" style="width:7.4%">Ana Konu</th>
                    <th rowspan="2" style="width:18.6%">Planlanan Faaliyet</th>
                    <th rowspan="2" style="width:6.0%">Periyot</th>
                    <th rowspan="2" style="width:8.2%">Sorumlu</th>
                    @foreach ($ayKisa as $ay)
                        <th colspan="2" style="width:2.55%">{{ $ay }}</th>
                    @endforeach
                    <th rowspan="2" style="width:21.9%">Mevzuat Dayanağı / Kayıt-Kanıt</th>
                    <th rowspan="2" style="width:5.2%">Durum</th>
                </tr>
                <tr class="alt-baslik">
                    @foreach (range(0, 11) as $_)
                        <th style="width:1.275%;white-space:nowrap;overflow:hidden;color:#92400e">P</th>
                        <th style="width:1.275%;white-space:nowrap;overflow:hidden;color:#166534">G</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($grup['satirlar'] as $k => $f)
                    @php
                        $sira = $grup['baslangic'] + $k + 1;
                        $aylar = $f['aylar'] ?? array_fill(0, 12, 'bos');
                        $kurulMuaf = \App\Models\YillikPlan::kurulMuafMi($f, $firma);
                        $durumMetin = $kurulMuaf ? 'Muaf (<50)' : \App\Models\YillikPlan::faaliyetDurumu($aylar);
                        $durumRenk = match ($durumMetin) {
                            'Gerçekleşti' => '#166534',
                            'Devam Ediyor' => '#1d4ed8',
                            'Planlandı' => '#92400e',
                            'Muaf (<50)' => '#3730a3',
                            default => '#64748b',
                        };
                    @endphp
                    <tr>
                        <td class="no" style="padding:{{ $hucrePadY }}px 2px">{{ $sira }}</td>
                        <td class="konu" style="font-size:{{ $konuFontPx }}px;padding:{{ $hucrePadY }}px 3px">{{ $f['ana_konu'] ?? '' }}</td>
                        <td class="faaliyet" style="padding:{{ $hucrePadY }}px 3.5px">{{ $f['faaliyet'] ?? '' }}</td>
                        <td style="text-align:center;padding:{{ $hucrePadY }}px 2px">{{ $f['frekans'] ?? '—' }}</td>
                        <td style="padding:{{ $hucrePadY }}px 3px">{{ $f['sorumlu'] ?? '—' }}</td>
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
                        <td class="mevzuat" style="font-size:{{ $mevzuatFontPx }}px;padding:{{ $hucrePadY }}px 3.5px">
                            {{ $f['yasal_gereklilik'] ?? '' }}@if (filled($f['kayit_notu'] ?? null)) · <strong>Not:</strong> {{ $f['kayit_notu'] }}@endif
                            @if ($kurulMuaf)
                                <br><strong style="color:#3730a3">Muafiyet:</strong> {{ \App\Models\YillikPlan::KURUL_MUAF_ACIKLAMA }}
                            @endif
                        </td>
                        <td class="durum" style="color:{{ $durumRenk }};font-size:{{ $durumFontPx }}px;padding:{{ $hucrePadY }}px 2px">{{ $durumMetin }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <div class="sayfa-alt-imza">
            @if ($sonSayfa)
                <div class="yasal-not">
                    <strong>Yasal Bilgilendirme (6331 s.K., İGU Yönetmeliği md.9/2-ç ve İşyeri Hekimi Yönetmeliği md.9/2-ç):</strong>
                    Bu Yıllık Çalışma Planı hangi tarihte hazırlanmış olursa olsun ait olduğu takvim yılının <strong>31 Aralık {{ $plan->yil }}</strong> tarihine kadar geçerlidir; yıl sonunda <strong>Yıllık Değerlendirme Raporu</strong> ile kıyaslanır ve işyerinde teftişe hazır muhafaza edilir.
                    <strong>P</strong> = Planlandı · <strong>G</strong> = Gerçekleşti · <strong>!</strong> = Vadesi geçmiş / takip gereken faaliyet.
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
