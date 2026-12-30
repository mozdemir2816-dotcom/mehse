<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
@php
    $boyut = $boyut ?? 'a4';
    $aci = (int) ($aci ?? 0);
    $ciftDilli = (bool) ($ciftDilli ?? false);
    $qrGoster = (bool) ($qrGoster ?? true);
    $olcek = match ($boyut) { 'a2' => 1.85, 'a3' => 1.38, default => 1.0 };
    $maxW = (int) round(980 * $olcek);
    $maxH = (int) round(555 * $olcek);
    $gorsel = $gorselYolu ?? ($kroki->gorsel_yolu ? storage_path('app/public/'.$kroki->gorsel_yolu) : null);
    $gorsel = $gorsel && is_file($gorsel) ? $gorsel : null;
    $surum2 = ($kroki->antet['surum'] ?? 1) >= 2;
    [$w, $h] = $surum2 ? [\App\Support\IsgVerisi::al('kroki.genislik'), \App\Support\IsgVerisi::al('kroki.yukseklik')] : [1000, 700];
    $mehseLogo = \App\Support\MarkaLogosu::logoDataUri();
    $mehseSembol = \App\Support\MarkaLogosu::sembolDataUri();
    $belgeNo = $kroki->belgeNo();
    $belgeHash = $kroki->belgeHash();
    $qrUri = $qrGoster ? $kroki->qrDataUri() : null;
    $gecerlilikYili = $kroki->gecerlilikYili();
    $gecerlilikTarihi = $kroki->hazirlanma_tarihi?->copy()->addYears($gecerlilikYili)->format('d.m.Y');
    $pxPerM = $kroki->antet['px_per_m'] ?? null;
    $kuzeyAci = (int) ($kroki->antet['kuzey_aci'] ?? 0);
    $toplanma = $firma?->acilDurumPlani?->toplanma_yeri;
