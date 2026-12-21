<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 20px 26px; }
    * { font-family: "DejaVu Sans", sans-serif; }
    body { margin: 0; color: #0f172a; font-size: 8.8px; line-height: 1.38; }
    .sayfa { position: relative; height: 1064px; }
    .alt-imza { position: absolute; left: 0; right: 0; bottom: 0; }
    .baslik { text-align: center; border-bottom: 2.5px solid #0f172a; padding-bottom: 6px; margin-bottom: 10px; }
    .baslik h1 { font-size: 13.5px; margin: 0 0 2px; }
    .baslik .alt { font-size: 8.5px; color: #475569; }
    table.kunye { width: 100%; border-collapse: collapse; margin-bottom: 10px; font-size: 8.5px; }
    table.kunye td { border: 1px solid #94a3b8; padding: 4.5px 6px; }
    table.kunye td.e { background: #f1f5f9; font-weight: bold; width: 17%; }
    table.zimmet { width: 100%; border-collapse: collapse; font-size: 8px; }
    table.zimmet th { background: #1e293b; color: #fff; border: 1px solid #1e293b; padding: 5px 4px; text-align: center; }
    table.zimmet td { border: 1px solid #94a3b8; padding: 3px 4px; height: 34px; vertical-align: middle; }
    .taahhut { border: 1px solid #94a3b8; background: #f8fafc; padding: 8px 10px; font-size: 8.1px; line-height: 1.48; margin-bottom: 10px; text-align: justify; }
    table.imza { width: 100%; border-collapse: collapse; page-break-inside: avoid; }
    table.imza td { width: 33.3%; border: 1px solid #94a3b8; padding: 7px 8px; height: 82px; vertical-align: top; text-align: center; font-size: 8.2px; }
    .kase-img { max-height: 40px; max-width: 115px; margin-top: 3px; }
</style>
</head>
<body>
<div class="sayfa">
@include('pdf.partials.mehse-antet-serit')

<div class="baslik">
    <h1>KİŞİSEL KORUYUCU DONANIM (KKD) ZİMMET VE TESLİM TUTANAĞI</h1>
    <div class="alt">6331 Sayılı İSG Kanunu &amp; Kişisel Koruyucu Donanımların İşyerlerinde Kullanılması Hakkında Yönetmelik</div>
</div>

<table class="kunye">
    <tr>
        <td class="e">İşyeri Unvanı</td><td colspan="3"><strong>{{ $firma->unvan }}</strong></td>
    </tr>
    <tr>
        <td class="e">SGK Sicil No</td><td>{{ $firma->sgk_sicil_no ?: '................................' }}</td>
        <td class="e">Düzenleme Tarihi</td><td><strong>{{ $matbuTarih }}</strong></td>
    </tr>
    <tr>
        <td class="e">Çalışan Ad Soyad</td><td>........................................................</td>
        <td class="e">T.C. Kimlik No</td><td>........................................</td>
    </tr>
    <tr>
        <td class="e">Görevi / Bölümü</td><td>........................................................</td>
        <td class="e">İşe Giriş Tarihi</td><td>{{ $matbuTarih }}</td>
    </tr>
</table>

<table class="zimmet">
    <thead>
        <tr>
            <th style="width:5%">No</th>
            <th style="width:23%">KKD Cinsi / Türü</th>
            <th style="width:16%">Marka / Model</th>
            <th style="width:14%">EN Standardı / CE</th>
            <th style="width:8%">Beden</th>
            <th style="width:7%">Adet</th>
            <th style="width:13%">Teslim Tarihi</th>
            <th style="width:14%">Teslim Alan İmza</th>
        </tr>
    </thead>
    <tbody>
        @for ($i = 1; $i <= 14; $i++)
            <tr>
                <td style="text-align:center">{{ $i }}</td>
                <td></td>
                <td></td>
                <td></td>
                <td></td>
                <td></td>
                <td style="text-align:center;color:#94a3b8">.... / .... / 20....</td>
                <td></td>
            </tr>
        @endfor
    </tbody>
</table>

<div class="alt-imza">
    <div class="taahhut">
        <strong>ÇALIŞAN TAAHHÜTNAMESİ (6331 s.K. m.19):</strong> Yukarıda cinsi, standardı, adedi ve teslim tarihi belirtilen,
        CE uygunluk işaretine sahip (AB 2016/425) Kişisel Koruyucu Donanımları sağlam, temiz ve eksiksiz olarak teslim aldım.
        Çalışma süresince tarafıma verilen eğitim ve kullanım talimatlarına uygun şekilde sürekli kullanacağımı, bakım ve
        temizliğine özen göstereceğimi, hasar görmesi, eskimesi veya kullanım ömrünün dolması halinde derhal işverene / İSG
        birimine haber vererek yenisiyle değiştireceğimi kabul ve taahhüt ederim.
    </div>

    <table class="imza">
        <tr>
            <td>
                <strong>TESLİM ALAN (ÇALIŞAN)</strong><br>
                Ad Soyad: ................................<br>
                Tarih: {{ $matbuTarih }}<br>
                <span style="color:#64748b">İmza</span>
            </td>
            <td>
                <strong>TESLİM EDEN (İŞVEREN / VEKİLİ)</strong><br>
                Ad Soyad: ................................<br>
                Tarih: {{ $matbuTarih }}<br>
                <span style="color:#64748b">İmza / Kaşe</span>
            </td>
            <td>
                <strong>KONTROL (İSG UZMANI)</strong><br>
                @if ($kaseBas && $iguKase)
                    <img src="{{ $iguKase }}" class="kase-img" alt="İGU Kaşe">
                @else
                    Ad Soyad: ................................<br>
                    Tarih: {{ $matbuTarih }}<br>
                    <span style="color:#64748b">İmza / Kaşe</span>
                @endif
            </td>
        </tr>
    </table>
</div>
</div>
</body>
</html>
