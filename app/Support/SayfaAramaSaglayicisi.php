<?php

namespace App\Support;

use Filament\Facades\Filament;
use Filament\GlobalSearch\GlobalSearchResult;
use Filament\GlobalSearch\GlobalSearchResults;
use Filament\GlobalSearch\Providers\DefaultGlobalSearchProvider;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Resources\Resource;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Üst arama (Ctrl+K) — site denetimi 22.11 madde 7 (11.12.2026): Filament'in varsayılan araması yalnız kayıtları
 * (firma, çalışan, risk…) bulur. Bu sağlayıcı önce "Sayfalar" grubunu ekler: sol menü maddeleri + menüden gizlenip
 * sekme şeridine taşınan sayfalar (SayfaAileleri). Eşleşme menü aramasıyla aynı: Türkçe harf sadeleştirme + eş anlamlılar.
 */
class SayfaAramaSaglayicisi extends DefaultGlobalSearchProvider
{
    /** resources/views/filament/components/menu-arama.blade.php içindeki eş anlamlılarla aynı tutulur. */
    public const ESANLAM = [
        'msds' => ['kimyasal', 'gbf'], 'gbf' => ['kimyasal'], 'sds' => ['kimyasal'],
        'kkd' => ['koruyucu', 'zimmet'], 'zimmet' => ['kkd'],
        'kaza' => ['olay', 'kaza'], 'olay' => ['kaza'],
        'tatbikat' => ['acil'], 'yangin' => ['acil', 'yangin'], 'adep' => ['acil'], 'ydr' => ['acil'],
        'risk' => ['tehlike', 'risk'], 'dof' => ['bulgu', 'dof'], 'bulgu' => ['dof'],
        'egitim' => ['egitim', 'sertifika'], 'sertifika' => ['egitim'],
        'kurul' => ['kurul', 'toplanti'], 'atama' => ['atama', 'gorevlendirme'],
        'muayene' => ['saglik', 'muayene'], 'hekim' => ['saglik'],
        'periyodik' => ['kontrol', 'olcum'], 'olcum' => ['periyodik', 'ortam'],
        'ek2' => ['ek-2', 'ek 2', 'sinav', 'egitim'],
    ];

    private const EN_COK = 12;

    public function getResults(string $query): ?GlobalSearchResults
    {
        $kayitlar = parent::getResults($query);
        $sayfalar = static::sayfaSonuclari($query);

        if ($sayfalar === []) {
            return $kayitlar;
        }

        $sonuc = GlobalSearchResults::make()->category('Sayfalar', $sayfalar);
        foreach ($kayitlar?->getCategories() ?? [] as $ad => $liste) {
            $sonuc->category($ad, $liste);
        }

        return $sonuc;
    }

    /** @return array<GlobalSearchResult> */
    public static function sayfaSonuclari(string $query): array
    {
        $q = static::sade($query);
        if (mb_strlen($q) < 2) {
            return [];
        }

        return static::sayfalar()
            ->filter(fn (array $s) => static::eslesir($s['etiket'].' '.$s['ust'], $q))
            // Adı aramayla başlayanlar öne.
            ->sortBy(fn (array $s) => str_starts_with(static::sade($s['etiket']), $q) ? 0 : 1)
            ->take(self::EN_COK)
            ->map(fn (array $s) => new GlobalSearchResult($s['etiket'], $s['url'], $s['ust'] ? ['Bölüm' => $s['ust']] : []))
            ->values()
            ->all();
    }

    /** @return Collection<int, array{etiket: string, ust: string, url: string}> */
    public static function sayfalar(): Collection
    {
        $menu = collect(Filament::getNavigation())->flatMap(function ($oge) {
            if ($oge instanceof NavigationGroup) {
                $grup = (string) $oge->getLabel();

                return collect($oge->getItems())->flatMap(fn (NavigationItem $i) => collect([$i])->concat($i->getChildItems()))
                    ->map(fn (NavigationItem $i) => ['etiket' => (string) $i->getLabel(), 'ust' => $grup, 'url' => (string) $i->getUrl()]);
            }

            return $oge instanceof NavigationItem ? [['etiket' => (string) $oge->getLabel(), 'ust' => '', 'url' => (string) $oge->getUrl()]] : [];
        });

        $aileler = collect(SayfaAileleri::aileler())->flatMap(function (array $uyeler) {
            $ust = (string) $uyeler[0][0]::getNavigationLabel();

            return collect($uyeler)->slice(1)->map(function (array $u) use ($ust) {
                try {
                    if (! $u[0]::canAccess()) {
                        return null;
                    }

                    return ['etiket' => (string) $u[1], 'ust' => $ust, 'url' => is_subclass_of($u[0], Resource::class) ? $u[0]::getUrl('index') : $u[0]::getUrl()];
                } catch (Throwable) {
                    return null;
                }
            })->filter();
        });

        return $menu->concat($aileler)
            ->filter(fn (array $s) => filled($s['etiket']) && filled($s['url']))
            ->unique('url')
            ->values();
    }

    public static function sade(string $metin): string
    {
        return trim(strtr(mb_strtolower(strtr($metin, ['İ' => 'i', 'I' => 'ı']), 'UTF-8'), ['ı' => 'i', 'ş' => 's', 'ğ' => 'g', 'ü' => 'u', 'ö' => 'o', 'ç' => 'c']));
    }

    private static function eslesir(string $metin, string $q): bool
    {
        $m = static::sade($metin);
        if (str_contains($m, $q)) {
            return true;
        }
        foreach (self::ESANLAM[$q] ?? [] as $es) {
            if (str_contains($m, $es)) {
                return true;
            }
        }

        return false;
    }
}
