<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <title>HAP Birim Veri Talep Yazıları</title>
    <style>
        @page { margin: 16mm 16mm 16mm 16mm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 9.5pt; color: #0f172a; line-height: 1.5; }
        .sayfa { page-break-after: always; }
        .sayfa:last-child { page-break-after: auto; }
        .ust { text-align: center; font-weight: bold; font-size: 10.5pt; color: #0f294a; border-bottom: 2px solid #0f294a; padding-bottom: 8px; margin-bottom: 14px; }
        .meta { margin-bottom: 12px; font-size: 9pt; }
        .meta td { padding: 3px 0; vertical-align: top; }
        .madde-box { border: 1px solid #cbd5e1; background: #f8fafc; padding: 10px 12px; margin: 10px 0 16px 0; }
        ol { margin: 4px 0 4px 18px; padding: 0; }
        li { margin-bottom: 6px; }
        .imza { margin-top: 26px; text-align: right; font-size: 9.2pt; }
    </style>
</head>
<body>
    @php
        $ay = (array) ($veri['yillik_ayarlar'] ?? []);
        $py = $ay['plan_yili'] ?? '2027';
        $hastane = $veri['hastane_adi'] ?? 'T.C. Sağlık Bakanlığı Bursa Şehir Hastanesi';
        $baskan = $veri['oye_ekibi'][0] ?? [];
    @endphp

    @foreach ($talepler as $t)
        <div class="sayfa">
            <div class="ust">
                T.C.<br>
                SAĞLIK BAKANLIĞI<br>
                {{ mb_strtoupper(str_replace('T.C. Sağlık Bakanlığı ', '', $hastane), 'UTF-8') }}<br>
                HAP OFİSİ / BAŞHEKİMLİK
            </div>

            <table class="meta" style="width:100%">
                <tr><td style="width:15%"><strong>Tarih:</strong></td><td>{{ $tarih }}</td></tr>
                <tr><td><strong>Konu:</strong></td><td><strong>{{ $t['konu'] }}</strong></td></tr>
                <tr><td><strong>Dağıtım:</strong></td><td><strong>{{ $t['birim'] }}</strong></td></tr>
            </table>

            <p style="text-align:justify">
                18 Mart 2020 tarih ve 31072 sayılı Resmî Gazete'de yayımlanan <em>Hastane Afet ve Acil Durum Planları (HAP) Uygulama Yönetmeliği</em>
                ve T.C. Sağlık Bakanlığı HAP Hazırlama Kılavuzu (Sürüm 2) uyarınca hastanemiz <strong>{{ $py }} yılı</strong> HAP güncelleme ve
                15 Ocak İl Sağlık Müdürlüğü (KHHB) teslim süreci yürütülmektedir.
            </p>
            <p style="text-align:justify">
                Plan bütünlüğünün ve mevzuat uyumluluğunun sağlanabilmesi amacıyla biriminiz sorumluluğundaki aşağıda belirtilen bilgi, belge ve
                teyitlerin en geç <strong>5 (beş) iş günü</strong> içinde HAP Ofisine bildirilmesi hususunda gereğini arz/rica ederim.
            </p>

            <div class="madde-box">
                <ol>
                    @foreach ($t['maddeler'] as $m)
                        <li>{{ $m }}</li>
                    @endforeach
                </ol>
            </div>

            <div class="imza">
                <strong>{{ $baskan['asil_ad'] ?? 'Başhekim' }}</strong><br>
                Başhekim / HAP Başkanı<br><br>
                <em>(EBYS / Islak İmza)</em>
            </div>
        </div>
    @endforeach
</body>
</html>
