<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<title>{{ $baslik }} — belge kaydı</title>
<style>
    * { font-family: "DejaVu Sans", sans-serif; }
    @page { margin: 22mm 20mm; }
    body { margin: 0; color: #0f172a; font-size: 11px; line-height: 1.5; }
    h1 { font-size: 16px; color: #0A345A; margin: 0 0 4px; }
    .alt { color: #475569; margin: 0 0 18px; }
    table { border-collapse: collapse; width: 100%; }
    td { border: 1px solid #94a3b8; padding: 7px 9px; vertical-align: top; }
    td.e { background: #f1f5f9; font-weight: bold; width: 30%; }
    .not { margin-top: 18px; padding: 10px 12px; border: 1px dashed #64748b; color: #334155; }
</style>
</head>
<body>
    {{-- Arşiv > Uyum Tablosu Excel toplu kaydı (11.12.2026): asıl belgenin yerini tutan künye sayfası. --}}
    <h1>Belge Kaydı</h1>
    <p class="alt">Arşiv kaydı Excel ile toplu olarak oluşturulmuştur.</p>
    <table>
        <tr><td class="e">İşyeri</td><td>{{ $firma->unvan }}</td></tr>
        <tr><td class="e">Belge</td><td>{{ $baslik }}</td></tr>
        @if ($tarih)<tr><td class="e">Belge tarihi</td><td>{{ $tarih->format('d.m.Y') }}</td></tr>@endif
        @if ($yil)<tr><td class="e">Dönem (yıl)</td><td>{{ $yil }}</td></tr>@endif
        <tr><td class="e">Kayıt tarihi</td><td>{{ now()->format('d.m.Y') }}</td></tr>
    </table>
    <div class="not">
        Bu sayfa belgenin kendisi değildir. Asıl (imzalı) belge firmanın İSG dosyasında saklanmaktadır.
        Taranmış nüshası arşive ayrıca yüklenebilir.
    </div>
</body>
</html>
