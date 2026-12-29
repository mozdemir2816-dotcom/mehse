@php
    $yogunluk = max(0, min(3, (int) ($yogunluk ?? 0)));
    $yClass = 'y'.$yogunluk;
@endphp
<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<style>
    /* İSG Tespit ve Öneri Defteri (A4 dikey) — otomatik tek-sayfa sığdırma yoğunluk kademeleri (y0..y3)
       ve imza bloğunun son maddeden/sayfadan kopmasını önleyen .son-blok koruması. */
    @if ($yogunluk === 0)
        @page { margin: 22px 28px 26px 28px; }
    @elseif ($yogunluk === 1)
        @page { margin: 14px 22px 22px 22px; }
    @elseif ($yogunluk === 2)
        @page { margin: 11px 18px 20px 18px; }
    @else
        @page { margin: 9px 16px 18px 16px; }
    @endif

    * { font-family: DejaVu Sans, sans-serif; }
    body { margin: 0; color: #111; font-size: 10px; line-height: 1.35; }

    .baslik { text-align: center; border-bottom: 3px double #111; padding-bottom: 6px; margin: 0 0 8px; }
    .baslik h1 { font-size: 14px; margin: 0 0 2px; letter-spacing: .3px; }
    .baslik .alt { font-size: 8.2px; color: #555; }

    .yasal-uyari { border: 1px solid #d97706; background: #fffbeb; color: #92400e; padding: 4px 8px; font-size: 8px; margin-bottom: 7px; line-height: 1.35; }

    table.kunye { width: 100%; border-collapse: collapse; table-layout: fixed; font-size: 9px; margin: 0 0 9px; }
    table.kunye td { border: 1px solid #777; padding: 4px 7px; vertical-align: top; }
    table.kunye td.e { background: #eef0f3; font-weight: bold; width: 22%; }

    .madde { border: 1px solid #999; border-radius: 3px; padding: 6px 9px; margin-bottom: 6px; page-break-inside: avoid; }
    .oncelik { display: inline-block; color: #fff; padding: 1px 6px; border-radius: 3px; font-size: 7.5px; font-weight: bold; margin-left: 5px; vertical-align: middle; }
    .tespit { font-weight: bold; font-size: 10px; margin-bottom: 2px; }
    .oneri { font-size: 9.5px; margin-bottom: 1.5px; }
    .oneri .e { font-weight: bold; }
    .oneri.varsayilan { color: #444; }
    .dayanak { font-size: 8px; color: #6b7280; font-style: italic; margin-top: 1.5px; }
    .satirli { white-space: pre-line; }
    .on-bilgi { background: #2563eb; }

    .son-blok, .imza-blok { page-break-inside: avoid; }
    table.suret { margin-top: 7px; margin-bottom: 4px; font-size: 8.2px; page-break-inside: avoid; }
    .saklama { margin: 3px 0 0; font-size: 7.6px; color: #475569; line-height: 1.3; }

    table.imza { width: 100%; border-collapse: collapse; table-layout: fixed; margin-top: 16px; page-break-inside: avoid; }
    table.imza td.kutu { text-align: center; vertical-align: top; font-size: 9px; line-height: 1.4; }
    table.imza td.ara { width: 4%; }
    table.imza .cizgi { height: 34px; border-bottom: 1px solid #111; margin-bottom: 4px; }
    table.imza .ad { font-weight: bold; font-size: 10px; }
    table.imza .kucuk { color: #555; font-size: 8px; }
    .hayati { border: 1.5px solid #991b1b; background: #fef2f2; }
    .hayati-uyari { margin-top: 3px; padding: 2.5px 6px; background: #991b1b; color: #fff; font-size: 7.5px; border-radius: 2px; }

    /* Yoğunluk 1 (Sıkı — 5–6 uzun maddeyi tek sayfada ferah tutar) */
    body.y1 { font-size: 8.7px; line-height: 1.26; }
    body.y1 .antet-kutu div { margin-bottom: 3px !important; padding-bottom: 2px !important; }
    body.y1 .antet-kutu img { height: 17px !important; }
    body.y1 .belge-no-kutu div { font-size: 7.2px !important; margin-bottom: 2px !important; }
    body.y1 .baslik { border-bottom-width: 2px; padding-bottom: 4px; margin-bottom: 5px; }
    body.y1 .baslik h1 { font-size: 12.2px; margin-bottom: 1px; }
    body.y1 .baslik .alt { font-size: 7.3px; }
    body.y1 .yasal-uyari { padding: 3px 6px; font-size: 7.2px; margin-bottom: 5px; line-height: 1.24; }
    body.y1 table.kunye { font-size: 8px; margin-bottom: 6px; }
    body.y1 table.kunye td { padding: 2.5px 5px; }
    body.y1 .madde { padding: 4px 7px; margin-bottom: 4px; }
    body.y1 .oncelik { font-size: 6.8px; padding: 0.5px 5px; }
    body.y1 .tespit { font-size: 8.7px; margin-bottom: 1.5px; }
    body.y1 .oneri { font-size: 8.3px; margin-bottom: 1px; }
    body.y1 .dayanak { font-size: 7.2px; }
    body.y1 table.suret { margin-top: 5px; margin-bottom: 3px; font-size: 7.4px; }
    body.y1 .saklama { font-size: 6.9px; line-height: 1.22; }
    body.y1 table.imza { margin-top: 8px; }
    body.y1 table.imza .cizgi { height: 24px; margin-bottom: 3px; }
    body.y1 table.imza td.kutu { font-size: 8px; line-height: 1.28; }
    body.y1 table.imza .ad { font-size: 8.7px; }
    body.y1 table.imza .kucuk { font-size: 7.2px; }

    /* Yoğunluk 2 (Çok Sıkı) */
    body.y2 { font-size: 7.9px; line-height: 1.2; }
    body.y2 .antet-kutu div { margin-bottom: 2px !important; padding-bottom: 2px !important; }
    body.y2 .antet-kutu img { height: 15px !important; }
    body.y2 .belge-no-kutu div { font-size: 6.8px !important; margin-bottom: 2px !important; }
    body.y2 .baslik { border-bottom-width: 2px; padding-bottom: 3px; margin-bottom: 4px; }
    body.y2 .baslik h1 { font-size: 11.2px; margin-bottom: 1px; }
    body.y2 .baslik .alt { font-size: 6.8px; }
    body.y2 .yasal-uyari { padding: 2.5px 5px; font-size: 6.7px; margin-bottom: 4px; line-height: 1.18; }
    body.y2 table.kunye { font-size: 7.4px; margin-bottom: 4px; }
    body.y2 table.kunye td { padding: 2px 4px; }
    body.y2 .madde { padding: 3px 6px; margin-bottom: 3px; }
    body.y2 .oncelik { font-size: 6.3px; padding: 0.5px 4px; }
    body.y2 .tespit { font-size: 7.9px; margin-bottom: 1px; }
    body.y2 .oneri { font-size: 7.5px; margin-bottom: 0.5px; }
    body.y2 .dayanak { font-size: 6.7px; }
    body.y2 table.suret { margin-top: 4px; margin-bottom: 2px; font-size: 6.9px; }
    body.y2 .saklama { font-size: 6.4px; line-height: 1.18; }
    body.y2 table.imza { margin-top: 6px; }
    body.y2 table.imza .cizgi { height: 20px; margin-bottom: 2px; }
    body.y2 table.imza td.kutu { font-size: 7.4px; line-height: 1.22; }
    body.y2 table.imza .ad { font-size: 8px; }
    body.y2 table.imza .kucuk { font-size: 6.7px; }

    /* Yoğunluk 3 (Maksimum Sıkı — sınırda tek sayfayı kurtarır) */
    body.y3 { font-size: 7.2px; line-height: 1.15; }
    body.y3 .antet-kutu div { margin-bottom: 2px !important; padding-bottom: 1px !important; }
    body.y3 .antet-kutu img { height: 14px !important; }
    body.y3 .belge-no-kutu div { font-size: 6.4px !important; margin-bottom: 1px !important; }
    body.y3 .baslik { border-bottom-width: 1.5px; padding-bottom: 2px; margin-bottom: 3px; }
    body.y3 .baslik h1 { font-size: 10.4px; margin-bottom: 1px; }
    body.y3 .baslik .alt { font-size: 6.4px; }
    body.y3 .yasal-uyari { padding: 2px 5px; font-size: 6.2px; margin-bottom: 3px; line-height: 1.14; }
    body.y3 table.kunye { font-size: 6.9px; margin-bottom: 3px; }
    body.y3 table.kunye td { padding: 1.5px 4px; }
    body.y3 .madde { padding: 2.5px 5px; margin-bottom: 2px; }
    body.y3 .oncelik { font-size: 5.9px; padding: 0 3.5px; }
    body.y3 .tespit { font-size: 7.2px; margin-bottom: 0.5px; }
    body.y3 .oneri { font-size: 6.9px; margin-bottom: 0; }
    body.y3 .dayanak { font-size: 6.2px; }
    body.y3 table.suret { margin-top: 3px; margin-bottom: 2px; font-size: 6.4px; }
    body.y3 .saklama { font-size: 6px; line-height: 1.14; }
    body.y3 table.imza { margin-top: 4px; }
    body.y3 table.imza .cizgi { height: 17px; margin-bottom: 2px; }
    body.y3 table.imza td.kutu { font-size: 6.9px; line-height: 1.18; }
    body.y3 table.imza .ad { font-size: 7.4px; }
    body.y3 table.imza .kucuk { font-size: 6.2px; }

    .foto-sayfa { page-break-before: always; }
    .foto-sayfa .baslik2 { font-size: 10.5px; font-weight: bold; margin: 0 0 6px; }
    .foto-sayfa img { max-width: 100%; max-height: 860px; }
</style>
</head>
<body class="{{ $yClass }}">
@php
    $uzman = \App\Support\FirmaImza::uzman($firma);
    $hekim = \App\Support\FirmaImza::hekim($firma);
    $isveren = \App\Support\FirmaImza::isveren($firma);
    $maddeler = array_values($defter->maddeler ?? []);
    $toplamMadde = count($maddeler);
    $nushaBilgisi = collect($maddeler)->pluck('nusha_bilgisi')->filter()->last();
    $oncelikler = [
        'kritik' => ['Kritik Öncelik', '#991b1b'],
        'yuksek' => ['Yüksek Öncelik', '#ef4444'],
        'orta' => ['Orta Öncelik', '#d97706'],
        'dusuk' => ['Düşük Öncelik', '#6b7280'],
    ];
    $varsayilanOneri = \App\Models\TespitOneriDefteri::VARSAYILAN_ONERI;
    $fotoHamYolu = fn (array $m) => \Illuminate\Support\Facades\Storage::disk('public')->path((string) ($m['foto_yolu'] ?? ''));
    $fotoVar = fn (array $m) => filled($m['foto_yolu'] ?? null) && is_file($fotoHamYolu($m));
    $fotoYolu = fn (array $m) => \App\Support\PdfMedyaOptimize::yol($fotoHamYolu($m));
    $nace = trim(($firma?->nace_kodu ?? '').($firma?->nace_aciklama ? ' — '.$firma->nace_aciklama : ''));

    // Son madde çok uzun (tam sayfalık ön bilgilendirme yazısı gibi) değilse imza bloğuyla aynı
    // page-break-inside:avoid kutusunda tutulur; böylece imza bloğu tek başına boş sayfaya düşmez.
    $sonMaddeImzaylaBagla = false;
    if ($toplamMadde > 0) {
        $son = $maddeler[$toplamMadde - 1];
        $sonUzunluk = mb_strlen((string) ($son['tespit'] ?? '')) + mb_strlen((string) ($son['oneri'] ?? ''));
        $sonMaddeImzaylaBagla = $sonUzunluk <= 1200;
    }
    $govdeMaddeleri = $sonMaddeImzaylaBagla ? array_slice($maddeler, 0, $toplamMadde - 1) : $maddeler;
    $sonMadde = $sonMaddeImzaylaBagla ? $maddeler[$toplamMadde - 1] : null;
@endphp

<div class="antet-kutu">@include('pdf.partials.mehse-antet-serit')</div>
<div class="belge-no-kutu">@include('pdf.partials.belge-no', ['belgeNo' => \App\Support\BelgeNo::uret('TOD', $defter->created_at ?? now(), $defter->id ?? $firma?->id)])</div>
<div class="baslik">
    <h1>İŞ SAĞLIĞI VE GÜVENLİĞİ TESPİT VE ÖNERİ DEFTERİ</h1>
    <div class="alt">6331 sayılı İş Sağlığı ve Güvenliği Kanunu m.8 ve İSG Hizmetleri Yönetmeliği m.7 uyarınca destekleyici dijital takip çıktısıdır.</div>
</div>
<div class="yasal-uyari">
    <strong>Yasal Bilgilendirme:</strong> İşbu dijital kayıt ve PDF çıktısı, noter veya Çalışma ve İş Kurumu İl Müdürlüğü onaylı fiziki <strong>Tespit ve Öneri Defterinin</strong> yasal olarak yerine geçmez; onaylı deftere işlenmek ve denetim takibini desteklemek amacıyla hazırlanmıştır.
</div>

<table class="kunye">
    <tr><td class="e">İşyeri Unvanı</td><td colspan="3"><strong>{{ $firma?->unvan ?: '—' }}</strong></td></tr>
    <tr><td class="e">Adres</td><td colspan="3">{{ $firma?->adres ?: '—' }}</td></tr>
    <tr>
        <td class="e">SGK Sicil No</td><td>{{ $firma?->sgk_sicil_no ?: '—' }}</td>
        <td class="e">Düzenleme Tarihi</td><td>{{ ($defter->created_at ?? now())->format('d.m.Y') }}</td>
    </tr>
    <tr>
        <td class="e">NACE Kodu / Tehlike Sınıfı</td>
        <td colspan="3">{{ $nace ?: '—' }} / <strong>{{ $firma?->tehlike_sinifi ? $firma->tehlikeSinifiEtiketi() : '—' }}</strong></td>
    </tr>
    @if ($nushaBilgisi)
        <tr><td class="e">Defter Seri / Onay Bilgisi</td><td colspan="3">{{ $nushaBilgisi }}</td></tr>
    @endif
    @if ($defter->genel_not)
        <tr><td class="e">Genel Not</td><td colspan="3">{{ $defter->genel_not }}</td></tr>
    @endif
</table>

@if ($toplamMadde === 0)
    <p style="color:#888">Madde eklenmedi.</p>
@else
    @foreach ($govdeMaddeleri as $i => $m)
        @php
            [$etiket, $renk] = $oncelikler[$m['oncelik'] ?? 'orta'] ?? $oncelikler['orta'];
            $oneri = trim((string) ($m['oneri'] ?? ''));
            $hayati = ! empty($m['hayati_tehlike']);
        @endphp
        <div class="madde {{ $hayati ? 'hayati' : '' }}">
            @if (($m['tur'] ?? null) === 'bilgilendirme')
                <div class="tespit"><span class="satirli">{{ $i + 1 }}. {{ $m['tespit'] ?? '' }}</span>@if ($hayati)<span class="oncelik" style="background:#991b1b">HAYATİ TEHLİKE — 6331 m.8/2</span>@endif<span class="oncelik on-bilgi">Ön Bilgilendirme{{ ! empty($m['tarih']) ? ' — '.$m['tarih'] : '' }}</span></div>
                <div class="oneri satirli"><span class="e">Firmanın alması gereken önlemler:</span>
{{ $oneri !== '' ? $oneri : $varsayilanOneri }}</div>
            @else
                <div class="tespit"><span class="satirli">{{ $i + 1 }}. {{ $m['tespit'] ?? '' }}</span>@if ($hayati)<span class="oncelik" style="background:#991b1b">HAYATİ TEHLİKE — 6331 m.8/2</span>@else<span class="oncelik" style="background:{{ $renk }}">{{ $etiket }}</span>@endif</div>
                <div class="oneri satirli {{ $oneri === '' ? 'varsayilan' : '' }}"><span class="e">Öneri:</span> {{ $oneri !== '' ? $oneri : $varsayilanOneri }}</div>
            @endif
            @if ($hayati)
                <div class="hayati-uyari">6331 sayılı İSG Kanunu m.8/2 uyarınca hayati tehlike arz eden bu husus işverene yazılı olarak bildirilmiş olup, işverence makul sürede tedbir alınmaması hâlinde Bakanlığın yetkili birimine bildirilecektir.</div>
            @endif
            @if (filled($m['dayanak'] ?? null))
                <div class="dayanak">Dayanak: {{ $m['dayanak'] }}</div>
            @endif
        </div>
    @endforeach
@endif

<div class="son-blok">
    @if ($sonMadde !== null)
        @php
            $sonIndex = $toplamMadde - 1;
            [$etiket, $renk] = $oncelikler[$sonMadde['oncelik'] ?? 'orta'] ?? $oncelikler['orta'];
            $oneri = trim((string) ($sonMadde['oneri'] ?? ''));
            $hayati = ! empty($sonMadde['hayati_tehlike']);
        @endphp
        <div class="madde {{ $hayati ? 'hayati' : '' }}">
            @if (($sonMadde['tur'] ?? null) === 'bilgilendirme')
                <div class="tespit"><span class="satirli">{{ $sonIndex + 1 }}. {{ $sonMadde['tespit'] ?? '' }}</span>@if ($hayati)<span class="oncelik" style="background:#991b1b">HAYATİ TEHLİKE — 6331 m.8/2</span>@endif<span class="oncelik on-bilgi">Ön Bilgilendirme{{ ! empty($sonMadde['tarih']) ? ' — '.$sonMadde['tarih'] : '' }}</span></div>
                <div class="oneri satirli"><span class="e">Firmanın alması gereken önlemler:</span>
{{ $oneri !== '' ? $oneri : $varsayilanOneri }}</div>
            @else
                <div class="tespit"><span class="satirli">{{ $sonIndex + 1 }}. {{ $sonMadde['tespit'] ?? '' }}</span>@if ($hayati)<span class="oncelik" style="background:#991b1b">HAYATİ TEHLİKE — 6331 m.8/2</span>@else<span class="oncelik" style="background:{{ $renk }}">{{ $etiket }}</span>@endif</div>
                <div class="oneri satirli {{ $oneri === '' ? 'varsayilan' : '' }}"><span class="e">Öneri:</span> {{ $oneri !== '' ? $oneri : $varsayilanOneri }}</div>
            @endif
            @if ($hayati)
                <div class="hayati-uyari">6331 sayılı İSG Kanunu m.8/2 uyarınca hayati tehlike arz eden bu husus işverene yazılı olarak bildirilmiş olup, işverence makul sürede tedbir alınmaması hâlinde Bakanlığın yetkili birimine bildirilecektir.</div>
            @endif
            @if (filled($sonMadde['dayanak'] ?? null))
                <div class="dayanak">Dayanak: {{ $sonMadde['dayanak'] }}</div>
            @endif
        </div>
    @endif

    <div class="imza-blok">
        <table class="kunye suret">
            <tr>
                <td class="e" style="width:24%">3 Suret Dağılımı (İSG Hiz. Yön. m.7/4)</td>
                <td>[ ] 1. Asıl Suret: İşveren / İşveren Vekili</td>
                <td>[ ] 2. Suret: İş Güvenliği Uzmanı</td>
                <td>[ ] 3. Suret: İşyeri Hekimi</td>
            </tr>
        </table>
        <p class="saklama">
            <strong>Onaylı Defter Saklama Hükmü (İSG Hizmetleri Yön. m.7/3–5):</strong> Onaylı defterin her sayfası Çalışma ve İş Kurumu İl Müdürlükleri, Genel Müdürlük veya noterce mühürlenerek onaylanır. Defterin asıl sureti işverende, diğer suretleri iş güvenliği uzmanı ve işyeri hekimi tarafından muhafaza edilir.
        </p>

        <table class="imza">
            <tr>
                <td class="kutu" style="width:31%">
                    <div class="cizgi"></div>
                    <div class="ad">{{ $uzman['ad'] ?: '.............................' }}</div>
                    <div>{{ $uzman['unvan'] }}</div>
                    @if ($uzman['belge_no'])<div>Belge No: {{ $uzman['belge_no'] }}</div>@endif
                    <div class="kucuk">(İmza – Kaşe)</div>
                </td>
                <td class="ara"></td>
                <td class="kutu" style="width:30%">
                    <div class="cizgi"></div>
                    <div class="ad">{{ $hekim['ad'] ?? '.............................' }}</div>
                    <div>{{ $hekim['unvan'] ?? 'İşyeri Hekimi' }}</div>
                    @if (! empty($hekim['belge_no']))<div>Belge No: {{ $hekim['belge_no'] }}</div>@endif
                    <div class="kucuk">(İmza – Kaşe)</div>
                </td>
                <td class="ara"></td>
                <td class="kutu" style="width:31%">
                    <div class="cizgi"></div>
                    <div class="ad">{{ $isveren ?: '.............................' }}</div>
                    <div>İşveren / İşveren Vekili</div>
                    <div class="kucuk">(İmza)</div>
                </td>
            </tr>
        </table>

        @include('pdf.partials.resmi-altbilgi', [
            'belgeNo' => \App\Support\BelgeNo::uret('TOD', $defter->created_at ?? now(), $defter->id ?? $firma?->id),
            'firma' => $firma,
            'dayanak' => '6331 Sayılı İSG Kanunu & İSG Hizmetleri Yönetmeliği m.7',
            'sayfaNoGoster' => false,
        ])
    </div>
</div>

{{-- Fotoğraf kanıtı sayfaları: yalnız diskte gerçekten bulunan fotoğraflar --}}
@php $fotoNo = 0; @endphp
@foreach ($maddeler as $i => $m)
    @if ($fotoVar($m))
        @php $fotoNo++; @endphp
        <div class="foto-sayfa">
            <div class="baslik">
                <h1>İŞ SAĞLIĞI VE GÜVENLİĞİ TESPİT VE ÖNERİ DEFTERİ</h1>
                <div class="alt">{{ $firma?->unvan }}</div>
            </div>
            <div class="baslik2">FOTOĞRAF KANITI {{ $fotoNo }} · Madde {{ $i + 1 }} — {{ $m['tespit'] ?? '' }}</div>
            <img src="{{ $fotoYolu($m) }}">
        </div>
    @endif
@endforeach

</body>
</html>
