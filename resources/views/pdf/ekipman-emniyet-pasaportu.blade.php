<!doctype html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10.5px; color: #0f172a; margin: 18px; }
        .cerceve { border: 2px solid #0f172a; border-radius: 10px; overflow: hidden; }
        .ust { background: #1e3a8a; color: #fff; padding: 12px 14px; }
        .ust h1 { font-size: 14px; margin: 0 0 3px; }
        .govde { padding: 14px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        th, td { border: 1px solid #cbd5e1; padding: 6px 8px; text-align: left; }
        th { background: #f1f5f9; width: 42%; font-weight: bold; }
        .qr-kutu { text-align: center; border: 1px dashed #64748b; border-radius: 8px; padding: 10px; background: #f8fafc; }
    </style>
</head>
<body>
@php
    $ek3Meta = \App\Support\EkipmanEk3Meta::oku($ekipman);
    $kullanilamaz = \App\Support\EkipmanEk3Meta::kullanilamazMi($ekipman);
    $vizeGecmis = $ekipman->sonraki_vize_tarihi && $ekipman->sonraki_vize_tarihi->isPast();
    $kirmiziEtiket = $kullanilamaz || $vizeGecmis;
    $sonucMetni = match ((string) ($ekipman->sonuc ?? '')) {
        'uygun_degil' => 'UYGUN DEĞİL — KULLANILAMAZ',
        'sartli' => 'Şartlı Uygun',
        'uygun' => 'Kullanıma Uygun',
        default => 'Belirtilmedi',
    };
@endphp
@include('pdf.partials.mehse-antet-serit')
<div class="cerceve" style="{{ $kirmiziEtiket ? 'border-color:#b91c1c' : '' }}">
    <div class="ust" style="{{ $kirmiziEtiket ? 'background:#b91c1c' : '' }}">
        <h1>{{ $kirmiziEtiket ? 'KULLANILAMAZ / KIRMIZI ETİKET (LOTO) — EKİPMAN PASAPORTU' : 'İŞ EKİPMANI QR EMNİYET PASAPORTU' }}</h1>
        <div style="font-size:10px;opacity:.92">{{ $firma?->unvan }}</div>
    </div>
    <div class="govde">
        @if ($kirmiziEtiket)
            <div style="background:#fef2f2;border:1.5px solid #b91c1c;color:#991b1b;padding:7px 10px;margin-bottom:10px;font-weight:bold;font-size:9.5px">
                UYARI: {{ $kullanilamaz ? 'Periyodik kontrol sonucu UYGUN DEĞİL / giderilmemiş ağır kusur mevcut. Yetkili bakım ve yeni uygun rapor olmadan ÇALIŞTIRMAYIN.' : 'Periyodik kontrol vizesi dolmuştur; yeni akredite kontrol yapılmadan kullanılmamalıdır.' }}
            </div>
        @endif
        <table>
            <tr><th>Ekipman Adı / Tanımı</th><td><strong>{{ $ekipman->ekipman_adi }}</strong></td></tr>
            <tr><th>Kategori / Seri No</th><td>{{ $ekipman->kategoriAdi() }} / {{ $ekipman->seri_no ?: '—' }}</td></tr>
            <tr><th>Konum / Bölüm</th><td>{{ $ekipman->konum ?: '—' }}</td></tr>
            <tr><th>Son Periyodik Kontrol</th><td>{{ $ekipman->son_muayene_tarihi?->format('d.m.Y') ?: '—' }}</td></tr>
            <tr><th>Sonraki Kontrol Tarihi</th><td><strong style="{{ $vizeGecmis ? 'color:#b91c1c' : '' }}">{{ $ekipman->sonraki_vize_tarihi?->format('d.m.Y') ?: '—' }}</strong></td></tr>
            <tr><th>Kontrol Sonucu / Kusur</th><td><strong style="{{ $kullanilamaz ? 'color:#b91c1c' : '' }}">{{ $sonucMetni }}</strong>@if (! empty($ek3Meta['kusur_derecesi'])) · {{ $ek3Meta['kusur_derecesi'] }}@endif</td></tr>
            <tr><th>Kontrol Eden / EKİPNET No</th><td>{{ ($ekipnetNo ?? null) ?: ($ek3Meta['ekipnet_no'] ?: ($ekipman->muayene_yapan ?: '—')) }}</td></tr>
            @if (! empty($ek3Meta['akreditasyon_no']) || ($ek3Meta['exproof'] ?? '') === 'evet')
                <tr><th>Akreditasyon / ATEX</th><td>{{ collect([$ek3Meta['akreditasyon_no'] ? 'TÜRKAK: '.$ek3Meta['akreditasyon_no'] : null, ($ek3Meta['exproof'] ?? '') === 'evet' ? 'Exproof / ATEX'.($ek3Meta['exproof_etiketi'] ? ' ('.$ek3Meta['exproof_etiketi'].')' : '') : null])->filter()->implode(' · ') }}</td></tr>
            @endif
            <tr><th>Pasaport Düzenleme Tarihi</th><td>{{ $tarih ?? now()->format('d.m.Y') }}</td></tr>
        </table>

        <div class="qr-kutu">
            <img src="{{ $qrUri }}" style="width:130px;height:130px" alt="QR Emniyet Pasaportu">
            <div style="font-weight:bold;margin-top:6px">OPERATÖR TALİMATI &amp; GÜNLÜK KONTROL İÇİN OKUTUN</div>
            <div style="font-size:8.5px;color:#475569;margin-top:2px">{{ $operatorUrl }}</div>
        </div>
    </div>
</div>
</body>
</html>
