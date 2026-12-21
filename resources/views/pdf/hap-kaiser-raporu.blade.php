<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <title>EK 2-C KAISER Risk Analizi</title>
    <style>
        @page { margin: 12mm 12mm 13mm 12mm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 8.2pt; color: #0f172a; line-height: 1.35; }
        .antet { border-bottom: 2.5px solid #0f294a; padding-bottom: 6px; margin-bottom: 10px; text-align: center; }
        .antet-ust { font-size: 8.2pt; font-weight: bold; color: #475569; }
        .antet-baslik { font-size: 11.5pt; font-weight: bold; color: #0f294a; margin-top: 2px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 10px; font-size: 7.9pt; }
        th, td { border: 1px solid #cbd5e1; padding: 4.5px 5px; text-align: center; vertical-align: middle; }
        th { background: #0f294a; color: #fff; font-weight: bold; }
        td.sol { text-align: left; }
        .bar-bg { width: 90px; height: 9px; background: #e2e8f0; border-radius: 3px; overflow: hidden; display: inline-block; vertical-align: middle; }
        .bar-fill { height: 100%; }
        .err { color: #dc2626; font-weight: bold; }
        .warn { color: #b45309; font-weight: bold; }
        .ok { color: #15803d; font-weight: bold; }
    </style>
</head>
<body>
    @php
        $ay = (array) ($veri['yillik_ayarlar'] ?? []);
        $py = $ay['plan_yili'] ?? '2027';
        $baskan = $veri['oye_ekibi'][0] ?? [];
    @endphp
    <div class="antet">
        <div class="antet-ust">{{ $veri['hastane_adi'] ?? 'T.C. Sağlık Bakanlığı Bursa Şehir Hastanesi' }}</div>
        <div class="antet-baslik">EK 2-C — {{ $py }} YILI KAISER HASTANE TEHLİKE VE ZARAR GÖREBİLİRLİK (RİSK) ANALİZİ</div>
        <div style="font-size:7.8pt;color:#334155;margin-top:2px">
            Değerlendirme Tarihi: <strong>{{ $ay['kaiser_analiz_tarihi'] ?? $tarih }}</strong> · Ölçek: 0 = Yok/Mükemmel, 1 = Düşük Risk, 2 = Orta Risk, 3 = Yüksek Risk/Düşük Hazırlık · Formül: (Olasılık/3) × (Şiddet+Hazırlık Toplamı/18) × 100
        </div>
    </div>

    <table>
        <thead>
            <tr>
                <th style="width:4%">#</th>
                <th style="width:10%">Kategori</th>
                <th style="width:27%">Tehlike / Olay Türü</th>
                <th>Olasılık<br>(0–3)</th>
                <th>İnsan<br>(0–3)</th>
                <th>Mal/Mülk<br>(0–3)</th>
                <th>İş Etkisi<br>(0–3)</th>
                <th>Hazırlık<br>(0–3)</th>
                <th>İç Kay.<br>(0–3)</th>
                <th>Dış Kay.<br>(0–3)</th>
                <th style="width:15%">Göreli Risk (%)</th>
                <th style="width:8%">Seviye</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($satirlar as $i => $s)
                @php
                    $barRenk = $s['renk'] === 'err' ? '#dc2626' : ($s['renk'] === 'warn' ? '#d97706' : '#16a34a');
                @endphp
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td>{{ $s['kategori'] ?? '' }}</td>
                    <td class="sol"><strong>{{ $s['tehlike'] ?? '' }}</strong></td>
                    <td>{{ $s['olasilik'] ?? 0 }}</td>
                    <td>{{ $s['insan'] ?? 0 }}</td>
                    <td>{{ $s['mal'] ?? 0 }}</td>
                    <td>{{ $s['is'] ?? 0 }}</td>
                    <td>{{ $s['hazirlik'] ?? 0 }}</td>
                    <td>{{ $s['ic'] ?? 0 }}</td>
                    <td>{{ $s['dis'] ?? 0 }}</td>
                    <td class="sol">
                        <span class="{{ $s['renk'] }}">%{{ $s['risk_yuzde'] }}</span>
                        <span class="bar-bg"><span class="bar-fill" style="width:{{ min(100, $s['risk_yuzde']) }}%;background:{{ $barRenk }}"></span></span>
                    </td>
                    <td class="{{ $s['renk'] }}">{{ $s['seviye'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table style="margin-top:10px">
        <tr>
            <td class="sol" style="width:50%;height:48px"><strong>HAZIRLAYAN:</strong> HAP Hazırlama Komisyonu / HAP Ofisi · Tarih: {{ $tarih }}</td>
            <td class="sol" style="width:50%;height:48px"><strong>ONAYLAYAN:</strong> {{ $baskan['asil_ad'] ?? 'Başhekim' }} (HAP Başkanı) · İmza:</td>
        </tr>
    </table>
</body>
</html>
