<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 18px 22px; }
    * { font-family: "DejaVu Sans", sans-serif; }
    body { margin: 0; color: #0f172a; font-size: 8px; line-height: 1.35; }
    .sayfa { position: relative; height: 740px; }
    .alt-imza { position: absolute; left: 0; right: 0; bottom: 0; }
    .baslik { text-align: center; border-bottom: 2px solid #0f172a; padding-bottom: 4px; margin-bottom: 7px; }
    .baslik h1 { font-size: 13px; margin: 0 0 2px; }
    table.kunye { width: 100%; border-collapse: collapse; margin-bottom: 7px; font-size: 8px; }
    table.kunye td { border: 1px solid #94a3b8; padding: 4px 6px; }
    table.kunye td.e { background: #f1f5f9; font-weight: bold; width: 14%; }
    table.tablo { width: 100%; border-collapse: collapse; font-size: 7.8px; }
    table.tablo th { background: #1e293b; color: #fff; border: 1px solid #1e293b; padding: 4.5px 4px; text-align: center; }
    table.tablo td { border: 1px solid #94a3b8; padding: 3px 4px; height: 29px; vertical-align: middle; }
    table.imza { width: 100%; border-collapse: collapse; page-break-inside: avoid; }
    table.imza td { width: 33.3%; border: 1px solid #94a3b8; padding: 6px 8px; height: 64px; text-align: center; vertical-align: top; font-size: 8px; }
</style>
</head>
<body>
<div class="sayfa">
@include('pdf.partials.mehse-antet-serit')

<div class="baslik">
    <h1>KİMYASAL MADDE ENVANTERİ VE GBF (MSDS) TAKİP LİSTESİ (MATBU)</h1>
    <div style="font-size:8px;color:#475569">Kimyasal Maddelerle Çalışmalarda Sağlık ve Güvenlik Önlemleri Hakkında Yönetmelik &amp; KKDİK</div>
</div>

<table class="kunye">
    <tr>
        <td class="e">İşyeri Unvanı</td><td style="width:42%"><strong>{{ $firma->unvan }}</strong></td>
        <td class="e">Tehlike Sınıfı</td><td>{{ $firma->tehlikeSinifiEtiketi() }}</td>
        <td class="e">Tarih</td><td><strong>{{ $matbuTarih }}</strong></td>
    </tr>
</table>

<table class="tablo">
    <thead>
        <tr>
            <th style="width:4%">No</th>
            <th style="width:20%">Kimyasal / Ürün Adı</th>
            <th style="width:11%">CAS No</th>
            <th style="width:14%">Kullanım / Depolama Alanı</th>
            <th style="width:10%">Miktar / Stok</th>
            <th style="width:13%">Tehlike (GHS / H-Kod)</th>
            <th style="width:12%">Türkçe GBF (MSDS)</th>
            <th style="width:16%">Gerekli KKD / Önlem</th>
        </tr>
    </thead>
    <tbody>
        @for ($i = 1; $i <= 14; $i++)
            <tr>
                <td style="text-align:center">{{ $i }}</td>
                <td></td><td></td><td></td><td></td><td></td>
                <td style="text-align:center">☐ Var &nbsp; ☐ Yok</td>
                <td></td>
            </tr>
        @endfor
    </tbody>
</table>

<div class="alt-imza">
    <table class="imza">
        <tr>
            <td><strong>HAZIRLAYAN (İSG UZMANI)</strong><br><br>Tarih: {{ $matbuTarih }} · İmza / Kaşe</td>
            <td><strong>İŞYERİ HEKİMİ</strong><br><br>Tarih: {{ $matbuTarih }} · İmza / Kaşe</td>
            <td><strong>ONAY (İŞVEREN / VEKİLİ)</strong><br><br>Tarih: {{ $matbuTarih }} · İmza / Kaşe</td>
        </tr>
    </table>
</div>
</div>
</body>
</html>
