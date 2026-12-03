<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<style>
    * { font-family: DejaVu Sans, sans-serif; }
    body { margin: 0; color: #111; font-size: 9.6px; line-height: 1.45; }
    .sayfa { padding: 22px 28px; }
    .ust { display: table; width: 100%; border-bottom: 2px solid #1d4ed8; padding-bottom: 7px; margin-bottom: 10px; }
    .ust .sol { display: table-cell; }
    .ust .sag { display: table-cell; text-align: right; font-size: 8.2px; color: #444; vertical-align: top; }
    .ust .firma { font-size: 10px; font-weight: bold; color: #1d4ed8; }
    .ust h1 { font-size: 12.5px; margin: 2px 0 0; }
    table.bilgi { width: 100%; border-collapse: collapse; margin-bottom: 10px; font-size: 9px; }
    table.bilgi td { border: 1px solid #9ca3af; padding: 4px 7px; }
    table.bilgi td.etiket { background: #f3f4f6; font-weight: bold; width: 18%; }
    .yonerge { background: #eff6ff; border: 1px solid #93c5fd; padding: 5px 8px; font-size: 8.5px; margin-bottom: 10px; }
    .soru-kart { margin-bottom: 8px; page-break-inside: avoid; }
    .soru-metin { font-weight: bold; margin-bottom: 3px; }
    .secenekler { padding-left: 12px; }
    .secenek { margin-bottom: 1.5px; }
    .sonuc-bar { margin-top: 12px; border: 1px solid #9ca3af; padding: 7px 10px; display: table; width: 100%; page-break-inside: avoid; font-size: 9px; }
    .sonuc-bar .col { display: table-cell; width: 33.3%; }
    .sayfa-sonu { page-break-before: always; }
    table.anahtar { width: 100%; border-collapse: collapse; font-size: 8.8px; margin-top: 8px; }
    table.anahtar th, table.anahtar td { border: 1px solid #9ca3af; padding: 5px 7px; vertical-align: top; }
    table.anahtar th { background: #1e3a8a; color: #fff; text-align: left; }
</style>
</head>
<body>
<div class="sayfa">
    @include('pdf.partials.mehse-antet-serit')
<div class="ust">
        <div class="sol">
            <div class="firma">{{ $firma?->unvan ?: 'İŞYERİ İSG EĞİTİM BİRİMİ' }}</div>
            <h1>{{ $veri['baslik'] }}</h1>
        </div>
        <div class="sag">
            Tarih: {{ now()->format('d.m.Y') }}<br>
            Soru Sayısı: {{ count($veri['sorular']) }} · Her Soru 10 Puan<br>
            Dayanak: {{ $veri['dayanak'] }}
        </div>
    </div>

    <table class="bilgi">
        <tr>
            <td class="etiket">Adı Soyadı</td><td style="width:32%">&nbsp;</td>
            <td class="etiket">T.C. Kimlik No</td><td>&nbsp;</td>
        </tr>
        <tr>
            <td class="etiket">Görevi / Bölümü</td><td>&nbsp;</td>
            <td class="etiket">Sınav Türü</td><td>☐ Ön Test &nbsp;&nbsp; ☐ Son Test</td>
        </tr>
        <tr>
            <td class="etiket">Eğitim / Sınav Tarihi</td><td>{{ now()->format('d.m.Y') }}</td>
            <td class="etiket">Alınan Puan / Sonuç</td><td>....... / 100 &nbsp; ☐ Başarılı (≥{{ $veri['gecme_notu'] }}) &nbsp; ☐ Tekrar</td>
        </tr>
    </table>

    <div class="yonerge">
        <strong>Sınav Yönergesi:</strong> Her soru 10 puan değerindedir. Doğru olduğunu düşündüğünüz seçeneğin harfini daire içine alınız. Başarı barajı 100 üzerinden {{ $veri['gecme_notu'] }} puandır.
    </div>

    @foreach ($veri['sorular'] as $idx => $s)
        <div class="soru-kart">
            <div class="soru-metin">{{ $idx + 1 }}. {{ $s['soru'] }}</div>
            <div class="secenekler">
                @foreach ($s['secenekler'] as $harf => $metin)
                    <div class="secenek"><strong>{{ $harf }})</strong> {{ $metin }}</div>
                @endforeach
            </div>
        </div>
    @endforeach

    <div class="sonuc-bar">
        <div class="col"><strong>Katılımcı İmza:</strong><br><br>........................</div>
        <div class="col"><strong>Değerlendiren (İGU / Eğitici):</strong><br><br>{{ $firma?->igu?->ad_soyad ?: '........................' }}</div>
        <div class="col"><strong>İşveren / Onay:</strong><br><br>{{ $firma?->isveren_vekili ?: ($firma?->isveren_ad ?: '........................') }}</div>
    </div>

    <div class="sayfa-sonu"></div>

    <div class="ust">
        <div class="sol">
            <div class="firma">{{ $firma?->unvan ?: 'İŞYERİ İSG EĞİTİM BİRİMİ' }}</div>
            <h1>{{ $veri['baslik'] }} — CEVAP ANAHTARI (EĞİTİCİ NÜSHASI)</h1>
        </div>
        <div class="sag">
            Dayanak: {{ $veri['dayanak'] }}<br>
            Geçme Notu: {{ $veri['gecme_notu'] }} / 100
        </div>
    </div>

    <table class="anahtar">
        <thead>
            <tr>
                <th style="width:8%">Soru</th>
                <th style="width:10%">Doğru</th>
                <th>Mevzuat Dayanağı & Kısa Açıklama</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($veri['sorular'] as $idx => $s)
                <tr>
                    <td style="text-align:center;font-weight:bold">{{ $idx + 1 }}</td>
                    <td style="text-align:center;font-weight:bold;color:#15803d">{{ $s['dogru'] }}</td>
                    <td>{{ $s['aciklama'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
</body>
</html>
