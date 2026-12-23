<?php

namespace App\Filament\Pages;

use App\Jobs\WhatsAppBildirimGonderJob;
use App\Models\PushAbonelik;
use App\Models\User;
use App\Models\WhatsAppLogu;
use App\Services\WhatsAppServisi;
use App\Support\KontrolKriterGruplari;
use App\Support\KullaniciAyarlari;
use App\Support\TelefonBildirimi;
use App\Support\WebPush;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\QueryException;
use Throwable;
use UnitEnum;

/**
 * Kullanıcı ayarları: görünüm (tema/yoğunluk/yazı boyutu), uyarı eşikleri ve
 * Kontrol Merkezi'nde takip edilecek kriterler. Hepsi users.ayarlar JSON'unda,
 * okuma/varsayılanlar App\Support\KullaniciAyarlari'da.
 */
class Ayarlar extends Page
{
    use \App\Filament\Concerns\AileAnaSayfasi;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static string|UnitEnum|null $navigationGroup = 'Sistem';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'ayarlar';

    protected static ?string $title = 'Ayarlar';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->aktif && ! $user->hekimMi();
    }

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        $ayar = KullaniciAyarlari::hepsi($this->kullanici());
        $tumKriterler = array_column(config('isg.kontrol_merkezi.kriterler', []), 'anahtar');

        $this->form->fill([
            'tema' => KullaniciAyarlari::tema($this->kullanici()),
            'yogunluk' => $ayar['yogunluk'],
            'yazi_boyutu' => $ayar['yazi_boyutu'],
            'ana_ekran' => $ayar['ana_ekran'],
            'saha_kisayollar' => array_keys(array_filter((array) $ayar['saha_kisayollar'])),
            'esikler' => $ayar['esikler'],
            'politika' => $ayar['politika'] ?? ['islak_imza_zorunlu' => false, 'merkezi_ziyaret_programi' => false],
            'kontrol_takip' => array_values(array_diff($tumKriterler, (array) $ayar['kontrol_haric'])),
            'kontrol_yalniz_takip' => KullaniciAyarlari::kontrolYalnizTakip($this->kullanici()->id),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('Görünüm')
                    ->description('Panelin görünümü. Hesabınıza kaydedilir, her cihazda aynı gelir.')
                    ->icon('heroicon-o-swatch')
                    ->columns(3)
                    ->schema([
                        ToggleButtons::make('tema')
                            ->label('Tema')
                            ->options(KullaniciAyarlari::TEMALAR)
                            ->icons([
                                'pano' => 'heroicon-o-squares-plus',
                                'klasik' => 'heroicon-o-building-office-2',
                                'material' => 'heroicon-o-squares-2x2',
                                'windows11' => 'heroicon-o-window',
                                'saha' => 'heroicon-o-wrench-screwdriver',
                                'acik_alan' => 'heroicon-o-sun',
                                'kagit' => 'heroicon-o-book-open',
                            ])
                            ->default(KullaniciAyarlari::VARSAYILAN_TEMA)
                            ->inline()
                            ->columnSpanFull(),
                        ToggleButtons::make('yogunluk')
                            ->label('Yoğunluk')
                            ->helperText('Kompakt: tablolarda ve menüde daha çok satır sığar.')
                            ->options(KullaniciAyarlari::YOGUNLUKLAR)
                            ->icons(['rahat' => 'heroicon-o-bars-3', 'kompakt' => 'heroicon-o-bars-4'])
                            ->default('rahat')
                            ->inline(),
                        ToggleButtons::make('yazi_boyutu')
                            ->label('Yazı boyutu')
                            ->options(KullaniciAyarlari::YAZI_BOYUTLARI)
                            ->default('normal')
                            ->inline(),
                    ]),

                Section::make('Telefon ana ekranı')
                    ->description('Telefonda ilk açılan ekran. Saha Ekranı, sahada sık yapılan işleri büyük kartlarla açar. İstediğiniz zaman buradan değiştirebilirsiniz.')
                    ->icon('heroicon-o-device-phone-mobile')
                    ->columns(2)
                    ->schema([
                        ToggleButtons::make('ana_ekran')
                            ->label('Açılış ekranı')
                            ->options(KullaniciAyarlari::ANA_EKRANLAR)
                            ->default('standart')
                            ->inline()
                            ->columnSpanFull(),
                        CheckboxList::make('saha_kisayollar')
                            ->label('Saha Ekranı kartları')
                            ->helperText('Seçtiğiniz kartlar Saha Ekranı\'nda görünür.')
                            ->options(array_map(fn (array $k) => $k[0], KullaniciAyarlari::SAHA_KISAYOLLARI))
                            ->columns(2)
                            ->bulkToggleable()
                            ->columnSpanFull(),
                    ]),

                Section::make('Telefon bildirimleri')
                    ->description('Vadesi yaklaşan ve geçen işler (kritik + uyarı) her sabah 08:30\'da bu telefona tek özet olarak gelir. Her cihazda ayrı açılır.')
                    ->icon('heroicon-o-device-phone-mobile')
                    ->schema([
                        View::make('filament.components.telefon-bildirimi-ayar')
                            ->viewData(fn (): array => [
                                'anahtar' => static::pushAnahtari(),
                                'cihazlar' => static::pushCihazlari(),
                            ]),
                    ]),

                Section::make('WhatsApp Bildirim & Test')
                    ->description('Meta WhatsApp Business Cloud API bağlantı durumu (.env üzerinden okunur, anahtarlar ekranda gösterilmez) ve son gönderim günlükleri.')
                    ->icon('heroicon-o-chat-bubble-left-ellipsis')
                    ->schema([
                        View::make('filament.components.whatsapp-bildirim-ayar')
                            ->viewData(fn (): array => [
                                'ozet' => WhatsAppServisi::yapilandirmaOzeti(),
                                'loglar' => $this->whatsappSonLoglari(),
                                'testYetkili' => $this->whatsappTestYetkiliMi(),
                            ]),
                    ]),

                Section::make('Uyarı eşikleri')
                    ->description('Süresi dolmak üzere olan kayıtlar kaç gün kala "yaklaşıyor" olarak işaretlensin. 1–365 gün.')
                    ->icon('heroicon-o-bell-alert')
                    ->schema([
                        Grid::make(['default' => 1, 'md' => 2, 'xl' => 3])
                            ->schema(array_map(
                                fn (string $anahtar, array $tanim): TextInput => TextInput::make("esikler.{$anahtar}")
                                    ->label($tanim[0])
                                    ->helperText($tanim[1])
                                    ->numeric()
                                    ->integer()
                                    ->minValue(1)
                                    ->maxValue(365)
                                    ->suffix('gün')
                                    ->required(),
                                array_keys(KullaniciAyarlari::ESIKLER),
                                KullaniciAyarlari::ESIKLER,
                            )),
                    ]),

                Section::make('OSGB Yönetim Politikaları')
                    ->description('Ekip ve belge disiplini için kurumsal kilitler.')
                    ->icon('heroicon-o-shield-check')
                    ->columns(2)
                    ->schema([
                        Toggle::make('politika.islak_imza_zorunlu')
                            ->label('Islak / Canlı imza taraması zorunlu')
                            ->helperText('Açıkken Risk Değerlendirmesi ve resmi belgelerde ıslak/canlı imza hatırlatma kilidi gösterilir.'),
                        Toggle::make('politika.merkezi_ziyaret_programi')
                            ->label('Ziyaret programını merkezi olarak yönet')
                            ->helperText('Açıkken yönetici dışındaki uzmanlar ziyaret planından satır ekleyip silemez; plan merkezden yönetilir.'),
                    ]),

                Section::make('Kontrol Merkezi kriterleri')
                    ->headerActions(static::kriterHizliSecimleri())
                    ->description('İşaretli kriterler Kontrol Merkezi, Firma Takip ve Excel panosunda sayılır. Takip etmediğiniz kriterlerin işaretini kaldırın; tamamlanma yüzdeleri buna göre hesaplanır.')
                    ->icon('heroicon-o-clipboard-document-check')
                    ->collapsible()
                    ->schema([
                        CheckboxList::make('kontrol_takip')
                            ->hiddenLabel()
                            ->options(fn (): array => collect(KontrolKriterGruplari::sirali())
                                ->mapWithKeys(fn (array $k): array => [$k['anahtar'] => $k['ad']])
                                ->all())
                            ->descriptions(fn (): array => collect(KontrolKriterGruplari::sirali())
                                ->mapWithKeys(fn (array $k): array => [$k['anahtar'] => KontrolKriterGruplari::grup($k['anahtar'])])
                                ->all())
                            ->columns(['default' => 1, 'md' => 2, 'xl' => 3])
                            ->searchable()
                            ->bulkToggleable()
                            ->minItems(1)
                            ->validationMessages(['min' => 'En az bir kriter takip edilmeli.']),
                        CheckboxList::make('kontrol_yalniz_takip')
                            ->label('Yalnız takip — eksik sayılmasın')
                            ->helperText('Her işyerinde olması gerekmeyen kayıtlar (ör. iş kazası, meslek hastalığı, iş izni). İşaretli kriter kayıt yoksa "eksik" değil "takip" görünür ve uyum yüzdesine girmez.')
                            ->options(fn (): array => collect(config('isg.kontrol_merkezi.kriterler', []))
                                ->mapWithKeys(fn (array $k): array => [$k['anahtar'] => $k['ad']])
                                ->all())
                            ->columns(['default' => 1, 'md' => 2, 'xl' => 3])
                            ->searchable()
                            ->bulkToggleable(),
                    ]),
            ]);
    }

    /**
     * Kriter listesi için hızlı seçim düğmeleri: tümü, yalnız yasal olanlar ve 4 kategoriden biri
     * (kategori düğmesi yalnız o kategoriyi işaretler).
     *
     * @return array<int, Action>
     */
    private static function kriterHizliSecimleri(): array
    {
        $dugme = fn (string $ad, string $etiket, \Closure $secim, string $renk = 'gray'): Action => Action::make($ad)
            ->label($etiket)
            ->size('xs')
            ->color($renk)
            ->action(fn (Set $set) => $set('kontrol_takip', $secim()));

        return [
            $dugme('kriterTumu', 'Tümünü Seç', fn () => KontrolKriterGruplari::tumAnahtarlar(), 'primary'),
            $dugme('kriterYasal', 'Yalnızca Yasal Olanları Seç', fn () => KontrolKriterGruplari::yasalAnahtarlar(), 'success'),
            ...array_map(
                fn (string $grup) => $dugme('kriterGrup'.md5($grup), $grup, fn () => KontrolKriterGruplari::grubunAnahtarlari($grup)),
                KontrolKriterGruplari::gruplar(),
            ),
        ];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('kaydet')
                ->footer([
                    Actions::make([
                        Action::make('kaydet')
                            ->label('Ayarları Kaydet')
                            ->icon('heroicon-o-check')
                            ->submit('kaydet')
                            ->keyBindings(['mod+s']),
                    ])->sticky()->key('form-actions'),
                ]),
        ]);
    }

    public function kaydet(): void
    {
        $veri = $this->form->getState();
        $tumKriterler = array_column(config('isg.kontrol_merkezi.kriterler', []), 'anahtar');

        KullaniciAyarlari::kaydet($this->kullanici(), [
            'tema' => (filled($veri['tema'] ?? null) && array_key_exists((string) $veri['tema'], KullaniciAyarlari::TEMALAR))
                ? (string) $veri['tema']
                : KullaniciAyarlari::tema($this->kullanici()),
            'yogunluk' => filled($veri['yogunluk'] ?? null) ? (string) $veri['yogunluk'] : 'rahat',
            'yazi_boyutu' => filled($veri['yazi_boyutu'] ?? null) ? (string) $veri['yazi_boyutu'] : 'normal',
            'ana_ekran' => filled($veri['ana_ekran'] ?? null) ? (string) $veri['ana_ekran'] : 'standart',
            'saha_kisayollar' => array_map(
                fn (string $anahtar) => in_array($anahtar, $veri['saha_kisayollar'] ?? [], true),
                array_combine(array_keys(KullaniciAyarlari::SAHA_KISAYOLLARI), array_keys(KullaniciAyarlari::SAHA_KISAYOLLARI)),
            ),
            'esikler' => array_map('intval', $veri['esikler']),
            'politika' => [
                'islak_imza_zorunlu' => (bool) ($veri['politika']['islak_imza_zorunlu'] ?? false),
                'merkezi_ziyaret_programi' => (bool) ($veri['politika']['merkezi_ziyaret_programi'] ?? false),
            ],
            'kontrol_haric' => array_values(array_diff($tumKriterler, $veri['kontrol_takip'] ?? [])),
            'kontrol_yalniz_takip' => array_values($veri['kontrol_yalniz_takip'] ?? []),
        ]);

        Notification::make()->title('Ayarlar kaydedildi')->success()->send();

        // Görünüm ayarları <html> attribute'larıyla ilk boyamada uygulanıyor
        // (AdminPanelProvider HEAD_START) — yeni değerlerin gelmesi için yenile.
        $this->redirect(static::getUrl(), navigate: false);
    }

    /** Tarayıcının PushSubscription.toJSON() çıktısı (telefon-bildirimi-ayar.blade.php). */
    public function pushAboneOl(array $abonelik, ?string $cihaz = null): void
    {
        if (! filter_var($abonelik['endpoint'] ?? null, FILTER_VALIDATE_URL)
            || ! str_starts_with($abonelik['endpoint'], 'https://')
            || blank($abonelik['keys']['p256dh'] ?? null) || blank($abonelik['keys']['auth'] ?? null)) {
            Notification::make()->title('Bildirim aboneliği okunamadı')->danger()->send();

            return;
        }

        PushAbonelik::kaydet($this->kullanici()->id, $abonelik, $cihaz);

        Notification::make()->title('Bu cihazda bildirimler açıldı')->success()->send();
    }

    public function pushAbonelikKaldir(string $endpoint): void
    {
        PushAbonelik::where('user_id', $this->kullanici()->id)
            ->where('endpoint_hash', hash('sha256', $endpoint))
            ->delete();

        Notification::make()->title('Bu cihazda bildirimler kapatıldı')->send();
    }

    public function pushCihazSil(int $id): void
    {
        PushAbonelik::where('user_id', $this->kullanici()->id)->whereKey($id)->delete();
    }

    public function pushDene(): void
    {
        $sayi = TelefonBildirimi::deneme($this->kullanici());

        $sayi > 0
            ? Notification::make()->title("Deneme bildirimi {$sayi} cihaza gönderildi")->success()->send()
            : Notification::make()->title('Deneme bildirimi gönderilemedi')
                ->body('Kayıtlı cihaz yok ya da bildirim servisine ulaşılamadı. Bildirimleri kapatıp yeniden açmayı deneyin.')
                ->danger()->send();
    }

    /** VAPID açık anahtarı; üretilemezse (sunucuda openssl sorunu) bölüm "kullanılamıyor" der, sayfa düşmez. */
    private static function pushAnahtari(): ?string
    {
        try {
            return WebPush::acikAnahtar();
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /** @return array<int, array{id: int, cihaz: string, eklenme: string, son: ?string}> */
    private static function pushCihazlari(): array
    {
        try {
            return PushAbonelik::where('user_id', Filament::auth()->id())->latest()->get()
                ->map(fn (PushAbonelik $a): array => [
                    'id' => $a->id,
                    'cihaz' => $a->cihaz ?: 'Cihaz',
                    'eklenme' => $a->created_at?->timezone('Europe/Istanbul')->format('d.m.Y') ?? '',
                    'son' => $a->son_basari_at?->timezone('Europe/Istanbul')->format('d.m.Y H:i'),
                ])->all();
        } catch (QueryException) {
            return []; // canlıya tablo SQL'i henüz çalıştırılmadıysa Ayarlar açılmaya devam etsin
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            \Filament\Actions\Action::make('geminiAyarlari')
                ->label('✨ Yapay Zekâ (Gemini) Anahtarları')
                ->icon('heroicon-o-sparkles')
                ->color('primary')
                ->visible(fn (): bool => $this->kullanici()->sahipMi())
                ->modalHeading('✨ Yapay Zekâ (Gemini) API Anahtarları & Kota Yönetimi')
                ->modalDescription(function (): string {
                    $ozet = \App\Support\GeminiIstemci::durumOzeti();
                    $depo = \App\Support\GeminiIstemci::panelDepoOku();
                    $maskeli = collect($depo['anahtarlar'])
                        ->map(fn (string $k) => \App\Support\GeminiIstemci::anahtarMaskele($k))
                        ->implode(', ');
                    $soguma = $ozet['sogumada_modeller'] !== []
                        ? implode(', ', $ozet['sogumada_modeller'])
                        : 'Yok (tüm modeller aktif)';

                    return sprintf(
                        'Toplam aktif anahtar: %d · Paneldeki kayıtlı yedek anahtarlar: %s · Bugün API çağrısı: %d · Önbellekten kurtarılan: %d · Soğumada: %s',
                        $ozet['anahtar_sayisi'],
                        $maskeli !== '' ? $maskeli : 'Henüz eklenmedi (.env anahtarı kullanılıyor)',
                        $ozet['bugun_api_cagri'],
                        $ozet['bugun_onbellek_isabet'],
                        $soguma,
                    );
                })
                ->modalSubmitActionLabel('Anahtarları Kaydet ve Aktifleştir')
                ->fillForm(function (): array {
                    $depo = \App\Support\GeminiIstemci::panelDepoOku();

                    return [
                        'yeni_anahtarlar' => '',
                        'oncelikli' => $depo['oncelikli'],
                        'test_et' => true,
                        'mevcutlari_temizle' => false,
                    ];
                })
                ->schema([
                    \Filament\Forms\Components\Textarea::make('yeni_anahtarlar')
                        ->label('Yeni / Yedek Gemini API Anahtarı')
                        ->rows(3)
                        ->placeholder("AIzaSy... (birden fazla anahtar eklemek için her satıra bir tane yapıştırın)")
                        ->helperText('Kod veya cPanel dosyasına dokunmadan ücretli (Pay-as-you-go) ya da ücretsiz yedek Google AI Studio anahtarınızı buraya yapıştırın. Anahtarlar sunucuda şifreli saklanır.'),
                    Toggle::make('oncelikli')
                        ->label('Panelden eklenen anahtarları 1. sırada (öncelikli) kullan')
                        ->helperText('Ücretli anahtar eklediyseniz açık tutun; sistem önce bu anahtarı kullanır, kota dolarsa diğerine geçer.')
                        ->default(true),
                    Toggle::make('test_et')
                        ->label('Kaydetmeden önce yeni anahtarı Google API ile canlı test et')
                        ->default(true),
                    Toggle::make('mevcutlari_temizle')
                        ->label('Daha önce panelden eklenen yedek anahtarları sil (yalnız yukarıdakileri sakla)')
                        ->default(false),
                ])
                ->action(function (array $data): void {
                    abort_unless($this->kullanici()->sahipMi(), 403);

                    $depo = \App\Support\GeminiIstemci::panelDepoOku();
                    $ham = (string) ($data['yeni_anahtarlar'] ?? '');
                    $girilenler = array_values(array_unique(array_filter(array_map(
                        'trim',
                        preg_split('/[\r\n,]+/', $ham) ?: [],
                    ))));

                    if (! empty($data['test_et']) && $girilenler !== []) {
                        foreach ($girilenler as $anahtar) {
                            $test = \App\Support\GeminiIstemci::anahtarTestEt($anahtar);
                            if (! $test['ok']) {
                                Notification::make()
                                    ->title('Anahtar doğrulanamadı ('.\App\Support\GeminiIstemci::anahtarMaskele($anahtar).')')
                                    ->body($test['mesaj'].' — Lütfen Google AI Studio anahtarınızı eksiksiz kopyalayıp tekrar deneyin.')
                                    ->danger()
                                    ->persistent()
                                    ->send();

                                return;
                            }
                        }
                    }

                    $kaydedilecek = ! empty($data['mevcutlari_temizle'])
                        ? $girilenler
                        : array_values(array_unique([...$depo['anahtarlar'], ...$girilenler]));

                    $sayi = \App\Support\GeminiIstemci::panelDepoKaydet($kaydedilecek, (bool) ($data['oncelikli'] ?? true));

                    if ($sayi === 0) {
                        Notification::make()
                            ->title('Panel yedek anahtarları temizlendi')
                            ->body('Sistem varsayılan .env anahtarı ile çalışmaya devam eder; model soğumaları sıfırlandı.')
                            ->info()
                            ->send();

                        return;
                    }

                    $maskeli = implode(', ', array_map(
                        fn (string $k) => \App\Support\GeminiIstemci::anahtarMaskele($k),
                        $kaydedilecek,
                    ));

                    Notification::make()
                        ->title("Yapay Zekâ yedek anahtarları kaydedildi ({$sayi} anahtar)")
                        ->body('Aktif panel anahtarları: '.$maskeli.' · Tüm model soğumaları sıfırlandı ve rotasyon aktif edildi.')
                        ->success()
                        ->send();
                }),

            \Filament\Actions\Action::make('smsAyarlari')
                ->label('📱 SMS Bildirim Ayarları')
                ->icon('heroicon-o-chat-bubble-bottom-center-text')
                ->color('info')
                ->outlined()
                ->modalHeading('Opsiyonel SMS Bildirim Entegrasyonu (Netgsm / İleti Merkezi)')
                ->modalDescription('WhatsApp kısayollarının yanında çalışanlara uzaktan eğitim veya randevu SMS\'i göndermek için SMS sağlayıcınızı yapılandırabilirsiniz.')
                ->modalSubmitActionLabel('Ayarları Kaydet')
                ->fillForm(function (): array {
                    $ayar = \App\Support\SmsGonderici::ayarlar($this->kullanici());
                    $ayar['sifre'] = '';

                    return $ayar;
                })
                ->schema([
                    \Filament\Forms\Components\Select::make('surucu')
                        ->label('SMS Sağlayıcı')
                        ->options(\App\Support\SmsGonderici::SURUCULER)
                        ->required(),
                    \Filament\Forms\Components\TextInput::make('kullanici')
                        ->label('API Kullanıcı Kodu / Anahtar'),
                    \Filament\Forms\Components\TextInput::make('sifre')
                        ->label('API Şifre / Hash')
                        ->placeholder('Kayıtlı şifreyi korumak için boş bırakın')
                        ->password()
                        ->revealable(),
                    \Filament\Forms\Components\TextInput::make('baslik')
                        ->label('Gönderici Başlığı (Originator)')
                        ->default('MEHSE ISG')
                        ->maxLength(20),
                    \Filament\Forms\Components\TextInput::make('test_telefon')
                        ->label('Deneme SMS Telefonu (Opsiyonel — doldurursanız kaydederken deneme SMS\'i gönderir)')
                        ->placeholder('05XX XXX XX XX'),
                ])
                ->action(function (array $data): void {
                    $user = $this->kullanici();
                    $mevcutHam = (string) ((($user->ayarlar ?? [])['sms_ayar'] ?? [])['sifre'] ?? '');
                    $yeniSifre = trim((string) ($data['sifre'] ?? ''));
                    $saklanacakSifre = $yeniSifre !== ''
                        ? \App\Support\SmsGonderici::sifreSifrele($yeniSifre)
                        : ($mevcutHam !== '' && ! str_starts_with($mevcutHam, 'enc:')
                            ? \App\Support\SmsGonderici::sifreSifrele($mevcutHam)
                            : $mevcutHam);

                    KullaniciAyarlari::kaydet($user, [
                        'sms_ayar' => [
                            'surucu' => $data['surucu'] ?? 'log',
                            'kullanici' => trim((string) ($data['kullanici'] ?? '')),
                            'sifre' => $saklanacakSifre,
                            'baslik' => trim((string) ($data['baslik'] ?? 'MEHSE ISG')),
                        ],
                    ]);

                    if (filled($data['test_telefon'] ?? null)) {
                        $sonuc = \App\Support\SmsGonderici::gonder($user->fresh(), (string) $data['test_telefon'], 'Mehse İSG SMS entegrasyonu deneme mesajıdır.');
                        Notification::make()
                            ->title($sonuc['basarili'] ? 'SMS Ayarları Kaydedildi & Deneme Gönderildi' : 'SMS Deneme Hatası')
                            ->body($sonuc['mesaj'])
                            ->{$sonuc['basarili'] ? 'success' : 'warning'}()
                            ->send();

                        return;
                    }

                    Notification::make()->title('SMS bildirim ayarları kaydedildi')->success()->send();
                }),
        ];
    }

    public function whatsappTestGonderAction(): Action
    {
        return Action::make('whatsappTestGonder')
            ->label('Test Mesajı Gönder')
            ->icon('heroicon-o-paper-airplane')
            ->color('accent')
            ->visible(fn (): bool => $this->whatsappTestYetkiliMi())
            ->modalHeading('WhatsApp Cloud API Test Mesajı')
            ->modalDescription('Belirttiğiniz Türkiye cep telefonu numarasına Meta onaylı şablon üzerinden test gönderimi yapar ve sonucu günlüğe kaydeder.')
            ->modalSubmitActionLabel('Test Gönder')
            ->schema([
                TextInput::make('telefon')
                    ->label('Hedef Telefon')
                    ->placeholder('05XX XXX XX XX')
                    ->default(fn (): string => (string) ($this->kullanici()->telefon ?? ''))
                    ->required(),
                TextInput::make('sablon_adi')
                    ->label('Meta Şablon Adı')
                    ->default(fn (): string => (string) (config('services.whatsapp.template_name') ?: 'hello_world'))
                    ->required()
                    ->maxLength(120),
            ])
            ->action(function (array $data): void {
                abort_unless($this->whatsappTestYetkiliMi(), 403);

                $telefon = trim((string) ($data['telefon'] ?? ''));
                $sablon = trim((string) ($data['sablon_adi'] ?? 'hello_world'));
                $parametreler = $sablon === 'hello_world'
                    ? []
                    : ['MEHSE İSG', 'WhatsApp Cloud API bağlantı testi', url('/admin/ayarlar')];

                WhatsAppBildirimGonderJob::dispatchSync(
                    telefon: $telefon,
                    sablonAdi: $sablon,
                    parametreler: $parametreler,
                    tur: 'test',
                    firmaId: null,
                    dedupAnahtari: null,
                );

                $sonLog = \Illuminate\Support\Facades\Schema::hasTable('whatsapp_loglari')
                    ? WhatsAppLogu::query()->latest('id')->first()
                    : null;

                if ($sonLog?->durum === WhatsAppLogu::DURUM_GONDERILDI) {
                    Notification::make()
                        ->title('WhatsApp test mesajı gönderildi')
                        ->body('Meta Mesaj ID: '.($sonLog->meta_message_id ?: 'kayıtlandı'))
                        ->success()
                        ->send();
                } elseif ($sonLog?->durum === WhatsAppLogu::DURUM_ATLANDI) {
                    Notification::make()
                        ->title('WhatsApp test mesajı atlandı')
                        ->body((string) ($sonLog->hata_mesaji ?: 'WHATSAPP_ENABLED=false veya eksik ayar.'))
                        ->warning()
                        ->send();
                } else {
                    Notification::make()
                        ->title('WhatsApp test mesajı gönderilemedi')
                        ->body((string) ($sonLog?->hata_mesaji ?: 'API yanıtı başarısız.'))
                        ->danger()
                        ->send();
                }
            });
    }

    private function whatsappTestYetkiliMi(): bool
    {
        $u = $this->kullanici();

        return $u->sahipMi() || $u->rol === 'admin';
    }

    /** @return array<int, array{tarih: string, firma: string, tur: string, telefon: string, sablon: string, durum: string, meta_id: ?string, hata: ?string}> */
    private function whatsappSonLoglari(): array
    {
        try {
            if (! \Illuminate\Support\Facades\Schema::hasTable('whatsapp_loglari')) {
                return [];
            }

            $user = $this->kullanici();
            $sorgu = WhatsAppLogu::query()->with('firma:id,unvan')->latest('id')->limit(10);

            if (! $this->whatsappTestYetkiliMi()) {
                $firmaIdleri = $user->erisilebilirFirmaIdleri()->all();
                $sorgu->whereIn('firma_id', $firmaIdleri);
            }

            return $sorgu->get()->map(fn (WhatsAppLogu $log): array => [
                'tarih' => $log->created_at?->timezone('Europe/Istanbul')->format('d.m.Y H:i') ?? '—',
                'firma' => $log->firma?->unvan ?: 'Genel / Sistem',
                'tur' => $log->turEtiketi(),
                'telefon' => WhatsAppLogu::telefonMaskele($log->hedef_telefon),
                'sablon' => (string) $log->sablon_adi,
                'durum' => (string) $log->durum,
                'meta_id' => $log->meta_message_id,
                'hata' => $log->hata_mesaji,
            ])->all();
        } catch (QueryException) {
            return [];
        }
    }

    private function kullanici(): User
    {
        /** @var User */
        return Filament::auth()->user();
    }
}
