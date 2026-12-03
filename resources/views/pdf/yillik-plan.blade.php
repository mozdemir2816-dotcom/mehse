<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 24px 22px 30px 22px; }
    * { font-family: DejaVu Sans, sans-serif; }
    body { margin: 0; color: #0f172a; font-size: 9px; }
    .sayfa { padding: 4px 2px; }
    .ust-serit { width: 100%; border-collapse: collapse; margin-bottom: 8px; border: 1px solid #cbd5e1; }
    .ust-serit td { padding: 5px 8px; vertical-align: middle; }
    .ust-logo { width: 15%; text-align: center; border-right: 1px solid #cbd5e1; }
    .ust-logo img { max-height: 36px; max-width: 112px; }
    .ust-baslik { width: 57%; text-align: center; border-right: 1px solid #cbd5e1; }
    .ust-baslik h1 { font-size: 13px; margin: 0 0 2px; color: #1e3a8a; }
    .ust-baslik .alt { font-size: 9.5px; font-weight: bold; color: #334155; }
    .ust-meta { width: 28%; font-size: 7.4px; line-height: 1.45; }
    .kunye { width: 100%; border-collapse: collapse; margin-bottom: 7px; font-size: 8px; }
    .kunye td { border: 1px solid #cbd5e1; padding: 3px 6px; }
    .kunye td.e { background: #f1f5f9; font-weight: bold; color: #334155; width: 13%; }
    .skor { width: 100%; border-collapse: collapse; margin-bottom: 8px; font-size: 7.8px; }
    .skor th { background: #1e3a8a; color: #fff; padding: 3px 6px; border: 1px solid #1e3a8a; text-align: center; }
    .skor td { border: 1px solid #cbd5e1; padding: 4px 6px; text-align: center; font-weight: bold; }
    table.rapor { width: 100%; border-collapse: collapse; font-size: 8px; }
    table.rapor th, table.rapor td { border: 1px solid #94a3b8; padding: 3.5px 5px; text-align: left; vertical-align: top; }
    table.rapor th { background: #1e3a8a; color: #fff; font-weight: bold; }
    table.rapor tr:nth-child(even) td { background: #f8fafc; }
    table.imza { width: 100%; border-collapse: collapse; margin-top: 18px; page-break-inside: avoid; }
    table.imza td { width: 33.33%; text-align: center; font-size: 8.5px; vertical-align: top; padding: 0 10px; }
    table.imza .kutu { height: 46px; border-bottom: 1px solid #111; text-align: center; }
    table.imza .kutu img { max-height: 44px; max-width: 100%; }
    table.imza .ad { font-weight: bold; margin-top: 5px; }
    table.imza .rol { color: #334155; font-size: 8px; font-weight: bold; margin-top: 4px; }
    .hash-alt { margin-top: 6px; font-size: 6.8px; color: #64748b; text-align: right; font-family: DejaVu Sans Mono, monospace; }
</style>
</head>
<body>

@php
    $k = \App\Support\YillikDegerlendirmeVerisi::kunye($firma, $plan->yil);
    $tum = collect($plan->degerlendirmeler ?? []);
    $belgeNo = $belgeNo ?? $plan->belgeNo('degerlendirme');
    $belgeHash = $belgeHash ?? $plan->degerlendirmeBelgeHash();
    $kurulOnay = $kurulOnay ?? $plan->kurulOnayOzeti();
    $ycpAnaliz = $ycpAnaliz ?? $plan->calismaAnalizi();
    $yepAnaliz = $yepAnaliz ?? $plan->egitimAnalizi();
    $ydrAnaliz = $ydrAnaliz ?? $plan->degerlendirmeAnalizi();
@endphp

<div class="sayfa">
    <table class="ust-serit">
        <tr>
            <td class="ust-logo">
                @if ($gorselLogo = \App\Support\MarkaLogosu::firmaVeyaMehseDataUri($firma))
                    <img src="{{ $gorselLogo }}" alt="MEHSE">
                @endif
            </td>
            <td class="ust-baslik">
                <h1>İŞ SAĞLIĞI VE GÜVENLİĞİ YILLIK DEĞERLENDİRME RAPORU — {{ $plan->yil }}</h1>
                <div class="alt">{{ $firma?->unvan }}</div>
            </td>
            <td class="ust-meta">
                <strong>Belge No:</strong> {{ $belgeNo }}<br>
                <strong>Dönem:</strong> {{ $k['donem'] }}<br>
                <strong>Rapor Tarihi:</strong> {{ now()->format('d.m.Y') }}<br>
                <strong>Durum:</strong> {{ ($imzali ?? true) ? 'Kaşeli / İmzalı Nüsha' : 'Islak İmza Nüshası' }}
            </td>
        </tr>
    </table>

    <table class="kunye">
        <tr>
            <td class="e">Belge No</td><td style="width:18%">{{ $belgeNo }}</td>
            <td class="e">SGK Sicil No</td><td style="width:20%">{{ $firma?->sgk_sicil_no ?: '…' }}</td>
            <td class="e">Dönem</td><td>{{ $k['donem'] }}</td>
        </tr>
        <tr>
            <td class="e">NACE / Faaliyet</td><td colspan="3">{{ $k['nace'] ?: '…' }}</td>
            <td class="e">Tehlike Sınıfı</td><td>{{ $firma?->tehlikeSinifiEtiketi() }}</td>
        </tr>
        <tr>
            <td class="e">İşyeri Adresi</td><td colspan="3">{{ $firma?->adres ?: '…' }}</td>
            <td class="e">Çalışan Sayısı</td><td>Erkek {{ $k['erkek'] }} / Kadın {{ $k['kadin'] }} / Toplam {{ $k['toplam'] }} | Genç {{ $k['genc'] }} / Çocuk {{ $k['cocuk'] }}</td>
        </tr>
        <tr>
            <td class="e">İSG Kurulu Onayı</td><td colspan="3">{{ $kurulOnay ?: '50 çalışan altı (Zorunlu değil)' }}</td>
            <td class="e">Rapor Tarihi</td><td>{{ now()->format('d.m.Y') }} ({{ ($imzali ?? true) ? 'Kaşeli / İmzalı' : 'Islak İmza' }})</td>
        </tr>
    </table>

    <table class="skor">
        <tr>
            <th>Yıllık Çalışma Planı (Plan ↔ Gerçekleşen)</th>
            <th>Yıllık Eğitim Planı (Plan ↔ Gerçekleşen)</th>
            <th>Sistemden Otomatik Dolan Satır</th>
            <th>Belge Bütünlük Özeti (SHA-256)</th>
        </tr>
        <tr>
            <td style="color:#1e3a8a">
                {{ $ycpAnaliz['oran'] !== null ? '%'.$ycpAnaliz['oran'] : '—' }}
                ({{ $ycpAnaliz['gerceklesen'] }} G / {{ $ycpAnaliz['planlanan_toplam'] }} P{{ $ycpAnaliz['geciken'] > 0 ? ' · '.$ycpAnaliz['geciken'].' Geciken' : '' }})
            </td>
            <td style="color:#0f766e">
                {{ $yepAnaliz['oran'] !== null ? '%'.$yepAnaliz['oran'] : '—' }}
                ({{ $yepAnaliz['gerceklesen'] }} G / {{ $yepAnaliz['planlanan_toplam'] }} P{{ $yepAnaliz['geciken'] > 0 ? ' · '.$yepAnaliz['geciken'].' Geciken' : '' }})
            </td>
            <td style="color:#166534">{{ $ydrAnaliz['otomatik'] }} / {{ $ydrAnaliz['toplam'] }} satır (Doluluk: %{{ $ydrAnaliz['doluluk_orani'] }})</td>
            <td style="font-family:DejaVu Sans Mono, monospace;font-size:6.8px;color:#334155">{{ strtoupper(substr($belgeHash, 0, 24)) }}…</td>
        </tr>
    </table>

    <table class="rapor">
        <thead>
            <tr>
                <th style="width:3.5%">No</th>
                <th style="width:11%">Tarih / Dönem</th>
                <th style="width:16.5%">Yapılan çalışma</th>
                <th style="width:13%">Yapan kişi / Ünvan</th>
                <th style="width:15%">Kullanılan yöntem / Kanıt</th>
                <th>Sonuç ve yorum</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($tum->where('tur', '!=', 'genel')->values() as $i => $d)
                <tr>
                    <td style="text-align:center">{{ $i + 1 }}</td>
                    <td>{{ filled($d['tarih'] ?? null) ? (preg_match('/^\d{4}-\d{2}-\d{2}$/', $d['tarih']) ? \Illuminate\Support\Carbon::parse($d['tarih'])->format('d.m.Y') : $d['tarih']) : '… / … / …' }}</td>
                    <td style="font-weight:bold">{{ $d['calisma'] }}</td>
                    <td>{{ $d['yapan_kisi'] ?? '' }}</td>
                    <td>{{ $d['yontem'] ?? '' }}</td>
                    <td>{{ $d['sonuc'] ?? '' }}</td>
                </tr>
            @empty
                <tr><td colspan="6" style="color:#888">Çalışma eklenmedi.</td></tr>
            @endforelse
        </tbody>
    </table>

    @if ($tum->where('tur', 'genel')->isNotEmpty())
        <table class="rapor" style="margin-top:9px">
            <tr><th colspan="2">GENEL SONUÇ, İYİLEŞTİRME KARARLARI VE GELECEK YIL ÖNERİLERİ</th></tr>
            @foreach ($tum->where('tur', 'genel') as $g)
                <tr><td style="width:22%;font-weight:bold">{{ $g['calisma'] }}</td><td>{{ $g['sonuc'] ?? '' }}</td></tr>
            @endforeach
        </table>
    @endif

    @include('pdf.partials.yillik-plan-imza')

    <div class="hash-alt">
        @if ($sembol = \App\Support\MarkaLogosu::sembolDataUri())
            <img src="{{ $sembol }}" alt="MEHSE" style="height:11px;vertical-align:middle;margin-right:3px">
        @endif
        {{ $belgeNo }} · SHA-256: {{ strtoupper($belgeHash) }}
    </div>
</div>

</body>
</html>
