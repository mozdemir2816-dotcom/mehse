<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 20px 26px 26px 26px; }
    * { font-family: DejaVu Sans, sans-serif; }
    body { margin: 0; color: #0f172a; font-size: 9.2px; }
    .ust { width: 100%; border-collapse: collapse; margin-bottom: 8px; border: 1px solid #cbd5e1; }
    .ust td { padding: 5px 8px; vertical-align: middle; }
    .ust .logo { width: 22%; text-align: center; border-right: 1px solid #cbd5e1; }
    .ust .logo img { max-height: 30px; max-width: 118px; }
    .ust .baslik { text-align: center; border-right: 1px solid #cbd5e1; }
    .ust h1 { font-size: 12.5px; margin: 0; color: #7f1d1d; }
    .ust .alt { font-size: 9px; font-weight: bold; color: #334155; margin-top: 2px; }
    .ust .meta { width: 25%; font-size: 7.5px; line-height: 1.45; }
    table.kunye { width: 100%; border-collapse: collapse; font-size: 8.5px; margin-bottom: 8px; }
    table.kunye td { border: 1px solid #94a3b8; padding: 3.5px 6px; }
    table.kunye td.e { background: #f1f5f9; font-weight: bold; width: 17%; color: #334155; }
    table.liste { width: 100%; border-collapse: collapse; font-size: 8.8px; }
    table.liste th { background: #7f1d1d; color: #fff; border: 1px solid #7f1d1d; padding: 5px 6px; text-align: left; }
    table.liste td { border: 1px solid #94a3b8; padding: 6px 6px; height: 22px; vertical-align: middle; }
    table.imza { width: 100%; border-collapse: collapse; margin-top: 14px; page-break-inside: avoid; }
    table.imza td { width: 33.33%; border: 1px solid #94a3b8; padding: 5px 8px; text-align: center; height: 58px; vertical-align: top; font-size: 8.2px; }
    .hash { margin-top: 6px; font-size: 7px; color: #64748b; text-align: right; font-family: DejaVu Sans Mono, monospace; }
</style>
</head>
<body>
@php
    $t = $tutanak;
    $katilimcilar = array_values($t->katilimcilar ?? []);
    $satirAdedi = max(20, count($katilimcilar) + 4);
    $mehseLogo = \App\Support\MarkaLogosu::logoDataUri();
    $mehseSembol = \App\Support\MarkaLogosu::sembolDataUri();
    $belgeNo = $t->belgeNo();
    $belgeHash = $t->belgeHash();
@endphp

<table class="ust">
    <tr>
        <td class="logo">
            @if ($mehseLogo)<img src="{{ $mehseLogo }}" alt="MEHSE">@endif
        </td>
        <td class="baslik">
            <h1>ACİL DURUM TATBİKATI KATILIMCI İMZA FÖYÜ</h1>
            <div class="alt">{{ $firma?->unvan }}</div>
        </td>
        <td class="meta">
            <strong>Belge No:</strong> {{ $belgeNo }}-EK<br>
            <strong>Tatbikat Tarihi:</strong> {{ $t->tatbikat_tarihi?->format('d.m.Y') ?: '.... / .... / ........' }}<br>
            <strong>Saat:</strong> {{ ($t->baslama_saati ?: '....:....').' – '.($t->bitis_saati ?: '....:....') }}
        </td>
    </tr>
</table>

<table class="kunye">
    <tr>
        <td class="e">Tatbikat Senaryosu</td><td>{{ $t->senaryoEtiketi() }}</td>
        <td class="e">Toplanma Alanı</td><td>{{ $t->toplanma_alani ?: '—' }}</td>
    </tr>
    <tr>
        <td class="e">Tatbikat Yeri</td><td>{{ $t->tatbikat_yeri ?: ($firma?->adres ?: '—') }}</td>
        <td class="e">Koordinatör</td><td>{{ $t->tatbikat_koordinatoru ?: '—' }}</td>
    </tr>
</table>

<table class="liste">
    <thead>
        <tr>
            <th style="width:5%;text-align:center">No</th>
            <th style="width:30%">Adı Soyadı</th>
            <th style="width:17%">T.C. Kimlik No</th>
            <th style="width:26%">Görevi / Bölümü</th>
            <th style="width:22%;text-align:center">İmza</th>
        </tr>
    </thead>
    <tbody>
        @for ($i = 0; $i < $satirAdedi; $i++)
            @php $k = $katilimcilar[$i] ?? null; @endphp
            <tr>
                <td style="text-align:center;font-weight:bold;color:#475569">{{ $i + 1 }}</td>
                <td>{{ $k['ad_soyad'] ?? '' }}</td>
                <td>{{ $k['tc'] ?? '' }}</td>
                <td>{{ $k['gorev'] ?? '' }}</td>
                <td></td>
            </tr>
        @endfor
    </tbody>
</table>

<table class="imza">
    <tr>
        <td><strong>Tatbikat Koordinatörü</strong><br>{{ $t->tatbikat_koordinatoru ?: '........................' }}<br><span style="color:#64748b">(İmza)</span></td>
        <td><strong>İş Güvenliği Uzmanı</strong><br>{{ $t->iguAdi() ?: '........................' }}<br><span style="color:#64748b">(İmza)</span></td>
        <td><strong>İşveren / İşveren Vekili</strong><br>{{ $t->isverenAdi() ?: '........................' }}<br><span style="color:#64748b">(İmza – Kaşe)</span></td>
    </tr>
</table>

<div class="hash">
    @if ($mehseSembol)<img src="{{ $mehseSembol }}" alt="MEHSE" style="height:10px;vertical-align:middle;margin-right:6px">&nbsp;·&nbsp;@endif
    {{ $belgeNo }}-EK · SHA-256: {{ strtoupper($belgeHash) }}
</div>
</body>
</html>
