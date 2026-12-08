{{--
    Tarayıcıdan doğrudan A4 yazdırma (Ctrl+P) için yalnızca baskıda (.print-only)
    görünen 3 sütunlu Resmi Kurumsal Antet. Geniş tablo sayfalarında .print-landscape
    sınıfını ekleyerek A4 Yatay (Landscape) yazdırmayı otomatik tetikler.
--}}
@php
    $route = request()->route();
    $ctrl = is_string($route?->getControllerClass()) ? $route->getControllerClass() : null;
    $aktifFirmaId = request()->integer('firma') ?: \App\Support\KomutaFirma::oturumdaki();
    $baskiFirma = $aktifFirmaId ? \App\Models\Firma::query()->with(['igu', 'isyeriHekimi'])->find($aktifFirmaId) : null;

    $baslik = 'İŞ SAĞLIĞI VE GÜVENLİĞİ RAPORU';
    $kod = 'MEHSE-RPR';
    $yataySayfalar = [
        \App\Filament\Pages\RiskSihirbazi::class,
        \App\Filament\Pages\KontrolMerkezi::class,
        \App\Filament\Pages\PeriyodikKontrol::class,
        \App\Filament\Pages\FirmaEkipmanlari::class,
        \App\Filament\Pages\YillikPlan\YillikCalismaPlani::class,
        \App\Filament\Pages\YillikPlan\YillikEgitimPlani::class,
        \App\Filament\Pages\YillikPlan\YillikDegerlendirmeRaporu::class,
    ];
    $yatayMi = $ctrl && in_array($ctrl, $yataySayfalar, true);

    if ($ctrl && class_exists($ctrl)) {
        if (is_subclass_of($ctrl, \Filament\Pages\Page::class) && method_exists($ctrl, 'getNavigationLabel')) {
            $baslik = \App\Support\TurkceMetin::buyuk((string) $ctrl::getNavigationLabel()).' RAPORU';
            $kod = 'MEHSE-'.strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', class_basename($ctrl)), 0, 6)).'-'.now()->format('Y');
        } elseif (is_subclass_of($ctrl, \Filament\Resources\Pages\Page::class)) {
            $res = $ctrl::getResource();
            $baslik = \App\Support\TurkceMetin::buyuk((string) $res::getPluralModelLabel()).' LİSTESİ';
            $kod = 'MEHSE-'.strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', class_basename($res)), 0, 6)).'-'.now()->format('Y');
        }
    }
@endphp

<div class="print-only @if ($yatayMi) print-landscape @endif" aria-hidden="true">
    @include('pdf.partials.kurumsal-antet', [
        'firma' => $baskiFirma,
        'belgeBaslik' => $baslik,
        'belgeAltBaslik' => $baskiFirma?->unvan,
        'belgeNo' => $kod,
        'revizyon' => '00',
        'yayinTarihi' => now()->format('d.m.Y'),
    ])
</div>
@if ($yatayMi)
    <script>
        (function () {
            var m = document.querySelector('.fi-main');
            if (m) m.classList.add('print-landscape');
        })();
    </script>
@endif
