<?php

namespace App\Providers\Filament;

use App\Filament\Isyeri\Auth\IsyeriLogin;
use App\Filament\Isyeri\Pages\IsyeriSifreDegistir;
use App\Http\Middleware\IsyeriSifreZorunluMiddleware;
use App\Http\Middleware\RoleMiddleware;
use Filament\Enums\ThemeMode;
use Filament\FontProviders\GoogleFontProvider;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\MenuItem;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\HtmlString;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * İşyeri (işveren) paneli — firmaya tanımlanan kalıcı e-posta + şifre ile
 * (IsyeriHesabi, `isyeri` guard) girilir; yalnız o firmanın evrakları
 * görüntülenir/indirilir, personel eklenir / çıkışı işlenir ve çalışanlar online
 * eğitime eklenir (13.11.2026). Tema dosyası portal ile ortak (ayrı
 * Vite girdisi gerekmesin diye); sayfa stilleri satır içi.
 */
class IsyeriPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('isyeri')
            ->path('isyeri')
            ->authGuard('isyeri')
            ->databaseNotifications()
            ->databaseNotificationsPolling(null)
            ->login(IsyeriLogin::class)
            ->userMenuItems([
                'sifre' => MenuItem::make()
                    ->label('Şifre Değiştir')
                    ->url(fn (): string => IsyeriSifreDegistir::getUrl())
                    ->icon('heroicon-o-lock-closed'),
            ])
            ->renderHook(
                PanelsRenderHook::AUTH_LOGIN_FORM_AFTER,
                fn (): HtmlString => new HtmlString('<div style="margin-top:.85rem;text-align:center;font-size:.82rem"><a href="'.e(route('isyeri.sifre.unuttum')).'" style="color:#1D4ED8;font-weight:600;text-decoration:none">Şifremi unuttum / İlk şifremi belirle →</a></div>'),
            )
            ->brandName('mehse')
            ->viteTheme('resources/css/filament/isyeri/theme.css')
            ->defaultThemeMode(ThemeMode::Light)
            // Karanlık mod kapalı (08.11.2026): sayfalardaki elle yazılmış renkler karanlık temaya uymuyordu.
            ->darkMode(false)
            // İşveren paneli: aynı 6331 grup hiyerarşisiyle daraltılabilir yan menü (mobilde off-canvas hamburger).
            // İşverenin yetkili olmadığı boş grup başlıkları Filament tarafından otomatik gizlenir.
            ->sidebarWidth('250px')
            ->navigationGroups([
                NavigationGroup::make('1. Firma ve Yasal Kimlik')->collapsible(),
                NavigationGroup::make('2. Plan ve Dokümanlar')->collapsible(),
                NavigationGroup::make('3. Saha Denetim ve DÖF')->collapsible(),
                NavigationGroup::make('4. Eğitim ve Sağlık')->collapsible(),
                NavigationGroup::make('5. Tebliğ ve Raporlama')->collapsible(),
            ])
            // Hibrit kurumsal tema (Tema 1 lacivert + Tema 3 arduvaz & İSG turuncusu).
            ->colors([
                'primary' => Color::hex('#334155'),
                'accent' => Color::hex('#EA580C'),
                'warning' => Color::hex('#D97706'),
                'danger' => Color::hex('#DC2626'),
                'success' => Color::hex('#059669'),
            ])
            ->font('Inter', provider: GoogleFontProvider::class)
            ->renderHook(
                PanelsRenderHook::HEAD_START,
                fn (): HtmlString => new HtmlString('<script>document.documentElement.dataset.mehseTema="pano"</script>'),
            )
            ->renderHook(
                PanelsRenderHook::TOPBAR_LOGO_AFTER,
                fn (): HtmlString => new HtmlString('<span class="portal-brand-tag">İşyeri Girişi</span>'),
            )
            ->renderHook(
                PanelsRenderHook::SIMPLE_LAYOUT_START,
                fn () => view('filament.components.portal-giris-tanitim', [
                    'vurgu' => 'pano',
                    'etiket' => 'İşyeri Girişi',
                    'baslik' => 'Çalışanlarınızın eğitim, muayene ve belge durumunu tek ekrandan izleyin.',
                    'metin' => 'İş güvenliği uzmanınızın hazırladığı evrakları istediğiniz an görüntüleyin ve indirin.',
                    'maddeler' => [
                        'Risk değerlendirmesi, acil durum planı ve kurul belgeleri bir arada',
                        'Personelinizi ekleyin, işten çıkışları işleyin',
                        'Çalışanlarınızı online İSG eğitimine ekleyin, ilerlemeyi izleyin',
                        'Her evrak tek tıkla PDF olarak indirilir',
                    ],
                ]),
            )
            ->discoverPages(in: app_path('Filament/Isyeri/Pages'), for: 'App\Filament\Isyeri\Pages')
            ->pages([])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
                // Yalnızca İşveren (isyeri guard) oturumu erişebilir; uzman/admin doğrudan erişimde 403 alır.
                RoleMiddleware::class.':isveren',
            ])
            ->authMiddleware([
                Authenticate::class,
                IsyeriSifreZorunluMiddleware::class,
            ]);
    }
}
