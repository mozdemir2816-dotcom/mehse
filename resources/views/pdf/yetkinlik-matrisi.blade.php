<!doctype html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <title>Personel İSG Yetkinlik Matrisi — {{ $firma->unvan }}</title>
    <style>
        @page { margin: 10mm 8mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 6.6pt; color: #0f172a; margin: 0; }
        .baslik { border-bottom: 2px solid #0f172a; padding-bottom: 5px; margin-bottom: 8px; }
        .baslik h1 { font-size: 11.5pt; margin: 0; }
        .baslik p { font-size: 7.4pt; margin: 2px 0 0; color: #475569; }
        table { width: 100%; border-collapse: collapse; margin-top: 6px; }
        th { background: #0f172a; color: #fff; padding: 3px 2px; font-size: 5.8pt; text-align: center; border: 1px solid #334155; }
        td { border: 1px solid #cbd5e1; padding: 3px 2px; text-align: center; font-size: 5.8pt; }
        .sol { text-align: left; padding-left: 4px; }
        .gecerli { background: #dcfce7; color: #166534; font-weight: bold; }
        .yaklasan { background: #fef3c7; color: #92400e; font-weight: bold; }
        .dolmus { background: #fee2e2; color: #991b1b; font-weight: bold; }
        .eksik { background: #fff1f2; color: #be123c; font-weight: bold; }
        .muaf { color: #94a3b8; }
        .bolum { margin-top: 10px; font-size: 8.5pt; font-weight: bold; color: #0f172a; }
    </style>
</head>
<body>
    <div class="baslik">
        <h1>PERSONEL İSG YETKİNLİK MATRİSİ (18 YETKİNLİK)</h1>
        <p>
            <strong>Firma:</strong> {{ $firma->unvan }} ·
            <strong>{{ $matris['rg_egitim_ozeti'] }}</strong> ·
            <strong>Genel Uyum:</strong> %{{ $matris['ozet']['genel_uyum'] }} ·
            <strong>Tarih:</strong> {{ $tarih }}
        </p>
    </div>

    <table>
        <thead>
            <tr>
                <th class="sol" style="width:12%">Çalışan</th>
                <th style="width:4%">Uyum</th>
                @foreach ($yetkinlikler as $meta)
                    <th>{{ $meta['kisa'] }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($matris['satirlar'] as $s)
                <tr>
                    <td class="sol"><strong>{{ $s['ad_soyad'] }}</strong></td>
                    <td><strong>%{{ $s['uyum_yuzde'] }}</strong></td>
                    @foreach (array_keys($yetkinlikler) as $yKod)
                        @php $h = $s['hucreler'][$yKod]; @endphp
                        <td class="{{ $h['durum'] }}">{{ $h['etiket'] }}</td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="bolum">Canlı Acil Durum Ekip Yeterlilik Doğrulaması</div>
    <table>
        <thead>
            <tr>
                <th class="sol">Ekip / Görev</th>
                <th class="sol">Yasal Kural</th>
                <th>Gereken</th>
                <th>Mevcut</th>
                <th>Eksik</th>
                <th>Durum</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($matris['ekip_yeterlilik'] as $ek)
                <tr>
                    <td class="sol"><strong>{{ $ek['ad'] }}</strong></td>
                    <td class="sol">{{ $ek['kural'] }}</td>
                    <td>{{ $ek['gereken'] }}</td>
                    <td>{{ $ek['mevcut'] }}</td>
                    <td class="{{ $ek['eksik'] > 0 ? 'dolmus' : 'gecerli' }}">{{ $ek['eksik'] }}</td>
                    <td class="{{ $ek['yeterli'] ? 'gecerli' : 'dolmus' }}">{{ $ek['yeterli'] ? 'Yeterli' : 'Eksik Var' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
