<?php

namespace App\Providers\Filament;

use App\Filament\Auth\KayitOl;
use App\Filament\Auth\OsgbBasvuru;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Enums\ThemeMode;
use Filament\FontProviders\GoogleFontProvider;
use App\Http\Middleware\CheckTrialPeriod;
use App\Http\Middleware\RoleMiddleware;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\MenuItem;
use Filament\Navigation\NavigationGroup;
use App\Filament\Pages\AnaSayfa;
use App\Filament\Pages\Ayarlar;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    /**
     * Tasarım sistemi (2026-09-14): kullanıcının verdiği birebir token seti
     * (lacivert sidebar/topbar, #2563EB birincil aksiyon, vb.) uygulandı —
     * önceki mor/amber-lacivert grup renklendirmesi (Md.1-10) bu tam
     * değişimle KALDIRILDI. Detaylar resources/css/filament/admin/theme.css'te.
     *
     * Sidebar artık ikon-şeridine daralmadığı (sabit genişlik, 240px) için Filament
     * grup İKONU ile madde ikonlarının aynı anda kullanılmasına izin vermiyor
     * ("Either the group or its items can have icons, but not both") — madde
     * bazlı ikonlar (her Resource/Page kendi navigationIcon'unu tanımlıyor)
     * daha faydalı olduğundan grup ikonları kaldırıldı, yalnız sıralama kaldı.
     */
    /**
     * Menü sadeleştirmesi (11.10.2026): 13 grup / 75 madde → 10 grup / ~45 madde.
     * Aynı işi yapan sayfalar App\Support\SayfaAileleri'nde gruplanır; menüde
     * yalnız ailenin ana sayfası durur, diğerleri sekme şeridinden açılır.
     */
    /**
     * 6331 İSG İş Akışı — 5 Ana Grup + Sabit Üst Özet + Sistem (08.12.2026).
     * Eski grup adları yalnızca gizli alt sayfalar için geriye dönük uyumluluk amacıyla tutulur;
     * Filament boş grupları otomatik gizler.
     */
    private const NavGrupSirasi = [
        '1. Firma ve Yasal Kimlik',
        '2. Plan ve Dokümanlar',
        '3. Saha Denetim ve DÖF',
        '4. Eğitim ve Sağlık',
        '5. Tebliğ ve Raporlama',
        'Sistem',
        // Eski grup adları (yalnızca gizli alt sayfalar — menüde görünmez)
        'Günlük Saha İşi',
        'Merkezler',
        'Firmalar & Çalışanlar',
        'Hesap & Yönetim',
        'Genel',
        'Risk & Tehlike Yönetimi',
        'Acil Durum & Yangın',
        'Eğitimler',
        'Sağlık & Olaylar',
        'Belgeler & Yazışmalar',
        'Saha Dışı Kayıtlar',
        'Planlama & Arşiv',
        'Ayarlar ve Kütüphaneler',
    ];

    /** Varsayılan kapalı başlayan gruplar — aktif sayfanın grubu otomatik açılır. */
    private const KapaliGruplar = [
        '2. Plan ve Dokümanlar',
        '4. Eğitim ve Sağlık',
        'Sistem',
        'Ayarlar ve Kütüphaneler',
    ];

    /**
     * @return array<NavigationGroup>
     */
    private function navGruplari(): array
    {
        return array_map(
            // collapsed(false) grubu daraltılamaz yapıyordu; collapsible() sonda — akordeon menü için tüm
            // gruplar açılır/kapanır (menu-arama.blade.php: tek grup açık).
            fn (string $etiket): NavigationGroup => NavigationGroup::make($etiket)
                ->collapsed(in_array($etiket, self::KapaliGruplar, true))
                ->collapsible(),
            self::NavGrupSirasi,
        );
    }

    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            // Üst barda arama kutusu: Ctrl+K (Mac'te ⌘K) ile açılır, kutuda ipucu görünür.
            // 11.12.2026: üst arama sayfa adlarını da bulur ("Sayfalar" grubu, eş anlamlılarla).
            ->globalSearch(\App\Support\SayfaAramaSaglayicisi::class)
            ->globalSearchKeyBindings(['ctrl+k', 'command+k'])
            ->globalSearchFieldKeyBindingSuffix()
            ->databaseNotifications()
            ->databaseNotificationsPolling(null)
            ->login(\App\Filament\Auth\Login::class)
            // Şifremi unuttum (29.10.2026): e-posta ile sıfırlama bağlantısı. Canlıda .env'de SMTP (MAIL_*) şart.
            ->passwordReset()
            ->registration(KayitOl::class)
            ->profile(isSimple: false)
            // Ayarlar kenar çubuğunun en altındaki gruptaydı; telefonda bulmak zordu.
            // Avatar menüsünden de tek dokunuşla açılır.
            ->userMenuItems([
                'ayarlar' => MenuItem::make()
                    ->label('Ayarlar')
                    ->url(fn (): string => Ayarlar::getUrl())
                    ->icon('heroicon-o-cog-6-tooth')
                    ->visible(fn (): bool => ! (bool) auth()->user()?->hekimMi()),
                // Tanıtım turu (11.12.2026, site denetimi 22.11 madde 18) — App\Livewire\TanitimTuru.
                'geri-bildirim' => MenuItem::make()
                    ->label('Görüş / Hata bildir')
                    ->url(fn (): string => request()->fullUrlWithQuery(['geri_bildirim' => 1]))
                    ->icon('heroicon-o-chat-bubble-left-ellipsis'),
                'tanitim' => MenuItem::make()
                    ->label('Tanıtım turu')
                    ->url(fn (): string => request()->fullUrlWithQuery(['tanitim' => 1]))
                    ->icon('heroicon-o-academic-cap'),
            ])
            // İki adımlı doğrulama (Google/Microsoft Authenticator) — isteğe bağlı;
            // kurulum Profil sayfasında, durum Güvenlik sayfasında.
            ->multiFactorAuthentication([
                AppAuthentication::make()->brandName('mehse İSG')->recoverable(),
            ])
            ->brandName('mehse İSG')
            // Baş harfli avatar marka renginde, yerelde üretilir (ui-avatars.com yerine).
            ->defaultAvatarProvider(\App\Support\MarkaAvatarSaglayici::class)
            // MEHSE logosu (sidebar/topbar başlığı, giriş ekranı) — koyu/açık zemin sürümü CSS'le seçilir.
            ->brandLogo(fn () => view('filament.components.marka'))
            ->brandLogoHeight('2.4rem')
            ->favicon(asset('images/marka/favicon-32.png'))
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->defaultThemeMode(ThemeMode::Light)
            // [UI4] Kontrollü karanlık mod etkin: varsayılan Açık Mod (ThemeMode::Light) korunur;
            // karanlik-mod.css tüm yüzey ve eski satır içi renkleri koyu temaya uyarlar.
            ->darkMode(true)
            // 240px → 260px (08.12.2026): 5 ana 6331 grup başlığı ve sayı rozetleri tek satırda temiz sığsın.
            ->sidebarWidth('260px')
            ->colors([
                'primary' => Color::hex('#334155'),
                'accent' => Color::hex('#EA580C'),
                'warning' => Color::hex('#D97706'),
                'danger' => Color::hex('#DC2626'),
                'success' => Color::hex('#059669'),
            ])
            // Modern Kurumsal İSG Tasarım Sistemi: ana font Inter, kod/veri/NACE/belge no — JetBrains Mono.
            ->font('Inter', provider: GoogleFontProvider::class)
            ->monoFont('JetBrains Mono', provider: GoogleFontProvider::class)
            // Topbar üzerinde her zaman görünür kurumsal breadcrumb (sayfa yolu).
            ->renderHook(
                PanelsRenderHook::GLOBAL_SEARCH_BEFORE,
                fn () => view('filament.components.topbar-breadcrumb'),
            )
            // <head> başı: koyu mod geçişi + görsel tema/yoğunluk/yazı boyutu (hesaba
            // kayıtlı ayarlar ilk boyamadan önce <html data-mehse-*> olarak basılır) +
            // tema fontları. Bkz. resources/views/filament/components/head-ayarlar.blade.php
            ->renderHook(
                PanelsRenderHook::HEAD_START,
                fn () => view('filament.components.head-ayarlar'),
            )
            // PWA: manifest + ikonlar + service worker (public/sw.js); telefonda "Yükle" bandı.
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                fn () => view('filament.components.pwa-head'),
            )
            ->renderHook(
                PanelsRenderHook::BODY_END,
                fn () => view('filament.components.pwa-yukle'),
            )
            // Hızlı Firma Değiştirici (Alt+F — 40+ firma arasında anında geçiş).
            ->renderHook(
                PanelsRenderHook::BODY_END,
                fn () => view('filament.components.hizli-firma-secici'),
            )
            // [UX3] Uzun formlarda kaydedilmemiş değişiklik koruması.
            ->renderHook(
                PanelsRenderHook::BODY_END,
                fn () => view('filament.components.kaydedilmemis-uyari'),
            )
            ->renderHook(
                PanelsRenderHook::USER_MENU_BEFORE,
                fn () => new \Illuminate\Support\HtmlString('<button type="button" class="mehse-firma-gecis" onclick="window.dispatchEvent(new CustomEvent(\'mehse-firma-secici-ac\'))" title="Hızlı Firma Değiştir (Alt+F)" aria-label="Hızlı firma değiştir"><span aria-hidden="true">🏢</span> <span class="hidden sm:inline">Firma Geçiş</span> <kbd class="hidden sm:inline">Alt+F</kbd></button>'),
            )
            // "Gemini'de elle yap" penceresi — yapay zekâ isteği başarısız olunca açılır (GeminiElleMod, 12.11.2026).
            ->renderHook(
                PanelsRenderHook::BODY_END,
                fn () => \Illuminate\Support\Facades\Blade::render('@livewire(\App\Livewire\GeminiEllePencere::class)'),
            )
            // Tanıtım turu: turu görmemiş kullanıcıda ilk açılışta başlar (11.12.2026).
            ->renderHook(
                PanelsRenderHook::BODY_END,
                fn () => \Illuminate\Support\Facades\Blade::render('@livewire(\App\Livewire\TanitimTuru::class)'),
            )
            // Görüş / Hata bildir penceresi (11.12.2026) — düğme üst çubukta, kayıtlar GeriBildirimResource'ta.
            ->renderHook(
                PanelsRenderHook::BODY_END,
                fn () => \Illuminate\Support\Facades\Blade::render('@livewire(\App\Livewire\GeriBildirimPenceresi::class)'),
            )
            ->renderHook(
                PanelsRenderHook::USER_MENU_BEFORE,
                fn () => view('filament.components.geri-bildirim-dugmesi'),
            )
            // Hızlı Notlarım çekmecesi (topbar, bildirim zilinin solunda).
            ->renderHook(
                PanelsRenderHook::USER_MENU_BEFORE,
                fn () => view('filament.components.notlarim-cekmece'),
            )
            // Bildirim zili (Bildirim Merkezi okunmamış sayısı) — tema seçicinin solunda.
            ->renderHook(
                PanelsRenderHook::USER_MENU_BEFORE,
                fn () => view('filament.components.bildirim-zili'),
            )
            // Görsel tema seçici — topbar'da kullanıcı avatarının solunda.
            ->renderHook(
                PanelsRenderHook::USER_MENU_BEFORE,
                fn () => view('filament.components.tema-secici'),
            )
            // Mobil alt navigasyon çubuğu (tasarım sistemi 2026-09-14) — yalnız
            // küçük ekranda görünür (bkz. theme.css .fi-mobil-alt-nav); 5 sekme
            // kullanıcıyla birlikte seçildi: Kontrol Merkezi, Firmalar, Risk
            // Değerlendirme, Saha Denetimi, Tespit & Öneri Defteri.
            ->renderHook(
                PanelsRenderHook::BODY_END,
                fn () => view('filament.components.mobil-alt-nav'),
            )
            // Sağ alt sabit yüzen İSG Mevzuat Asistanı (6331 & yönetmelikler).
            ->renderHook(
                PanelsRenderHook::BODY_END,
                fn () => view('filament.components.yuzen-isg-asistan'),
            )
            // Giriş / kayıt / şifre ekranları: sol tanıtım paneli (yalnız misafir) +
            // giriş kartının altında kayıt seçeneği. Stiller: tasarim.css "Giriş ekranı".
            ->renderHook(
                PanelsRenderHook::SIMPLE_LAYOUT_START,
                fn () => view('filament.components.giris-tanitim'),
            )
            ->renderHook(
                PanelsRenderHook::AUTH_LOGIN_FORM_AFTER,
                fn () => view('filament.components.giris-kayit-secenekleri'),
            )
            // Kayıt/başvuru formlarındaki "Sözleşmeyi görüntüle" / "KVKK" modalları
            // (yalnız metin dosyası varsa — App\Support\YasalMetinler).
            ->renderHook(
                PanelsRenderHook::SIMPLE_PAGE_END,
                fn () => view('filament.components.yasal-modallar'),
            )
            // Herkese açık OSGB başvuru formu (hesap açmaz, sahip onayı bekler).
            ->routes(fn () => Route::get('osgb-basvuru', OsgbBasvuru::class)->name('osgb-basvuru'))
            // Sidebar altı: oturumdaki uzman + Ayarlar kısayolu.
            ->renderHook(
                PanelsRenderHook::SIDEBAR_FOOTER,
                fn () => view('filament.components.sidebar-alt'),
            )
            // Sol menü üstü: "Menüde ara…" (gizlenen sekme sayfalarını da bulur).
            ->renderHook(
                PanelsRenderHook::SIDEBAR_NAV_START,
                fn () => view('filament.components.menu-arama'),
            )
            // Aile sayfalarının üstünde ortak sekme şeridi — App\Support\SayfaAileleri.
            ->renderHook(
                PanelsRenderHook::PAGE_START,
                fn (array $scopes) => view('filament.components.sayfa-sekmeleri', ['scopes' => $scopes]),
            )
            // Tarayıcı A4 yazdırma (Ctrl+P): yalnızca baskıda (.print-only) 3 sütunlu antet ve 3 sütunlu imza bloğu.
            ->renderHook(
                PanelsRenderHook::PAGE_START,
                fn () => view('filament.components.print-antet'),
            )
            ->renderHook(
                PanelsRenderHook::PAGE_END,
                fn () => view('filament.components.print-imza'),
            )
            // Ana modüllerin sağ üstünde "❓ Nasıl Kullanılır?" 3 adımlı görsel rehber — App\Support\SayfaRehberi.
            ->renderHook(
                PanelsRenderHook::PAGE_HEADER_ACTIONS_AFTER,
                fn (array $scopes) => view('filament.components.nasil-kullanilir', ['scopes' => $scopes]),
            )
            // İSG dosyası klasör yapısına göre (isgpratik "İSG Klasöründe Olması Gerekenler")
            ->navigationGroups($this->navGruplari())
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                AnaSayfa::class,
            ])
            // Filament'in AccountWidget'ı yerine HosGeldinWidget (karşılama bandı) kullanılıyor.
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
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
                // İşveren/Çalışan oturumu açıkken /admin/* URL'sine doğrudan erişilirse 302 değil 403 Forbidden döner.
                RoleMiddleware::class.':admin,uzman,isyeri_hekimi',
            ])
            ->authMiddleware([
                Authenticate::class,
                // Deneme / abonelik süresi dolunca "Süreniz doldu" ekranına yönlendirir.
                CheckTrialPeriod::class,
            ])
            // Süre dolunca açık kalan ekranlar (CheckTrialPeriod::MUAF_ROTALAR).
            ->authenticatedRoutes(function () {
                $veri = fn () => ['user' => auth()->user(), 'waNo' => '905064754855'];
                Route::get('deneme-bitti', fn () => view('admin.deneme_bitti', $veri()))->name('deneme-bitti');
                Route::get('paketler', fn () => view('admin.paketler', $veri()))->name('paketler');
                // Onaylı Hizmet ve Kullanım Sözleşmesi PDF'i (Fatura & Profil + Güvenlik'teki sözleşme penceresi).
                Route::get('sozlesme/pdf-indir', fn () => \App\Support\SozlesmePdf::indir(auth()->user()))->name('sozlesme.pdf');
            })
            // Bitişe ≤ 7 gün kalınca en üstte sarı uyarı bandı.
            ->renderHook(
                PanelsRenderHook::BODY_START,
                fn () => view('admin.partials.trial_warning'),
            );
    }
}
