{{--
    [UI8] MEHSE Kurumsal Resmî PDF Temel Düzeni — A4 Yazdırma & PDF Standardı
    Kullanım: @extends('pdf.layouts.kurumsal')
    Değişkenler: $belgeBaslik, $belgeAltBaslik (isteğe bağlı), $belgeNo, $revizyon (isteğe bağlı),
                 $yayinTarihi (isteğe bağlı), $firma (isteğe bağlı), $dayanak (isteğe bağlı),
                 $yatay (bool, varsayılan false), $sayfaKenar (isteğe bağlı), $imzaBlogu (bool, varsayılan false)
--}}
<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<style>
    @page {
        size: A4 {{ ! empty($yatay) ? 'landscape' : 'portrait' }};
        margin: {{ $sayfaKenar ?? (! empty($yatay) ? '10mm' : '12mm 10mm') }};
    }
    * {
        font-family: "DejaVu Sans", sans-serif;
        box-sizing: border-box;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }
    body { margin: 0; color: #0F172A; font-size: 9pt; line-height: 1.4; background: #FFFFFF; }
    table.kurumsal-tablo { width: 100%; border-collapse: collapse; margin-bottom: 8px; font-size: 8.5pt; }
    table.kurumsal-tablo thead { display: table-header-group; }
    table.kurumsal-tablo tfoot { display: table-footer-group; }
    table.kurumsal-tablo tr, .dof-card, .signature-block, .keep-together { page-break-inside: avoid; break-inside: avoid; }
    table.kurumsal-tablo th, table.kurumsal-tablo td { border: 1px solid #94A3B8; padding: 5px 6px; vertical-align: top; }
    table.kurumsal-tablo th { background: #F1F5F9; text-align: left; font-size: 8pt; font-weight: bold; color: #0F172A; }
    table.kurumsal-tablo td.e { background: #F8FAFC; font-weight: bold; width: 20%; }
    .dof-photo { max-height: 75mm; width: auto; max-width: 100%; object-fit: cover; border: 1px solid #CBD5E1; }
    .page-break-before { page-break-before: always; break-before: page; }
    .risk-kritik { color: #991B1B; background: #FEE2E2; border: 1px solid #FCA5A5; }
    .risk-yuksek { color: #9A3412; background: #FFEDD5; border: 1px solid #FDBA74; }
    .risk-orta   { color: #854D0E; background: #FEF9C3; border: 1px solid #FDE047; }
    .risk-dusuk  { color: #166534; background: #DCFCE7; border: 1px solid #86EFAC; }
    .risk-bilgi  { color: #1E40AF; background: #DBEAFE; border: 1px solid #93C5FD; }
    @yield('ek_stil')
</style>
</head>
<body>
@hasSection('baslik')
    @include('pdf.partials.mehse-antet-serit')
    @include('pdf.partials.belge-no', [
        'belgeNo' => $belgeNo ?? 'MEHSE-DOC',
        'revizyon' => $revizyon ?? '00',
        'firma' => $firma ?? null,
    ])
    @yield('baslik')
@else
    @include('pdf.partials.kurumsal-antet', [
        'firma' => $firma ?? null,
        'belgeBaslik' => $belgeBaslik ?? 'İŞ SAĞLIĞI VE GÜVENLİĞİ RAPORU',
        'belgeAltBaslik' => $belgeAltBaslik ?? null,
        'belgeNo' => $belgeNo ?? 'MEHSE-DOC',
        'revizyon' => $revizyon ?? '00',
        'yayinTarihi' => $yayinTarihi ?? now()->format('d.m.Y'),
    ])
@endif

@yield('icerik')

@if (! empty($imzaBlogu))
    @include('pdf.partials.resmi-imza-blogu', [
        'firma' => $firma ?? null,
        'hekimDahil' => $hekimDahil ?? true,
        'tarih' => $yayinTarihi ?? now()->format('d.m.Y'),
    ])
@endif

@include('pdf.partials.resmi-altbilgi', [
    'belgeNo' => $belgeNo ?? 'MEHSE-DOC',
    'revizyon' => $revizyon ?? '00',
    'firma' => $firma ?? null,
    'dayanak' => $dayanak ?? '6331 Sayılı İş Sağlığı ve Güvenliği Kanunu ve ilgili alt yönetmelikler kapsamında düzenlenmiştir.',
])
</body>
</html>
