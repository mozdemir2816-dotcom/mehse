<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<style>
    * { font-family: DejaVu Sans, sans-serif; }
    body { margin: 0; color: #111; font-size: 9.8px; line-height: 1.55; }
    .sayfa { padding: 24px 30px; }
    .ust { border-bottom: 2px solid #7c2d12; padding-bottom: 8px; margin-bottom: 12px; }
    .ust .firma { font-size: 10.5px; font-weight: bold; color: #7c2d12; }
    .ust h1 { font-size: 14px; margin: 3px 0 2px; }
    .ust .alt { font-size: 8.5px; color: #555; }
    .kart { border: 1px solid #cbd5e1; border-left: 4px solid #7c2d12; padding: 8px 10px; margin-bottom: 10px; page-break-inside: avoid; }
    .kart h2 { font-size: 10.5px; margin: 0 0 2px; color: #7c2d12; }
    .kart .dayanak { font-size: 8.2px; color: #6b7280; margin-bottom: 4px; }
    .kart p { margin: 0; text-align: justify; }
    table.imza { width: 100%; border-collapse: collapse; margin-top: 16px; page-break-inside: avoid; }
    table.imza td { width: 33.3%; text-align: center; font-size: 8.8px; border: 1px solid #cbd5e1; padding: 6px; vertical-align: bottom; }
    table.imza .alan { height: 38px; border-bottom: 1px solid #111; margin: 4px 10px; }
</style>
</head>
<body>
<div class="sayfa">
    @include('pdf.partials.mehse-antet-serit')
<div class="ust">
        <div class="firma">{{ $doc->ocak_adi ?: ($firma?->unvan ?: 'MADEN İŞLETMESİ') }}</div>
        <h1>MADEN İŞYERİ İSG YÖNERGELERİ KİTAPÇIĞI</h1>
        <div class="alt">Belge No: {{ $doc->belge_no }}-YNR · Rev.{{ $doc->revizyon_no }} · Ocak Türü: {{ $doc->ocakTuruEtiketi() }} · Tarih: {{ now()->format('d.m.Y') }}</div>
    </div>

    @foreach ($doc->yonergeler ?: [] as $y)
        <div class="kart">
            <h2>{{ $y['baslik'] ?? 'Yönerge' }}</h2>
            @if (! empty($y['dayanak']))<div class="dayanak">Dayanak: {{ $y['dayanak'] }}</div>@endif
            <p>{{ $y['icerik'] ?? '—' }}</p>
        </div>
    @endforeach

    <table class="imza">
        <tr>
            <td><strong>DAİMİ NEZARETÇİ</strong><div class="alan"></div>{{ $doc->daimi_nezaretci ?: '........................' }}</td>
            <td><strong>İŞ GÜVENLİĞİ UZMANI</strong><div class="alan"></div>{{ $doc->igu_adi ?: '........................' }}</td>
            <td><strong>İŞVEREN / VEKİLİ</strong><div class="alan"></div>{{ $doc->isveren_adi ?: '........................' }}</td>
        </tr>
    </table>
</div>
</body>
</html>
