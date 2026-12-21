<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 20px 26px; }
    * { font-family: "DejaVu Sans", sans-serif; }
    body { margin: 0; color: #0f172a; font-size: 8.8px; line-height: 1.42; }
    .sayfa { position: relative; height: 1064px; }
    .alt-imza { position: absolute; left: 0; right: 0; bottom: 0; }
    .baslik { text-align: center; border-bottom: 2.5px solid #991b1b; padding-bottom: 6px; margin-bottom: 10px; }
    .baslik h1 { font-size: 13.5px; margin: 0 0 2px; color: #991b1b; }
    .uyari { background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; padding: 6px 9px; font-size: 8px; margin-bottom: 10px; border-radius: 3px; }
    table.form { width: 100%; border-collapse: collapse; margin-bottom: 10px; font-size: 8.5px; }
    table.form td { border: 1px solid #94a3b8; padding: 5px 6px; vertical-align: top; }
    table.form td.e { background: #f1f5f9; font-weight: bold; width: 20%; }
    .yazi-alani { border: 1px solid #94a3b8; padding: 7px 9px; margin-bottom: 10px; }
    .yazi-alani .bas { font-weight: bold; background: #f1f5f9; margin: -7px -9px 7px; padding: 5px 9px; border-bottom: 1px solid #cbd5e1; font-size: 8.5px; }
    .cizgi { border-bottom: 1px dotted #94a3b8; height: 24px; }
    table.imza { width: 100%; border-collapse: collapse; margin-top: 8px; page-break-inside: avoid; }
    table.imza td { width: 25%; border: 1px solid #94a3b8; padding: 6px 6px; height: 82px; vertical-align: top; text-align: center; font-size: 7.9px; }
    .kase-img { max-height: 38px; max-width: 100px; margin-top: 3px; }
</style>
</head>
<body>
<div class="sayfa">
@include('pdf.partials.mehse-antet-serit')

<div class="baslik">
    <h1>İŞ KAZASI OLAY TUTANAĞI (MATBU)</h1>
    <div style="font-size:8.5px;color:#475569">6331 Sayılı İSG Kanunu m.14 &amp; 5510 Sayılı SSGSSK m.13</div>
</div>

<div class="uyari">
    <strong>YASAL HATIRLATMA (6331 m.14):</strong> İş kazaları, kazadan sonraki <strong>3 iş günü içinde</strong> e-SGK üzerinden Sosyal Güvenlik Kurumu'na (SGK) bildirilmek zorundadır. Ağır / ölümlü kazalarda derhal kolluk kuvvetlerine (112 / Polis / Jandarma) bilgi verilir.
</div>

<table class="form">
    <tr><td class="e">İşyeri Unvanı</td><td colspan="3"><strong>{{ $firma->unvan }}</strong></td></tr>
    <tr>
        <td class="e">SGK Sicil No</td><td>{{ $firma->sgk_sicil_no ?: '................................' }}</td>
        <td class="e">Tehlike Sınıfı</td><td>{{ $firma->tehlikeSinifiEtiketi() }}</td>
    </tr>
    <tr>
        <td class="e">Kaza Tarihi</td><td><strong>{{ $matbuTarih }}</strong></td>
        <td class="e">Kaza Saati / Vardiya</td><td><strong>.... : ....</strong> &nbsp;/&nbsp; .......................</td>
    </tr>
    <tr>
        <td class="e">Kaza Yeri / Bölüm</td><td colspan="3">......................................................................................................</td>
    </tr>
    <tr>
        <td class="e">Kazazede Ad Soyad</td><td>............................................</td>
        <td class="e">T.C. Kimlik No</td><td>....................................</td>
    </tr>
    <tr>
        <td class="e">Görevi / Bölümü</td><td>............................................</td>
        <td class="e">İşe Giriş Tarihi</td><td>{{ $matbuTarih }}</td>
    </tr>
    <tr>
        <td class="e">İSG Eğitimi / EK-2</td><td>☐ Var &nbsp; ☐ Yok &nbsp; (Tarih: {{ $matbuTarih }})</td>
        <td class="e">KKD Kullanımı</td><td>☐ Kullanıyordu &nbsp; ☐ Kullanmıyordu</td>
    </tr>
    <tr>
        <td class="e">Yaralanma Türü</td><td colspan="3">☐ Kesik/Sıyrık &nbsp; ☐ Ezilme &nbsp; ☐ Kırık/Çıkık &nbsp; ☐ Yanık &nbsp; ☐ Göz Yaralanması &nbsp; ☐ Düşme &nbsp; ☐ Diğer: .................</td>
    </tr>
</table>

<div class="yazi-alani">
    <div class="bas">1. OLAYIN OLUŞ ŞEKLİ VE YAPILAN İLK MÜDAHALE (Ayrıntılı Açıklama)</div>
    @for ($i = 0; $i < 9; $i++)
        <div class="cizgi"></div>
    @endfor
</div>

<div class="yazi-alani">
    <div class="bas">2. KAZAZEDE / OLAY TANIKLARI BEYAN VE İMZALARI</div>
    <table class="form" style="margin:0">
        <tr>
            <td style="width:50%;padding:7px 8px">
                <strong>Tanık 1 Ad Soyad:</strong> .......................................<br>
                <strong>T.C. / Görev:</strong> .............................................<br>
                <strong>Beyan Özeti:</strong> ..............................................<br>
                <div class="cizgi" style="height:18px"></div>
                <div class="cizgi" style="height:18px"></div>
                <div style="margin-top:14px"><strong>İmza:</strong> .......................... &nbsp; <strong>Tarih:</strong> {{ $matbuTarih }}</div>
            </td>
            <td style="width:50%;padding:7px 8px">
                <strong>Tanık 2 Ad Soyad:</strong> .......................................<br>
                <strong>T.C. / Görev:</strong> .............................................<br>
                <strong>Beyan Özeti:</strong> ..............................................<br>
                <div class="cizgi" style="height:18px"></div>
                <div class="cizgi" style="height:18px"></div>
                <div style="margin-top:14px"><strong>İmza:</strong> .......................... &nbsp; <strong>Tarih:</strong> {{ $matbuTarih }}</div>
            </td>
        </tr>
    </table>
</div>

<div class="alt-imza">
    <table class="form" style="margin-bottom:8px">
        <tr>
            <td class="e">Sevk Edilen Hastane</td><td>............................................</td>
            <td class="e">e-SGK Bildirim No</td><td>....................................</td>
        </tr>
        <tr>
            <td class="e">Tutanak Düzenleme Tarihi</td><td><strong>{{ $matbuTarih }}</strong></td>
            <td class="e">İstirahat / İş Kaybı</td><td>☐ Yok &nbsp; ☐ Var (..... gün)</td>
        </tr>
    </table>

    <table class="imza">
        <tr>
            <td><strong>İŞVEREN / VEKİLİ</strong><br><br><br>İmza / Kaşe</td>
            <td>
                <strong>İŞ GÜVENLİĞİ UZMANI</strong><br>
                @if ($kaseBas && $iguKase)
                    <img src="{{ $iguKase }}" class="kase-img" alt="İGU Kaşe">
                @else
                    <br><br>İmza / Kaşe
                @endif
            </td>
            <td>
                <strong>İŞYERİ HEKİMİ</strong><br>
                @if ($kaseBas && $hekimKase)
                    <img src="{{ $hekimKase }}" class="kase-img" alt="Hekim Kaşe">
                @else
                    <br><br>İmza / Kaşe
                @endif
            </td>
            <td><strong>ÇALIŞAN TEMSİLCİSİ</strong><br><br><br>Ad Soyad / İmza</td>
        </tr>
    </table>
</div>
</div>
</body>
</html>