@endphp
<style>
    @page { margin: {{ $boyut === 'a4' ? '14px 20px' : '18px 24px' }}; }
    body { font-family: DejaVu Sans, sans-serif; font-size: {{ $boyut === 'a4' ? '10px' : '11.5px' }}; color: #222; margin: 0; }
    .ust-bar { width: 100%; border-collapse: collapse; margin-bottom: 6px; border: 1px solid #cbd5e1; }
    .ust-bar td { padding: 4px 8px; vertical-align: middle; }
    .ust-bar .logo { width: 15%; text-align: center; border-right: 1px solid #cbd5e1; }
    .ust-bar .logo img { max-height: 28px; max-width: 115px; }
    .ust-bar .baslik { text-align: center; border-right: 1px solid #cbd5e1; }
    .ust-bar h1 { font-size: {{ $boyut === 'a4' ? '13px' : '16px' }}; margin: 0; color: #0f294a; }
    .ust-bar .en-alt { font-size: {{ $boyut === 'a4' ? '8.5px' : '10px' }}; color: #008B45; font-weight: bold; }
    .ust-bar .alt { font-size: {{ $boyut === 'a4' ? '8.5px' : '10px' }}; color: #334155; font-weight: bold; }
    .ust-bar .meta { width: 24%; font-size: {{ $boyut === 'a4' ? '7.5px' : '8.5px' }}; line-height: 1.38; border-right: {{ $qrUri ? '1px solid #cbd5e1' : 'none' }}; }
    .ust-bar .qr-hucre { width: 9%; text-align: center; padding: 3px 4px; }
    .ust-bar .qr-hucre img { width: {{ $boyut === 'a4' ? '44px' : '54px' }}; height: {{ $boyut === 'a4' ? '44px' : '54px' }}; display: block; margin: 0 auto; }
    .ust-bar .qr-yazi { font-size: 6px; color: #0f294a; font-weight: bold; margin-top: 1px; }
    .kunye { font-size: {{ $boyut === 'a4' ? '8.4px' : '9.5px' }}; color: #334155; margin-top: 5px; border-top: 1px solid #cbd5e1; padding-top: 4px; }
    .lejant { margin-top: 6px; border-top: 1px solid #cbd5e1; padding-top: 5px; }
    .lejant-baslik { font-size: {{ $boyut === 'a4' ? '8.4px' : '9.5px' }}; font-weight: bold; color: #0f294a; margin-bottom: 3px; }
    .lejant-kalem { display: inline-block; margin-right: 11px; margin-bottom: 3px; font-size: {{ $boyut === 'a4' ? '8.2px' : '9.2px' }}; vertical-align: middle; }
    .lejant-ikon { display: inline-block; width: 14px; height: 14px; margin-right: 4px; vertical-align: middle; }
    .renk { display: inline-block; width: 10px; height: 10px; border-radius: 2px; margin-right: 4px; vertical-align: middle; }
    .paraf { display: inline-block; border: 1px solid #94a3b8; padding: 1px 8px; margin-left: 8px; font-size: 7.5px; color: #475569; }
    .hash { margin-top: 4px; font-size: 7px; color: #64748b; text-align: right; font-family: DejaVu Sans Mono, monospace; }
</style>
</head>
<body>

<table class="ust-bar">
    <tr>
        <td class="logo">
            @if ($mehseLogo)<img src="{{ $mehseLogo }}" alt="MEHSE">@endif
        </td>
        <td class="baslik">
            <h1>ACİL DURUM VE YANGIN TAHLİYE KROKİSİ</h1>
            @if ($ciftDilli)<div class="en-alt">EMERGENCY AND FIRE EVACUATION PLAN</div>@endif
            <div class="alt">
                {{ $firma?->unvan }}@if ($kroki->antet['kat'] ?? null) · {{ $kroki->antet['kat'] }}@endif
            </div>
        </td>
        <td class="meta">
            <strong>Belge No:</strong> {{ $belgeNo }}@if ($aci !== 0) · <strong>Yön:</strong> {{ $aci }}°@endif<br>
            <strong>Hazırlanma:</strong> {{ $kroki->hazirlanma_tarihi?->format('d.m.Y') ?? '—' }}@if ($kroki->antet['revizyon'] ?? null) · Rev. {{ $kroki->antet['revizyon'] }}@endif<br>
            @if ($gecerlilikTarihi)<strong>Geçerlilik:</strong> {{ $gecerlilikTarihi }} ({{ $gecerlilikYili }} yıl)<br>@endif
            <strong style="color:#dc2626">{{ $ciftDilli ? 'ACİL ÇAĞRI / EMERGENCY: 112' : 'ACİL ÇAĞRI: 112' }}</strong>
        </td>
        @if ($qrUri)
            <td class="qr-hucre">
                <img src="{{ $qrUri }}" alt="Canlı Mobil QR">
                <div class="qr-yazi">{{ $ciftDilli ? 'CANLI EKİP / LIVE' : 'CANLI EKİP & 112' }}</div>
            </td>
        @endif
    </tr>
</table>

@if ($gorsel)
    <div style="text-align:center"><img src="{{ $gorsel }}" style="max-width:{{ $maxW }}px;max-height:{{ $maxH }}px;width:auto;height:auto"></div>
    @php $otoLejant = $kroki->lejant(); @endphp
    @if (count($otoLejant) > 0)
        <div class="lejant">
            <div class="lejant-baslik">
                {{ $ciftDilli ? 'LEJANT / LEGEND — KULLANILAN İŞARETLER (TS EN ISO 7010 · TS ISO 23601)' : 'LEJANT — KULLANILAN İŞARETLER (TS EN ISO 7010 · TS ISO 23601)' }}
            </div>
            @foreach ($otoLejant as $l)
                <span class="lejant-kalem">
                    @if (! empty($l['svg_data_uri']))
                        <img class="lejant-ikon" src="{{ $l['svg_data_uri'] }}" alt="{{ $l['ad'] }}">
                    @else
                        <span class="renk" style="background:{{ $l['renk'] }}"></span>
                    @endif
                    @if (! empty($l['kod']) && ! str_starts_with((string) $l['kod'], 'TS '))<strong>{{ $l['kod'] }}</strong> · @endif{{ $l['ad'] }}@if ($ciftDilli && ! empty($l['ad_en'])) / {{ $l['ad_en'] }}@endif ({{ $l['adet'] }})
                </span>
            @endforeach
        </div>
    @endif
@else
    @php
        $vbW = in_array($aci, [90, 270], true) ? $h : $w;
        $vbH = in_array($aci, [90, 270], true) ? $w : $h;
        $rotTransform = match ($aci) {
            90 => "translate({$h},0) rotate(90)",
            180 => "translate({$w},{$h}) rotate(180)",
            270 => "translate(0,{$w}) rotate(270)",
            default => '',
        };
        $svgParcalari = [];
        $svgParcalari[] = sprintf('<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" viewBox="0 0 %d %d" width="%d" height="%d">', $vbW, $vbH, $vbW, $vbH);
        $svgParcalari[] = '<rect x="0" y="0" width="'.$vbW.'" height="'.$vbH.'" fill="#ffffff" stroke="#94a3b8" stroke-width="2" />';
        $svgParcalari[] = '<defs><marker id="pdf-kacis-ok" viewBox="0 0 10 10" refX="8" refY="5" markerWidth="7" markerHeight="7" orient="auto-start-reverse"><path d="M 0 1 L 10 5 L 0 9 z" fill="#008B45" /></marker></defs>';
        if ($rotTransform !== '') {
            $svgParcalari[] = '<g transform="'.$rotTransform.'">';
        }
        if ($kroki->arka_plan_gorseli && ($arkaYol = is_file(storage_path('app/public/'.$kroki->arka_plan_gorseli)) ? storage_path('app/public/'.$kroki->arka_plan_gorseli) : (is_file(public_path('storage/'.$kroki->arka_plan_gorseli)) ? public_path('storage/'.$kroki->arka_plan_gorseli) : null))) {
            $svgParcalari[] = '<image xlink:href="'.e($arkaYol).'" x="0" y="0" width="'.$w.'" height="'.$h.'" opacity="0.5" />';
        }
        foreach ($kroki->ogeler['odalar'] ?? [] as $oda) {
            $ox = (float) ($oda['x'] ?? 0);
            $oy = (float) ($oda['y'] ?? 0);
            $ow = max(10, (float) ($oda['w'] ?? 80));
            $oh = max(10, (float) ($oda['h'] ?? 60));
            $svgParcalari[] = sprintf('<rect x="%s" y="%s" width="%s" height="%s" fill="%s" fill-opacity="0.45" stroke="#475569" stroke-width="2" />', $ox, $oy, $ow, $oh, e($oda['dolgu'] ?? $oda['renk'] ?? '#e2e8f0'));
            if (filled($oda['ad'] ?? ($oda['etiket'] ?? null))) {
                $svgParcalari[] = sprintf('<text x="%s" y="%s" text-anchor="middle" font-size="13" font-weight="bold" fill="#1e293b">%s</text>', $ox + $ow / 2, $oy + $oh / 2 + 4, e((string) ($oda['ad'] ?? $oda['etiket'])));
            }
        }
        foreach ($kroki->duvarlar ?? [] as $d) {
            $svgParcalari[] = sprintf('<line x1="%s" y1="%s" x2="%s" y2="%s" stroke="#1e293b" stroke-width="4" />', (float) ($d['x1'] ?? 0), (float) ($d['y1'] ?? 0), (float) ($d['x2'] ?? 0), (float) ($d['y2'] ?? 0));
        }
        foreach ($kroki->ogeler['yollar'] ?? [] as $yol) {
            $noktalar = $yol['noktalar'] ?? $yol['p'] ?? [];
            if (is_array($noktalar) && count($noktalar) >= 2) {
                $pts = collect($noktalar)->map(fn ($n) => ((float) ($n['x'] ?? ($n[0] ?? 0))).','.((float) ($n['y'] ?? ($n[1] ?? 0))))->implode(' ');
                $svgParcalari[] = '<polyline points="'.$pts.'" fill="none" stroke="#008B45" stroke-width="4" stroke-dasharray="10,6" marker-end="url(#pdf-kacis-ok)" />';
            } elseif (isset($yol['x1'], $yol['y1'], $yol['x2'], $yol['y2'])) {
                $svgParcalari[] = sprintf('<line x1="%s" y1="%s" x2="%s" y2="%s" stroke="#008B45" stroke-width="4" stroke-dasharray="10,6" marker-end="url(#pdf-kacis-ok)" />', (float) $yol['x1'], (float) $yol['y1'], (float) $yol['x2'], (float) $yol['y2']);
            }
        }
        foreach ($kroki->ogeler['metinler'] ?? [] as $m) {
            if (filled($m['metin'] ?? ($m['text'] ?? null))) {
                $svgParcalari[] = sprintf('<text x="%s" y="%s" font-size="%s" font-weight="bold" fill="%s">%s</text>', (float) ($m['x'] ?? 0), (float) ($m['y'] ?? 0), max(10, (int) ($m['boyut'] ?? 13)), e((string) ($m['renk'] ?? '#0f172a')), e((string) ($m['metin'] ?? $m['text'])));
            }
        }
        $etiketOzeti = [];
        foreach ($kroki->semboller ?? [] as $s) {
            $svgParcalari[] = trim(view('filament.pages.partials.kroki-sembol', ['tip' => $s['tip'], 'x' => $s['x'], 'y' => $s['y'], 'r' => $s['r'] ?? 0, 's' => $s['s'] ?? 1, 'etiket' => $s['etiket'] ?? null])->render());
            if (filled($s['etiket'] ?? null)) {
                $etiketOzeti[] = $s['etiket'];
            }
            $mIkon = \App\Support\IsgVerisi::al('kroki.semboller.'.$s['tip'].'.ikon');
            if (filled($mIkon)) {
                $etiketOzeti[] = $mIkon;
            }
        }
        // Kuzey oku (sağ üst köşe)
        $nx = $w - 44;
        $svgParcalari[] = '<g transform="translate('.$nx.',44) rotate('.$kuzeyAci.')"><circle cx="0" cy="0" r="24" fill="#ffffff" fill-opacity="0.88" stroke="#0f294a" stroke-width="2"/><polygon points="0,-18 7,4 0,0 -7,4" fill="#dc2626"/><polygon points="0,18 7,4 0,0 -7,4" fill="#94a3b8"/><text x="0" y="-27" text-anchor="middle" font-size="11" font-weight="bold" fill="#0f294a">K</text></g>';
        if ($rotTransform !== '') {
            $svgParcalari[] = '</g>';
        }
        $svgParcalari[] = '</svg>';
        $svgDataUri = 'data:image/svg+xml;base64,'.base64_encode(implode('', $svgParcalari));
        $svgYukseklik = min($maxH, round($maxW * $vbH / max(1, $vbW)));
    @endphp
    <div style="text-align:center">
        <img src="{{ $svgDataUri }}" alt="{{ implode(' · ', array_unique($etiketOzeti)) ?: 'Acil Durum Krokisi' }}" style="max-width:{{ $maxW }}px;max-height:{{ $svgYukseklik }}px;width:auto;height:auto">
    </div>

    @php $svgLejant = $kroki->lejant(); @endphp
    @if (count($svgLejant) > 0)
        <div class="lejant">
            <div class="lejant-baslik">
                {{ $ciftDilli ? 'LEJANT / LEGEND — KULLANILAN İŞARETLER (TS EN ISO 7010 · TS ISO 23601)' : 'LEJANT — KULLANILAN İŞARETLER (TS EN ISO 7010 · TS ISO 23601)' }}
            </div>
            @foreach ($svgLejant as $l)
                <span class="lejant-kalem">
                    @if (! empty($l['svg_data_uri']))
                        <img class="lejant-ikon" src="{{ $l['svg_data_uri'] }}" alt="{{ $l['ad'] }}">
                    @else
                        <span class="renk" style="background:{{ $l['renk'] }}"></span>
                    @endif
                    @if (! empty($l['kod']) && ! str_starts_with((string) $l['kod'], 'TS '))<strong>{{ $l['kod'] }}</strong> · @endif{{ $l['ad'] }}@if ($ciftDilli && ! empty($l['ad_en'])) / {{ $l['ad_en'] }}@endif ({{ $l['adet'] }})
                </span>
            @endforeach
        </div>
    @endif
@endif

<div class="kunye">
    <strong>{{ $ciftDilli ? '112 Tek Acil Çağrı / Single Emergency Call' : '112 Tek Acil Çağrı Merkezi' }}</strong> &nbsp;·&nbsp;
    @if ($toplanma)<strong>Toplanma Alanı:</strong> {{ $toplanma }} &nbsp;·&nbsp;@endif
    @if ($pxPerM)<strong>Ölçek:</strong> 1 m = {{ $pxPerM }} px &nbsp;·&nbsp;@endif
    Adres: {{ $firma?->adres ?: '—' }} &nbsp;·&nbsp;
    Hazırlayan: {{ ($kroki->antet['hazirlayan'] ?? null) ?: ($firma?->igu?->ad_soyad ?: '........................') }} &nbsp;·&nbsp;
    Onaylayan: {{ ($kroki->antet['onaylayan'] ?? null) ?: ($firma?->isveren_vekili ?: ($firma?->isveren_ad ?: '........................')) }}
    <span class="paraf">Paraf: ............</span>
</div>
<div class="hash">
    @if ($mehseSembol)<img src="{{ $mehseSembol }}" alt="MEHSE" style="height:10px;vertical-align:middle;margin-right:6px">&nbsp;·&nbsp;@endif
    {{ $belgeNo }} · {{ strtoupper($boyut) }} · TS ISO 23601 · SHA-256: {{ strtoupper($belgeHash) }}
</div>
</body>
</html>
