<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 20px 24px; }
    * { font-family: "DejaVu Sans", sans-serif; }
    body { margin: 0; color: #0f172a; font-size: 8.5px; line-height: 1.4; }
    .sayfa { position: relative; height: 1064px; }
    .alt-imza { position: absolute; left: 0; right: 0; bottom: 0; }
    .baslik { text-align: center; border-bottom: 2.5px solid #1e3a8a; padding-bottom: 5px; margin-bottom: 9px; }
    .baslik h1 { font-size: 13px; margin: 0 0 2px; color: #1e3a8a; }
    table.form { width: 100%; border-collapse: collapse; margin-bottom: 9px; font-size: 8.3px; }
    table.form th { background: #1e293b; color: #fff; padding: 4.5px 5px; border: 1px solid #1e293b; text-align: left; }
    table.form td { border: 1px solid #94a3b8; padding: 4.5px 6px; vertical-align: top; }
    table.form td.e { background: #f1f5f9; font-weight: bold; width: 19%; }
    h2 { font-size: 9px; background: #eff6ff; color: #1e3a8a; border: 1px solid #bfdbfe; padding: 4px 7px; margin: 8px 0 5px; }
    table.neden td { height: 31px; vertical-align: middle; }
    table.dof td { height: 34px; vertical-align: middle; }
    table.imza { width: 100%; border-collapse: collapse; margin-top: 8px; page-break-inside: avoid; }
    table.imza td { width: 25%; border: 1px solid #94a3b8; padding: 6px 6px; height: 78px; vertical-align: top; text-align: center; font-size: 7.8px; }
    .kase-img { max-height: 36px; max-width: 100px; margin-top: 3px; }
</style>
</head>
<body>
<div class="sayfa">
@include('pdf.partials.mehse-antet-serit')

<div class="baslik">
    <h1>İŞ KAZASI ARAŞTIRMA VE KÖK NEDEN ANALİZİ FORMU (MATBU)</h1>
    <div style="font-size:8px;color:#475569">6331 Sayılı Kanun m.14/1 &amp; Risk Değerlendirmesi Yenileme Gerekçesi (RD Yön. m.12)</div>
</div>

<table class="form">
    <tr><td class="e">İşyeri Unvanı</td><td colspan="3"><strong>{{ $firma->unvan }}</strong></td></tr>
    <tr>
        <td class="e">Araştırma Tarihi</td><td><strong>{{ $matbuTarih }}</strong></td>
        <td class="e">Kaza Tarihi / Saati</td><td>{{ $matbuTarih }} &nbsp;–&nbsp; .... : ....</td>
    </tr>
    <tr>
        <td class="e">Kazazede / Bölüm</td><td>.......................................................</td>
        <td class="e">Olay Şiddeti</td><td>☐ Ramak Kala &nbsp; ☐ İlk Yardım &nbsp; ☐ Kayıplı &nbsp; ☐ Ağır/Ölümlü</td>
    </tr>
</table>

<h2>1. DOĞRUDAN NEDENLER (GÜVENSİZ DURUM &amp; GÜVENSİZ DAVRANIŞ TESPİTİ)</h2>
<table class="form">
    <tr>
        <td style="width:50%">
            <strong>Güvensiz Durumlar (İşaretleyiniz):</strong><br>
            ☐ Makine koruyucusu eksik / devre dışı<br>
            ☐ Arızalı / bakımsız ekipman veya el aleti<br>
            ☐ Yetersiz aydınlatma / havalandırma / gürültü<br>
            ☐ Kaygan / düzensiz zemin / yetersiz tertip-düzen<br>
            ☐ KKD eksik veya işe uygun değil<br>
            ☐ Diğer: ........................................................
        </td>
        <td style="width:50%">
            <strong>Güvensiz Davranışlar / Organizasyonel Nedenler:</strong><br>
            ☐ Talimata / çalışma iznine (PTW) uyulmaması<br>
            ☐ KKD kullanılmaması veya hatalı kullanım<br>
            ☐ Yetkisiz / eğitimsiz ekipman kullanımı<br>
            ☐ Enerji kesmeden (LOTO olmadan) müdahale<br>
            ☐ Yetersiz gözetim / acele çalışma / yorgunluk<br>
            ☐ Diğer: ........................................................
        </td>
    </tr>
</table>

<h2>2. KÖK NEDEN ANALİZİ (5 NEDEN YÖNTEMİ)</h2>
<table class="form neden">
    <tr><td class="e" style="width:15%">1. Neden?</td><td></td></tr>
    <tr><td class="e">2. Neden?</td><td></td></tr>
    <tr><td class="e">3. Neden?</td><td></td></tr>
    <tr><td class="e">4. Neden?</td><td></td></tr>
    <tr><td class="e">5. Kök Neden:</td><td></td></tr>
</table>

<h2>3. TEKRARINI ÖNLEYİCİ DÜZELTİCİ / ÖNLEYİCİ FAALİYETLER (DÖF) VE TERMİN</h2>
<table class="form dof">
    <thead>
        <tr>
            <th style="width:6%;text-align:center">No</th>
            <th style="width:46%">Alınacak Düzeltici / Önleyici Tedbir</th>
            <th style="width:18%">Sorumlu Kişi</th>
            <th style="width:15%;text-align:center">Termin Tarihi</th>
            <th style="width:15%;text-align:center">Kapanış Onayı</th>
        </tr>
    </thead>
    <tbody>
        @for ($i = 1; $i <= 5; $i++)
            <tr>
                <td style="text-align:center">{{ $i }}</td>
                <td></td>
                <td></td>
                <td style="text-align:center;color:#94a3b8">.... / .... / 20....</td>
                <td></td>
            </tr>
        @endfor
    </tbody>
</table>

<div class="alt-imza">
    <table class="form" style="margin-bottom:8px">
        <tr>
            <td class="e" style="width:30%">Risk Değerlendirmesi Revizyonu (RD Yön. m.12)</td>
            <td>☐ Gerekli (Revizyon Tarihi: {{ $matbuTarih }}) &nbsp;&nbsp; ☐ Mevcut RD yeterli</td>
        </tr>
        <tr>
            <td class="e">İşe Dönüş İlave Eğitimi (Yön. m.6/4)</td>
            <td>☐ Planlandı / Verildi (Tarih: {{ $matbuTarih }})</td>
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
