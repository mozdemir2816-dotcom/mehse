<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 26px 22px 34px 22px; }
    * { font-family: DejaVu Sans, sans-serif; }
    body { margin: 0; color: #0f172a; font-size: 8.5px; }
    .ust-serit { width: 100%; border-collapse: collapse; margin-bottom: 8px; border: 1px solid #cbd5e1; }
    .ust-serit td { padding: 5px 8px; vertical-align: middle; }
    .ust-logo { width: 14%; text-align: center; border-right: 1px solid #cbd5e1; }
    .ust-logo img { max-height: 40px; max-width: 110px; }
    .ust-baslik { width: 56%; text-align: center; border-right: 1px solid #cbd5e1; }
    .ust-baslik h1 { margin: 0; font-size: 13px; color: #1e3a8a; letter-spacing: .3px; }
    .ust-baslik .alt { font-size: 8.5px; color: #334155; margin-top: 2px; font-weight: bold; }
    .ust-meta { width: 30%; font-size: 7.5px; line-height: 1.45; }
    .kunye { width: 100%; border-collapse: collapse; margin-bottom: 7px; font-size: 7.8px; }
    .kunye td { border: 1px solid #cbd5e1; padding: 3px 6px; }
    .kunye td.e { background: #f1f5f9; font-weight: bold; color: #334155; width: 13%; }
    .ozet-serit { width: 100%; border-collapse: collapse; margin-bottom: 8px; font-size: 7.8px; }
    .ozet-serit th { background: #1e3a8a; color: #fff; padding: 3px 6px; border: 1px solid #1e3a8a; font-weight: bold; text-align: center; }
    .ozet-serit td { border: 1px solid #cbd5e1; padding: 4px 6px; text-align: center; font-weight: bold; }
    table.matris { width: 100%; border-collapse: collapse; font-size: 6.7px; table-layout: fixed; }
    table.matris th, table.matris td { border: 1px solid #94a3b8; padding: 2px 2px; vertical-align: middle; word-wrap: break-word; }
    table.matris thead th { background: #1e3a8a; color: #fff; text-align: center; font-weight: bold; }
    table.matris thead tr.alt-baslik th { background: #e2e8f0; color: #0f172a; font-size: 6px; padding: 1.5px 0; }
    table.matris td.no { text-align: center; font-weight: bold; color: #475569; }
    table.matris td.konu { font-weight: bold; color: #1e3a8a; font-size: 6.2px; }
    table.matris td.faaliyet { text-align: left; }
    table.matris td.pg { text-align: center; font-weight: bold; font-size: 6.2px; padding: 1px 0; }
    table.matris td.p-dolu { background: #fef3c7; color: #92400e; }
    table.matris td.g-dolu { background: #dcfce7; color: #166534; }
    table.matris td.g-gecik { background: #fee2e2; color: #b91c1c; }
    table.matris td.mevzuat { font-size: 6px; color: #334155; text-align: left; }
    table.matris td.durum { text-align: center; font-weight: bold; font-size: 6.2px; }
    .yasal-not { margin-top: 7px; padding: 5px 8px; background: #f8fafc; border: 1px solid #cbd5e1; font-size: 7.2px; color: #334155; line-height: 1.4; }
    table.imza { width: 100%; border-collapse: collapse; margin-top: 10px; page-break-inside: avoid; }
    table.imza td { width: 33.33%; border: 1px solid #94a3b8; padding: 5px 8px; text-align: center; vertical-align: top; height: 70px; font-size: 7.8px; }
    table.imza .rol { font-weight: bold; color: #1e3a8a; display: block; margin-bottom: 2px; }
    table.imza .ad { font-weight: bold; color: #0f172a; display: block; }
    table.imza .belge { font-size: 6.8px; color: #475569; display: block; margin-bottom: 4px; }
    table.imza img { max-height: 34px; max-width: 115px; display: block; margin: 2px auto 0; }
    .hash-alt { margin-top: 5px; font-size: 6.8px; color: #64748b; text-align: right; font-family: DejaVu Sans Mono, monospace; }
</style>
</head>
<body>
@php
    $ayKisa = ['OCA', 'ŞUB', 'MAR', 'NİS', 'MAY', 'HAZ', 'TEM', 'AĞU', 'EYL', 'EKİ', 'KAS', 'ARA'];
    $sinir = $plan->gecikmeAyIndeksi();
@endphp

<table class="ust-serit">
    <tr>
        <td class="ust-logo">
            @php $gorselLogo = ! empty($logoUri) ? $logoUri : \App\Support\MarkaLogosu::logoDataUri(); @endphp
            @if ($gorselLogo)
                <img src="{{ $gorselLogo }}" alt="MEHSE">
            @endif
        </td>
        <td class="ust-baslik">
            <h1>İŞ SAĞLIĞI VE GÜVENLİĞİ YILLIK ÇALIŞMA PLANI — {{ $plan->yil }}</h1>
            <div class="alt">{{ $firma?->unvan }}</div>
        </td>
        <td class="ust-meta">
            <strong>Belge No:</strong> {{ $belgeNo }}<br>
            <strong>Hazırlanma Tarihi:</strong> {{ $hazirlanma->format('d.m.Y') }}<br>
            <strong>Geçerlilik Sonu:</strong> 31.12.{{ $plan->yil }}<br>
            <strong>Durum:</strong> {{ $imzali ? 'Kaşeli / İmzalı Nüsha' : 'Islak İmza Nüshası' }}
        </td>
    </tr>
</table>

<table class="kunye">
    <tr>
        <td class="e">SGK Sicil No</td><td style="width:20%">{{ $firma?->sgk_sicil_no ?: '—' }}</td>
        <td class="e">NACE / Faaliyet</td><td style="width:28%">{{ trim(($firma?->nace_kodu ? $firma->nace_kodu.' · ' : '').($firma?->nace_aciklama ?? '')) ?: '—' }}</td>
        <td class="e">Tehlike / Çalışan</td><td>{{ $firma?->tehlikeSinifiEtiketi() ?: '—' }} / {{ $firma?->calisan_sayisi ?? '—' }} kişi</td>
    </tr>
    <tr>
        <td class="e">İşyeri Adresi</td><td colspan="3">{{ $firma?->adres ?: '—' }}</td>
        <td class="e">İSG Kurulu Onayı</td><td>{{ $kurulOnay ?: '50 çalışan altı (Zorunlu değil)' }}</td>
    </tr>
</table>

<table class="ozet-serit">
    <tr>
        <th>Toplam Faaliyet</th>
        <th>Yıllık Planlı (P)</th>
        <th>Gerçekleşen (G)</th>
        <th>Geciken (P &gt; Vade)</th>
        <th>Vadesi Gelen Gerçekleşme</th>
        <th>Belge Bütünlük Özeti (SHA-256)</th>
    </tr>
    <tr>
        <td>{{ $analiz['satir_sayisi'] }}</td>
        <td style="color:#92400e">{{ $analiz['planlanan_toplam'] }}</td>
        <td style="color:#166534">{{ $analiz['gerceklesen'] }}</td>
        <td style="color:{{ $analiz['geciken'] > 0 ? '#b91c1c' : '#166534' }}">{{ $analiz['geciken'] }}</td>
        <td style="color:#1e3a8a">{{ $analiz['oran'] !== null ? '%'.$analiz['oran'] : '—' }}</td>
        <td style="font-family:DejaVu Sans Mono, monospace;font-size:6.8px;color:#334155">{{ strtoupper(substr($belgeHash, 0, 24)) }}…</td>
    </tr>
</table>

<table class="matris">
    <thead>
        <tr>
            <th rowspan="2" style="width:2.3%">No</th>
            <th rowspan="2" style="width:7.5%">Ana Konu</th>
            <th rowspan="2" style="width:17.2%">Planlanan Faaliyet</th>
            <th rowspan="2" style="width:6.2%">Periyot</th>
            <th rowspan="2" style="width:7.5%">Sorumlu</th>
            @foreach ($ayKisa as $ay)
                <th colspan="2" style="width:3.2%">{{ $ay }}</th>
            @endforeach
            <th rowspan="2" style="width:15.5%">Mevzuat Dayanağı / Kayıt-Kanıt</th>
            <th rowspan="2" style="width:5.4%">Durum</th>
        </tr>
        <tr class="alt-baslik">
            @foreach (range(0, 11) as $_)
                <th style="color:#92400e">P</th>
                <th style="color:#166534">G</th>
            @endforeach
        </tr>
    </thead>
    <tbody>
        @foreach (($plan->faaliyetler ?? []) as $i => $f)
            @php
                $aylar = $f['aylar'] ?? array_fill(0, 12, 'bos');
                $kurulMuaf = \App\Models\YillikPlan::kurulMuafMi($f, $firma);
                $durumMetin = $kurulMuaf ? 'Muaf (<50)' : \App\Models\YillikPlan::faaliyetDurumu($aylar);
                $durumRenk = match ($durumMetin) {
                    'Gerçekleşti' => '#166534',
                    'Devam Ediyor' => '#1d4ed8',
                    'Planlandı' => '#92400e',
                    'Muaf (<50)' => '#3730a3',
                    default => '#64748b',
                };
            @endphp
            <tr>
                <td class="no">{{ $i + 1 }}</td>
                <td class="konu">{{ $f['ana_konu'] ?? '' }}</td>
                <td class="faaliyet">{{ $f['faaliyet'] ?? '' }}</td>
                <td style="text-align:center">{{ $f['frekans'] ?? '—' }}</td>
                <td>{{ $f['sorumlu'] ?? '—' }}</td>
                @foreach (range(0, 11) as $ai)
                    @php
                        $d = $aylar[$ai] ?? 'bos';
                        $pVar = $d !== 'bos';
                        $gVar = $d === 'tamamlandi';
                        $gecikti = $d === 'planlandi' && $ai < $sinir;
                    @endphp
                    <td class="pg {{ $pVar ? 'p-dolu' : '' }}">{{ $pVar ? 'P' : '' }}</td>
                    <td class="pg {{ $gVar ? 'g-dolu' : ($gecikti ? 'g-gecik' : '') }}">{{ $gVar ? 'G' : ($gecikti ? '!' : '') }}</td>
                @endforeach
                <td class="mevzuat">
                    {{ $f['yasal_gereklilik'] ?? '' }}
                    @if ($kurulMuaf)
                        <br><strong style="color:#3730a3">Muafiyet:</strong> {{ \App\Models\YillikPlan::KURUL_MUAF_ACIKLAMA }}
                    @endif
                    @if (filled($f['kayit_notu'] ?? null))
                        <br><strong>Not:</strong> {{ $f['kayit_notu'] }}
                    @endif
                </td>
                <td class="durum" style="color:{{ $durumRenk }}">{{ $durumMetin }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

<div class="yasal-not">
    <strong>Yasal Bilgilendirme (6331 s.K., İGU Yönetmeliği md.9/2-ç ve İşyeri Hekimi Yönetmeliği md.9/2-ç):</strong>
    Bu Yıllık Çalışma Planı hangi tarihte hazırlanmış olursa olsun ait olduğu takvim yılının <strong>31 Aralık {{ $plan->yil }}</strong> tarihine kadar geçerlidir; yıl sonunda <strong>Yıllık Değerlendirme Raporu</strong> ile kıyaslanır ve işyerinde teftişe hazır muhafaza edilir.
    <strong>P</strong> = Planlandı · <strong>G</strong> = Gerçekleşti · <strong>!</strong> = Vadesi geçmiş / takip gereken faaliyet.
</div>

<table class="imza">
    <tr>
        <td>
            <span class="rol">İŞVEREN / İŞVEREN VEKİLİ</span>
            <span class="ad">{{ $isverenAdi ?: '........................................' }}</span>
            <span class="belge">Onay / Kaşe / İmza</span>
            @if (! empty($kaseUri['isveren']))
                <img src="{{ $kaseUri['isveren'] }}" alt="İşveren Kaşe">
            @endif
        </td>
        <td>
            <span class="rol">İŞ GÜVENLİĞİ UZMANI</span>
            <span class="ad">{{ $iguAdi ?: '........................................' }}</span>
            <span class="belge">{{ $iguBelge ? 'Belge No: '.$iguBelge : 'Kaşe / İmza' }}</span>
            @if (! empty($kaseUri['igu']))
                <img src="{{ $kaseUri['igu'] }}" alt="İGU Kaşe">
            @endif
        </td>
        <td>
            <span class="rol">İŞYERİ HEKİMİ</span>
            <span class="ad">{{ $hekimAdi ?: '........................................' }}</span>
            <span class="belge">{{ $hekimBelge ? 'Belge No: '.$hekimBelge : 'Kaşe / İmza' }}</span>
            @if (! empty($kaseUri['hekim']))
                <img src="{{ $kaseUri['hekim'] }}" alt="İşyeri Hekimi Kaşe">
            @endif
        </td>
    </tr>
</table>

<div class="hash-alt">
    @if ($sembol = \App\Support\MarkaLogosu::sembolDataUri())
        <img src="{{ $sembol }}" alt="MEHSE" style="height:11px;vertical-align:middle;margin-right:3px">
    @endif
    {{ $belgeNo }} · SHA-256: {{ strtoupper($belgeHash) }}
</div>
</body>
</html>
