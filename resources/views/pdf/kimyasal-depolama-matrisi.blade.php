<!doctype html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <style>
        * { font-family: "DejaVu Sans", sans-serif; box-sizing: border-box; }
        @page { margin: 11mm 11mm; }
        body { margin: 0; font-size: 7.8px; color: #0f172a; }
        h1 { font-size: 12.5px; text-align: center; margin: 0 0 3px; color: #0f766e; letter-spacing: .01em; }
        .alt { text-align: center; font-size: 7.8px; color: #475569; margin-bottom: 8px; }
        .kpi-row { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
        .kpi-row td { border: 1px solid #cbd5e1; padding: 4px 6px; text-align: center; background: #f8fafc; }
        .kpi-lbl { font-size: 6.5px; text-transform: uppercase; color: #64748b; font-weight: bold; }
        .kpi-val { font-size: 11px; font-weight: bold; margin-top: 1px; }
        table.matris { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        table.matris th, table.matris td { border: 1px solid #94a3b8; padding: 2.5px 3.5px; text-align: center; font-size: 7.2px; }
        table.matris th { background: #f1f5f9; font-weight: bold; }
        table.matris th.sol { text-align: left; width: 25%; }
        .h-kendi { background: #e2e8f0; color: #64748b; }
        .h-uyumlu { background: #dcfce7; color: #166534; font-weight: bold; }
        .h-sartli, .h-ayri { background: #fef3c7; color: #92400e; font-weight: bold; }
        .h-yasak { background: #fee2e2; color: #991b1b; font-weight: bold; }
        .lgk-tag { display: inline-block; padding: 0.5px 3.5px; border-radius: 2px; background: #e2e8f0; color: #0f172a; font-weight: bold; font-size: 6.5px; }
        .bolge-tag { display: inline-block; padding: 0.5px 3.5px; border-radius: 2px; background: #0f766e; color: #fff; font-weight: bold; font-size: 6.5px; }
        .lejant { font-size: 7.4px; margin-bottom: 7px; }
        .lejant span { display: inline-block; padding: 2px 6px; border-radius: 3px; margin-right: 6px; font-weight: bold; }
        .bolum-baslik { font-weight: bold; font-size: 8.8px; margin: 9px 0 4px; padding: 3px 6px; background: #0f766e; color: #fff; border-radius: 3px; }
        .bolum-baslik.kirmizi { background: #991b1b; }
        .bolum-baslik.amber { background: #b45309; }
        table.yerlesim { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
        table.yerlesim th, table.yerlesim td { border: 1px solid #cbd5e1; padding: 3.5px 5px; font-size: 7.3px; vertical-align: top; }
        table.yerlesim th { background: #f1f5f9; font-weight: bold; text-align: left; }
        .uyari-kutu { border: 1px solid #ef4444; background: #fef2f2; padding: 5px 7px; margin-bottom: 5px; border-radius: 3px; page-break-inside: avoid; }
        .uyari-kutu.sari { border-color: #f59e0b; background: #fffbeb; }
        .ayni-depo { display: inline-block; padding: 1px 4px; border-radius: 2px; background: #991b1b; color: #fff; font-size: 6.5px; font-weight: bold; margin-right: 4px; }
        .dipnot { margin-top: 8px; font-size: 6.8px; color: #64748b; border-top: 1px solid #e2e8f0; padding-top: 4px; }
    </style>
</head>
<body>
@include('pdf.partials.mehse-antet-serit')
<h1>TRGS 510 (2021) KİMYASAL DEPOLAMA UYUMLULUK MATRİSİ &amp; YERLEŞİM PLANI</h1>
<div class="alt"><strong>{{ $firma?->unvan ?: 'İşyeri' }}</strong> · TRGS 510 (24 LGK) · KKDİK / SEA / Kimyasal Maddeler Yönetmeliği · {{ now('Europe/Istanbul')->format('d.m.Y') }}</div>

@php
    $maddeler = $analiz['maddeler'] ?? ($matris['maddeler'] ?? []);
    $hucreler = $analiz['hucreler'] ?? ($matris['hucreler'] ?? []);
    $bolgeler = $analiz['bolgeler'] ?? [];
    $yasakCiftler = $analiz['yasak_ciftler'] ?? [];
    $sartliCiftler = $analiz['sartli_ciftler'] ?? [];
    $ozet = $analiz['ozet'] ?? [
        'toplam' => count($maddeler),
        'bolge_sayisi' => count($bolgeler),
        'yasak_sayisi' => count($yasakCiftler),
        'ayni_depo_sayisi' => 0,
        'sartli_sayisi' => count($sartliCiftler),
    ];
@endphp

@if (count($maddeler) === 0)
    <p style="text-align:center;color:#64748b;padding:20px">Firmada aktif kimyasal kaydı bulunmamaktadır.</p>
@else
    <table class="kpi-row">
        <tr>
            <td><div class="kpi-lbl">Aktif Kimyasal</div><div class="kpi-val">{{ $ozet['toplam'] }}</div></td>
            <td><div class="kpi-lbl">Önerilen Bölüm / Dolap</div><div class="kpi-val" style="color:#0f766e">{{ $ozet['bolge_sayisi'] }}</div></td>
            <td><div class="kpi-lbl">Yasak Çift (×)</div><div class="kpi-val" style="color:#991b1b">{{ $ozet['yasak_sayisi'] }}</div></td>
            <td><div class="kpi-lbl">Aynı Depoda Çakışan</div><div class="kpi-val" style="color:{{ $ozet['ayni_depo_sayisi'] > 0 ? '#dc2626' : '#15803d' }}">{{ $ozet['ayni_depo_sayisi'] }}</div></td>
            <td><div class="kpi-lbl">Şartlı Çift (!)</div><div class="kpi-val" style="color:#b45309">{{ $ozet['sartli_sayisi'] }}</div></td>
        </tr>
    </table>

    <div class="lejant">
        <span class="h-uyumlu">+ UYUMLU (Aynı Bölüm/Dolap)</span>
        <span class="h-sartli">! ŞARTLI (Ayrı Raf / Taşma Tavası / Sınırlı Stok)</span>
        <span class="h-yasak">× YASAK (Ayrı Yangın Kompartımanı / Dolap / ≥6 m)</span>
        <span style="background:#f1f5f9;color:#334155">LGK = TRGS 510 Depolama Sınıfı</span>
    </div>

    <table class="matris">
        <thead>
            <tr>
                <th class="sol"># · Kimyasal Madde (LGK · Bölüm · Mevcut Depo)</th>
                @foreach ($maddeler as $j => $m)
                    <th>
                        {{ $j + 1 }}<br>
                        <span style="font-weight:normal;font-size:6.2px;color:#475569">{{ $m['lgk'] ?? '' }}</span>
                    </th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($maddeler as $i => $m)
                <tr>
                    <th class="sol">
                        {{ $i + 1 }}. {{ $m['ad'] }}
                        @if (! empty($m['lgk']))
                            <span class="lgk-tag">LGK {{ $m['lgk'] }}</span>
                        @endif
                        @if (! empty($m['bolge_kod']))
                            <span class="bolge-tag">{{ $m['bolge_kod'] }}</span>
                        @endif
                        <span style="font-weight:normal;color:#64748b">({{ $m['depo'] }})</span>
                    </th>
                    @foreach ($maddeler as $j => $m2)
                        @php $durum = $hucreler[$i][$j] ?? 'uyumlu'; @endphp
                        <td class="h-{{ $durum }}">
                            {{ match ($durum) { 'kendi' => '—', 'yasak' => '×', 'sartli', 'ayri' => '!', default => '+' } }}
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>

    @if (! empty($bolgeler))
        <div class="bolum-baslik">ÖNERİLEN DEPO BÖLÜMLERİ &amp; DOLAP YERLEŞİM PLANI (A–G ZONLAMA)</div>
        <table class="yerlesim">
            <thead>
                <tr>
                    <th style="width:8%">Bölüm</th>
                    <th style="width:22%">Depo / Dolap Adı</th>
                    <th style="width:12%">LGK Sınıfları</th>
                    <th style="width:30%">Yerleştirilecek Kimyasallar</th>
                    <th style="width:28%">Güvenlik &amp; Taşma Önlemi</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($bolgeler as $b)
                    <tr>
                        <td style="text-align:center;font-weight:bold;color:#fff;background:{{ $b['renk'] }}">Bölüm {{ $b['kod'] }}</td>
                        <td><strong>{{ $b['ad'] }}</strong></td>
                        <td>{{ implode(', ', array_map(fn ($l) => 'LGK '.$l, $b['lgkler'])) }}</td>
                        <td>
                            @foreach ($b['maddeler'] as $bm)
                                <div>• <strong>{{ $bm['ad'] }}</strong> <span style="color:#64748b">({{ $bm['depo'] }})</span></div>
                            @endforeach
                        </td>
                        <td>{{ $b['onlem'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if (! empty($yasakCiftler))
        <div class="bolum-baslik kirmizi">KESİNLİKLE YASAK DEPOLAMA ÇİFTLERİ ({{ count($yasakCiftler) }})</div>
        @foreach ($yasakCiftler as $c)
            <div class="uyari-kutu">
                @if ($c['ayni_depo'])
                    <span class="ayni-depo">AYNI DEPO — ACİL AYIR!</span>
                @endif
                <strong>{{ $c['a'] }} (LGK {{ $c['a_lgk'] }} · {{ $c['a_depo'] }}) × {{ $c['b'] }} (LGK {{ $c['b_lgk'] }} · {{ $c['b_depo'] }})</strong>
                — {{ $c['baslik'] }}<br>
                {{ $c['aciklama'] }}
                <div style="color:#334155;margin-top:2px"><strong>Önlem:</strong> {{ $c['kosul'] }} <span style="color:#64748b">({{ $c['kural'] }})</span></div>
            </div>
        @endforeach
    @elseif (! empty($uyumsuzluklar))
        <div class="bolum-baslik kirmizi">TESPİT EDİLEN KRİTİK DEPOLAMA ÇAKIŞMALARI ({{ count($uyumsuzluklar) }})</div>
        @foreach ($uyumsuzluklar as $u)
            <div class="uyari-kutu {{ ($u['seviye'] ?? 'danger') === 'warning' ? 'sari' : '' }}">
                <strong>{{ $u['baslik'] }}</strong><br>
                {{ $u['aciklama'] }}<br>
                <span style="color:#475569">Etkilenen maddeler: {{ implode(', ', $u['maddeler'] ?? []) }}</span>
            </div>
        @endforeach
    @endif

    @if (! empty($sartliCiftler))
        <div class="bolum-baslik amber">ŞARTLI BİRLİKTE DEPOLAMA ÇİFTLERİ ({{ count($sartliCiftler) }})</div>
        @foreach (array_slice($sartliCiftler, 0, 12) as $c)
            <div class="uyari-kutu sari">
                <strong>{{ $c['a'] }} (LGK {{ $c['a_lgk'] }}) ! {{ $c['b'] }} (LGK {{ $c['b_lgk'] }})</strong> — {{ $c['baslik'] }}<br>
                <span><strong>Koşul:</strong> {{ $c['kosul'] }}</span>
            </div>
        @endforeach
    @endif

    <div class="dipnot">
        <strong>Yasal &amp; Teknik Not:</strong> Bu matris TRGS 510 (2021) 24 depolama sınıfı (LGK 1–13) ve kimyasal tepkime kurallarına göre otomatik oluşturulmuştur.
        Tedarikçi Güvenlik Bilgi Formu (GBF / SDS) Bölüm 7.2 ve Bölüm 10 hükümleri her zaman önceliklidir.
    </div>
@endif
</body>
</html>
