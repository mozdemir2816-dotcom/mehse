{{--
    Ekipman güvenlik afişi — A4 veya A5 dikey, makinenin yanına asılır
    (App\Support\EkipmanAfisKutuphanesi::pdfIcerik).
    Gerçek yerel TS EN ISO 7010 vektörel SVG piktogramları (Mavi KKD + Sarı Uyarı + Kırmızı Yasak),
    TR / EN / Çift Dilli (TR+EN) başlık ve tek sayfa uyumlu dinamik ölçekleme.
--}}
@php
    $a5 = ($boyut ?? 'a4') === 'a5';
    $dil = $dil ?? 'tr';
    $t = fn (string $tr, string $en): string => match ($dil) {
        'en' => $en,
        'bi' => "{$tr} / {$en}",
        default => $tr,
    };
    $olcek = $a5 ? 0.72 : 1.0;
    $adPt = round($olcu['ad'] * $olcek, 1);
    $maddePt = round($olcu['madde'] * ($a5 ? 0.74 : 1.0), 1);
    $resimMm = (int) round($olcu['resim'] * ($a5 ? 0.60 : 0.88));
    $ikonMm = $a5 ? 9.5 : 13.5;
    $qrMm = $a5 ? 18 : 24;
@endphp
<!DOCTYPE html>
<html lang="{{ $dil === 'en' ? 'en' : 'tr' }}">
<head>
<meta charset="utf-8">
<title>{{ $baslik }}</title>
<style>
    @page { margin: {{ $a5 ? '6.5mm 7mm 6mm' : '9mm 10mm 8mm' }}; }
    * { font-family: DejaVu Sans, sans-serif; }
    body { margin: 0; color: #111; }
    table { border-collapse: collapse; width: 100%; }

    .bant { background: #FFC72C; border-bottom: {{ $a5 ? '1.6mm' : '2.2mm' }} solid #111; }
    .bant td { padding: {{ $a5 ? '2.2mm 3.5mm 2mm' : '3.2mm 4.8mm 2.8mm' }}; vertical-align: middle; }
    .bant .ad { font-size: {{ $adPt }}pt; font-weight: bold; line-height: 1.03; letter-spacing: -0.3pt; }
    .bant .alt { font-size: {{ $a5 ? '8pt' : '11pt' }}; margin-top: 1mm; font-weight: bold; color: #1f2937; }
    .bant .logo { width: {{ $a5 ? '24mm' : '34mm' }}; text-align: right; }
    .bant .logo img { max-height: {{ $a5 ? '11.5mm' : '16.5mm' }}; max-width: {{ $a5 ? '23mm' : '32mm' }}; }

    .resim { text-align: center; padding: {{ $a5 ? '2mm 0 1.8mm' : '3.2mm 0 2.5mm' }}; height: {{ $resimMm }}mm; }
    .resim img { height: {{ $resimMm }}mm; max-width: {{ $a5 ? '130mm' : '184mm' }}; }

    .kurallar td.sutun { width: 50%; vertical-align: top; }
    .kurallar td.ara { width: {{ $a5 ? '2mm' : '3mm' }}; }
    .kurallar .baslik { color: #fff; font-size: {{ $a5 ? '10.2pt' : '13.5pt' }}; font-weight: bold; padding: {{ $a5 ? '1.4mm 2.8mm' : '2mm 3.8mm' }}; }
    .kurallar .yap .baslik { background: #00843D; }
    .kurallar .yapma .baslik { background: #C8102E; }
    .kurallar ul { list-style: none; margin: 0; padding: 0; }
    .kurallar li { font-size: {{ $maddePt }}pt; line-height: 1.24; padding: {{ $a5 ? '1.1mm 2mm 1.1mm 6.2mm' : '1.5mm 2.8mm 1.5mm 8.4mm' }}; border-bottom: 0.28mm solid #d4d8dd; position: relative; page-break-inside: avoid; }
    .kurallar li span.i { position: absolute; left: {{ $a5 ? '1.6mm' : '2.2mm' }}; top: {{ $a5 ? '1mm' : '1.3mm' }}; font-weight: bold; font-size: {{ $a5 ? '8.5pt' : '11pt' }}; }
    .kurallar .yap li span.i { color: #00843D; }
    .kurallar .yapma li span.i { color: #C8102E; }
    .kurallar .yap ul { border-left: {{ $a5 ? '0.9mm' : '1.2mm' }} solid #00843D; }
    .kurallar .yapma ul { border-left: {{ $a5 ? '0.9mm' : '1.2mm' }} solid #C8102E; }

    .iso-blok { margin-top: {{ $a5 ? '2.2mm' : '3.2mm' }}; border: 0.35mm solid #cbd5e1; border-radius: 1.6mm; background: #f8fafc; padding: {{ $a5 ? '1.4mm 2mm' : '2mm 2.8mm' }}; }
    .iso-baslik { font-size: {{ $a5 ? '6.6pt' : '8.2pt' }}; font-weight: bold; text-transform: uppercase; letter-spacing: 0.3pt; margin-bottom: {{ $a5 ? '1mm' : '1.4mm' }}; }
    .iso-baslik.mavi { color: #0052A5; }
    .iso-baslik.sari { color: #92400e; }
    .iso-baslik.kirmizi { color: #b91c1c; }
    .iso-satir td { vertical-align: top; }
    .iso-satir td.kkd-hucre { width: 60%; padding-right: 2mm; border-right: 0.3mm solid #cbd5e1; }
    .iso-satir td.uyari-hucre { width: 40%; padding-left: 2mm; }
    .pikt { display: inline-block; text-align: center; vertical-align: top; width: {{ $a5 ? '14.5mm' : '19.5mm' }}; margin: 0 {{ $a5 ? '0.6mm 0.8mm' : '1mm 1.2mm' }} 0; }
    .pikt img { width: {{ $ikonMm }}mm; height: {{ $ikonMm }}mm; display: block; margin: 0 auto; }
    .pikt .lbl { font-size: {{ $a5 ? '5.4pt' : '6.6pt' }}; font-weight: bold; line-height: 1.12; color: #1e293b; margin-top: 0.6mm; }
    .pikt .kod { font-size: {{ $a5 ? '4.8pt' : '5.6pt' }}; color: #64748b; }

    .dip { position: fixed; left: 0; right: 0; bottom: 0; border-top: 0.55mm solid #111; background: #fff; }
    .dip td { vertical-align: middle; padding-top: {{ $a5 ? '1.4mm' : '2.2mm' }}; font-size: {{ $a5 ? '6.4pt' : '8.2pt' }}; }
    .dip td.qr { width: {{ $qrMm + 2 }}mm; }
    .dip td.qr img { width: {{ $qrMm }}mm; height: {{ $qrMm }}mm; }
    .dip .okut { font-size: {{ $a5 ? '7.8pt' : '10.2pt' }}; font-weight: bold; }
    .dip .kunye { color: #444; margin-top: 0.7mm; }
    .dip td.sag { text-align: right; color: #444; }
    .taslak { color: #9a3412; font-weight: bold; }
</style>
</head>
<body>
    <table class="bant">
        <tr>
            <td>
                <div class="ad">{{ $baslik }}</div>
                <div class="alt">{{ $t('Güvenli kullanım kuralları', 'Safe Operating Instructions') }}</div>
            </td>
            @if ($logo)<td class="logo"><img src="{{ $logo }}"></td>@endif
        </tr>
    </table>

    @if ($gorsel)
        <div class="resim">
            <img src="{{ $gorsel }}">
        </div>
    @endif

    <table class="kurallar">
        <tr>
            <td class="sutun yap">
                <div class="baslik">✔ {{ $t('Yapın', 'Do') }}</div>
                <ul>@foreach ($afis->yapin ?? [] as $m)<li><span class="i">✔</span>{{ $m }}</li>@endforeach</ul>
            </td>
            <td class="ara"></td>
            <td class="sutun yapma">
                <div class="baslik">✖ {{ $t('Yapmayın', "Don't") }}</div>
                <ul>@foreach ($afis->yapmayin ?? [] as $m)<li><span class="i">✖</span>{{ $m }}</li>@endforeach</ul>
            </td>
        </tr>
    </table>

    @if (! empty($isoKkd) || ! empty($isoUyari) || ! empty($isoYasak))
        <div class="iso-blok">
            <table class="iso-satir">
                <tr>
                    <td class="kkd-hucre">
                        <div class="iso-baslik mavi">{{ $t('Zorunlu Kişisel Koruyucu Donanım (ISO 7010)', 'Mandatory PPE (ISO 7010)') }}</div>
                        @foreach ($isoKkd ?? [] as $p)
                            <div class="pikt">
                                <img src="{{ $p['uri'] }}" alt="{{ $p['kod'] }}">
                                <div class="lbl">{{ $p['etiket'] }}</div>
                                <div class="kod">{{ $p['kod'] }}</div>
                            </div>
                        @endforeach
                    </td>
                    <td class="uyari-hucre">
                        <div class="iso-baslik kirmizi">{{ $t('Uyarı & Yasak İşaretleri (ISO 7010)', 'Warning & Prohibition (ISO 7010)') }}</div>
                        @foreach (array_merge($isoUyari ?? [], $isoYasak ?? []) as $p)
                            <div class="pikt">
                                <img src="{{ $p['uri'] }}" alt="{{ $p['kod'] }}">
                                <div class="lbl">{{ $p['etiket'] }}</div>
                                <div class="kod">{{ $p['kod'] }}</div>
                            </div>
                        @endforeach
                    </td>
                </tr>
            </table>
        </div>
    @endif

    <table class="dip">
        <tr>
            @if ($qr)
                <td class="qr"><img src="{{ $qr }}"></td>
                <td>
                    <div class="okut">{{ $t('Kullanmadan önce okutun', 'Scan before operation') }}</div>
                    <div>{{ $t('Günlük kontrol formu ve çalışma talimatı telefonunuzda açılır.', 'Daily checklist and operating instructions open on mobile.') }}</div>
                    @if ($e)<div class="kunye">{{ collect([$e->seri_no ? $t('Seri no', 'Serial').': '.$e->seri_no : null, $e->konum ? $t('Konum', 'Location').': '.$e->konum : null])->filter()->implode('   ') }}</div>@endif
                </td>
            @else
                <td><div class="okut">{{ $t('Kullanmadan önce günlük kontrolü yapın', 'Complete daily inspection before use') }}</div></td>
            @endif
            <td class="sag">
                @if ($firma){{ $firma->unvan }}<br>@endif
                @if ($afis->onayBekliyorMu())
                    <span class="taslak">{{ $t('Taslak — uzman onayı bekliyor', 'Draft — pending specialist approval') }}</span>
                @else
                    {{ $t('Afiş tarihi', 'Poster date') }}: {{ ($afis->onaylandi_at ?? $afis->updated_at)?->format('d.m.Y') }}
                @endif
            </td>
        </tr>
    </table>
</body>
</html>
