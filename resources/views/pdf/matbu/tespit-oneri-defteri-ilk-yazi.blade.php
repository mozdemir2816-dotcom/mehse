<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 20px 26px; }
    * { font-family: "DejaVu Sans", sans-serif; }
    body { margin: 0; color: #0f172a; font-size: 8.5px; line-height: 1.38; }
    .baslik { text-align: center; border-bottom: 2.5px solid #0f172a; padding-bottom: 5px; margin-bottom: 8px; }
    .baslik h1 { font-size: 13px; margin: 0 0 2px; }
    table.kunye { width: 100%; border-collapse: collapse; margin-bottom: 8px; font-size: 8.3px; }
    table.kunye td { border: 1px solid #94a3b8; padding: 4px 6px; }
    table.kunye td.e { background: #f1f5f9; font-weight: bold; width: 17%; }
    table.maddeler { width: 100%; border-collapse: collapse; font-size: 8px; margin-bottom: 8px; }
    table.maddeler th { background: #1e293b; color: #fff; border: 1px solid #1e293b; padding: 4px 5px; text-align: left; }
    table.maddeler td { border: 1px solid #94a3b8; padding: 3.5px 5px; vertical-align: top; }
    .not { border: 1px solid #cbd5e1; background: #f8fafc; padding: 6px 8px; font-size: 7.8px; margin-bottom: 8px; }
    table.imza { width: 100%; border-collapse: collapse; page-break-inside: avoid; }
    table.imza td { width: 33.3%; border: 1px solid #94a3b8; padding: 6px 8px; height: 74px; vertical-align: top; text-align: center; font-size: 8px; }
    .kase-img { max-height: 36px; max-width: 110px; margin-top: 3px; }
</style>
</head>
<body>
@include('pdf.partials.mehse-antet-serit')

<div class="baslik">
    <h1>TESPİT VE ÖNERİ DEFTERİ — İLK BAŞLANGIÇ YAZISI (6331 TEMEL YÜKÜMLÜLÜKLER)</h1>
    <div style="font-size:8px;color:#475569">İş Sağlığı ve Güvenliği Hizmetleri Yönetmeliği m.7 · İşverene İlk Bilgilendirme &amp; Tebliğ Yazısı</div>
</div>

<table class="kunye">
    <tr><td class="e">İşyeri Unvanı</td><td colspan="3"><strong>{{ $firma->unvan }}</strong></td></tr>
    <tr>
        <td class="e">SGK Sicil No</td><td>{{ $firma->sgk_sicil_no ?: '................................' }}</td>
        <td class="e">Defter Sayfa No</td><td>....................................</td>
    </tr>
    <tr>
        <td class="e">NACE / Tehlike</td><td>{{ $firma->nace_kodu ?: '—' }} / <strong>{{ $firma->tehlikeSinifiEtiketi() }}</strong></td>
        <td class="e">Yazım / Tebliğ Tarihi</td><td><strong>{{ $matbuTarih }}</strong></td>
    </tr>
</table>

<table class="maddeler">
    <thead>
        <tr>
            <th style="width:5%;text-align:center">No</th>
            <th style="width:24%">Konu / Mevzuat Dayanağı</th>
            <th>Tespit ve İşverene Öneriler</th>
            <th style="width:13%;text-align:center">Termin</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($maddeler as $i => $m)
            <tr>
                <td style="text-align:center;font-weight:bold">{{ $i + 1 }}</td>
                <td><strong>{{ $m['konu'] }}</strong><br><span style="color:#475569;font-size:7.3px">{{ $m['dayanak'] }}</span></td>
                <td>{{ $m['metin'] }}</td>
                <td style="text-align:center;color:#64748b">.... / .... / 20....</td>
            </tr>
        @endforeach
    </tbody>
</table>

<div class="not">
    <strong>YASAL BİLDİRİM (İSG Hizmetleri Yön. m.7/4):</strong> Onaylı deftere yazılan tespit ve öneriler işverene tebliğ edilmiş sayılır.
    Defter 3 suret olarak düzenlenir: <strong>1. Asıl Suret: İşveren</strong> · <strong>2. Suret: İş Güvenliği Uzmanı</strong> · <strong>3. Suret: İşyeri Hekimi</strong>.
    İşyeri denetimlerinde ibraz edilmek üzere işyerinde muhafaza edilir.
</div>

<table class="imza">
    <tr>
        <td>
            <strong>İŞ GÜVENLİĞİ UZMANI</strong><br>
            @if ($kaseBas && $iguKase)
                <img src="{{ $iguKase }}" class="kase-img" alt="İGU Kaşe">
            @else
                <br>Tarih: {{ $matbuTarih }}<br><span style="color:#64748b">İmza / Kaşe</span>
            @endif
        </td>
        <td>
            <strong>İŞYERİ HEKİMİ</strong><br>
            @if ($kaseBas && $hekimKase)
                <img src="{{ $hekimKase }}" class="kase-img" alt="Hekim Kaşe">
            @else
                <br>Tarih: {{ $matbuTarih }}<br><span style="color:#64748b">İmza / Kaşe</span>
            @endif
        </td>
        <td>
            <strong>TEBELLÜĞ EDEN (İŞVEREN / VEKİLİ)</strong><br>
            Ad Soyad: ................................<br>
            Tarih: {{ $matbuTarih }}<br>
            <span style="color:#64748b">İmza / Kaşe</span>
        </td>
    </tr>
</table>
</body>
</html>
