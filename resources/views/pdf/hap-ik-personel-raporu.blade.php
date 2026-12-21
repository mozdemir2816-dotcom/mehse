<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <title>HAP İK Personel ve Branş Dağılımı Raporu</title>
    <style>
        @page { margin: 12mm 12mm 13mm 12mm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 7.7pt; color: #0f172a; line-height: 1.35; }
        .antet { border-bottom: 2.5px solid #0f294a; padding-bottom: 6px; margin-bottom: 8px; text-align: center; }
        .antet-ust { font-size: 8pt; font-weight: bold; color: #475569; }
        .antet-baslik { font-size: 11pt; font-weight: bold; color: #0f294a; margin-top: 2px; }
        .bolum { background: #0f294a; color: #fff; font-weight: bold; padding: 4px 7px; margin: 8px 0 4px 0; font-size: 8.2pt; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 7px; font-size: 7.2pt; }
        th, td { border: 1px solid #cbd5e1; padding: 3.2px 5px; text-align: left; }
        th { background: #e2e8f0; font-weight: bold; }
        .num { text-align: right; white-space: nowrap; }
        .sayfa-basi { page-break-before: always; }
    </style>
</head>
<body>
    @php $py = $veri['yillik_ayarlar']['plan_yili'] ?? '2027'; @endphp
    <div class="antet">
        <div class="antet-ust">{{ $veri['hastane_adi'] ?? 'T.C. Sağlık Bakanlığı Bursa Şehir Hastanesi' }}</div>
        <div class="antet-baslik">HAP {{ $py }} — 8.1.26–8.1.28 PERSONEL VE BRANŞ DAĞILIMI RAPORU</div>
        <div style="font-size:7.2pt;color:#64748b">Sayım Baz Tarihi: {{ $ik['sayim_tarihi'] ?? $tarih }} · Rapor Tarihi: {{ $tarih }} · Yön. Md. 15 (6 Aylık Güncelleme)</div>
    </div>

    <div class="bolum">1. 8.1.28 GENEL PERSONEL DAĞILIMI (Kamu: {{ number_format($ozet['kamu_toplam'], 0, ',', '.') }} · İSS: {{ number_format($ozet['iss_toplam'], 0, ',', '.') }} · Genel Toplam: {{ number_format($ozet['genel_toplam'], 0, ',', '.') }})</div>
    <table>
        <thead><tr><th>Ünvan / Kadro</th><th style="width:18%">Grup</th><th class="num" style="width:14%">Adet</th></tr></thead>
        <tbody>
            @foreach ((array) ($ik['ozet_dagilim'] ?? []) as $r)
                <tr><td><strong>{{ $r['unvan'] ?? '' }}</strong></td><td>{{ $r['grup'] ?? '' }}</td><td class="num">{{ number_format((int) ($r['adet'] ?? 0), 0, ',', '.') }}</td></tr>
            @endforeach
            <tr style="background:#f1f5f9;font-weight:bold"><td colspan="2">GENEL TOPLAM</td><td class="num">{{ number_format($ozet['genel_toplam'], 0, ',', '.') }}</td></tr>
        </tbody>
    </table>

    <div class="bolum">2. HEKİM DIŞI SAĞLIK PERSONELİ ({{ number_format($ozet['hekim_disi_toplam'], 0, ',', '.') }} Kişi)</div>
    <table>
        <thead><tr><th>Branş</th><th>Unvan</th><th class="num" style="width:12%">Aktif</th></tr></thead>
        <tbody>
            @foreach ((array) ($ik['hekim_disi'] ?? []) as $r)
                @if ((int) ($r['aktif'] ?? 0) > 0)
                    <tr><td>{{ $r['brans'] ?? '' }}</td><td>{{ $r['unvan'] ?? '' }}</td><td class="num">{{ number_format((int) ($r['aktif'] ?? 0), 0, ',', '.') }}</td></tr>
                @endif
            @endforeach
        </tbody>
    </table>

    <div class="sayfa-basi"></div>
    <div class="bolum">3. 8.1.26 BRANŞLARA GÖRE AKTİF HEKİM DAĞILIMI ({{ number_format($ozet['hekim_toplam'], 0, ',', '.') }} Hekim)</div>
    <table style="font-size:6.8pt">
        <thead><tr><th>Uzmanlık / Branş</th><th>Unvan</th><th class="num" style="width:10%">Aktif</th></tr></thead>
        <tbody>
            @foreach ((array) ($ik['hekim_branslar'] ?? []) as $r)
                @if ((int) ($r['aktif'] ?? 0) > 0)
                    <tr><td>{{ $r['brans'] ?? '' }}</td><td>{{ $r['unvan'] ?? '' }}</td><td class="num">{{ (int) ($r['aktif'] ?? 0) }}</td></tr>
                @endif
            @endforeach
        </tbody>
    </table>

    <div class="bolum">4. GENEL İDARİ HİZMETLER ({{ $ozet['gih_toplam'] }}) &amp; SÜREKLİ İŞÇİ ({{ $ozet['isci_toplam'] }})</div>
    <table>
        <thead><tr><th>Görev / Alan</th><th>Kadro / Unvan</th><th class="num" style="width:12%">Aktif</th></tr></thead>
        <tbody>
            @foreach (array_merge((array) ($ik['gih_personel'] ?? []), (array) ($ik['surekli_isci'] ?? [])) as $r)
                @if ((int) ($r['aktif'] ?? 0) > 0)
                    <tr><td>{{ $r['brans'] ?? '' }}</td><td>{{ $r['unvan'] ?? '' }}</td><td class="num">{{ (int) ($r['aktif'] ?? 0) }}</td></tr>
                @endif
            @endforeach
        </tbody>
    </table>
</body>
</html>
