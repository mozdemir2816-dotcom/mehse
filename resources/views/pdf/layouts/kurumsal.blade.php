{{--
    [UI8] MEHSE Kurumsal Resmî PDF Temel Düzeni
    Kullanım: @extends('pdf.layouts.kurumsal')
    Değişkenler: $belgeBaslik, $belgeAltBaslik (isteğe bağlı), $belgeNo, $revizyon (isteğe bağlı),
                 $firma (isteğe bağlı), $dayanak (isteğe bağlı), $sayfaKenar (varsayılan '24px 28px')
--}}
<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<style>
    @page { margin: {{ $sayfaKenar ?? '24px 28px 30px 28px' }}; }
    * { font-family: "DejaVu Sans", sans-serif; box-sizing: border-box; }
    body { margin: 0; color: #0f172a; font-size: 9px; line-height: 1.4; }
    .kurumsal-baslik { text-align: center; border-bottom: 2.5px double #0f172a; padding-bottom: 6px; margin: 0 0 10px; }
    .kurumsal-baslik h1 { font-size: 13.5px; margin: 0 0 2px; letter-spacing: .2px; color: #0f172a; }
    .kurumsal-baslik .alt { font-size: 8px; color: #475569; }
    table.kurumsal-tablo { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
    table.kurumsal-tablo thead { display: table-header-group; }
    table.kurumsal-tablo tr { page-break-inside: avoid; }
    table.kurumsal-tablo th, table.kurumsal-tablo td { border: 1px solid #94a3b8; padding: 4px 6px; vertical-align: top; }
    table.kurumsal-tablo th { background: #e2e8f0; text-align: left; font-size: 8px; color: #0f172a; }
    table.kurumsal-tablo td.e { background: #f1f5f9; font-weight: bold; width: 20%; }
    @yield('ek_stil')
</style>
</head>
<body>
@include('pdf.partials.mehse-antet-serit')
@include('pdf.partials.belge-no', [
    'belgeNo' => $belgeNo ?? 'MEHSE-DOC',
    'revizyon' => $revizyon ?? '00',
    'firma' => $firma ?? null,
])

@hasSection('baslik')
    @yield('baslik')
@elseif (! empty($belgeBaslik))
    <div class="kurumsal-baslik">
        <h1>{{ $belgeBaslik }}</h1>
        @if (! empty($belgeAltBaslik))
            <div class="alt">{{ $belgeAltBaslik }}</div>
        @endif
    </div>
@endif

@yield('icerik')

@include('pdf.partials.resmi-altbilgi', [
    'belgeNo' => $belgeNo ?? 'MEHSE-DOC',
    'revizyon' => $revizyon ?? '00',
    'firma' => $firma ?? null,
    'dayanak' => $dayanak ?? '6331 Sayılı İş Sağlığı ve Güvenliği Kanunu ve ilgili alt yönetmelikler kapsamında düzenlenmiştir.',
])
</body>
</html>
