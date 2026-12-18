<!doctype html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <style>
        * { font-family: "DejaVu Sans", sans-serif; box-sizing: border-box; }
        @page { margin: 12mm 12mm; }
        body { margin: 0; font-size: 8px; color: #0f172a; }
        h1 { font-size: 13px; text-align: center; margin: 0 0 3px; color: #1e3a8a; }
        .alt { text-align: center; font-size: 8px; color: #475569; margin-bottom: 10px; }
        table.matris { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        table.matris th, table.matris td { border: 1px solid #94a3b8; padding: 3px 4px; text-align: center; font-size: 7.4px; }
        table.matris th { background: #f1f5f9; font-weight: bold; }
        table.matris th.sol { text-align: left; width: 18%; }
        .h-kendi { background: #e2e8f0; color: #64748b; }
        .h-uyumlu { background: #dcfce7; color: #166534; font-weight: bold; }
        .h-ayri { background: #fef3c7; color: #92400e; font-weight: bold; }
        .h-yasak { background: #fee2e2; color: #991b1b; font-weight: bold; }
        .uyari-kutu { border: 1px solid #ef4444; background: #fef2f2; padding: 6px 8px; margin-bottom: 6px; border-radius: 4px; }
        .uyari-kutu.sari { border-color: #f59e0b; background: #fffbeb; }
        .lejant { font-size: 7.8px; margin-bottom: 8px; }
        .lejant span { display: inline-block; padding: 2px 6px; border-radius: 3px; margin-right: 8px; font-weight: bold; }
    </style>
</head>
<body>
@include('pdf.partials.mehse-antet-serit')
<h1>KİMYASAL DEPOLAMA UYUMLULUK MATRİSİ (N×N)</h1>
<div class="alt"><strong>{{ $firma?->unvan ?: 'İşyeri' }}</strong> · KKDİK / SEA / Kimyasal Maddelerle Çalışmalarda S&amp;G Yön. · {{ now('Europe/Istanbul')->format('d.m.Y') }}</div>

<div class="lejant">
    <span class="h-uyumlu">✓ UYUMLU (Aynı Dolap/Bölüm)</span>
    <span class="h-ayri">! AYRI RAF / TAŞMA TAVASI</span>
    <span class="h-yasak">✕ KESİNLİKLE YASAK (Ayrı Depo / ≥6 m)</span>
</div>

@php
    $maddeler = $matris['maddeler'] ?? [];
    $hucreler = $matris['hucreler'] ?? [];
@endphp

@if (count($maddeler) === 0)
    <p style="text-align:center;color:#64748b;padding:20px">Firmada aktif kimyasal kaydı bulunmamaktadır.</p>
@else
    <table class="matris">
        <thead>
            <tr>
                <th class="sol"># / Kimyasal Madde (Depo)</th>
                @foreach ($maddeler as $j => $m)
                    <th>{{ $j + 1 }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($maddeler as $i => $m)
                <tr>
                    <th class="sol">{{ $i + 1 }}. {{ $m['ad'] }} <span style="font-weight:normal;color:#64748b">({{ $m['depo'] }})</span></th>
                    @foreach ($maddeler as $j => $m2)
                        @php $durum = $hucreler[$i][$j] ?? 'uyumlu'; @endphp
                        <td class="h-{{ $durum }}">
                            {{ match ($durum) { 'kendi' => '—', 'yasak' => '✕', 'ayri' => '!', default => '✓' } }}
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>

    @if (! empty($uyumsuzluklar))
        <div style="font-weight:bold;font-size:9px;margin:8px 0 5px;color:#991b1b">TESPİT EDİLEN KRİTİK DEPOLAMA ÇAKIŞMALARI ({{ count($uyumsuzluklar) }})</div>
        @foreach ($uyumsuzluklar as $u)
            <div class="uyari-kutu {{ ($u['seviye'] ?? 'danger') === 'warning' ? 'sari' : '' }}">
                <strong>{{ $u['baslik'] }}</strong><br>
                {{ $u['aciklama'] }}<br>
                <span style="color:#475569">Etkilenen maddeler: {{ implode(', ', $u['maddeler'] ?? []) }}</span>
            </div>
        @endforeach
    @endif
@endif
</body>
</html>
