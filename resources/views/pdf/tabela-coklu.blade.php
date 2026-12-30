{{--
    A4 Çoklu Dizim / Etiket Baskı Şablonu (1 / 2 / 4 / 8 / 16 levha / sayfa + kesim çizgileri)
    (App\Support\TabelaPdfUretici::cokluPdfIcerik).
--}}
@php
    $sayfaBasi = $sayfaBasi ?? 4;
    $kesimCizgisi = (bool) ($kesimCizgisi ?? true);
    $kenarMm = (int) ($kenarMm ?? 5);
    $yatay = in_array($sayfaBasi, [2, 8], true);
    [$sutun, $satir] = match ($sayfaBasi) {
        1 => [1, 1],
        2 => [2, 1],
        4 => [2, 2],
        8 => [4, 2],
        16 => [4, 4],
        default => [2, 2],
    };
    $sayfaW = $yatay ? 297 : 210;
    $sayfaH = $yatay ? 210 : 297;
    $icW = $sayfaW - 2 * $kenarMm - ($sutun * 3);
    $icH = $sayfaH - 2 * $kenarMm - 10 - ($satir * 3.5); // DomPDF td padding + border + alt bilgi payı
    $hucreW = round($icW / $sutun, 2);
    $hucreH = round($icH / $satir, 2);
    $imgMaxW = round($hucreW - 2, 1);
    $imgMaxH = round($hucreH - 2, 1);
@endphp
<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<title>İSG Levha Çoklu Baskı ({{ $sayfaBasi }}/sayfa)</title>
<style>
    @page { margin: {{ $kenarMm }}mm; }
    * { font-family: DejaVu Sans, sans-serif; box-sizing: border-box; }
    body { margin: 0; color: #111; }
    .sayfa { page-break-after: always; }
    .sayfa:last-child { page-break-after: auto; }
    table.izgara { width: 100%; border-collapse: collapse; table-layout: fixed; }
    table.izgara td {
        width: {{ $hucreW }}mm;
        height: {{ $hucreH }}mm;
        text-align: center;
        vertical-align: middle;
        padding: 1mm;
        @if ($kesimCizgisi)
        border: 0.25mm dashed #94a3b8;
        @endif
    }
    table.izgara img {
        max-width: {{ $imgMaxW }}mm;
        max-height: {{ $imgMaxH }}mm;
        width: auto;
        height: auto;
    }
    .alt-bilgi {
        font-size: 6.5pt;
        color: #64748b;
        text-align: right;
        padding-top: 1mm;
    }
</style>
</head>
<body>
    @foreach ($sayfalar as $sIdx => $sayfaOgeleri)
        <div class="sayfa">
            <table class="izgara">
                @for ($r = 0; $r < $satir; $r++)
                    <tr>
                        @for ($c = 0; $c < $sutun; $c++)
                            @php $oge = $sayfaOgeleri[$r * $sutun + $c] ?? null; @endphp
                            <td>
                                @if ($oge)
                                    <img src="{{ $oge['svgUri'] }}" alt="{{ $oge['baslik'] }}">
                                @endif
                            </td>
                        @endfor
                    </tr>
                @endfor
            </table>
            <div class="alt-bilgi">
                MEHSE İSG Levhaları · {{ $firma ? $firma.' · ' : '' }}A4 {{ $sayfaBasi }}'li dizim{{ $kesimCizgisi ? ' (kesim çizgili)' : '' }} · Sayfa {{ $sIdx + 1 }}/{{ count($sayfalar) }} · {{ now()->format('d.m.Y') }}
            </div>
        </div>
    @endforeach
</body>
</html>
