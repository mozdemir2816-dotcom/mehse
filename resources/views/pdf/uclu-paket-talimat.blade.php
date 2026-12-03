<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 26px 30px; }
    * { font-family: "DejaVu Sans", sans-serif; }
    body { margin: 0; color: #0f172a; font-size: 9.8px; line-height: 1.45; }
    .baslik { text-align: center; border-bottom: 2px solid #0f172a; padding-bottom: 8px; margin-bottom: 12px; }
    .baslik h1 { margin: 0; font-size: 13.5px; }
    .alt { font-size: 8.5px; color: #475569; margin-top: 3px; }
    ol { margin: 8px 0 14px 18px; padding: 0; }
    ol li { margin-bottom: 5px; }
    .tebellug { border: 1px solid #94a3b8; background: #f8fafc; padding: 8px 10px; border-radius: 4px; font-size: 9px; margin-bottom: 12px; }
    table.imza { width: 100%; border-collapse: collapse; font-size: 8.8px; }
    table.imza th, table.imza td { border: 1px solid #94a3b8; padding: 5px 6px; }
    table.imza th { background: #e2e8f0; text-align: left; }
</style>
</head>
<body>
    @include('pdf.partials.mehse-antet-serit')
<div class="baslik">
        <h1>{{ mb_strtoupper($baslik, 'UTF-8') }}</h1>
        <div class="alt">
            {{ $firma?->unvan ? $firma->unvan.' · ' : '' }}6331 Sayılı İSG Kanunu m.16–19 Uyarınca Hazırlanmış Güvenli Çalışma Talimatı &amp; Tebellüğ Formu · Tarih: {{ now()->format('d.m.Y') }}
        </div>
    </div>

    <ol>
        @foreach ($maddeler as $m)
            <li>{{ $m }}</li>
        @endforeach
    </ol>

    <div class="tebellug">
        <strong>Tebellüğ Beyanı:</strong> Yukarıda yazılı olan güvenli çalışma talimatı ve iş sağlığı-güvenliği kurallarını okuduğumu, anladığımı, bir nüshasını teslim aldığımı ve çalışma süresince bu kurallara eksiksiz uyacağımı beyan ve taahhüt ederim.
    </div>

    <table class="imza">
        <tr>
            <th style="width:6%">#</th>
            <th style="width:32%">Çalışanın Adı Soyadı</th>
            <th style="width:20%">T.C. Kimlik No</th>
            <th style="width:22%">Görevi</th>
            <th>İmza</th>
        </tr>
        @for ($i = 1; $i <= 10; $i++)
            <tr>
                <td style="text-align:center;height:22px">{{ $i }}</td>
                <td></td><td></td><td></td><td></td>
            </tr>
        @endfor
    </table>
</body>
</html>
