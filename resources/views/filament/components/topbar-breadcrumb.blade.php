@php
    $route = request()->route();
    $controllerClass = is_string($route?->getControllerClass()) ? $route->getControllerClass() : null;
    $anaSayfaUrl = \App\Filament\Pages\AnaSayfa::getUrl();
    $anaSayfaMi = $controllerClass === \App\Filament\Pages\AnaSayfa::class;

    $grup = null;
    $aktifBaslik = 'Yönetim Özeti';
    $ustBaslik = null;
    $ustUrl = null;

    if (! $anaSayfaMi && $controllerClass && class_exists($controllerClass)) {
        if (is_subclass_of($controllerClass, \Filament\Resources\Pages\Page::class)) {
            $resource = $controllerClass::getResource();
            $grup = method_exists($resource, 'getNavigationGroup') ? $resource::getNavigationGroup() : null;
            $resBaslik = method_exists($resource, 'getPluralModelLabel') ? \Illuminate\Support\Str::title((string) $resource::getPluralModelLabel()) : null;

            if (is_subclass_of($controllerClass, \Filament\Resources\Pages\ListRecords::class)) {
                $aktifBaslik = $resBaslik ?: 'Liste';
            } else {
                $ustBaslik = $resBaslik;
                $ustUrl = $resource::hasPage('index') ? $resource::getUrl('index') : null;
                $aktifBaslik = is_subclass_of($controllerClass, \Filament\Resources\Pages\CreateRecord::class)
                    ? 'Yeni Kayıt'
                    : (is_subclass_of($controllerClass, \Filament\Resources\Pages\EditRecord::class) ? 'Düzenle' : 'Detay');
            }
        } elseif (is_subclass_of($controllerClass, \Filament\Pages\Page::class)) {
            $grup = method_exists($controllerClass, 'getNavigationGroup') ? $controllerClass::getNavigationGroup() : null;
            $label = method_exists($controllerClass, 'getNavigationLabel') ? $controllerClass::getNavigationLabel() : null;
            $aktifBaslik = $label ?: class_basename($controllerClass);

            $kendiMenudeMi = method_exists($controllerClass, 'shouldRegisterNavigation') && $controllerClass::shouldRegisterNavigation();
            if (! $kendiMenudeMi) {
                foreach (\App\Support\SayfaAileleri::aileler() as $uyeler) {
                    $anaSinif = $uyeler[0][0] ?? null;
                    foreach ($uyeler as [$sinif, $etiket]) {
                        if ($sinif === $controllerClass && $anaSinif && $anaSinif !== $controllerClass && class_exists($anaSinif)) {
                            $ustBaslik = method_exists($anaSinif, 'getNavigationLabel') ? $anaSinif::getNavigationLabel() : ($uyeler[0][1] ?? null);
                            $ustUrl = method_exists($anaSinif, 'getUrl') ? $anaSinif::getUrl() : null;
                            $aktifBaslik = $etiket ?: $aktifBaslik;
                            if (! $grup && method_exists($anaSinif, 'getNavigationGroup')) {
                                $grup = $anaSinif::getNavigationGroup();
                            }
                            break 2;
                        }
                    }
                }
            }
        }
    }

    if ($grup instanceof \UnitEnum) {
        $grup = $grup instanceof \BackedEnum ? (string) $grup->value : $grup->name;
    }
@endphp

<nav class="mehse-topbar-breadcrumb" aria-label="Sayfa yolu">
    <a href="{{ $anaSayfaUrl }}" class="mehse-bc-link">
        <x-filament::icon icon="heroicon-o-home" class="mehse-bc-home-ikon" />
        <span>Ana Sayfa</span>
    </a>

    @if ($grup)
        <span class="mehse-bc-ayrac" aria-hidden="true">/</span>
        <span class="mehse-bc-grup">{{ $grup }}</span>
    @endif

    @if ($ustBaslik && $ustUrl && $ustBaslik !== $aktifBaslik)
        <span class="mehse-bc-ayrac" aria-hidden="true">/</span>
        <a href="{{ $ustUrl }}" class="mehse-bc-link">{{ $ustBaslik }}</a>
    @endif

    <span class="mehse-bc-ayrac" aria-hidden="true">/</span>
    <span class="mehse-bc-aktif" aria-current="page">{{ $aktifBaslik }}</span>
</nav>
