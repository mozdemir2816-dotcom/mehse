<?php

namespace App\Filament\Resources\Firmas\Schemas;

use App\Filament\Resources\IsgProfesyonelis\IsgProfesyoneliResource;
use App\Models\Firma;
use App\Models\IsgProfesyoneli;
use App\Models\NaceKodu;
use App\Support\KatipSozlesmeIceAktarici;
use App\Support\OsgbKadroAnalizi;
use App\Support\SgkSicilCozumleyici;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;

class FirmaForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(['default' => 1, 'lg' => 2])
            ->components([
                Section::make('Künye & Yasal Kimlik')
                    ->compact()
                    ->columnSpanFull()
                    ->columns(['default' => 1, 'sm' => 2, 'lg' => 4])
                    ->schema([
                        TextInput::make('unvan')->label('Ticari unvan')->required()->maxLength(255)->columnSpanFull(),

                        TextInput::make('kisa_ad')->label('Kısa ad')->maxLength(255),
                        TextInput::make('arsiv_klasoru')->label('Arşiv klasörü')->maxLength(100)
                            ->placeholder('ör. Raf 2 – Klasör 14')
                            ->hintIcon('heroicon-m-information-circle', tooltip: 'Basılı evrakların fiziksel arşivdeki klasör adı.')
                            ->suffixAction(
                                Action::make('arsivKlasoruOner')
                                    ->label('Firma adından doldur')
                                    ->tooltip('Firma adından öner')
                                    ->icon('heroicon-o-folder')
                                    ->action(fn (Get $get, Set $set) => $set('arsiv_klasoru', static::arsivKlasoruOnerisi($get('kisa_ad'), $get('unvan')))),
                            ),
                        Select::make('tehlike_sinifi')->label('Tehlike sınıfı')
                            ->options(config('isg.tehlike_siniflari'))
                            ->placeholder('NACE kodundan gelir')
                            ->required()
                            ->live()
                            ->afterStateUpdated(fn (?string $state, Get $get, Set $set) => static::hizmetSuresiniGuncelle($get, $set))
                            ->helperText(fn (Get $get) => static::tehlikeSinifiIpucu($get('nace_kodu'), $get('tehlike_sinifi'))),
                        Select::make('risk_cikti_sablonu')->label('Risk çıktı şablonu')
                            ->options(['hastane' => 'Hastane / Sağlık Tesisi Formatı'])
                            ->placeholder('Standart (sistem)')
                            ->hintIcon('heroicon-m-information-circle', tooltip: 'Hastane seçilirse Fine-Kinney çıktıları hastane formatında üretilir.'),

                        TextInput::make('sgk_sicil_no')->label('SGK sicil no')->maxLength(50)
                            ->columnSpan(['default' => 1, 'lg' => 2])
                            ->placeholder('26 haneli SGK işyeri sicil no')
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (?string $state, Get $get, Set $set, ?Model $record) => static::katiptenDoldur($state, $get, $set, $record))
                            ->rule(fn (?Model $record) => function (string $attribute, $value, \Closure $fail) use ($record): void {
                                $deger = trim((string) $value);
                                if ($deger === '') {
                                    return;
                                }
                                if ($record && trim((string) $record->sgk_sicil_no) === $deger) {
                                    return;
                                }
                                $cozum = SgkSicilCozumleyici::cozumle($deger);
                                if (! $cozum['gecerli']) {
                                    $fail($cozum['hata'] ?? 'SGK işyeri sicil numarası 26 rakamdan oluşmalıdır.');
                                }
                            })
                            ->helperText(function (Get $get, ?Model $record): ?string {
                                $mevcut = trim((string) ($get('sgk_sicil_no') ?? ''));
                                if ($mevcut !== '') {
                                    $cozum = SgkSicilCozumleyici::cozumle($mevcut);
                                    if (! $cozum['gecerli']) {
                                        return '⚠ '.$cozum['hata'];
                                    }

                                    if ($uyari = static::mukerrerSgkUyarisiMetni($mevcut, $record?->getKey())) {
                                        return '⚠ '.$uyari;
                                    }
                                }

                                return KatipSozlesmeIceAktarici::liste((int) Filament::auth()->id())
                                    ? 'KATİP listesinde eşleşirse alanlar otomatik dolar.'
                                    : null;
                            }),
                        TextInput::make('nace_kodu')->label('NACE kodu')->maxLength(20)
                            ->columnSpan(['default' => 1, 'lg' => 2])
                            ->placeholder('ör. 41.20.02')
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (?string $state, Get $get, Set $set) => static::nacedenDoldur($state, $get, $set))
                            ->helperText(fn (Get $get) => static::naceIpucu($get('nace_kodu'), $get('sgk_sicil_no'))),

                        // Kısa yasal / sayısal alanlar — 4 sütunlu tek satır
                        TextInput::make('vergi_no')->label('Vergi no')->maxLength(20),
                        TextInput::make('katip_no')->label('İSG-KATİP no')->maxLength(50)
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (?string $state, Get $get, Set $set, ?Model $record) => static::katiptenDoldur($state, $get, $set, $record)),
                        TextInput::make('calisan_sayisi')->label('Çalışan sayısı')->numeric()->integer()->minValue(0)->default(0)
                            ->validationMessages([
                                'integer' => 'Çalışan sayısı tam sayı olmalıdır (ondalıklı değer girilemez).',
                            ])
                            ->live(debounce: 300)
                            ->afterStateUpdated(fn ($state, Get $get, Set $set) => static::hizmetSuresiniGuncelle($get, $set)),
                        TextInput::make('katip_aylik_dk')->label('Aylık süre (dk)')->numeric()->integer()->minValue(0)
                            ->validationMessages([
                                'integer' => 'Aylık süre (dk) tam sayı olmalıdır (ondalıklı değer girilemez).',
                            ])
                            ->live()
                            ->helperText(fn (Get $get) => static::hizmetSuresiOzeti($get('tehlike_sinifi'), $get('calisan_sayisi')))
                            ->suffixAction(
                                Action::make('hizmetSuresiHesapla')
                                    ->label('Otomatik hesapla')
                                    ->tooltip('Yasal aylık süreyi hesapla')
                                    ->icon('heroicon-o-calculator')
                                    ->action(fn (Get $get, Set $set) => static::hizmetSuresiniGuncelle($get, $set)),
                            ),

                        TextInput::make('nace_aciklama')->label('NACE açıklaması')->maxLength(255)->columnSpanFull(),
                    ]),

                Section::make('İletişim & Yetkili')
                    ->compact()
                    ->columnSpan(1)
                    ->columns(2)
                    ->schema([
                        TextInput::make('isveren_ad')->label('İşveren')->maxLength(255),
                        TextInput::make('isveren_vekili')->label('İşveren vekili')->maxLength(255),
                        TextInput::make('telefon')->label('Telefon')->tel()->maxLength(30),
                        TextInput::make('eposta')->label('E-posta')->email()->maxLength(255),
                        TextInput::make('il')->label('İl')->maxLength(50),
                        TextInput::make('ilce')->label('İlçe')->maxLength(50),
                        Textarea::make('adres')->label('Adres')->rows(2)->columnSpanFull(),
                        FileUpload::make('isveren_kase_gorseli')->label('İşveren kaşesi')
                            ->image()->maxSize(5120)->disk('public')->directory('isveren-kase')->imageEditor(),
                        FileUpload::make('isveren_imza_gorseli')->label('İşveren imzası')
                            ->image()->maxSize(5120)->disk('public')->directory('isveren-imza')->imageEditor(),
                    ]),

                Section::make('İSG Profesyonelleri')
                    ->compact()
                    ->columnSpan(1)
                    ->description('Atanan kişilerin kaşesi belgelerde otomatik basılır.')
                    ->schema([
                        Grid::make(['default' => 1, 'sm' => 3])->schema([
                            Select::make('igu_id')->label('İSG Uzmanı (İGU)')
                                ->options(fn () => IsgProfesyoneliResource::getEloquentQuery()
                                    ->where('tip', 'igu')
                                    ->pluck('ad_soyad', 'id'))
                                ->native(false)->searchable()->preload()
                                ->rule(fn (?Model $record) => function (string $attribute, $value, \Closure $fail) use ($record): void {
                                    if ($cakisan = OsgbKadroAnalizi::tamSureliCakisanFirma($value ? (int) $value : null, 'igu', $record?->getKey())) {
                                        $fail("Bu İGU '{$cakisan->unvan}' firmasında Tam Süreli (%100 kapasite) kilitlidir; başka firmaya atanamaz.");
                                    }
                                }),
                            Select::make('isyeri_hekimi_id')->label('İşyeri Hekimi')
                                ->options(fn () => IsgProfesyoneliResource::getEloquentQuery()
                                    ->where('tip', 'isyeri_hekimi')
                                    ->pluck('ad_soyad', 'id'))
                                ->native(false)->searchable()->preload()
                                ->rule(fn (?Model $record) => function (string $attribute, $value, \Closure $fail) use ($record): void {
                                    if ($cakisan = OsgbKadroAnalizi::tamSureliCakisanFirma($value ? (int) $value : null, 'isyeri_hekimi', $record?->getKey())) {
                                        $fail("Bu İşyeri Hekimi '{$cakisan->unvan}' firmasında Tam Süreli (%100 kapasite) kilitlidir; başka firmaya atanamaz.");
                                    }
                                }),
                            Select::make('dsp_id')->label('DSP')
                                ->options(fn () => IsgProfesyoneliResource::getEloquentQuery()
                                    ->where('tip', 'dsp')
                                    ->pluck('ad_soyad', 'id'))
                                ->native(false)->searchable()->preload(),
                        ]),

                        Section::make('Hizmet Kapsamı & Kapasite Seçenekleri')
                            ->compact()
                            ->secondary()
                            ->columns(2)
                            ->schema([
                                Toggle::make('igu_hizmeti_yok')->label('İGU kapsam dışı')
                                    ->hintIcon('heroicon-m-information-circle', tooltip: 'İGU hizmetini biz vermiyorsak uyum skoru ve İPC uyarısından muaf tutulur.'),
                                Toggle::make('tam_sureli_igu')->label('Tam süreli İGU')
                                    ->hintIcon('heroicon-m-information-circle', tooltip: 'Atanan İGU bu firmaya %100 kapasiteyle kilitlenir; başka firmaya atama engellenir.'),
                                Toggle::make('hekim_hizmeti_yok')->label('Hekim kapsam dışı')
                                    ->hintIcon('heroicon-m-information-circle', tooltip: 'Hekim hizmetini biz vermiyorsak uyum skoru ve İPC uyarısından muaf tutulur.'),
                                Toggle::make('tam_sureli_hekim')->label('Tam süreli Hekim')
                                    ->hintIcon('heroicon-m-information-circle', tooltip: 'Atanan Hekim bu firmaya %100 kapasiteyle kilitlenir; başka firmaya atama engellenir.'),
                                Toggle::make('dsp_hizmeti_yok')->label('DSP kapsam dışı')
                                    ->hintIcon('heroicon-m-information-circle', tooltip: 'DSP hizmetini biz vermiyorsak kadro hesabında hariç tutulur.'),
                                Toggle::make('aktif')->label('Aktif firma')->default(true)
                                    ->hintIcon('heroicon-m-information-circle', tooltip: 'Pasife alınan firmalar aktif listelerden ve işyeri portalından gizlenir.'),
                            ]),
                    ]),

                Section::make('Sözleşme & Diğer')
                    ->compact()
                    ->columnSpan(1)
                    ->columns(2)
                    ->schema([
                        DatePicker::make('sozlesme_baslangic')->label('Sözleşme başlangıcı')->native(false)->displayFormat('d.m.Y'),
                        DatePicker::make('sozlesme_bitis')->label('Sözleşme bitişi')->native(false)->displayFormat('d.m.Y')
                            ->afterOrEqual('sozlesme_baslangic'),
                        FileUpload::make('logo')->label('Firma logosu')->image()->maxSize(5120)
                            ->disk('public')->directory('firma-logo')->imageEditor()->columnSpanFull(),
                        Textarea::make('notlar')->label('Notlar')->rows(2)->columnSpanFull(),
                    ]),

                Section::make('Yaptığı İşler (İnşaat İş Kalemleri)')
                    ->compact()
                    ->columnSpan(1)
                    ->collapsible()
                    ->collapsed()
                    ->description('İnşaat / şantiye iş kalemlerini seçerek evrak paketlerini özelleştirebilirsiniz.')
                    ->schema([
                        CheckboxList::make('is_kalemleri')
                            ->label('İş kalemleri')
                            ->hiddenLabel()
                            ->options(fn () => collect(config('isg.kkd_matris.is_kalemleri.İnşaat / Şantiye', []))->pluck('ad', 'anahtar'))
                            ->columns(2)
                            ->bulkToggleable(),
                    ]),
            ]);
    }

    /**
     * Global görünürlük süzgecini atlayarak aynı SGK siciline sahip başka firma kaydını arar.
     * Veritabanında unique kısıtı konulmaz; yalnızca mükerrer kayıt uyarısı içindir.
     */
    public static function mukerrerSgkBul(?string $sgkSicilNo, ?int $haricFirmaId = null): ?Firma
    {
        $rakam = preg_replace('/\D/', '', trim((string) $sgkSicilNo)) ?? '';
        if (strlen($rakam) < 10) {
            return null;
        }

        return Firma::withoutGlobalScope('gorunurluk')
            ->with('user:id,name')
            ->whereNotNull('sgk_sicil_no')
            ->where('sgk_sicil_no', '!=', '')
            ->when($haricFirmaId, fn ($q) => $q->where('id', '!=', $haricFirmaId))
            ->get(['id', 'unvan', 'sgk_sicil_no', 'user_id'])
            ->first(fn (Firma $f) => (preg_replace('/\D/', '', (string) $f->sgk_sicil_no) ?? '') === $rakam);
    }

    /** Mükerrer SGK sicili varsa sarı uyarı metnini döner; yoksa null. */
    public static function mukerrerSgkUyarisiMetni(?string $sgkSicilNo, ?int $haricFirmaId = null): ?string
    {
        $eslesen = static::mukerrerSgkBul($sgkSicilNo, $haricFirmaId);
        if (! $eslesen) {
            return null;
        }

        $sorumlu = $eslesen->user?->name ?: 'Belirtilmedi';

        return "Bu SGK sicili zaten kayıtlı: {$eslesen->unvan} — sorumlu uzman {$sorumlu}";
    }

    /**
     * SGK / KATİP no girilince mükerrer SGK uyarısını kontrol eder ve yüklü İSG-KATİP
     * listesinden firma bilgilerini doldurur. Yalnız boş alanlar yazılır.
     */
    public static function katiptenDoldur(?string $no, Get $get, Set $set, ?Model $record = null): void
    {
        // Mükerrer SGK sicil kontrolü (kayıt işlemini engellemez, yalnız sarı uyarı verir).
        $sgkNo = trim((string) ($get('sgk_sicil_no') ?? $no ?? ''));
        if ($sgkNo !== '' && ($uyari = static::mukerrerSgkUyarisiMetni($sgkNo, $record?->getKey()))) {
            Notification::make()
                ->title('Mükerrer SGK Sicil Uyarısı')
                ->body($uyari)
                ->warning()
                ->persistent()
                ->send();
        }

        $kayit = KatipSozlesmeIceAktarici::numarayaGoreBul((int) Filament::auth()->id(), $no);

        if (! $kayit) {
            return;
        }

        $varsayilan = $record ? [] : ['calisan_sayisi' => [0, '0'], 'tehlike_sinifi' => ['az_tehlikeli']];
        $dolan = 0;

        foreach (KatipSozlesmeIceAktarici::formVerisi($kayit) as $alan => $deger) {
            $mevcut = $get($alan);

            // Aylık süre KATİP'in güncel hesabıdır: her zaman en son listedeki değer yazılır.
            if ($alan === 'katip_aylik_dk' || blank($mevcut) || in_array($mevcut, $varsayilan[$alan] ?? [])) {
                $set($alan, $deger);
                $dolan++;
            }
        }

        if ($dolan > 0) {
            Notification::make()->title('İSG-KATİP listesinden dolduruldu')->body($kayit['unvan'])->success()->send();
        }
    }

    /**
     * NACE kodu girilince tebliğ listesindeki tehlike sınıfını ve açıklamayı yazar.
     * Listede olmayan kodda hiçbir şeyi değiştirmez (ipucu uyarı verir).
     */
    public static function nacedenDoldur(?string $kod, Get $get, Set $set): void
    {
        $nace = filled($kod) ? NaceKodu::bul($kod) : null;
        if (! $nace) {
            return;
        }

        $set('nace_kodu', $nace->kod);
        if (blank($get('nace_aciklama'))) {
            $set('nace_aciklama', $nace->tanim);
        }

        $onceki = $get('tehlike_sinifi');
        $set('tehlike_sinifi', $nace->tehlike_sinifi);
        static::hizmetSuresiniGuncelle($get, $set, $nace->tehlike_sinifi);

        $ad = config('isg.tehlike_siniflari.'.$nace->tehlike_sinifi);
        Notification::make()
            ->title("Tehlike sınıfı: {$ad}")
            ->body($onceki && $onceki !== $nace->tehlike_sinifi
                ? 'Önceki seçim ('.config('isg.tehlike_siniflari.'.$onceki).') NACE koduna göre değiştirildi.'
                : 'NACE koduna göre İşyeri Tehlike Sınıfları Tebliği listesinden alındı.')
            ->success()->send();
    }

    /** NACE alanının altındaki açıklama: listede yoksa uyarı, boşsa SGK sicilinden işkolu ipucu. */
    public static function naceIpucu(?string $kod, ?string $sgkSicil): ?string
    {
        if (filled($kod)) {
            if (NaceKodu::bul($kod)) {
                return null;
            }

            return NaceKodu::normalizeKod($kod)
                ? 'Bu kod tebliğ listesinde (2012 EK-1) bulunamadı; tehlike sınıfını İSG-KATİP\'teki değere göre elle seçin.'
                : 'NACE kodu 6 haneli olmalı (ör. 41.20.02).';
        }

        $cozum = filled($sgkSicil) ? SgkSicilCozumleyici::cozumle($sgkSicil) : null;
        if (! ($cozum['gecerli'] ?? false) || blank($cozum['nace4'])) {
            return 'Kodu girince tehlike sınıfı otomatik dolar.';
        }

        $siniflar = NaceKodu::nace4IleBul($cozum['nace4'])->pluck('tehlike_sinifi')->unique();
        $sinifMetni = $siniflar->count() === 1
            ? ' — bu işkolundaki tüm kodlar '.config('isg.tehlike_siniflari.'.$siniflar->first())
            : '';

        return "SGK sicilindeki işkolu: {$cozum['nace4']}{$sinifMetni}. 6 haneli kodu girin.";
    }

    /** Seçilen tehlike sınıfı NACE kodunun sınıfından farklıysa uyarır. */
    public static function tehlikeSinifiIpucu(?string $kod, ?string $secili): ?string
    {
        $nace = filled($kod) ? NaceKodu::bul($kod) : null;
        if (! $nace || blank($secili) || $nace->tehlike_sinifi === $secili) {
            return null;
        }

        return '⚠ NACE '.$nace->kod.' tebliğe göre '.config('isg.tehlike_siniflari.'.$nace->tehlike_sinifi)
            .'. Seçiminiz farklı — yasal süreler (RA, eğitim, sağlık, İGU dakikası) bu alana göre hesaplanır.';
    }

    /**
     * Çalışan sayısı veya tehlike sınıfı değiştiğinde aylık İGU hizmet süresini (dk) otomatik hesaplayıp günceller.
     */
    public static function hizmetSuresiniGuncelle(Get $get, Set $set, ?string $tehlikeOverride = null): void
    {
        $sinif = $tehlikeOverride ?? (string) ($get('tehlike_sinifi') ?? '');
        $calisan = max(0, (int) ($get('calisan_sayisi') ?? 0));

        if ($sinif === '') {
            return;
        }

        $set('katip_aylik_dk', Firma::yasalAylikDk($sinif, $calisan));
    }

    /** İGU, İşyeri Hekimi ve DSP yasal aylık hizmet süreleri özeti (kısa tek satır). */
    public static function hizmetSuresiOzeti(?string $tehlikeSinifi, mixed $calisanSayisi): ?string
    {
        $calisan = max(0, (int) $calisanSayisi);
        if (blank($tehlikeSinifi) || $calisan === 0) {
            return '6331 asgari süre otomatik hesaplanır.';
        }

        $sureler = Firma::yasalHizmetSureleri($tehlikeSinifi, $calisan);
        $parcalar = [
            "İGU: {$sureler['igu']} dk",
            "Hekim: {$sureler['hekim']} dk",
        ];
        if ($sureler['dsp'] > 0) {
            $parcalar[] = "DSP: {$sureler['dsp']} dk";
        }

        return 'Asgari: '.implode(' · ', $parcalar);
    }

    /**
     * Arşiv klasörü önerisi: kısa ad varsa o, yoksa unvanın şirket türü ekleri atılmış ilk üç kelimesi; büyük harf (Türkçe).
     */
    public static function arsivKlasoruOnerisi(?string $kisaAd, ?string $unvan): ?string
    {
        $ad = trim((string) $kisaAd);

        if ($ad === '') {
            $kelimeler = preg_split('/\s+/u', trim((string) $unvan), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $ekler = ['LTD', 'LTD.', 'ŞTİ', 'ŞTİ.', 'A.Ş', 'A.Ş.', 'AŞ', 'SAN', 'SAN.', 'TİC', 'TİC.', 'VE', 'LİMİTED', 'ŞİRKETİ', 'ANONİM'];
            $kelimeler = array_filter($kelimeler, fn ($k) => ! in_array(mb_strtoupper(str_replace(['i', 'ı'], ['İ', 'I'], $k), 'UTF-8'), $ekler, true));
            $ad = implode(' ', array_slice(array_values($kelimeler), 0, 3));
        }

        if ($ad === '') {
            return null;
        }

        return mb_substr(mb_strtoupper(str_replace(['i', 'ı'], ['İ', 'I'], $ad), 'UTF-8'), 0, 100);
    }
}
