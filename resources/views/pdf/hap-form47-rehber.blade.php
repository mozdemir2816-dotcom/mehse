<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <title>EK 1-C Form-47 — Afet ve Acil Durum Rehberi</title>
    <style>
        @page { margin: 12mm 12mm 13mm 12mm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 7.8pt; color: #0f172a; line-height: 1.35; }
        .antet { border-bottom: 2.5px solid #0f294a; padding-bottom: 6px; margin-bottom: 8px; text-align: center; }
        .antet-ust { font-size: 8pt; font-weight: bold; color: #475569; }
        .antet-baslik { font-size: 11pt; font-weight: bold; color: #0f294a; margin-top: 2px; }
        table { width: 100%; border-collapse: collapse; font-size: 7.4pt; }
        th, td { border: 1px solid #cbd5e1; padding: 3.5px 5px; text-align: left; }
        th { background: #0f294a; color: #fff; font-weight: bold; }
        .uydu { background: #fef3c7; font-weight: bold; }
    </style>
</head>
<body>
    @php $py = $veri['yillik_ayarlar']['plan_yili'] ?? '2027'; @endphp
    <div class="antet">
        <div class="antet-ust">{{ $veri['hastane_adi'] ?? 'T.C. Sağlık Bakanlığı Bursa Şehir Hastanesi' }}</div>
        <div class="antet-baslik">EK 1-C FORM-47 (HAP.FR.47) — {{ $py }} DIŞ KURUM &amp; TAMP ACİL İLETİŞİM REHBERİ</div>
        <div style="font-size:7.2pt;color:#64748b">OYM Duvar Nüshası · Düzenleme Tarihi: {{ $tarih }} · Toplam {{ count($rehber) }} İletişim Hattı</div>
    </div>

    <table>
        <thead>
            <tr>
                <th style="width:6%">No</th>
                <th style="width:42%">Kurum / Makam Adı</th>
                <th style="width:24%">Telefon / Uydu / Faks</th>
                <th style="width:16%">Özellik</th>
                <th style="width:12%">Son Teyit</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($rehber as $i => $r)
                @php $isUydu = str_contains(mb_strtolower((string) ($r['ozellik'] ?? '')), 'uydu'); @endphp
                <tr class="{{ $isUydu ? 'uydu' : '' }}">
                    <td>{{ $i + 1 }}</td>
                    <td><strong>{{ $r['kurum'] ?? '' }}</strong></td>
                    <td style="font-family:monospace;font-weight:bold">{{ $r['telefon'] ?? '' }}</td>
                    <td>{{ $r['ozellik'] ?? '' }}</td>
                    <td>{{ $r['son_teyit'] ?? '—' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
