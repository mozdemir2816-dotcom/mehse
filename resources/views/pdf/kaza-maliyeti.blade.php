<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<style>
    * { font-family: DejaVu Sans, sans-serif; }
    body { margin: 0; color: #0f172a; font-size: 9px; line-height: 1.4; }
    .sayfa { padding: 18px 24px; }
    .ust { display: table; width: 100%; border-bottom: 2px solid #0f766e; padding-bottom: 6px; margin-bottom: 10px; }
    .ust .sol { display: table-cell; }
    .ust .sag { display: table-cell; text-align: right; font-size: 8px; color: #475569; vertical-align: top; }
    .ust .firma { font-size: 10px; font-weight: bold; color: #0f766e; }
    .ust h1 { font-size: 13.5px; margin: 2px 0 0; }
    .kpi-grid { display: table; width: 100%; border-collapse: separate; border-spacing: 6px 0; margin: 0 -6px 10px; }
    .kpi-cell { display: table-cell; width: 25%; border: 1px solid #cbd5e1; border-top: 3px solid #0f766e; padding: 6px 8px; background: #f8fafc; vertical-align: top; }
    .kpi-lbl { font-size: 7.5px; color: #475569; text-transform: uppercase; font-weight: bold; }
    .kpi-val { font-size: 11.5px; font-weight: bold; margin-top: 2px; }
    .kpi-alt { font-size: 7.5px; color: #64748b; margin-top: 2px; }
    .buzdagi-bar { width: 100%; height: 18px; border: 1px solid #94a3b8; margin: 4px 0 6px; display: table; }
    .kutu { border: 1px solid #cbd5e1; background: #f8fafc; padding: 7px 9px; margin-bottom: 10px; }
    .roi-kutu { border: 1.5px solid #0f766e; background: #f0fdfa; padding: 8px 10px; margin-bottom: 10px; }
    h2 { font-size: 10.5px; color: #0f766e; margin: 10px 0 4px; border-bottom: 1px solid #cbd5e1; padding-bottom: 2px; }
    table.tablo { width: 100%; border-collapse: collapse; font-size: 8.2px; margin-bottom: 8px; }
    table.tablo th, table.tablo td { border: 1px solid #cbd5e1; padding: 3.5px 5px; vertical-align: top; }
    table.tablo th { background: #0f172a; color: #fff; text-align: left; }
    .sag-hiza { text-align: right; white-space: nowrap; }
    .imza { width: 100%; border-collapse: collapse; margin-top: 12px; page-break-inside: avoid; }
    .imza td { width: 33.3%; text-align: center; font-size: 8.4px; border: 1px solid #cbd5e1; padding: 6px; vertical-align: bottom; }
    .imza .alan { height: 34px; border-bottom: 1px solid #0f172a; margin: 4px 10px; }
</style>
</head>
<body>
@php
    $sgk = $ozet['sgk'];
    $tl = fn ($v) => \App\Support\KazaMaliyetiHesapMotoru::tl((float) $v);
    $dogPay = max(5, min(95, (float) $ozet['dogrudan_pay_yuzde']));
    $dolPay = round(100 - $dogPay, 1);
@endphp
<div class="sayfa">
    @include('pdf.partials.mehse-antet-serit')
    <div class="ust">
        <div class="sol">
            <div class="firma">{{ $firma?->unvan ?: '—' }}</div>
            <h1>İŞ KAZASI MALİYET ANALİZİ — BUZDAĞI MODELİ YÖNETİCİ RAPORU</h1>
            <div style="font-size:8.4px;color:#334155;margin-top:2px">{{ $analiz->baslik }}</div>
        </div>
        <div class="sag">
            Analiz Kodu: <strong>{{ $analiz->analiz_kodu }}</strong><br>
            Kaza Tarihi: {{ $analiz->kaza_tarihi?->format('d.m.Y') ?? '—' }}<br>
            Kazazede: {{ $analiz->kazazede_ad_soyad ?: '—' }}<br>
            Rapor Tarihi: {{ $tarih }}
        </div>
    </div>

    <div class="kpi-grid">
        <div class="kpi-cell" style="border-top-color:#dc2626">
            <div class="kpi-lbl">Genel Toplam Maliyet</div>
            <div class="kpi-val" style="color:#991b1b">{{ $tl($ozet['genel_toplam_tl']) }}</div>
            <div class="kpi-alt">Doğrudan + Dolaylı toplam</div>
        </div>
        <div class="kpi-cell" style="border-top-color:#1d4ed8">
            <div class="kpi-lbl">Buzdağı Çarpanı</div>
            <div class="kpi-val" style="color:#1e3a8a">{{ number_format($ozet['buzdagi_carpani'], 2, ',', '.') }}×</div>
            <div class="kpi-alt">Dolaylı %{{ number_format($ozet['dolayli_pay_yuzde'], 1, ',', '.') }} · Doğrudan %{{ number_format($ozet['dogrudan_pay_yuzde'], 1, ',', '.') }}</div>
        </div>
        <div class="kpi-cell" style="border-top-color:#d97706">
            <div class="kpi-lbl">Eşdeğer Satış Cirosu</div>
            <div class="kpi-val" style="color:#92400e">{{ $tl($ozet['esdeger_ciro_tl']) }}</div>
            <div class="kpi-alt">%{{ number_format($ozet['net_kar_marji_yuzde'], 1, ',', '.') }} net kâr marjı ile</div>
        </div>
        <div class="kpi-cell" style="border-top-color:#0f766e">
            <div class="kpi-lbl">Önleme Yatırımı ROI</div>
            <div class="kpi-val" style="color:#0f766e">
                {{ $ozet['onleme_roi_carpani'] !== null ? number_format($ozet['onleme_roi_carpani'], 2, ',', '.').'×' : '—' }}
            </div>
            <div class="kpi-alt">Yatırım: {{ $ozet['onleme_yatirimi_tl'] > 0 ? $tl($ozet['onleme_yatirimi_tl']) : 'Girilmedi' }}</div>
        </div>
    </div>

    <div class="roi-kutu">
        <strong>Yönetici Özeti (Buzdağı Karar Göstergesi):</strong><br>
        {{ $ozet['yorum'] }}
        @if ($ozet['genel_toplam_tl'] > 0)
            <div class="buzdagi-bar">
                <div style="display:table-cell;width:{{ $dogPay }}%;background:#ef4444;color:#fff;font-size:7.6px;font-weight:bold;text-align:center;vertical-align:middle">
                    Buzdağı Üstü (Doğrudan): %{{ number_format($ozet['dogrudan_pay_yuzde'], 1, ',', '.') }}
                </div>
                <div style="display:table-cell;width:{{ $dolPay }}%;background:#1d4ed8;color:#fff;font-size:7.6px;font-weight:bold;text-align:center;vertical-align:middle">
                    Buzdağı Altı (Dolaylı): %{{ number_format($ozet['dolayli_pay_yuzde'], 1, ',', '.') }}
                </div>
            </div>
        @endif
        @if (filled($analiz->yonetici_ozeti))
            <div style="margin-top:4px;font-size:8.4px;color:#1e293b"><strong>Değerlendirme Notu:</strong> {{ $analiz->yonetici_ozeti }}</div>
        @endif
    </div>

    <div class="kutu">
        <strong>5510 Sayılı Kanun m.18 — SGK Geçici İş Göremezlik &amp; İşveren Ücret Farkı:</strong><br>
        {{ $sgk['aciklama'] }}
        @if (! $analiz->isveren_fark_oduyor_mu)
            <em>(İşveren ücret farkı tamamlamıyor olarak işaretlendi; doğrudan maliyete 0,00 TL yansıtıldı.)</em>
        @endif
    </div>

    <h2>1. Doğrudan Maliyetler — Buzdağı Üstü (13 Kalem · Toplam: {{ $tl($ozet['dogrudan_toplam_tl']) }})</h2>
    <table class="tablo">
        <thead>
            <tr>
                <th style="width:4%">#</th>
                <th style="width:48%">Maliyet Kalemi</th>
                <th style="width:18%" class="sag-hiza">Tutar (TL)</th>
                <th style="width:30%">Not / Dayanak</th>
            </tr>
        </thead>
        <tbody>
            @php $n = 1; @endphp
            @foreach ($ozet['dogrudan_satirlar'] as $s)
                <tr @if ($s['tutar'] > 0) style="background:#fef2f2" @endif>
                    <td style="text-align:center">{{ $n++ }}</td>
                    <td><strong>{{ $s['ad'] }}</strong><div style="color:#475569;font-size:7.3px">{{ $s['aciklama'] }}</div></td>
                    <td class="sag-hiza"><strong>{{ $tl($s['tutar']) }}</strong></td>
                    <td>{{ $s['not'] ?: ($s['otomatik'] ? '5510 m.18 otomatik' : '—') }}</td>
                </tr>
            @endforeach
            <tr style="background:#fee2e2;font-weight:bold">
                <td colspan="2" style="text-align:right">DOĞRUDAN MALİYET TOPLAMI (BUZDAĞI ÜSTÜ)</td>
                <td class="sag-hiza">{{ $tl($ozet['dogrudan_toplam_tl']) }}</td>
                <td>Pay: %{{ number_format($ozet['dogrudan_pay_yuzde'], 1, ',', '.') }}</td>
            </tr>
        </tbody>
    </table>

    <h2>2. Dolaylı Maliyetler — Buzdağı Altı (13 Kalem · {{ number_format($ozet['toplam_kayip_saat'], 1, ',', '.') }} Kayıp Saat · Toplam: {{ $tl($ozet['dolayli_toplam_tl']) }})</h2>
    <table class="tablo">
        <thead>
            <tr>
                <th style="width:4%">#</th>
                <th style="width:40%">Maliyet Kalemi</th>
                <th style="width:18%">Saat / Rol</th>
                <th style="width:16%" class="sag-hiza">Toplam (TL)</th>
                <th style="width:22%">Not</th>
            </tr>
        </thead>
        <tbody>
            @php $n = 1; @endphp
            @foreach ($ozet['dolayli_satirlar'] as $s)
                <tr @if ($s['toplam'] > 0) style="background:#eff6ff" @endif>
                    <td style="text-align:center">{{ $n++ }}</td>
                    <td><strong>{{ $s['ad'] }}</strong><div style="color:#475569;font-size:7.3px">{{ $s['aciklama'] }}</div></td>
                    <td>
                        @if ($s['rol'] === 'sabit')
                            Direkt TL
                        @else
                            {{ number_format($s['saat'], 1, ',', '.') }} sa × {{ number_format($s['saatlik_birim'], 0, ',', '.') }} TL ({{ $s['rol_etiket'] }})
                        @endif
                    </td>
                    <td class="sag-hiza"><strong>{{ $tl($s['toplam']) }}</strong></td>
                    <td>{{ $s['not'] ?: '—' }}</td>
                </tr>
            @endforeach
            <tr style="background:#dbeafe;font-weight:bold">
                <td colspan="3" style="text-align:right">DOLAYLI MALİYET TOPLAMI (BUZDAĞI ALTI)</td>
                <td class="sag-hiza">{{ $tl($ozet['dolayli_toplam_tl']) }}</td>
                <td>Pay: %{{ number_format($ozet['dolayli_pay_yuzde'], 1, ',', '.') }}</td>
            </tr>
        </tbody>
    </table>

    <table class="imza">
        <tr>
            <td><strong>ANALİZİ HAZIRLAYAN (İGU)</strong><div class="alan"></div>{{ $firma?->igu?->ad_soyad ?: ($firma?->user?->name ?: '........................') }}</td>
            <td><strong>MALİ İŞLER / İK SORUMLUSU</strong><div class="alan"></div>........................</td>
            <td><strong>İŞVEREN / GENEL MÜDÜR</strong><div class="alan"></div>{{ $firma?->isveren_vekili ?: ($firma?->isveren_ad ?: '........................') }}</td>
        </tr>
    </table>
</div>
</body>
</html>
