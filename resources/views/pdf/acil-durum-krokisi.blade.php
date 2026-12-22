<!doctype html>
<html>
<head>
<meta charset="utf-8">
<style>
    @page { margin: 14px 20px; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 10.5px; color: #222; margin: 0; }
    .ust-bar { width: 100%; border-collapse: collapse; margin-bottom: 6px; border: 1px solid #cbd5e1; }
    .ust-bar td { padding: 4px 8px; vertical-align: middle; }
    .ust-bar .logo { width: 17%; text-align: center; border-right: 1px solid #cbd5e1; }
    .ust-bar .logo img { max-height: 28px; max-width: 115px; }
    .ust-bar .baslik { text-align: center; border-right: 1px solid #cbd5e1; }
    .ust-bar h1 { font-size: 13px; margin: 0; color: #0f294a; }
    .ust-bar .alt { font-size: 8.5px; color: #334155; font-weight: bold; }
    .ust-bar .meta { width: 25%; font-size: 7.5px; line-height: 1.38; }
    .kunye { font-size: 8.8px; color: #475569; margin-top: 4px; }
    .lejant { margin-top: 6px; border-top: 1px solid #cbd5e1; padding-top: 4px; }
    .lejant span { display: inline-block; margin-right: 12px; font-size: 9px; }
    .renk { display: inline-block; width: 9px; height: 9px; border-radius: 2px; margin-right: 3px; vertical-align: middle; }
    .hash { margin-top: 4px; font-size: 7px; color: #64748b; text-align: right; font-family: DejaVu Sans Mono, monospace; }
</style>
</head>
<body>
@php
    $gorsel = $kroki->gorsel_yolu ? storage_path('app/public/'.$kroki->gorsel_yolu) : null;
    $gorsel = $gorsel && is_file($gorsel) ? $gorsel : null;
    $surum2 = ($kroki->antet['surum'] ?? 1) >= 2;
    [$w, $h] = $surum2 ? [\App\Support\IsgVerisi::al('kroki.genislik'), \App\Support\IsgVerisi::al('kroki.yukseklik')] : [1000, 700];
    $mehseLogo = \App\Support\MarkaLogosu::logoDataUri();
    $mehseSembol = \App\Support\MarkaLogosu::sembolDataUri();
    $belgeNo = $kroki->belgeNo();
    $belgeHash = $kroki->belgeHash();
@endphp

<table class="ust-bar">
    <tr>
        <td class="logo">
            @if ($mehseLogo)<img src="{{ $mehseLogo }}" alt="MEHSE">@endif
        </td>
        <td class="baslik">
            <h1>ACİL DURUM VE TAHLİYE KROKİSİ</h1>
            <div class="alt">{{ $firma?->unvan }}</div>
        </td>
        <td class="meta">
            <strong>Belge No:</strong> {{ $belgeNo }}<br>
            <strong>Hazırlanma:</strong> {{ $kroki->hazirlanma_tarihi?->format('d.m.Y') ?? '—' }}@if ($kroki->antet['revizyon'] ?? null) · Rev. {{ $kroki->antet['revizyon'] }}@endif<br>
            <strong style="color:#dc2626">ACİL ÇAĞRI: 112</strong>
        </td>
    </tr>
</table>

@if ($gorsel)
    <div style="text-align:center"><img src="{{ $gorsel }}" style="max-width:980px;max-height:595px;width:auto;height:auto"></div>
    @php $otoLejant = $kroki->lejant(); @endphp
    @if (count($otoLejant) > 0)
        <div class="lejant">
            <strong style="font-size:8.5px;margin-right:8px">ISO 7010 Sembol Sayacı:</strong>
            @foreach ($otoLejant as $l)
                <span><span class="renk" style="background:{{ $l['renk'] }}"></span>{{ $l['ad'] }} ({{ $l['adet'] }})</span>
            @endforeach
        </div>
    @endif
@else
    <svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" viewBox="0 0 {{ $w }} {{ $h }}" width="960" height="{{ min(560, round(960 * $h / max(1, $w))) }}">
        <defs><marker id="pdf-kacis-ok" viewBox="0 0 10 10" refX="8" refY="5" markerWidth="7" markerHeight="7" orient="auto-start-reverse"><path d="M 0 1 L 10 5 L 0 9 z" fill="#15803d" /></marker></defs>
        @if ($kroki->arka_plan_gorseli && ($arkaYol = is_file(storage_path('app/public/'.$kroki->arka_plan_gorseli)) ? storage_path('app/public/'.$kroki->arka_plan_gorseli) : (is_file(public_path('storage/'.$kroki->arka_plan_gorseli)) ? public_path('storage/'.$kroki->arka_plan_gorseli) : null)))
            <image xlink:href="{{ $arkaYol }}" x="0" y="0" width="{{ $w }}" height="{{ $h }}" opacity="0.5" />
        @endif

        <rect x="0" y="0" width="{{ $w }}" height="{{ $h }}" fill="none" stroke="#94a3b8" stroke-width="1.5" />

        @foreach ($kroki->ogeler['odalar'] ?? [] as $oda)
            <rect x="{{ (float) ($oda['x'] ?? 0) }}" y="{{ (float) ($oda['y'] ?? 0) }}" width="{{ max(10, (float) ($oda['w'] ?? 80)) }}" height="{{ max(10, (float) ($oda['h'] ?? 60)) }}" fill="{{ $oda['dolgu'] ?? $oda['renk'] ?? '#e2e8f0' }}" fill-opacity="0.45" stroke="#475569" stroke-width="2" />
            @if (filled($oda['ad'] ?? ($oda['etiket'] ?? null)))
                <text x="{{ (float) ($oda['x'] ?? 0) + max(10, (float) ($oda['w'] ?? 80)) / 2 }}" y="{{ (float) ($oda['y'] ?? 0) + max(10, (float) ($oda['h'] ?? 60)) / 2 + 4 }}" text-anchor="middle" font-size="13" font-weight="bold" fill="#1e293b">{{ $oda['ad'] ?? $oda['etiket'] }}</text>
            @endif
        @endforeach

        @foreach ($kroki->duvarlar ?? [] as $d)
            <line x1="{{ $d['x1'] }}" y1="{{ $d['y1'] }}" x2="{{ $d['x2'] }}" y2="{{ $d['y2'] }}" stroke="#1e293b" stroke-width="4" />
        @endforeach

        @foreach ($kroki->ogeler['yollar'] ?? [] as $yol)
            @php $noktalar = $yol['noktalar'] ?? $yol['p'] ?? []; @endphp
            @if (is_array($noktalar) && count($noktalar) >= 2)
                <polyline points="{{ collect($noktalar)->map(fn ($n) => ((float) ($n['x'] ?? ($n[0] ?? 0))).','.((float) ($n['y'] ?? ($n[1] ?? 0))))->implode(' ') }}" fill="none" stroke="#15803d" stroke-width="4" stroke-dasharray="10,6" marker-end="url(#pdf-kacis-ok)" />
            @elseif (isset($yol['x1'], $yol['y1'], $yol['x2'], $yol['y2']))
                <line x1="{{ (float) $yol['x1'] }}" y1="{{ (float) $yol['y1'] }}" x2="{{ (float) $yol['x2'] }}" y2="{{ (float) $yol['y2'] }}" stroke="#15803d" stroke-width="4" stroke-dasharray="10,6" marker-end="url(#pdf-kacis-ok)" />
            @endif
        @endforeach

        @foreach ($kroki->ogeler['metinler'] ?? [] as $m)
            @if (filled($m['metin'] ?? ($m['text'] ?? null)))
                <text x="{{ (float) ($m['x'] ?? 0) }}" y="{{ (float) ($m['y'] ?? 0) }}" font-size="{{ max(10, (int) ($m['boyut'] ?? 13)) }}" font-weight="bold" fill="{{ $m['renk'] ?? '#0f172a' }}">{{ $m['metin'] ?? $m['text'] }}</text>
            @endif
        @endforeach

        @foreach ($kroki->semboller ?? [] as $s)
            @include('filament.pages.partials.kroki-sembol', ['tip' => $s['tip'], 'x' => $s['x'], 'y' => $s['y'], 'r' => $s['r'] ?? 0, 's' => $s['s'] ?? 1, 'etiket' => $s['etiket'] ?? null])
        @endforeach
    </svg>

    <div class="lejant">
        @foreach ($kroki->lejant() as $l)
            <span><span class="renk" style="background:{{ $l['renk'] }}"></span>{{ $l['ad'] }} ({{ $l['adet'] }})</span>
        @endforeach
    </div>
@endif

<div class="kunye">
    <strong>112 Tek Acil Çağrı Merkezi</strong> &nbsp;·&nbsp;
    Adres: {{ $firma?->adres ?: '—' }} &nbsp;·&nbsp;
    Hazırlayan (İGU): {{ $firma?->igu?->ad_soyad ?: '........................' }} &nbsp;·&nbsp;
    Onaylayan (İşveren / Vekili): {{ $firma?->isveren_vekili ?: ($firma?->isveren_ad ?: '........................') }}
</div>
<div class="hash">
    @if ($mehseSembol)<img src="{{ $mehseSembol }}" alt="MEHSE" style="height:10px;vertical-align:middle;margin-right:6px">&nbsp;·&nbsp;@endif
    {{ $belgeNo }} · SHA-256: {{ strtoupper($belgeHash) }}
</div>
</body>
</html>
