<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <title>HAP Araç Filosu ve Kan Transfüzyon Merkezi Kritik Stok Raporu</title>
    <style>
        @page { margin: 12mm 12mm 13mm 12mm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 7.8pt; color: #0f172a; line-height: 1.35; }
        .antet { border-bottom: 2.5px solid #0f294a; padding-bottom: 6px; margin-bottom: 8px; text-align: center; }
        .antet-ust { font-size: 8pt; font-weight: bold; color: #475569; }
        .antet-baslik { font-size: 11pt; font-weight: bold; color: #0f294a; margin-top: 2px; }
        .bolum { background: #0f294a; color: #fff; font-weight: bold; padding: 4px 7px; margin: 8px 0 4px 0; font-size: 8.2pt; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 8px; font-size: 7.2pt; }
        th, td { border: 1px solid #cbd5e1; padding: 3.5px 5px; text-align: left; }
        th { background: #e2e8f0; font-weight: bold; }
        .num { text-align: right; white-space: nowrap; }
        .err { color: #dc2626; font-weight: bold; }
        .ok { color: #15803d; font-weight: bold; }
    </style>
</head>
<body>
    @php
        $py = $veri['yillik_ayarlar']['plan_yili'] ?? '2027';
        $filo = (array) ($veri['arac_filosu'] ?? []);
        $kan = (array) ($veri['kan_merkezi_stok'] ?? []);
    @endphp
    <div class="antet">
        <div class="antet-ust">{{ $veri['hastane_adi'] ?? 'T.C. Sağlık Bakanlığı Bursa Şehir Hastanesi' }}</div>
        <div class="antet-baslik">HAP {{ $py }} — ARAÇ FİLOSU, ŞOFÖR LİSTESİ VE KAN MERKEZİ KRİTİK STOK RAPORU</div>
        <div style="font-size:7.2pt;color:#64748b">Düzenleme Tarihi: {{ $tarih }} · {{ $kvkk ? 'KVKK MASKELİ DIŞ PAYLAŞIM NÜSHASI' : 'KURUM İÇİ NÜSHA' }}</div>
    </div>

    <div class="bolum">1. HASTANE ARAÇ FİLOSU ({{ $analiz['filo']['arac_toplam'] }} Araç · {{ $analiz['filo']['ambulans'] }} Ambulans)</div>
    <table>
        <thead><tr><th>Araç Adı</th><th style="width:14%">Plaka</th><th>Kullanım Amacı</th><th style="width:13%">Muayene</th><th style="width:13%">Sigorta</th><th style="width:13%">Durum</th></tr></thead>
        <tbody>
            @foreach ($analiz['filo']['arac_satirlar'] as $a)
                <tr>
                    <td><strong>{{ $a['arac_adi'] ?? '' }}</strong></td>
                    <td><strong>{{ $a['plaka'] ?? '' }}</strong></td>
                    <td>{{ $a['kullanim_amaci'] ?? '' }}</td>
                    <td>{{ $a['muayene_bitis'] ?? '—' }}</td>
                    <td>{{ $a['sigorta_bitis'] ?? '—' }}</td>
                    <td class="{{ $a['durum'] === 'err' ? 'err' : 'ok' }}">{{ $a['etiket'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="bolum">2. GÖREVLİ ŞOFÖR LİSTESİ ({{ $analiz['filo']['sofor_toplam'] }} Şoför) &amp; HASTANE İÇİ ARAÇLAR ({{ $analiz['filo']['ic_arac_toplam'] }} Adet)</div>
    <table>
        <thead><tr><th style="width:6%">No</th><th>Ad Soyad</th><th style="width:15%">Mezuniyet</th><th style="width:15%">Meslek</th><th style="width:20%">Telefon</th><th style="width:10%">Ehliyet</th></tr></thead>
        <tbody>
            @foreach ((array) ($filo['soforler'] ?? []) as $i => $s)
                <tr>
                    <td>{{ $s['sira'] ?? ($i + 1) }}</td>
                    <td><strong>{{ $s['ad_soyad'] ?? '' }}</strong></td>
                    <td>{{ $s['mezuniyet'] ?? '' }}</td>
                    <td>{{ $s['meslek'] ?? '' }}</td>
                    <td>{{ $kvkk ? '0(5XX) XXX XX XX [KVKK]' : ($s['telefon'] ?? '') }}</td>
                    <td><strong>{{ $s['ehliyet'] ?? '' }}</strong></td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table>
        <thead><tr><th>Hastane İçi Taşıma / Ulaşım Aracı</th><th class="num" style="width:15%">Miktar</th></tr></thead>
        <tbody>
            @foreach ((array) ($filo['ic_araclar'] ?? []) as $ic)
                <tr><td>{{ $ic['arac'] ?? '' }}</td><td class="num"><strong>{{ (int) ($ic['miktar'] ?? 0) }}</strong></td></tr>
            @endforeach
        </tbody>
    </table>

    <div class="bolum">3. KAN TRANSFÜZYON MERKEZİ KRİTİK STOK EŞİKLERİ ({{ $kan['hizmet_duzeni'] ?? '24 saat' }} · Gündüz {{ $kan['gunduz_personel'] ?? 15 }} / Gece {{ $kan['gece_personel'] ?? 4 }} Personel)</div>
    <table>
        <thead>
            <tr>
                <th>Kan Grubu</th>
                <th class="num">Eritrosit Eşik</th><th class="num">Eritrosit Mevcut</th>
                <th class="num">TDP Eşik</th><th class="num">TDP Mevcut</th>
                <th class="num">Kriyo Eşik</th><th class="num">Kriyo Mevcut</th>
            </tr>
        </thead>
        <tbody>
            @foreach ((array) ($kan['gruplar'] ?? []) as $g)
                <tr>
                    <td><strong>{{ $g['grup'] ?? '' }}</strong></td>
                    <td class="num">{{ $g['eritrosit_esik'] ?? 0 }}</td>
                    <td class="num {{ ($g['eritrosit_mevcut'] ?? 0) < ($g['eritrosit_esik'] ?? 0) ? 'err' : 'ok' }}">{{ $g['eritrosit_mevcut'] ?? 0 }}</td>
                    <td class="num">{{ $g['tdp_esik'] ?? 0 }}</td>
                    <td class="num {{ ($g['tdp_mevcut'] ?? 0) < ($g['tdp_esik'] ?? 0) ? 'err' : 'ok' }}">{{ $g['tdp_mevcut'] ?? 0 }}</td>
                    <td class="num">{{ $g['kriyo_esik'] ?? 0 }}</td>
                    <td class="num {{ ($g['kriyo_mevcut'] ?? 0) < ($g['kriyo_esik'] ?? 0) ? 'err' : 'ok' }}">{{ $g['kriyo_mevcut'] ?? 0 }}</td>
                </tr>
            @endforeach
            <tr style="background:#f1f5f9;font-weight:bold">
                <td>TOPLAM ÜNİTE</td>
                <td class="num">{{ $analiz['kan']['eritrosit_esik'] }}</td><td class="num">{{ $analiz['kan']['eritrosit_mevcut'] }}</td>
                <td class="num">{{ $analiz['kan']['tdp_esik'] }}</td><td class="num">{{ $analiz['kan']['tdp_mevcut'] }}</td>
                <td class="num">{{ $analiz['kan']['kriyo_esik'] }}</td><td class="num">{{ $analiz['kan']['kriyo_mevcut'] }}</td>
            </tr>
        </tbody>
    </table>
</body>
</html>
