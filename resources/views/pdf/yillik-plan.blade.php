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
    .ust-logo { width: 15%; text-align: center; border-right: 1px solid #cbd5e1; }
    .ust-logo img { max-height: 32px; max-width: 122px; }
    .ust-baslik { text-align: center; border-right: 1px solid #cbd5e1; }
    .ust-baslik h1 { font-size: 13px; margin: 0 0 2px; color: #1e3a8a; letter-spacing: .2px; }
    .ust-baslik .alt { font-size: 8.8px; font-weight: bold; color: #334155; }
    .ust-firma-logo { width: 10%; text-align: center; border-right: 1px solid #cbd5e1; }
    .ust-firma-logo img { max-height: 32px; max-width: 86px; }
    .ust-meta { width: 26%; font-size: 7.4px; line-height: 1.42; }
    .kunye { width: 100%; border-collapse: collapse; margin-bottom: 5px; font-size: 7.8px; }
    .kunye td { border: 1px solid #cbd5e1; padding: 3.2px 6px; }
    .kunye td.e { background: #f1f5f9; font-weight: bold; color: #334155; width: 10.5%; }
    .skor { width: 100%; border-collapse: collapse; margin-bottom: 5px; font-size: 7.5px; }
    .skor th { background: #1e3a8a; color: #fff; padding: 3px 5px; border: 1px solid #1e3a8a; text-align: center; }
    .skor td { border: 1px solid #cbd5e1; padding: 3.5px 5px; text-align: center; font-weight: bold; }
    table.rapor { width: 100%; border-collapse: collapse; font-size: 7.8px; line-height: 1.24; table-layout: fixed; }
    table.rapor th, table.rapor td { border: 1px solid #94a3b8; padding: 3.5px 4px; text-align: left; vertical-align: middle; word-wrap: break-word; }
    table.rapor th { background: #1e3a8a; color: #fff; font-weight: bold; font-size: 7.4px; padding: 4px 4px; }
    table.rapor tr { page-break-inside: avoid; }
    table.rapor tr:nth-child(even) td { background: #f8fafc; }
    table.genel { width: 100%; border-collapse: collapse; margin-top: 6px; font-size: 7.6px; line-height: 1.22; table-layout: fixed; }
    table.genel th { background: #1e3a8a; color: #fff; font-weight: bold; font-size: 7.5px; padding: 3.5px 5px; text-align: left; border: 1px solid #1e3a8a; }
    table.genel td { border: 1px solid #94a3b8; padding: 3px 4.5px; text-align: left; vertical-align: middle; word-wrap: break-word; }
    table.genel td.baslik { width: 18%; background: #f1f5f9; font-weight: bold; color: #1e293b; }
    table.imza { width: 100%; border-collapse: collapse; margin-top: 0; page-break-inside: avoid; }
    table.imza td { width: 33.33%; text-align: center; font-size: 8px; vertical-align: top; padding: 0 10px; }
    table.imza .kutu { height: 42px; border-bottom: 1px solid #111; text-align: center; }
    table.imza .kutu img { max-height: 38px; max-width: 100%; }
    table.imza .ad { font-weight: bold; margin-top: 3px; }
    table.imza .rol { color: #1e3a8a; font-size: 7.8px; font-weight: bold; margin-top: 3px; }
    .hash-alt { margin-top: 4px; font-size: 6.8px; color: #64748b; text-align: right; font-family: DejaVu Sans Mono, monospace; }
</style>
</head>
<body>

@php
    $k = \App\Support\YillikDegerlendirmeVerisi::kunye($firma, $plan->yil);
    $belgeNo = $belgeNo ?? $plan->belgeNo('degerlendirme');
    $belgeHash = $belgeHash ?? $plan->degerlendirmeBelgeHash();
    $kurulOnay = $kurulOnay ?? $plan->kurulOnayOzeti();
    $ycpAnaliz = $ycpAnaliz ?? $plan->calismaAnalizi();
    $yepAnaliz = $yepAnaliz ?? $plan->egitimAnalizi();
    $ydrAnaliz = $ydrAnaliz ?? $plan->degerlendirmeAnalizi();
    $mehseLogo = \App\Support\MarkaLogosu::logoDataUri();
    $mehseSembol = \App\Support\MarkaLogosu::sembolDataUri();
    $sayfaGruplari = \App\Support\YillikPlanUretici::sayfalaraBol($plan->degerlendirmeler ?? []);
    $sayfaAdet = count($sayfaGruplari);
    $toplamSatir = collect($plan->degerlendirmeler ?? [])->where('tur', '!=', 'genel')->count();
    $uzunRapor = $toplamSatir > 36 || collect($plan->degerlendirmeler ?? [])->sum(fn ($d) => mb_strlen((string) ($d['sonuc'] ?? ''), 'UTF-8')) > 5200;
@endphp

@if ($uzunRapor)
<style>
    table.rapor { font-size: 5.95px; line-height: 1.12; }
    table.rapor th, table.rapor td { padding: 1.5px 3px; }
    table.genel { font-size: 5.95px; line-height: 1.12; }
    table.genel td { padding: 1.4px 3px; }
    table.imza .kutu { height: 28px; }
    table.imza .kutu img { max-height: 26px; }
</style>
@endif

@foreach ($sayfaGruplari as $sayfaIdx => $sayfa)
    @php
        $sayfaNo = $sayfaIdx + 1;
        $calismaAdet = max(1, count($sayfa['calismalar']));
        $genelAdet = count($sayfa['geneller'] ?? []);
        $tahminiCalismaSatir = 0;
        foreach ($sayfa['calismalar'] as $dTmp) {
            $sCal = max(1, (int) ceil(mb_strlen((string) ($dTmp['calisma'] ?? ''), 'UTF-8') / 38));
            $sYap = max(1, (int) ceil(mb_strlen((string) ($dTmp['yapan_kisi'] ?? ''), 'UTF-8') / 32));
            $sYon = max(1, (int) ceil(mb_strlen((string) ($dTmp['yontem'] ?? ''), 'UTF-8') / 35));
            $sSon = max(1, (int) ceil(mb_strlen((string) ($dTmp['sonuc'] ?? ''), 'UTF-8') / 108));
            $tahminiCalismaSatir += max($sCal, $sYap, $sYon, $sSon);
        }
        $tahminiGenelSatir = 0;
        foreach (($sayfa['geneller'] ?? []) as $gTmp) {
            $sg1 = max(1, (int) ceil(mb_strlen((string) ($gTmp['calisma'] ?? ''), 'UTF-8') / 40));
            $sg2 = max(1, (int) ceil(mb_strlen((string) ($gTmp['sonuc'] ?? ''), 'UTF-8') / 175));
            $tahminiGenelSatir += max($sg1, $sg2);
        }
        $toplamMetinSatir = $tahminiCalismaSatir + $tahminiGenelSatir + ($genelAdet > 0 ? 2 : 0);
        $raporFontPx = match (true) {
            $uzunRapor => 6.8,
            $toplamMetinSatir <= 20 => 8.6,
            $toplamMetinSatir <= 27 => 8.2,
            $toplamMetinSatir <= 34 => 7.7,
            default => 7.0,
        };
        $genelFontPx = round($raporFontPx - 0.15, 2);
        $satirYukPx = $raporFontPx * 1.38;
        $kullanilabilirMm = 199 - ($sayfaIdx === 0 ? 41.5 : 28.5) - 21.5 - 5.0;
        $kullanilabilirPx = $kullanilabilirMm * 3.7795;
        $theadPx = 26.0 + ($genelAdet > 0 ? 28.0 : 0.0);
        $toplamVeriSatir = $calismaAdet + $genelAdet;
        $veriMetinPx = (($tahminiCalismaSatir + $tahminiGenelSatir) * $satirYukPx) + ($toplamVeriSatir * 1.5);
        $boslukPx = max(0.0, $kullanilabilirPx - $theadPx - $veriMetinPx);
        $hucrePadY = round(min(10.5, max(2.0, ($boslukPx * 0.86) / ($toplamVeriSatir * 2))), 2);
        $genelPadY = round(min(8.5, max(2.2, $hucrePadY * 0.92)), 2);
    @endphp
    <div class="sayfa-kapsa {{ $sayfaIdx > 0 ? 'sayfa-kir' : '' }}">
        <table class="ust-serit">
            <tr>
                <td class="ust-logo">
                    @if ($mehseLogo)
                        <img src="{{ $mehseLogo }}" alt="MEHSE">
                    @endif
                </td>
                <td class="ust-baslik" style="width:{{ ! empty($logoUri) ? '49%' : '59%' }}">
                    <h1>İŞ SAĞLIĞI VE GÜVENLİĞİ YILLIK DEĞERLENDİRME RAPORU — {{ $plan->yil }}</h1>
                    <div class="alt">{{ $firma?->unvan }}</div>
                </td>
                @if (! empty($logoUri))
                    <td class="ust-firma-logo">
                        <img src="{{ $logoUri }}" alt="Firma Logosu">
                    </td>
                @endif
                <td class="ust-meta">
                    <strong>Belge No:</strong> {{ $belgeNo }} &nbsp;·&nbsp; <strong>Sayfa:</strong> {{ $sayfaNo }} / {{ $sayfaAdet }}<br>
                    <strong>Dönem:</strong> {{ $k['donem'] }} &nbsp;·&nbsp; <strong>Tarih:</strong> {{ now()->format('d.m.Y') }}<br>
                    <strong>Durum:</strong> {{ ($imzali ?? true) ? 'Kaşeli / İmzalı Nüsha' : 'Islak İmza Nüshası' }}
                </td>
            </tr>
        </table>

        <table class="kunye">
            <tr>
                <td class="e">SGK Sicil No</td><td style="width:18%">{{ $firma?->sgk_sicil_no ?: '—' }}</td>
                <td class="e">NACE / Faaliyet</td><td style="width:32%">{{ $k['nace'] ?: '—' }}</td>
                <td class="e">Tehlike Sınıfı</td><td>{{ $firma?->tehlikeSinifiEtiketi() ?: '—' }}</td>
            </tr>
            <tr>
                <td class="e">İşyeri Adresi</td><td>{{ $firma?->adres ?: '—' }}</td>
                <td class="e">Çalışan Sayısı</td><td>E:{{ $k['erkek'] }} / K:{{ $k['kadin'] }} / T:{{ $k['toplam'] }} · Genç:{{ $k['genc'] }} · Çocuk:{{ $k['cocuk'] }}</td>
                <td class="e">İSG Kurulu</td><td>{{ $kurulOnay ?: '50 çalışan altı (Zorunlu değil)' }}</td>
            </tr>
        </table>

        @if ($sayfaIdx === 0)
            <table class="skor">
                <tr>
                    <th>Yıllık Çalışma Planı (Plan ↔ Gerçekleşen)</th>
                    <th>Yıllık Eğitim Planı (Plan ↔ Gerçekleşen)</th>
                    <th>Sistemden Otomatik Dolan Satır</th>
                    <th>Belge Bütünlük Özeti (SHA-256)</th>
                </tr>
                <tr>
                    <td style="color:#1e3a8a">
                        {{ $ycpAnaliz['oran'] !== null ? '%'.$ycpAnaliz['oran'] : '—' }}
                        ({{ $ycpAnaliz['gerceklesen'] }} G / {{ $ycpAnaliz['planlanan_toplam'] }} P{{ $ycpAnaliz['geciken'] > 0 ? ' · '.$ycpAnaliz['geciken'].' Geciken' : '' }})
                    </td>
                    <td style="color:#0f766e">
                        {{ $yepAnaliz['oran'] !== null ? '%'.$yepAnaliz['oran'] : '—' }}
                        ({{ $yepAnaliz['gerceklesen'] }} G / {{ $yepAnaliz['planlanan_toplam'] }} P{{ $yepAnaliz['geciken'] > 0 ? ' · '.$yepAnaliz['geciken'].' Geciken' : '' }})
                    </td>
                    <td style="color:#166534">{{ $ydrAnaliz['otomatik'] }} / {{ $ydrAnaliz['toplam'] }} satır (Doluluk: %{{ $ydrAnaliz['doluluk_orani'] }})</td>
                    <td style="font-family:DejaVu Sans Mono, monospace;font-size:6.8px;color:#334155">{{ strtoupper(substr($belgeHash, 0, 24)) }}…</td>
                </tr>
            </table>
        @endif

        <table class="rapor" style="font-size:{{ $raporFontPx }}px">
            <thead>
                <tr>
                    <th style="width:2.6%;text-align:center">No</th>
                    <th style="width:10.2%">Tarih / Dönem</th>
                    <th style="width:16.4%">Yapılan çalışma</th>
                    <th style="width:12.8%">Yapan kişi / Ünvan</th>
                    <th style="width:14.5%">Kullanılan yöntem / Kanıt</th>
                    <th style="width:43.5%">Sonuç ve yorum</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($sayfa['calismalar'] as $i => $d)
                    <tr>
                        <td style="text-align:center;font-weight:bold;color:#475569;padding:{{ $hucrePadY }}px 3px">{{ $sayfa['baslangic'] + $i + 1 }}</td>
                        <td style="padding:{{ $hucrePadY }}px 3.5px">{{ filled($d['tarih'] ?? null) ? (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $d['tarih']) ? \Illuminate\Support\Carbon::parse($d['tarih'])->format('d.m.Y') : $d['tarih']) : '… / … / …' }}</td>
                        <td style="font-weight:bold;padding:{{ $hucrePadY }}px 4px">{{ $d['calisma'] ?? '' }}</td>
                        <td style="padding:{{ $hucrePadY }}px 4px">{{ $d['yapan_kisi'] ?? '' }}</td>
                        <td style="padding:{{ $hucrePadY }}px 4px">{{ $d['yontem'] ?? '' }}</td>
                        <td style="padding:{{ $hucrePadY }}px 4px">{{ $d['sonuc'] ?? '' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" style="color:#888;padding:6px">Çalışma eklenmedi.</td></tr>
                @endforelse
            </tbody>
        </table>

        @if (! empty($sayfa['geneller']))
            <table class="genel" style="font-size:{{ $genelFontPx }}px">
                <tr><th colspan="2">GENEL SONUÇ, İYİLEŞTİRME KARARLARI VE GELECEK YIL ÖNERİLERİ</th></tr>
                @foreach ($sayfa['geneller'] as $g)
                    <tr>
                        <td class="baslik" style="padding:{{ $genelPadY }}px 4.5px">{{ $g['calisma'] ?? '' }}</td>
                        <td style="padding:{{ $genelPadY }}px 4.5px">{{ $g['sonuc'] ?? '' }}</td>
                    </tr>
                @endforeach
            </table>
        @endif

        <div class="sayfa-alt-imza">
            @include('pdf.partials.yillik-plan-imza')

            <div class="hash-alt">
                @if ($mehseSembol)
                    <img src="{{ $mehseSembol }}" alt="MEHSE" style="height:10px;vertical-align:middle;margin-right:3px">
                @endif
                {{ $belgeNo }} · Sayfa {{ $sayfaNo }}/{{ $sayfaAdet }} · SHA-256: {{ strtoupper($belgeHash) }}
            </div>
        </div>
    </div>
@endforeach

</body>
</html>
