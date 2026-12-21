@if (filament()->auth()->check())
@php
    // Sahaya göre (kullanıcı isteği 04.10.2026): Bugün (Ziyaret Modu) · Saha Gözlem ·
    // ortada büyük kamera (Hızlı Bulgu) · Arşiv · Firmalar. Ziyaret Modu'nda seçilen
    // firma oturumda tutulur; kısayollar o firmayla açılır.
    $aktifFirmaId = session('ziyaret_firma') ?: \App\Support\KomutaFirma::oturumdaki();
    $firma = $aktifFirmaId ? ['firma' => (int) $aktifFirmaId] : [];
    $adaySekmeler = [
        ['sinif' => \App\Filament\Pages\ZiyaretModu::class, 'ad' => 'Bugün', 'url' => fn () => \App\Filament\Pages\ZiyaretModu::getUrl($firma), 'ikon' => 'heroicon-o-map-pin'],
        ['sinif' => \App\Filament\Pages\AiSahaAnalizi::class, 'ad' => 'Saha Gözlem', 'url' => fn () => \App\Filament\Pages\AiSahaAnalizi::getUrl($firma), 'ikon' => 'heroicon-o-document-magnifying-glass'],
        ['sinif' => \App\Filament\Pages\HizliSahaBulgusu::class, 'ad' => 'Bulgu', 'url' => fn () => \App\Filament\Pages\HizliSahaBulgusu::getUrl($firma), 'ikon' => 'heroicon-o-camera', 'merkez' => true],
        ['sinif' => \App\Filament\Pages\DokumanYonetimi::class, 'ad' => 'Arşiv', 'url' => fn () => \App\Filament\Pages\DokumanYonetimi::getUrl($firma), 'ikon' => 'heroicon-o-folder-open'],
        ['sinif' => \App\Filament\Resources\Firmas\FirmaResource::class, 'ad' => 'Firmalar', 'url' => fn () => \App\Filament\Resources\Firmas\FirmaResource::getUrl('index'), 'ikon' => 'heroicon-o-building-office-2'],
    ];
    $sekmeler = [];
    foreach ($adaySekmeler as $aday) {
        if ($aday['sinif']::canAccess()) {
            $sekmeler[] = [
                'ad' => $aday['ad'],
                'url' => ($aday['url'])(),
                'ikon' => $aday['ikon'],
                'merkez' => $aday['merkez'] ?? false,
            ];
        }
    }

    $simdikiYol = '/'.trim(request()->path(), '/');
@endphp

@if ($sekmeler !== [])
<nav class="fi-mobil-alt-nav">
    @foreach ($sekmeler as $s)
        @php
            $sekmeYolu = '/'.trim((string) parse_url($s['url'], PHP_URL_PATH), '/');
            $aktif = $simdikiYol === $sekmeYolu;
        @endphp

        <a href="{{ $s['url'] }}" class="fi-mobil-alt-nav-item @if ($aktif) fi-active @endif @if ($s['merkez'] ?? false) fi-mobil-alt-nav-merkez @endif">
            <span class="fi-mobil-alt-nav-icon-ctn">
                <x-filament::icon :icon="$s['ikon']" class="fi-mobil-alt-nav-icon" />
            </span>
            <span class="fi-mobil-alt-nav-label">{{ $s['ad'] }}</span>
        </a>
    @endforeach
</nav>
@endif
@endif
