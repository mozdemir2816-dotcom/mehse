<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 24px 20px 30px 20px; }
    * { font-family: DejaVu Sans, sans-serif; }
    body { margin: 0; color: #0f172a; font-size: 8px; }
    .ust-serit { width: 100%; border-collapse: collapse; margin-bottom: 7px; border: 1px solid #cbd5e1; }
    .ust-serit td { padding: 5px 7px; vertical-align: middle; }
    .ust-logo { width: 13%; text-align: center; border-right: 1px solid #cbd5e1; }
    .ust-logo img { max-height: 38px; max-width: 105px; }
    .ust-baslik { width: 57%; text-align: center; border-right: 1px solid #cbd5e1; }
    .ust-baslik h1 { margin: 0; font-size: 12.5px; color: #1e3a8a; letter-spacing: .3px; }
    .ust-baslik .alt { font-size: 8.5px; color: #334155; margin-top: 2px; font-weight: bold; }
    .ust-meta { width: 30%; font-size: 7.2px; line-height: 1.45; }
    .kunye { width: 100%; border-collapse: collapse; margin-bottom: 6px; font-size: 7.4px; }
    .kunye td { border: 1px solid #cbd5e1; padding: 3px 5px; }
    .kunye td.e { background: #f1f5f9; font-weight: bold; color: #334155; width: 12%; }
    .ozet-serit { width: 100%; border-collapse: collapse; margin-bottom: 7px; font-size: 7.2px; }
    .ozet-serit th { background: #1e3a8a; color: #fff; padding: 3px 5px; border: 1px solid #1e3a8a; font-weight: bold; text-align: center; }
    .ozet-serit td { border: 1px solid #cbd5e1; padding: 3.5px 5px; text-align: center; font-weight: bold; }
    table.matris { width: 100%; border-collapse: collapse; font-size: 6.4px; table-layout: fixed; }
    table.matris th, table.matris td { border: 1px solid #94a3b8; padding: 2px 2px; vertical-align: middle; word-wrap: break-word; }
    table.matris thead th { background: #1e3a8a; color: #fff; text-align: center; font-weight: bold; }
    table.matris thead tr.alt-baslik th { background: #e2e8f0; color: #0f172a; font-size: 5.8px; padding: 1.5px 0; }
    table.matris tr.kat-baslik td { background: #eff6ff; color: #1e3a8a; font-weight: bold; font-size: 6.8px; text-align: left; padding: 3px 5px; }
    table.matris td.no { text-align: center; font-weight: bold; color: #475569; }
    table.matris td.konu { text-align: left; }
    table.matris td.yontem { text-align: center; font-weight: bold; font-size: 6px; }
    table.matris td.y-uzaktan { background: #dbeafe; color: #1d4ed8; }
    table.matris td.y-yuz_yuze { background: #dcfce7; color: #15803d; }
    table.matris td.y-karma { background: #ede9fe; color: #6d28d9; }
    table.matris td.pg { text-align: center; font-weight: bold; font-size: 5.8px; padding: 1px 0; }
    table.matris td.p-dolu { background: #fef3c7; color: #92400e; }
    table.matris td.g-dolu { background: #dcfce7; color: #166534; }
    table.matris td.g-gecik { background: #fee2e2; color: #b91c1c; }
    table.matris td.durum { text-align: center; font-weight: bold; font-size: 6px; }
    .yasal-not { margin-top: 6px; padding: 4.5px 7px; background: #f8fafc; border: 1px solid #cbd5e1; font-size: 6.9px; color: #334155; line-height: 1.38; }
    table.imza { width: 100%; border-collapse: collapse; margin-top: 9px; page-break-inside: avoid; }
    table.imza td { width: 33.33%; border: 1px solid #94a3b8; padding: 5px 8px; text-align: center; vertical-align: top; height: 68px; font-size: 7.6px; }
    table.imza .rol { font-weight: bold; color: #1e3a8a; display: block; margin-bottom: 2px; }
    table.imza .ad { font-weight: bold; color: #0f172a; display: block; }
    table.imza .belge { font-size: 6.6px; color: #475569; display: block; margin-bottom: 4px; }
    table.imza img { max-height: 32px; max-width: 112px; display: block; margin: 2px auto 0; }
    .hash-alt { margin-top: 4px; font-size: 6.6px; color: #64748b; text-align: right; font-family: DejaVu Sans Mono, monospace; }
</style>
</head>
<body>
@php
    $ayKisa = ['OCA', 'ŞUB', 'MAR', 'NİS', 'MAY', 'HAZ', 'TEM', 'AĞU', 'EYL', 'EKİ', 'KAS', 'ARA'];
    $sinir = $plan->gecikmeAyIndeksi();
    $gruplu = collect($plan->egitimler ?? [])->groupBy(fn ($e) => $e['kategori'] ?? 'diger');
    $siraNo = 0;
@endphp

<table class="ust-serit">
    <tr>
        <td class="ust-logo">
            @if ($mehseLogo = \App\Support\MarkaLogosu::logoDataUri())
                <img src="{{ $mehseLogo }}" alt="MEHSE">
            @endif
        </td>
        <td class="ust-baslik" style="width:{{ ! empty($logoUri) ? '46%' : '57%' }}">
            <h1>İŞ SAĞLIĞI VE GÜVENLİĞİ YILLIK EĞİTİM PLANI — {{ $plan->yil }}</h1>
            <div class="alt">{{ $firma?->unvan }}</div>
        </td>
        @if (! empty($logoUri))
            <td class="ust-logo" style="width:11%">
                <img src="{{ $logoUri }}" alt="Firma Logosu" style="max-height:34px;max-width:84px">
            </td>
        @endif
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
        <td class="e">SGK Sicil No</td><td style="width:19%">{{ $firma?->sgk_sicil_no ?: '—' }}</td>
        <td class="e">NACE / Faaliyet</td><td style="width:29%">{{ trim(($firma?->nace_kodu ? $firma->nace_kodu.' · ' : '').($firma?->nace_aciklama ?? '')) ?: '—' }}</td>
        <td class="e">Tehlike / Çalışan</td><td>{{ $firma?->tehlikeSinifiEtiketi() ?: '—' }} / {{ $firma?->calisan_sayisi ?? '—' }} kişi</td>
    </tr>
    <tr>
        <td class="e">İşyeri Adresi</td><td colspan="3">{{ $firma?->adres ?: '—' }}</td>
        <td class="e">İSG Kurulu Onayı</td><td>{{ $kurulOnay ?: '50 çalışan altı (Zorunlu değil)' }}</td>
    </tr>
</table>

<table class="ozet-serit">
    <tr>
        <th>RG 02.04.2026 İlk Defa</th>
        <th>RG 02.04.2026 Tekrar</th>
        <th>Konu / Yöntem Kırılımı</th>
        <th>Planlı (P) / Gerçekleşen (G)</th>
        <th>Vadesi Gelen Oran</th>
        <th>SHA-256 Bütünlük</th>
    </tr>
    <tr>
        <td style="color:#1e3a8a">
            {{ \App\Support\YillikEgitimPlanlayici::saatMetni($ozet['ilk_toplam']) }}
            ({{ \App\Support\YillikEgitimPlanlayici::saatMetni($ozet['ilk_online']) }} Online + {{ \App\Support\YillikEgitimPlanlayici::saatMetni($ozet['ilk_yuz_yuze']) }} YY)
        </td>
        <td style="color:#0f766e">
            {{ \App\Support\YillikEgitimPlanlayici::saatMetni($ozet['tekrar_toplam']) }}
            ({{ \App\Support\YillikEgitimPlanlayici::saatMetni($ozet['tekrar_online']) }} Online + {{ \App\Support\YillikEgitimPlanlayici::saatMetni($ozet['tekrar_yuz_yuze']) }} YY)
        </td>
        <td>
            {{ $analiz['satir_sayisi'] }} Konu ·
            {{ $analiz['yontemler']['uzaktan']['satir'] }} Online ·
            {{ $analiz['yontemler']['yuz_yuze']['satir'] }} YY ·
            {{ $analiz['yontemler']['karma']['satir'] }} Karma
        </td>
        <td>
            <span style="color:#92400e">{{ $analiz['planlanan_toplam'] }} P</span> /
            <span style="color:#166534">{{ $analiz['gerceklesen'] }} G</span>
            @if ($analiz['geciken'] > 0) · <span style="color:#b91c1c">{{ $analiz['geciken'] }} Geciken</span>@endif
        </td>
        <td style="color:#1e3a8a">{{ $analiz['oran'] !== null ? '%'.$analiz['oran'] : '—' }}</td>
        <td style="font-family:DejaVu Sans Mono, monospace;font-size:6.4px;color:#334155">{{ strtoupper(substr($belgeHash, 0, 20)) }}…</td>
    </tr>
</table>

<table class="matris">
    <thead>
        <tr>
            <th rowspan="2" style="width:2.2%">No</th>
            <th rowspan="2" style="width:21%">Eğitim Konusu / Hedef</th>
            <th rowspan="2" style="width:6.8%">Yöntem</th>
            <th rowspan="2" style="width:8.5%">Eğitim Yeri</th>
            <th rowspan="2" style="width:4.5%">Süre</th>
            <th rowspan="2" style="width:7.5%">Eğitici</th>
            <th rowspan="2" style="width:7.2%">Katılımcılar</th>
            @foreach ($ayKisa as $ay)
                <th colspan="2" style="width:3.1%">{{ $ay }}</th>
            @endforeach
            <th rowspan="2" style="width:5.1%">Durum</th>
        </tr>
        <tr class="alt-baslik">
            @foreach (range(0, 11) as $_)
                <th style="color:#92400e">P</th>
                <th style="color:#166534">G</th>
            @endforeach
        </tr>
    </thead>
    <tbody>
        @foreach (array_keys($kategoriler) as $katKod)
            @php $satirlar = $gruplu->get($katKod, collect()); @endphp
            @continue($satirlar->isEmpty())
            <tr class="kat-baslik">
                <td colspan="32">{{ $kategoriler[$katKod] }} ({{ $satirlar->count() }} konu)</td>
            </tr>
            @foreach ($satirlar as $e)
                @php
                    $siraNo++;
                    $aylar = $e['aylar'] ?? array_fill(0, 12, 'bos');
                    $yontem = (string) ($e['yontem'] ?? 'yuz_yuze');
                    $yontemEtiket = \App\Support\YillikEgitimPlanlayici::YONTEM_KISA[$yontem] ?? 'Yüz Yüze';
                    $yer = filled($e['egitim_yeri'] ?? null)
                        ? (string) $e['egitim_yeri']
                        : \App\Support\YillikEgitimPlanlayici::varsayilanEgitimYeri($yontem, $katKod);
                    $durumMetin = \App\Models\YillikPlan::faaliyetDurumu($aylar);
                    $durumRenk = match ($durumMetin) {
                        'Gerçekleşti' => '#166534',
                        'Devam Ediyor' => '#1d4ed8',
                        'Planlandı' => '#92400e',
                        default => '#64748b',
                    };
                @endphp
                <tr>
                    <td class="no">{{ $siraNo }}</td>
                    <td class="konu"><strong>{{ $e['konu'] ?? '' }}</strong></td>
                    <td class="yontem y-{{ $yontem }}">{{ $yontemEtiket }}</td>
                    <td style="text-align:left">{{ $yer }}</td>
                    <td style="text-align:center">{{ \App\Support\YillikEgitimPlanlayici::saatMetni($e['sure_saat'] ?? null) }}</td>
                    <td style="text-align:left">{{ $e['egitici'] ?? '—' }}</td>
                    <td style="text-align:left">{{ $e['hedef_kitle'] ?? 'Tüm Çalışanlar' }}</td>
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
                    <td class="durum" style="color:{{ $durumRenk }}">{{ $durumMetin }}</td>
                </tr>
            @endforeach
        @endforeach
    </tbody>
</table>

<div class="yasal-not">
    <strong>Yasal Dayanak (6331 s.K. md.17 · Çalışanların İSG Eğitimlerinin Usul ve Esasları Hakkında Yönetmelik, RG 02.04.2026 / 33212):</strong>
    İşe başlama eğitimi (en az 2 saat) ve tehlikeli/çok tehlikeli sınıfta 4. Bölüm (İşe ve İşyerine Özgü Riskler) ile uygulamalı eğitimler <strong>yüz yüze</strong> verilir (Md.7, Md.12/3).
    Bu plan <strong>31 Aralık {{ $plan->yil }}</strong> tarihine kadar geçerlidir. <strong>P</strong> = Planlandı · <strong>G</strong> = Gerçekleşti · <strong>!</strong> = Geciken.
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
