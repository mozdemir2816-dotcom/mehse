<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<style>
    /* İSG Tespit ve Öneri Defteri (A4 dikey) — 02.11.2026: resmî künye tablosu (unvan, SGK sicil, NACE /
       tehlike sınıfı, düzenleme tarihi), dengeli imza kutuları (İGU adı-unvanı-belge no / işveren),
       boş öneriye mevzuata uygun varsayılan, dayanak italik-gri. Başlık "onaylı nüsha" iddiası taşımaz:
       bu PDF onaylı deftere işlenmek üzere hazırlanır. */
    @page { margin: 26px 32px 30px 32px; }
    * { font-family: DejaVu Sans, sans-serif; }
    body { margin: 0; color: #111; font-size: 10.5px; }

    .baslik { text-align: center; border-bottom: 3px double #111; padding-bottom: 8px; margin: 0 0 10px; }
    .baslik h1 { font-size: 15px; margin: 0 0 3px; letter-spacing: .3px; }
    .baslik .alt { font-size: 8.5px; color: #555; }

    table.kunye { width: 100%; border-collapse: collapse; table-layout: fixed; font-size: 9.5px; margin: 0 0 12px; }
    table.kunye td { border: 1px solid #777; padding: 5px 8px; vertical-align: top; }
    table.kunye td.e { background: #eef0f3; font-weight: bold; width: 22%; }

    .madde { border: 1px solid #999; border-radius: 3px; padding: 7px 10px; margin-bottom: 7px; page-break-inside: avoid; }
    .oncelik { display: inline-block; color: #fff; padding: 1px 7px; border-radius: 3px; font-size: 8.5px; font-weight: bold; margin-bottom: 4px; }
    .tespit { font-weight: bold; font-size: 10.5px; margin-bottom: 3px; }
    .oneri { font-size: 10px; margin-bottom: 2px; }
    .oneri .e { font-weight: bold; }
    .oneri.varsayilan { color: #444; }
    .dayanak { font-size: 8.5px; color: #6b7280; font-style: italic; margin-top: 2px; }
    .satirli { white-space: pre-line; }
    .on-bilgi { background: #2563eb; }

    table.imza { width: 100%; border-collapse: collapse; table-layout: fixed; margin-top: 30px; page-break-inside: avoid; }
    table.imza td.kutu { text-align: center; vertical-align: top; font-size: 9.5px; line-height: 1.45; }
    table.imza td.ara { width: 4%; }
    table.imza .cizgi { height: 42px; border-bottom: 1px solid #111; margin-bottom: 5px; }
    table.imza .ad { font-weight: bold; font-size: 10.5px; }
    table.imza .kucuk { color: #555; font-size: 8.5px; }
    .hayati { border: 1.5px solid #991b1b; background: #fef2f2; }
    .hayati-uyari { margin-top: 4px; padding: 3px 6px; background: #991b1b; color: #fff; font-size: 8px; border-radius: 2px; }

    .foto-sayfa { page-break-before: always; }
    .foto-sayfa .baslik2 { font-size: 10.5px; font-weight: bold; margin: 0 0 6px; }
    .foto-sayfa img { max-width: 100%; max-height: 860px; }
</style>
</head>
<body>
@php
    $uzman = \App\Support\FirmaImza::uzman($firma);
    $hekim = \App\Support\FirmaImza::hekim($firma);
    $isveren = \App\Support\FirmaImza::isveren($firma);
    $maddeler = array_values($defter->maddeler ?? []);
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
@endphp

@include('pdf.partials.mehse-antet-serit')
@include('pdf.partials.belge-no', ['belgeNo' => \App\Support\BelgeNo::uret('TOD', $defter->created_at ?? now(), $defter->id ?? $firma?->id)])
<div class="baslik">
    <h1>İŞ SAĞLIĞI VE GÜVENLİĞİ TESPİT VE ÖNERİ DEFTERİ</h1>
    <div class="alt">6331 sayılı İş Sağlığı ve Güvenliği Kanunu m.8 ve İSG Hizmetleri Yönetmeliği m.7 uyarınca destekleyici dijital takip çıktısıdır.</div>
</div>
<div style="border:1px solid #d97706;background:#fffbeb;color:#92400e;padding:5px 8px;font-size:8.2px;margin-bottom:8px;line-height:1.4">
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

@forelse ($maddeler as $i => $m)
    @php
        [$etiket, $renk] = $oncelikler[$m['oncelik'] ?? 'orta'] ?? $oncelikler['orta'];
        $oneri = trim((string) ($m['oneri'] ?? ''));
        $hayati = ! empty($m['hayati_tehlike']);
    @endphp
    <div class="madde {{ $hayati ? 'hayati' : '' }}">
        @if ($hayati)
            <span class="oncelik" style="background:#991b1b">HAYATİ TEHLİKE — 6331 m.8/2</span>
        @endif
        @if (($m['tur'] ?? null) === 'bilgilendirme')
            <span class="oncelik on-bilgi">Ön Bilgilendirme{{ ! empty($m['tarih']) ? ' — '.$m['tarih'] : '' }}</span>
            <div class="tespit satirli">{{ $i + 1 }}. {{ $m['tespit'] ?? '' }}</div>
            <div class="oneri satirli"><span class="e">Firmanın alması gereken önlemler:</span>
{{ $oneri !== '' ? $oneri : $varsayilanOneri }}</div>
        @else
            @if (! $hayati)
                <span class="oncelik" style="background:{{ $renk }}">{{ $etiket }}</span>
            @endif
            <div class="tespit satirli">{{ $i + 1 }}. {{ $m['tespit'] ?? '' }}</div>
            <div class="oneri satirli {{ $oneri === '' ? 'varsayilan' : '' }}"><span class="e">Öneri:</span> {{ $oneri !== '' ? $oneri : $varsayilanOneri }}</div>
        @endif
        @if ($hayati)
            <div class="hayati-uyari">6331 sayılı İSG Kanunu m.8/2 uyarınca hayati tehlike arz eden bu husus işverene yazılı olarak bildirilmiş olup, işverence makul sürede tedbir alınmaması hâlinde Bakanlığın yetkili birimine bildirilecektir.</div>
        @endif
        @if (filled($m['dayanak'] ?? null))
            <div class="dayanak">Dayanak: {{ $m['dayanak'] }}</div>
        @endif
    </div>
@empty
    <p style="color:#888">Madde eklenmedi.</p>
@endforelse

<table class="kunye" style="margin-top:10px;margin-bottom:6px;font-size:8.5px;page-break-inside:avoid">
    <tr>
        <td class="e" style="width:24%">3 Nüsha Dağılımı (İSG Hiz. Yön. m.7/4)</td>
        <td>[ ] 1. Nüsha: İşveren / İşveren Vekili (Asıl)</td>
        <td>[ ] 2. Nüsha: İGU / İşyeri Hekimi</td>
        <td>[ ] 3. Nüsha: Onaylı Defter Koçanı</td>
    </tr>
</table>
<p style="margin-top:4px;font-size:8px;color:#475569">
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
])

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
