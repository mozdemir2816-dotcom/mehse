<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <title>HAP Hazırlama Komisyonu Toplantı Tutanağı</title>
    <style>
        @page { margin: 14mm 14mm 15mm 14mm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 8.8pt; color: #0f172a; line-height: 1.42; }
        .antet { border-bottom: 2.5px solid #0f294a; padding-bottom: 7px; margin-bottom: 10px; text-align: center; }
        .antet-ust { font-size: 8.4pt; font-weight: bold; color: #475569; }
        .antet-baslik { font-size: 11.5pt; font-weight: bold; color: #0f294a; margin-top: 3px; }
        .bolum { background: #0f294a; color: #fff; font-weight: bold; padding: 4.5px 8px; margin: 9px 0 5px 0; font-size: 8.8pt; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 9px; font-size: 8pt; }
        th, td { border: 1px solid #cbd5e1; padding: 4.5px 6px; vertical-align: top; text-align: left; }
        th { background: #e2e8f0; font-weight: bold; }
        .kutu { border: 1px solid #cbd5e1; padding: 7px 9px; white-space: pre-line; margin-bottom: 8px; }
    </style>
</head>
<body>
    @php
        $ay = (array) ($veri['yillik_ayarlar'] ?? []);
        $komisyon = (array) ($veri['hap_komisyonu'] ?? []);
    @endphp
    <div class="antet">
        <div class="antet-ust">{{ $veri['hastane_adi'] ?? 'T.C. Sağlık Bakanlığı Bursa Şehir Hastanesi' }}</div>
        <div class="antet-baslik">HAP HAZIRLAMA KOMİSYONU TOPLANTI TUTANAĞI (YÖNETMELİK MD. 10/5)</div>
    </div>

    <table>
        <tr>
            <td style="width:20%;background:#f1f5f9"><strong>Toplantı No</strong></td>
            <td style="width:30%">{{ $tutanak['toplanti_no'] ?? '2027/01' }}</td>
            <td style="width:20%;background:#f1f5f9"><strong>Tarih / Saat</strong></td>
            <td style="width:30%">{{ $tutanak['tarih'] ?? '' }} · {{ $tutanak['saat'] ?? '' }}</td>
        </tr>
        <tr>
            <td style="background:#f1f5f9"><strong>Toplantı Yeri</strong></td>
            <td>{{ $tutanak['yer'] ?? 'Başhekimlik Toplantı Salonu' }}</td>
            <td style="background:#f1f5f9"><strong>Gönderilecek Makam</strong></td>
            <td>{{ $ay['inceleme_makami'] ?? 'Kamu Hastaneleri Hizmetleri Başkanlığı' }}</td>
        </tr>
    </table>

    <div class="bolum">1. TOPLANTI GÜNDEMİ</div>
    <div class="kutu">{{ $tutanak['gundem'] ?? '' }}</div>

    <div class="bolum">2. ALINAN KARARLAR</div>
    <div class="kutu">{{ $tutanak['kararlar'] ?? '' }}</div>

    <div class="bolum">3. KATILIMCI KOMİSYON ÜYELERİ İMZA ÇİZELGESİ (YÖNETMELİK MD. 8)</div>
    <table style="font-size:7.6pt">
        <thead>
            <tr>
                <th style="width:6%">No</th>
                <th style="width:30%">Adı Soyadı</th>
                <th style="width:44%">Görevi / Unvanı</th>
                <th style="width:20%">İmza</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($komisyon as $idx => $k)
                <tr>
                    <td style="text-align:center">{{ $k['no'] ?? ($idx + 1) }}</td>
                    <td><strong>{{ $k['ad_soyad'] ?: '............................' }}</strong></td>
                    <td>{{ $k['zorunlu_gorev'] ?? '' }}</td>
                    <td style="height:20px"></td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
