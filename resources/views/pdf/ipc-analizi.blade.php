<!doctype html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <title>6331 m.26 İPC Ceza Risk Analizi — {{ $firma->unvan }}</title>
    <style>
        @page { margin: 13mm 12mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 8.2pt; color: #0f172a; margin: 0; }
        .baslik { border-bottom: 2px solid #991b1b; padding-bottom: 6px; margin-bottom: 10px; }
        .baslik h1 { font-size: 13pt; margin: 0; color: #991b1b; }
        .baslik p { font-size: 8pt; margin: 3px 0 0; color: #475569; }
        .kpi-grid { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        .kpi-grid td { width: 25%; border: 1px solid #fecaca; background: #fef2f2; padding: 7px 8px; text-align: center; }
        .kpi-grid small { display: block; font-size: 7pt; color: #7f1d1d; text-transform: uppercase; }
        .kpi-grid b { display: block; font-size: 11pt; color: #991b1b; margin-top: 2px; }
        table.liste { width: 100%; border-collapse: collapse; margin-top: 6px; }
        table.liste th { background: #991b1b; color: #fff; padding: 5px 6px; font-size: 7.4pt; text-align: left; }
        table.liste td { border: 1px solid #cbd5e1; padding: 5px 6px; font-size: 7.4pt; vertical-align: top; }
        .sag { text-align: right; white-space: nowrap; }
        .not { margin-top: 10px; padding: 7px 10px; background: #fffbeb; border: 1px solid #f59e0b; font-size: 7.5pt; color: #78350f; }
    </style>
</head>
<body>
    <div class="baslik">
        <h1>6331 SAYILI KANUN İDARİ PARA CEZASI (İPC) RİSK &amp; PROJEKSİYON RAPORU</h1>
        <p>
            <strong>Firma:</strong> {{ $firma->unvan }} ·
            <strong>Tehlike Sınıfı:</strong> {{ $firma->tehlikeSinifiEtiketi() }} ·
            <strong>Çalışan:</strong> {{ $analiz['calisan_sayisi'] }} (Çarpan: {{ $analiz['kademeli_carpan'] }}×) ·
            <strong>Tarife:</strong> {{ $analiz['tarife_yili'] }}{{ $analiz['tarife_yili'] >= 2027 ? ' (+%27,83 YDO Tahmini)' : '' }} ·
            <strong>Tarih:</strong> {{ $tarih }}
        </p>
    </div>

    <table class="kpi-grid">
        <tr>
            <td><small>İlk Tespit Toplam</small><b>{{ \App\Support\IpcAnalizMotoru::tl($analiz['ilk_ay_toplam_tl']) }}</b></td>
            <td><small>Aylık Tekrarlayan</small><b>{{ \App\Support\IpcAnalizMotoru::tl($analiz['aylik_tekrarlayan_tl']) }}/ay</b></td>
            <td><small>3 Aylık Projeksiyon</small><b>{{ \App\Support\IpcAnalizMotoru::tl($analiz['uc_aylik_toplam_tl']) }}</b></td>
            <td><small>6 Aylık Projeksiyon</small><b>{{ \App\Support\IpcAnalizMotoru::tl($analiz['alti_aylik_toplam_tl']) }}</b></td>
        </tr>
    </table>

    <table class="liste">
        <thead>
            <tr>
                <th style="width:4%">#</th>
                <th style="width:32%">Önce Neyi Kapatmalı? (İhlal &amp; 6331 Maddesi)</th>
                <th style="width:10%">Tekrar</th>
                <th style="width:13%;text-align:right">İlk Ay</th>
                <th style="width:14%;text-align:right">6 Aylık</th>
                <th style="width:27%">Hızlı Kapatma Önerisi</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($analiz['once_neyi_kapatmali'] as $i => $k)
                <tr>
                    <td><strong>{{ $i + 1 }}</strong></td>
                    <td>
                        <strong>{{ $k['baslik'] }}</strong>
                        <div style="color:#64748b;font-size:6.8pt">{{ $k['madde'] }}@if($k['kisi_basi']) · {{ $k['kisi_sayisi'] }} kişi @endif</div>
                    </td>
                    <td>{{ $k['aylik'] ? 'Her Ay' : 'Tek Sefer' }}</td>
                    <td class="sag">{{ \App\Support\IpcAnalizMotoru::tl($k['ilk_ay_tl']) }}</td>
                    <td class="sag"><strong>{{ \App\Support\IpcAnalizMotoru::tl($k['alti_ay_tl']) }}</strong></td>
                    <td>{{ $k['oneri'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="not">
        <strong>15 Gün İtiraz &amp; %25 Peşin Ödeme İndirimi:</strong> {{ $analiz['itiraz_notu'] }}
        (İlk tespit %25 peşin ödeme tutarı: <strong>{{ \App\Support\IpcAnalizMotoru::tl($analiz['pesin_ilk_ay_tl']) }}</strong>)
        <div style="margin-top:4px;color:#475569">
            <strong>Yasal Uyarı:</strong> {{ $analiz['yasal_uyari'] ?? config('isg_ipc.yasal_uyari') }}
        </div>
    </div>
</body>
</html>
