<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <title>HAP YORA (Form-48/49) ve Periyodik Bakım / SKT Raporu</title>
    <style>
        @page { margin: 12mm 12mm 13mm 12mm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 7.8pt; color: #0f172a; line-height: 1.35; }
        .antet { border-bottom: 2.5px solid #0f294a; padding-bottom: 6px; margin-bottom: 8px; text-align: center; }
        .antet-ust { font-size: 8pt; font-weight: bold; color: #475569; }
        .antet-baslik { font-size: 11pt; font-weight: bold; color: #0f294a; margin-top: 2px; }
        .bolum { background: #0f294a; color: #fff; font-weight: bold; padding: 4px 7px; margin: 8px 0 4px 0; font-size: 8.2pt; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 8px; font-size: 7.2pt; }
        th, td { border: 1px solid #cbd5e1; padding: 3.5px 5px; vertical-align: top; text-align: left; }
        th { background: #e2e8f0; font-weight: bold; }
        .ok { color: #15803d; font-weight: bold; }
        .warn { color: #b45309; font-weight: bold; }
        .err { color: #dc2626; font-weight: bold; }
    </style>
</head>
<body>
    @php $py = $veri['yillik_ayarlar']['plan_yili'] ?? '2027'; @endphp
    <div class="antet">
        <div class="antet-ust">{{ $veri['hastane_adi'] ?? 'T.C. Sağlık Bakanlığı Bursa Şehir Hastanesi' }}</div>
        <div class="antet-baslik">HAP {{ $py }} — YORA (EK 1-C FORM-48 / FORM-49) VE KRİTİK ALTYAPI PERİYODİK BAKIM / SKT RAPORU</div>
        <div style="font-size:7.2pt;color:#64748b">Düzenleme Tarihi: {{ $tarih }} · Doküman Kodları: HAP.FR.48 / HAP.FR.49 · Kılavuz v2 Md. 8.3–8.4</div>
    </div>

    @if ($tip === 'tumu' || $tip === 'form48_49')
        <div class="bolum">1. EK 1-C FORM-48 &amp; FORM-49 — YAPISAL VE YAPISAL OLMAYAN RİSK AZALTMA (YORA · %{{ $analiz['yora']['yuzde'] }} Tamamlandı)</div>
        <table>
            <thead>
                <tr>
                    <th style="width:16%">Blok / Birim</th>
                    <th style="width:16%">Kategori</th>
                    <th style="width:22%">Tespit Edilen Risk / Sorun</th>
                    <th style="width:22%">Alınan Önlem / Sabitleme</th>
                    <th style="width:10%">Sorumlu</th>
                    <th style="width:7%">Termin</th>
                    <th style="width:7%">Durum</th>
                </tr>
            </thead>
            <tbody>
                @foreach ((array) ($veri['yora_kayitlari'] ?? []) as $y)
                    <tr>
                        <td><strong>{{ $y['blok_birim'] ?? '' }}</strong></td>
                        <td>{{ $y['kategori'] ?? '' }}</td>
                        <td>{{ $y['risk_sorun'] ?? '' }}</td>
                        <td>{{ $y['onlem_sabitleme'] ?? '' }}</td>
                        <td>{{ $y['sorumlu'] ?? '' }}</td>
                        <td>{{ $y['termin'] ?? '' }}</td>
                        <td class="{{ ($y['durum'] ?? '') === 'Tamamlandı' ? 'ok' : (($y['durum'] ?? '') === 'Kritik' ? 'err' : 'warn') }}">{{ $y['durum'] ?? '' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if ($tip === 'tumu' || $tip === 'bakim_skt')
        <div class="bolum">2. KRİTİK ALTYAPI PERİYODİK BAKIM, TEST, NDK LİSANS &amp; SKT TAKVİMİ ({{ $analiz['bakim']['gecikmis'] }} Gecikmiş · {{ $analiz['bakim']['yaklasan'] }} Yaklaşan)</div>
        <table>
            <thead>
                <tr>
                    <th style="width:8%">Kod</th>
                    <th style="width:17%">Kategori</th>
                    <th style="width:23%">Ekipman / Sistem / Lisans</th>
                    <th style="width:9%">Periyot</th>
                    <th style="width:12%">Sorumlu</th>
                    <th style="width:9%">Son Test</th>
                    <th style="width:10%">Sonraki/SKT</th>
                    <th style="width:12%">Durum</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($analiz['bakim']['satirlar'] as $b)
                    <tr>
                        <td><strong>{{ $b['kod'] ?? '' }}</strong></td>
                        <td>{{ $b['kategori'] ?? '' }}</td>
                        <td>{{ $b['ekipman_sistem'] ?? '' }}</td>
                        <td>{{ $b['periyot'] ?? '' }}</td>
                        <td>{{ $b['sorumlu_birim'] ?? '' }}</td>
                        <td>{{ $b['son_tarih'] ?? '—' }}</td>
                        <td>{{ $b['sonraki_tarih'] ?? '—' }}</td>
                        <td class="{{ $b['durum'] === 'ok' ? 'ok' : ($b['durum'] === 'err' ? 'err' : 'warn') }}">{{ $b['etiket'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <table style="margin-top:14px">
        <tr>
            <td style="width:33%;text-align:center;height:48px"><strong>Teknik Hizmetler / BRS-İSS</strong><br><span style="color:#64748b">İmza / Tarih</span></td>
            <td style="width:33%;text-align:center;height:48px"><strong>İSG / HAP Ofisi</strong><br><span style="color:#64748b">İmza / Tarih</span></td>
            <td style="width:34%;text-align:center;height:48px"><strong>Onaylayan (HAP Başkanı / Başhekim)</strong><br><span style="color:#64748b">{{ $veri['oye_ekibi'][0]['asil_ad'] ?? 'Doç. Dr. Salih METİN' }}</span></td>
        </tr>
    </table>
</body>
</html>
