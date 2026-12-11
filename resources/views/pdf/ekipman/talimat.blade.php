<!doctype html>
<html lang="tr"><head><meta charset="utf-8">@include('pdf.ekipman._stil')
@php $sikistir = (int) ($sikistir ?? 0); @endphp
@if ($sikistir >= 1)
{{-- 11.12.2026: yalnız imza bölümü sonraki sayfaya taşıyorsa kademeli sıkıştırma (EkipmanTebligPaketi::talimatPdf). --}}
<style>
    h2 { margin: 5px 0 3px; padding: 3px 6px; }
    li { margin: 0.6px 0; }
    table.kunye { margin-top: 3px; }
    .imza-blok { margin-top: 3px; }
    table.imza { margin-top: 4px; }
    table.imza td { height: 40px; padding: 3px 5px; }
    table.imza td img { max-height: 32px; }
    .dipnot { margin-top: 3px; }
</style>
@endif
@if ($sikistir >= 2)
<style>
    body { font-size: {{ $sikistir >= 3 ? '8.1px' : '8.6px' }}; line-height: {{ $sikistir >= 3 ? '1.28' : '1.33' }}; }
    h2 { font-size: 9px; }
    table.imza td { height: {{ $sikistir >= 3 ? '34px' : '38px' }}; }
</style>
@endif
</head>
<body>
@include('pdf.ekipman._antet', ['baslik' => $basligi])
@php
    $kkdBolumu = collect($talimat->bolumler ?? [])->first(fn ($b) => str_contains(\App\Support\TurkceMetin::buyuk((string) ($b['baslik'] ?? '')), 'KKD') || str_contains(\App\Support\TurkceMetin::buyuk((string) ($b['baslik'] ?? '')), 'KORUYUCU'));
    $kkdler = $talimat->kkdler ?: ($kkdBolumu['maddeler'] ?? []);
    $no = 0;
@endphp
<table class="kunye">
    <tr><td class="e">Ekipman tipi</td><td>{{ $e->tip ?: '—' }}</td><td class="e">Yasal dayanak</td><td>{{ $e->yasal_standart ?: 'İş Ekipmanları Yönetmeliği' }}</td></tr>
    <tr><td class="e">Zorunlu KKD</td><td colspan="3">{{ $kkdler ? implode(' · ', array_map(fn ($k) => trim(\Illuminate\Support\Str::before(\Illuminate\Support\Str::before($k, ':'), ' (')), $kkdler)) : 'Talimatta belirtilen' }}</td></tr>
</table>

@foreach ($talimat->bolumler ?? [] as $b)
    @continue($kkdBolumu && $b === $kkdBolumu && $talimat->kkdler)
    <h2>{{ $b['baslik'] }}</h2>
    @if (filled($b['aciklama'] ?? null))<p class="aciklama">{{ $b['aciklama'] }}</p>@endif
    @if (! empty($b['maddeler']))
        <ol start="{{ $no + 1 }}">@foreach ($b['maddeler'] as $m)<li>{{ $m }}</li>@php $no++ @endphp @endforeach</ol>
    @endif
@endforeach
@if (! empty($talimat->maddeler))
    <h2>GÜVENLİ ÇALIŞMA KURALLARI</h2>
    <ol>@foreach ($talimat->maddeler as $m)<li>{{ $m }}</li>@endforeach</ol>
@endif
{{-- Taahhüt + imza bölünmez: imza yalnız başına sayfa başına düşmez. --}}
<div class="imza-blok" style="page-break-inside: avoid">
<p class="aciklama" style="margin-top:6px"><strong>Tebellüğ / Taahhüt:</strong> {{ $talimat->taahhutMetni() }}</p>

<table class="imza">
    <tr><th>HAZIRLAYAN<br>İş Güvenliği Uzmanı</th><th>ONAYLAYAN<br>İşveren / İşveren Vekili</th><th>TEBELLÜĞ EDEN<br>Operatör / Çalışan</th></tr>
    <tr>
        <td>{{ $tebligEden->ad }}@if ($firma?->igu?->sertifika_no)<br>Belge No: {{ $firma->igu->sertifika_no }}@endif<br>@if ($tebligEden->imza_gorseli && is_file($p = storage_path('app/public/'.$tebligEden->imza_gorseli)))<img src="{{ $p }}">@endif<br>İmza:</td>
        <td>{{ $firma->isveren_vekili ?: $firma->isveren_ad }}<br><br>Kaşe / İmza:</td>
        <td>Adı soyadı:<br>T.C. Kimlik No:<br>Yetki/Op. Belge No:<br>Tarih: ..../..../...... · İmza:</td>
    </tr>
</table>
</div>
@if ($talimat->aciklama && str_contains($talimat->aciklama, 'Yapay zekâ'))
    <div class="dipnot">Bu talimat yapay zekâ taslağından hazırlanmıştır; İSG uzmanı tarafından gözden geçirilmelidir.</div>
@endif
</body></html>
