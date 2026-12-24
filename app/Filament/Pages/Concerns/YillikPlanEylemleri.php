<?php

namespace App\Filament\Pages\Concerns;

use App\Filament\Support\ImzaSecenegi;
use App\Models\Firma;
use App\Models\YillikPlan as YillikPlanModel;
use App\Support\EgitimKonulari;
use App\Support\IsverenWhatsApp;
use App\Support\YillikCalismaBelgeUretici;
use App\Support\YillikCalismaSektorSablonu;
use App\Support\YillikDegerlendirmeBelgeUretici;
use App\Support\YillikDegerlendirmeExcelUretici;
use App\Support\YillikDegerlendirmeFormUretici;
use App\Support\YillikDegerlendirmeVerisi;
use App\Support\YillikEgitimBelgeUretici;
use App\Support\YillikEgitimPlanlayici;
use App\Support\YillikPlanExcelIceAktarici;
use App\Support\YillikPlanExcelUretici;
use App\Support\YillikPlanGecisServisi;
use App\Support\YillikPlanGerceklesme;
use App\Support\YillikPlanSablonu;
use App\Support\YillikPlanTopluIndirme;
use App\Support\YillikPlanUretici;
use App\Support\YillikPlanUyarlayici;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Facades\Filament;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Enums\Width;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use Throwable;

/**
 * Sayfa başlığındaki eylemler (plan üretme, çıktılar, toplu indirme, uyarlama, Excel içe aktarma) ve yardımcıları.
 * Yıllık Planlar sayfasından ayrıştırıldı (M1, 13.12.2026) — kod değişmeden taşındı.
 */
trait YillikPlanEylemleri
{
    /**
     * Çıktıdaki "Hazırlanma Tarihi" — varsayılanı planın yılına göre gelir
     * (varsayilanHazirlanmaTarihi), kullanıcı her zaman değiştirebilir.
     */
    protected static function hazirlanmaTarihiAlani(string $ad = 'hazirlanma_tarihi'): DatePicker
    {
        return DatePicker::make($ad)
            ->label('Hazırlanma Tarihi')
            ->default(fn ($livewire) => static::varsayilanHazirlanmaTarihi((int) ($livewire->yil ?? now()->year)))
            ->native(false)
            ->displayFormat('d.m.Y')
            ->required()
            ->helperText('Tarih otomatik gelir; farklı bir tarih istiyorsanız değiştirin.');
    }

    /**
     * Yıl için ayarlanmış tarih (config isg.yillik_plan.hazirlanma_tarihleri) henüz gelmediyse o
     * tarih, geldiyse ya da ayar yoksa bugün. Ör. 2027 planları 04.01.2027'ye kadar o tarihle çıkar.
     */
    public static function varsayilanHazirlanmaTarihi(int $yil): string
    {
        $ayarli = config('isg.yillik_plan.hazirlanma_tarihleri.'.$yil);
        $bugun = now()->toDateString();

        return filled($ayarli) && $bugun < Carbon::parse($ayarli)->toDateString()
            ? Carbon::parse($ayarli)->toDateString()
            : $bugun;
    }

    protected static function secilenTarih(array $data, string $ad = 'hazirlanma_tarihi'): ?Carbon
    {
        return filled($data[$ad] ?? null) ? Carbon::parse($data[$ad]) : null;
    }

    /**
     * Planın uyarlanabileceği firmalar (kendi firmalarınız, açık olan hariç). Etikette inşaat
     * firması ve o yıl için zaten plan olup olmadığı yazar.
     *
     * @return array<int, string>
     */
    protected function uyarlanabilirFirmalar(): array
    {
        $firmalar = Firma::query()
            ->calismaPortfoyu()
            ->whereKeyNot($this->firmaId)
            ->orderBy('unvan')
            ->get();

        $planliIdler = YillikPlanModel::where('yil', $this->yil)
            ->whereIn('firma_id', $firmalar->pluck('id'))
            ->pluck('firma_id')
            ->all();

        return $firmalar
            ->mapWithKeys(fn (Firma $f) => [$f->id => $f->secimEtiketi()
                .(YillikPlanSablonu::santiyeMi($f) ? ' · inşaat' : '')
                .(in_array($f->id, $planliIdler, true) ? ' · '.$this->yil.' planı var, seçilen bölümler değişir' : '')])
            ->all();
    }

    /** @return array<int, int> */
    protected function insaatFirmaIdleri(): array
    {
        return Firma::query()
            ->calismaPortfoyu()
            ->whereKeyNot($this->firmaId)
            ->get()
            ->filter(fn (Firma $f) => YillikPlanSablonu::santiyeMi($f))
            ->modelKeys();
    }

    protected function getHeaderActions(): array
    {
        return [...$this->planIslemEylemleri(), ...$this->ciktiEylemleri(), ...$this->aktarimEylemleri()];
    }

    /** Plan üretme, kaydetme ve sistem kayıtlarını işleme eylemleri. */
    protected function planIslemEylemleri(): array
    {
        return [
            Action::make('topluYilGecisiSihirbazi')
                ->label(fn () => YillikPlanGecisServisi::varsayilanHedefYil().' Toplu Geçiş Sihirbazı')
                ->icon('heroicon-o-arrow-right-circle')
                ->color('warning')
                ->tooltip('Tüm aktif firmaların Çalışma, Eğitim ve Tatbikat planlarını tek ekrandan görüp toplu veya seçmeli olarak yeni yıla devreder (mevcut yeni yıl planlarını ezmez)')
                ->visible(fn () => ! $this->hekimMi())
                ->modalHeading(fn () => (YillikPlanGecisServisi::varsayilanHedefYil() - 1).' → '.YillikPlanGecisServisi::varsayilanHedefYil().' Toplu Yıllık Plan Geçiş Sihirbazı')
                ->modalDescription('Portföyünüzdeki aktif firmaların hedef yıl için Çalışma, Eğitim ve Tatbikat hazırlık durumunu aşağıda görebilir, yalnızca eksik olanları tek tıkla devredebilirsiniz.')
                ->modalWidth(Width::FourExtraLarge)
                ->modalSubmitActionLabel('Eksik Planları Devret')
                ->schema([
                    Grid::make(['default' => 1, 'md' => 2])->schema([
                        Select::make('hedef_yil')
                            ->label('Hedef Plan Yılı')
                            ->options(fn () => collect(range(max(2027, (int) now()->year), max(2027, (int) now()->year) + 2))
                                ->mapWithKeys(fn (int $y) => [$y => ($y - 1).' → '.$y.' Geçişi'])
                                ->all())
                            ->default(fn () => YillikPlanGecisServisi::varsayilanHedefYil())
                            ->live()
                            ->required(),
                        Radio::make('kapsam')
                            ->label('Geçiş Kapsamı')
                            ->options([
                                'eksikler' => 'Tüm eksik aktif firmaları toplu devret (mevcut planlar korunur)',
                                'secili' => 'Yalnızca aşağıdan seçtiğim firmaları devret (mevcut planlar korunur)',
                            ])
                            ->default('eksikler')
                            ->live()
                            ->required(),
                    ]),
                    Placeholder::make('gecis_durum_tablosu')
                        ->hiddenLabel()
                        ->content(function (Get $get): HtmlString {
                            $hedefYil = (int) ($get('hedef_yil') ?: YillikPlanGecisServisi::varsayilanHedefYil());
                            $firmalar = Firma::query()
                                ->calismaPortfoyu()
                                ->where('aktif', true)
                                ->orderBy('unvan')
                                ->get();
                            $durum = YillikPlanGecisServisi::durumTablosu($firmalar, $hedefYil);

                            return new HtmlString(view('filament.pages.yillik-planlar.gecis-sihirbazi-tablo', [
                                'durum' => $durum,
                            ])->render());
                        }),
                    CheckboxList::make('bolumler')
                        ->label('Devredilecek Plan Türleri')
                        ->options(YillikPlanGecisServisi::BOLUMLER)
                        ->default(array_keys(YillikPlanGecisServisi::BOLUMLER))
                        ->columns(3)
                        ->required()
                        ->minItems(1),
                    CheckboxList::make('secili_firmalar')
                        ->label('Devredilecek Firmalar')
                        ->visible(fn (Get $get) => ($get('kapsam') ?? 'eksikler') === 'secili')
                        ->options(function (Get $get): array {
                            $hedefYil = (int) ($get('hedef_yil') ?: YillikPlanGecisServisi::varsayilanHedefYil());
                            $firmalar = Firma::query()
                                ->calismaPortfoyu()
                                ->where('aktif', true)
                                ->orderBy('unvan')
                                ->get();
                            $durum = YillikPlanGecisServisi::durumTablosu($firmalar, $hedefYil);

                            return collect($durum['satirlar'])
                                ->mapWithKeys(fn (array $s) => [
                                    $s['firma_id'] => $s['unvan'].' · '.$s['durum_etiketi'],
                                ])
                                ->all();
                        })
                        ->default(function (Get $get): array {
                            $hedefYil = (int) ($get('hedef_yil') ?: YillikPlanGecisServisi::varsayilanHedefYil());
                            $firmalar = Firma::query()
                                ->calismaPortfoyu()
                                ->where('aktif', true)
                                ->orderBy('unvan')
                                ->get();
                            $durum = YillikPlanGecisServisi::durumTablosu($firmalar, $hedefYil);

                            return collect($durum['satirlar'])
                                ->where('durum', 'eksik')
                                ->pluck('firma_id')
                                ->all();
                        })
                        ->searchable()
                        ->bulkToggleable(),
                ])
                ->action(function (array $data): void {
                    abort_if($this->hekimMi(), 403);

                    $hedefYil = (int) ($data['hedef_yil'] ?: YillikPlanGecisServisi::varsayilanHedefYil());
                    $bolumler = array_values(array_intersect(
                        (array) ($data['bolumler'] ?? array_keys(YillikPlanGecisServisi::BOLUMLER)),
                        array_keys(YillikPlanGecisServisi::BOLUMLER),
                    ));
                    $kapsam = (string) ($data['kapsam'] ?? 'eksikler');

                    $sorgu = Firma::query()
                        ->calismaPortfoyu()
                        ->where('aktif', true)
                        ->orderBy('unvan');

                    if ($kapsam === 'secili') {
                        $idler = array_values(array_filter(array_map('intval', (array) ($data['secili_firmalar'] ?? []))));
                        if ($idler === []) {
                            Notification::make()
                                ->title('En az bir firma seçmelisiniz')
                                ->warning()
                                ->send();

                            return;
                        }
                        $sorgu->whereKey($idler);
                    }

                    $firmalar = $sorgu->get();
                    if ($firmalar->isEmpty()) {
                        Notification::make()
                            ->title('Devredilecek aktif firma bulunamadı')
                            ->warning()
                            ->send();

                        return;
                    }

                    $ozet = YillikPlanGecisServisi::topluDevret($firmalar, $hedefYil, $bolumler);
                    unset($this->plan, $this->calismaAnalizi);

                    Notification::make()
                        ->title($ozet['devredilen_firma'] > 0
                            ? "{$hedefYil} geçişi tamamlandı: {$ozet['devredilen_firma']} firma devredildi"
                            : "Tüm seçili firmaların {$hedefYil} planları zaten hazır (mevcut planlar korundu)")
                        ->body(sprintf(
                            'Çalışma: %d · Eğitim: %d · Tatbikat: %d · Ezilmeden korunan mevcut bölüm: %d',
                            $ozet['calisma_devredilen'],
                            $ozet['egitim_devredilen'],
                            $ozet['tatbikat_planlanan'],
                            $ozet['korunan_bolum'],
                        ))
                        ->success()
                        ->send();
                }),

            Action::make('sektorSablonuUygula')
                ->label('Sektör & Mevzuat Planı Üret')
                ->icon('heroicon-o-sparkles')
                ->color('primary')
                ->visible(fn () => ! $this->hekimMi() && $this->plan() !== null && $this->sekme === 'calisma')
                ->modalHeading('Sektöre ve Tehlike Sınıfına Göre Akıllı Çalışma Planı Üret')
                ->modalDescription('İşyerinin NACE/sektörüne ve tehlike sınıfına (Çok Tehlikeli / Tehlikeli / Az Tehlikeli / 50+ Kurul / Maden) uygun Q1–Q4 dengeli 12 aylık plan oluşturulur. Mevcut "Gerçekleşti (G)" işaretleri ve sözleşme başlangıç kilidi korunur.')
                ->modalSubmitActionLabel('Planı Oluştur')
                ->schema([
                    Select::make('sektor')
                        ->label('Sektör Şablonu')
                        ->options(YillikCalismaSektorSablonu::SEKTORLER)
                        ->default(fn () => YillikCalismaSektorSablonu::onerilenSektor($this->firma))
                        ->required(),
                ])
                ->action(function (array $data): void {
                    abort_if($this->hekimMi(), 403);
                    $plan = $this->plan();
                    if (! $plan || ! $this->firma) {
                        return;
                    }
                    $sektor = (string) ($data['sektor'] ?? 'genel_uretim');
                    $yeni = YillikCalismaSektorSablonu::uret($this->firma, $this->yil, $sektor, $plan->faaliyetler ?? []);
                    $plan->update(['faaliyetler' => $yeni]);
                    YillikPlanGerceklesme::isle($plan);
                    unset($this->plan, $this->calismaAnalizi);

                    Notification::make()
                        ->title((YillikCalismaSektorSablonu::SEKTORLER[$sektor] ?? 'Sektör').' şablonu uygulandı')
                        ->body(count($yeni).' faaliyet, tehlike sınıfına göre Q1–Q4 dengeli planlandı ve modüllerden G kayıtları işlendi.')
                        ->success()
                        ->send();
                }),

            Action::make('egitimKatilimdanGuncelle')
                ->label("Eğitim Katılım'dan Güncelle")
                ->icon('heroicon-o-arrow-down-on-square-stack')
                ->color('success')
                ->visible(fn () => ! $this->hekimMi() && $this->plan() !== null && $this->sekme === 'egitim')
                ->modalHeading("Eğitim Katılım'dan 4 Bölümü Güncelle")
                ->modalDescription("Eğitim Katılım'da kayıtlı 4 bölümden (Genel, Sağlık, Teknik, İşe ve İşyerine Özgü Riskler) seçtiklerinizi doğrudan Yıllık Eğitim Planı'na aktarın. Eşleşen konulardaki mevcut Planlandı (P) / Gerçekleşti (G) ayları ile 5. Bölüm (Diğer Eğitimler) korunur.")
                ->modalSubmitActionLabel('Güncelle')
                ->modalWidth(Width::TwoExtraLarge)
                ->schema([
                    Select::make('kaynak_id')
                        ->label('Eğitim Katılım Kaynağı')
                        ->options(fn () => $this->egitimKatilimKaynakSecenekleri())
                        ->default(fn () => array_key_first($this->egitimKatilimKaynakSecenekleri()) ?? 'varsayilan')
                        ->searchable()
                        ->required()
                        ->helperText('Firmanın kayıtlı 4 bölümlü Eğitim Katılım formları en yeniden eskiye listelenir; kayıt yoksa güncel Firma / Sektör 4 bölüm şablonu seçilebilir.'),
                    CheckboxList::make('bolumler')
                        ->label('Aktarılacak 4 Bölüm')
                        ->options([
                            'genel' => '1. Genel Konular',
                            'saglik' => '2. Sağlık Konuları',
                            'teknik' => '3. Teknik Konular',
                            'ise_ozgu' => '4. İşe ve İşyerine Özgü Riskler',
                        ])
                        ->default(['genel', 'saglik', 'teknik', 'ise_ozgu'])
                        ->columns(2)
                        ->required()
                        ->minItems(1),
                    Radio::make('islem')
                        ->label('Güncelleme Şekli')
                        ->options([
                            'guncelle' => "Seçili bölümleri Eğitim Katılım'daki konularla güncelle (tamamlanan G ayları korunur)",
                            'ekle' => 'Mevcut konulara dokunmadan yalnızca eksik konuları ekle',
                        ])
                        ->default('guncelle')
                        ->required(),
                ])
                ->action(function (array $data): void {
                    abort_if($this->hekimMi(), 403);
                    $sonuc = $this->egitimKatilimdan4BolumGuncelle(
                        (string) ($data['kaynak_id'] ?? 'varsayilan'),
                        (array) ($data['bolumler'] ?? ['genel', 'saglik', 'teknik', 'ise_ozgu']),
                        (string) ($data['islem'] ?? 'guncelle'),
                    );

                    if (! ($sonuc['ok'] ?? false)) {
                        Notification::make()
                            ->title('Güncelleme yapılamadı')
                            ->body($sonuc['mesaj'] ?? 'Lütfen geçerli bir kaynak ve en az bir bölüm seçin.')
                            ->warning()
                            ->send();

                        return;
                    }

                    $etiketler = [
                        'genel' => '1. Genel',
                        'saglik' => '2. Sağlık',
                        'teknik' => '3. Teknik',
                        'ise_ozgu' => '4. İşe Özgü',
                    ];
                    $guncellenen = collect($sonuc['guncellenen_bolumler'])
                        ->map(fn (string $k) => $etiketler[$k] ?? $k)
                        ->implode(', ');
                    $bos = collect($sonuc['bos_bolumler'])
                        ->map(fn (string $k) => $etiketler[$k] ?? $k)
                        ->implode(', ');

                    $govde = sprintf(
                        'Güncellenen bölümler: %s · %d yeni konu eklendi, %d mevcut konu korundu (toplam %d konu). RG 02.04.2026 süreleri dengelendi.',
                        $guncellenen !== '' ? $guncellenen : '—',
                        $sonuc['eklenen'],
                        $sonuc['korunan'],
                        $sonuc['toplam'],
                    );

                    if ($bos !== '') {
                        $govde .= " Kaynakta konusu boş olan bölümler korundu: {$bos}.";
                    }

                    Notification::make()
                        ->title("Yıllık Eğitim Planı Eğitim Katılım'dan güncellendi")
                        ->body($govde)
                        ->success()
                        ->send();
                }),

            Action::make('otomatikPlanUret')
                ->label('Otomatik Plan Üret')
                ->icon('heroicon-o-sparkles')
                ->color('primary')
                ->outlined()
                ->visible(fn () => ! $this->hekimMi() && $this->plan() !== null && $this->sekme === 'egitim')
                ->requiresConfirmation()
                ->modalHeading('Boş Plan Satırları Otomatik Doldurulsun mu?')
                ->modalDescription('Yalnız boş satırları doldurur; satır başına en fazla 4 P ekler. Mevcut işaretli satırlara ve sözleşme başlangıcından önceki aylara dokunulmaz.')
                ->action(function (): void {
                    abort_if($this->hekimMi(), 403);
                    $plan = $this->plan();
                    if (! $plan) {
                        return;
                    }
                    $alan = $this->sekme === 'egitim' ? 'egitimler' : 'faaliyetler';
                    $sinif = $this->firma?->tehlike_sinifi ?? 'tehlikeli';
                    $adim = match ($sinif) {
                        'cok_tehlikeli' => 1,
                        'tehlikeli' => 2,
                        default => 3,
                    };

                    $satirlar = (array) ($plan->{$alan} ?? []);
                    $kilitAy = method_exists($this, 'kilitAyIndeksi') ? $this->kilitAyIndeksi() : null;
                    $guncellenen = 0;
                    foreach ($satirlar as $idx => $s) {
                        $aylar = array_pad((array) ($s['aylar'] ?? []), 12, 'bos');
                        if (! collect($aylar)->contains(fn ($d) => $d !== 'bos')) {
                            $baslangic = $idx % max(1, $adim);
                            for ($ay = $baslangic; $ay < 12; $ay += max(3, $adim * 2)) {
                                if ($kilitAy !== null && $ay < $kilitAy) {
                                    continue;
                                }
                                $aylar[$ay] = 'planlandi';
                            }
                            $satirlar[$idx]['aylar'] = $aylar;
                            $guncellenen++;
                        }
                    }

                    $plan->forceFill([$alan => $satirlar])->save();
                    unset($this->plan);
                    Notification::make()->title("{$guncellenen} boş satır için otomatik plan üretildi (satır başına en fazla 4 P)")->success()->send();
                }),

            Action::make('plandanDegerlendirmeSenkron')
                ->label('🔄 Plandan Değerlendirmeyi Senkronize Et')
                ->icon('heroicon-o-arrow-path')
                ->color('success')
                ->outlined()
                ->visible(fn () => ! $this->hekimMi() && $this->plan() !== null && $this->sekme === 'degerlendirme')
                ->action(function (): void {
                    abort_if($this->hekimMi(), 403);
                    $plan = $this->plan();
                    if (! $plan) {
                        return;
                    }
                    $planli = 0;
                    $gerceklesen = 0;
                    foreach (['faaliyetler', 'egitimler'] as $alan) {
                        foreach ((array) ($plan->{$alan} ?? []) as $s) {
                            foreach ((array) ($s['aylar'] ?? []) as $d) {
                                if (in_array($d, ['planlandi', 'tamamlandi', 'gerceklesti'], true)) {
                                    $planli++;
                                }
                                if (in_array($d, ['tamamlandi', 'gerceklesti'], true)) {
                                    $gerceklesen++;
                                }
                            }
                        }
                    }
                    $oran = $planli > 0 ? (int) round(($gerceklesen / $planli) * 100) : 0;
                    $yeniSatir = [
                        'tarih' => now()->format('d.m.Y'),
                        'calisma' => $this->yil.' Yılı Plan Gerçekleşme Senkronizasyonu',
                        'yapan_kisi' => Filament::auth()->user()?->name ?: 'İSG Uzmanı',
                        'sonuc' => "Planlanan: {$planli} · Gerçekleşen: {$gerceklesen} · Gerçekleşme Oranı: %{$oran}",
                        'otomatik' => true,
                    ];
                    // Aynı yıl için önceki otomatik senkron satırını güncelle — her tıkta çöp satır birikmesin.
                    $deg = collect((array) ($plan->degerlendirmeler ?? []))
                        ->reject(fn ($satir) => ! empty($satir['otomatik']) && ($satir['calisma'] ?? '') === $yeniSatir['calisma'])
                        ->values()
                        ->all();
                    $deg[] = $yeniSatir;
                    $plan->forceFill(['degerlendirmeler' => $deg])->save();
                    unset($this->plan);

                    Notification::make()
                        ->title("Yıllık Plan → Değerlendirme Senkronize Edildi (%{$oran})")
                        ->body("Planlanan: {$planli} · Gerçekleşen: {$gerceklesen}")
                        ->success()
                        ->send();
                }),

            Action::make('planiKaydet')
                ->label('Planı Kaydet')
                ->icon('heroicon-o-check')
                ->color('gray')
                ->visible(fn () => ! $this->hekimMi() && $this->plan() !== null)
                ->action(fn () => $this->planiKaydet()),

            Action::make('gerceklesmeleriIsle')
                ->label('Tüm Modüllerden G İşle')
                ->icon('heroicon-o-check-badge')
                ->color('info')
                ->outlined()
                ->tooltip('RD, ADEP, Tatbikat, Periyodik Kontrol, Sağlık Muayenesi, Ortam Ölçümü, Kimyasal, PKD, Saha Denetimi, Kontrol Kartı, DÖF, Kurul, Olay, KKD, Toolbox, Taşeron, Atama ve Eğitim kayıtlarından gerçekleşen ayları otomatik G yapar')
                ->visible(fn () => ! $this->hekimMi() && $this->plan() !== null && $this->sekme === 'calisma')
                ->action(function () {
                    abort_if($this->hekimMi(), 403);
                    $sayi = YillikPlanGerceklesme::isle($this->plan());
                    unset($this->plan, $this->calismaAnalizi);

                    Notification::make()
                        ->title($sayi ? $sayi.' plan hücresi modüllerden "Gerçekleşti" işaretlendi' : 'İşlenecek yeni kayıt bulunamadı')
                        ->success()->send();
                }),

            Action::make('egitimKayitlariniIsle')
                ->label('Verilen Eğitimleri İşle')
                ->icon('heroicon-o-academic-cap')
                ->color('gray')
                ->tooltip('Bu yıl Eğitim Katılım ile kaydedilen temel İSG eğitimlerinin konularını, eğitim ayına "Gerçekleşti" olarak işler')
                ->visible(fn () => ! $this->hekimMi() && $this->plan() !== null && $this->sekme === 'egitim')
                ->requiresConfirmation()
                ->modalHeading('Verilen eğitimler plana işlensin mi?')
                ->modalDescription('Bu yıl kaydedilmiş temel İSG eğitimlerinde işlenen konular, eğitimin yapıldığı aya "Gerçekleşti" olarak işaretlenir. Diğer hücrelere dokunulmaz.')
                ->modalSubmitActionLabel('İşle')
                ->action(function () {
                    abort_if($this->hekimMi(), 403);
                    $sayi = EgitimKonulari::kayitlariPlanaIsle($this->plan());
                    unset($this->plan);

                    Notification::make()
                        ->title($sayi ? $sayi.' plan hücresi "Gerçekleşti" işaretlendi' : 'İşlenecek yeni eğitim bulunamadı')
                        ->body($sayi ? null : 'Bu yılın eğitim kayıtları planda zaten işli.')
                        ->success()->send();
                }),

        ];
    }

    /** Değerlendirme / çalışma / eğitim planı çıktı grupları (PDF, Excel, Word, ZIP, WhatsApp). */
    protected function ciktiEylemleri(): array
    {
        return [
            // Yıllık Değerlendirme Raporu çıktı grubu: PDF + Excel (Form/YDR) + Word (.docx) + WhatsApp
            ActionGroup::make([
                Action::make('pdf')
                    ->label('PDF İndir (A4 Yatay)')
                    ->icon('heroicon-o-document-arrow-down')
                    ->color('danger')
                    ->modalHeading('Yıllık Değerlendirme Raporu — PDF Çıktısı')
                    ->modalSubmitActionLabel('PDF İndir')
                    ->schema([ImzaSecenegi::alan()->inline()])
                    ->action(fn (array $data) => YillikPlanUretici::pdf($this->plan(), ImzaSecenegi::secili($data))),

                Action::make('degerlendirmeExcel')
                    ->label('Excel İndir (Form / İSG-YDR-01)')
                    ->icon('heroicon-o-table-cells')
                    ->color('success')
                    ->modalHeading('Yıllık Değerlendirme Raporu — Excel Çıktısı')
                    ->modalSubmitActionLabel('Excel İndir')
                    ->schema([
                        Radio::make('bicim')
                            ->label('Biçim')
                            ->options([
                                'form' => 'İSG Plan ve Değerlendirme Formu (tek sayfa, 19 çalışma satırı)',
                                'ydr' => 'İSG-YDR-01 (4 sayfa yatay, 36 satır — bu sayfadaki satırlarla)',
                            ])
                            ->default('form')
                            ->required(),
                        static::hazirlanmaTarihiAlani()->label('Rapor Tarihi'),
                        ImzaSecenegi::alan()->inline(),
                    ])
                    ->action(fn (array $data) => ($data['bicim'] ?? 'form') === 'ydr'
                        ? YillikDegerlendirmeExcelUretici::excel($this->plan(), static::secilenTarih($data))
                        : YillikDegerlendirmeFormUretici::excel($this->firma, $this->yil, static::secilenTarih($data), ImzaSecenegi::secili($data))),

                Action::make('degerlendirmeWord')
                    ->label('Word İndir (.docx)')
                    ->icon('heroicon-o-document-text')
                    ->color('info')
                    ->modalHeading('Yıllık Değerlendirme Raporu — Word (.docx)')
                    ->modalSubmitActionLabel('Word İndir')
                    ->schema([static::hazirlanmaTarihiAlani()->label('Rapor Tarihi'), ImzaSecenegi::alan()->inline()])
                    ->action(fn (array $data) => YillikDegerlendirmeBelgeUretici::word($this->plan(), ImzaSecenegi::secili($data), static::secilenTarih($data))),

                Action::make('degerlendirmeWhatsapp')
                    ->label('WhatsApp ile Gönder')
                    ->icon('heroicon-o-chat-bubble-left-right')
                    ->color('success')
                    ->visible(fn () => ! $this->hekimMi() && $this->firma && IsverenWhatsApp::telefon($this->firma) !== null)
                    ->action(function (): void {
                        $ycp = $this->plan()->calismaAnalizi();
                        $yep = $this->plan()->egitimAnalizi();
                        $ydr = $this->plan()->degerlendirmeAnalizi();
                        $mesaj = "Sayın {$this->firma->unvan} Yetkilisi,\n\n"
                            ."{$this->yil} Yılı İSG Yıllık Değerlendirme Raporu özeti ({$this->plan()->belgeNo('degerlendirme')}):\n"
                            .'• Yıllık Çalışma Planı: '.($ycp['oran'] !== null ? '%'.$ycp['oran'] : '—')." ({$ycp['gerceklesen']} G / {$ycp['planlanan_toplam']} P)\n"
                            .'• Yıllık Eğitim Planı: '.($yep['oran'] !== null ? '%'.$yep['oran'] : '—')." ({$yep['gerceklesen']} G / {$yep['planlanan_toplam']} P)\n"
                            ."• Sistemden Otomatik Dolan: {$ydr['otomatik']} / {$ydr['toplam']} satır (%{$ydr['doluluk_orani']})\n\nMEHSE İSG";
                        $url = IsverenWhatsApp::url($this->firma, $mesaj);
                        $this->js('window.open('.json_encode($url).', "_blank")');
                    }),
            ])
                ->label('Çıktı Al')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('success')
                ->button()
                ->visible(fn () => $this->plan() !== null && $this->sekme === 'degerlendirme'),

            // Yıllık Çalışma Planı çıktı grubu: PDF + Word + İmzalı/İmzasız Excel + Tüm Firmalar ZIP + WhatsApp
            ActionGroup::make([
                Action::make('calismaPdf')
                    ->label('PDF İndir (A4 Yatay)')
                    ->icon('heroicon-o-document-arrow-down')
                    ->color('danger')
                    ->modalHeading('Yıllık Çalışma Planı — PDF Çıktısı')
                    ->modalSubmitActionLabel('PDF İndir')
                    ->schema([static::hazirlanmaTarihiAlani(), ImzaSecenegi::alan()->inline()])
                    ->action(fn (array $data) => YillikCalismaBelgeUretici::pdf($this->plan(), ImzaSecenegi::secili($data), static::secilenTarih($data))),

                Action::make('calismaExcel')
                    ->label('Excel İndir (A4 Yatay)')
                    ->icon('heroicon-o-table-cells')
                    ->color('success')
                    ->modalHeading('Yıllık Çalışma Planı — Excel Çıktısı')
                    ->modalSubmitActionLabel('Excel İndir')
                    ->schema([static::hazirlanmaTarihiAlani(), ImzaSecenegi::alan()->inline()])
                    ->action(fn (array $data) => YillikPlanExcelUretici::calisma($this->plan(), static::secilenTarih($data), ImzaSecenegi::secili($data))),

                Action::make('calismaWord')
                    ->label('Word İndir (.docx)')
                    ->icon('heroicon-o-document-text')
                    ->color('info')
                    ->modalHeading('Yıllık Çalışma Planı — Word (.docx)')
                    ->modalSubmitActionLabel('Word İndir')
                    ->schema([static::hazirlanmaTarihiAlani(), ImzaSecenegi::alan()->inline()])
                    ->action(fn (array $data) => YillikCalismaBelgeUretici::word($this->plan(), ImzaSecenegi::secili($data), static::secilenTarih($data))),

                Action::make('tumFirmalarCalismaZip')
                    ->label('Tüm Firmalar ZIP')
                    ->icon('heroicon-o-folder-arrow-down')
                    ->color('primary')
                    ->modalHeading('Tüm Aktif Firmalar — Yıllık Çalışma Planı Paketi (ZIP)')
                    ->modalDescription('Her aktif firmanız için ayrı klasör açılır ve seçilen yılın Yıllık Çalışma Planı (PDF ve/veya Excel) içine konur.')
                    ->modalSubmitActionLabel('Klasörlü ZIP İndir')
                    ->schema([
                        Select::make('hedef_yil')
                            ->label('Plan Yılı')
                            ->options(collect(range(now()->year - 1, now()->year + 2))->mapWithKeys(fn (int $y) => [$y => (string) $y])->all())
                            ->default(fn () => $this->yil)
                            ->required(),
                        Select::make('format')
                            ->label('Dosya Formatı')
                            ->options([
                                'pdf_excel' => 'PDF + Excel (Birlikte)',
                                'pdf' => 'Yalnız PDF (A4 Yatay)',
                                'excel' => 'Yalnız Excel (.xlsx)',
                            ])
                            ->default('pdf_excel')
                            ->required(),
                        DatePicker::make('hazirlanma_tarihi')
                            ->label('Hazırlanma Tarihi')
                            ->default(fn () => static::varsayilanHazirlanmaTarihi($this->yil))
                            ->native(false)
                            ->displayFormat('d.m.Y')
                            ->required(),
                        ImzaSecenegi::alan()->inline(),
                    ])
                    ->action(function (array $data) {
                        $firmalar = Firma::query()
                            ->calismaPortfoyu()
                            ->where('aktif', true)
                            ->orderBy('unvan')
                            ->get();

                        if ($firmalar->isEmpty()) {
                            Notification::make()->title('Aktif firma bulunamadı')->warning()->send();

                            return null;
                        }

                        $hedefYil = (int) ($data['hedef_yil'] ?? $this->yil);
                        $sonuc = YillikPlanTopluIndirme::tumFirmalarCalismaZip(
                            $firmalar,
                            $hedefYil,
                            static::secilenTarih($data),
                            ImzaSecenegi::secili($data),
                            (string) ($data['format'] ?? 'pdf_excel'),
                        );
                        $zip = $sonuc['zip_yolu'];

                        return response()->streamDownload(function () use ($zip) {
                            echo file_get_contents($zip);
                            @unlink($zip);
                        }, "tum-firmalar-yillik-calisma-planlari-{$hedefYil}.zip", ['Content-Type' => 'application/zip']);
                    }),

                Action::make('calismaWhatsapp')
                    ->label('WhatsApp ile Gönder')
                    ->icon('heroicon-o-chat-bubble-left-right')
                    ->color('success')
                    ->visible(fn () => ! $this->hekimMi() && $this->firma && IsverenWhatsApp::telefon($this->firma) !== null)
                    ->action(function (): void {
                        $analiz = $this->plan()->calismaAnalizi();
                        $mesaj = "Sayın {$this->firma->unvan} Yetkilisi,\n\n"
                            ."{$this->yil} Yılı İSG Yıllık Çalışma Planı güncel özeti ({$this->plan()->belgeNo('calisma')}):\n"
                            ."• Toplam Faaliyet: {$analiz['satir_sayisi']} madde\n"
                            ."• Yıllık Planlı: {$analiz['planlanan_toplam']} · Gerçekleşen: {$analiz['gerceklesen']}\n"
                            ."• Geciken / Takip Bekleyen: {$analiz['geciken']}\n"
                            .'• Gerçekleşme Oranı: '.($analiz['oran'] !== null ? '%'.$analiz['oran'] : '—')."\n"
                            ."• Geçerlilik: 31.12.{$this->yil}\n\nMEHSE İSG";
                        $url = IsverenWhatsApp::url($this->firma, $mesaj);
                        $this->js('window.open('.json_encode($url).', "_blank")');
                    }),
            ])
                ->label('Çıktı Al')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('success')
                ->button()
                ->visible(fn () => $this->plan() !== null && $this->sekme === 'calisma'),

            // Yıllık Eğitim Planı çıktı grubu: PDF + Excel + Word (.docx) + Tüm Firmalar ZIP + WhatsApp
            ActionGroup::make([
                Action::make('egitimPdf')
                    ->label('PDF İndir (A4 Yatay)')
                    ->icon('heroicon-o-document-arrow-down')
                    ->color('danger')
                    ->modalHeading('Yıllık Eğitim Planı — PDF Çıktısı')
                    ->modalSubmitActionLabel('PDF İndir')
                    ->schema([static::hazirlanmaTarihiAlani(), ImzaSecenegi::alan()->inline()])
                    ->action(fn (array $data) => YillikEgitimBelgeUretici::pdf($this->plan(), ImzaSecenegi::secili($data), static::secilenTarih($data))),

                Action::make('egitimExcel')
                    ->label('Excel İndir (A4 Yatay)')
                    ->icon('heroicon-o-table-cells')
                    ->color('success')
                    ->modalHeading('Yıllık Eğitim Planı — Excel Çıktısı')
                    ->modalSubmitActionLabel('Excel İndir')
                    ->schema([static::hazirlanmaTarihiAlani(), ImzaSecenegi::alan()->inline()])
                    ->action(fn (array $data) => YillikPlanExcelUretici::egitim($this->plan(), ImzaSecenegi::secili($data), static::secilenTarih($data))),

                Action::make('egitimWord')
                    ->label('Word İndir (.docx)')
                    ->icon('heroicon-o-document-text')
                    ->color('info')
                    ->modalHeading('Yıllık Eğitim Planı — Word (.docx)')
                    ->modalSubmitActionLabel('Word İndir')
                    ->schema([static::hazirlanmaTarihiAlani(), ImzaSecenegi::alan()->inline()])
                    ->action(fn (array $data) => YillikEgitimBelgeUretici::word($this->plan(), ImzaSecenegi::secili($data), static::secilenTarih($data))),

                Action::make('tumFirmalarEgitimZip')
                    ->label('Tüm Firmalar (Klasörlü ZIP)')
                    ->icon('heroicon-o-folder-arrow-down')
                    ->color('primary')
                    ->modalHeading('Tüm Firmalar — Klasörlü Yıllık Eğitim Planı Paketi (ZIP)')
                    ->modalDescription('Her aktif firmanız için ayrı klasör açılır ve o yılın Yıllık Eğitim Planı Excel dosyası içine konur. Yeni yıl planı yoksa bir önceki yılın (ör. 2026) 4. bölümü ve Online/Yüz Yüze dağılımı otomatik aktarılır.')
                    ->modalSubmitActionLabel('Klasörlü ZIP İndir')
                    ->schema([
                        Select::make('hedef_yil')
                            ->label('Plan Yılı')
                            ->options(collect(range(now()->year, now()->year + 2))->mapWithKeys(fn (int $y) => [$y => (string) $y])->all())
                            ->default(fn () => max($this->yil, now()->year + 1))
                            ->required(),
                        DatePicker::make('hazirlanma_tarihi')
                            ->label('Hazırlanma Tarihi')
                            ->default(fn () => static::varsayilanHazirlanmaTarihi(max($this->yil, now()->year + 1)))
                            ->native(false)
                            ->displayFormat('d.m.Y')
                            ->required(),
                        Toggle::make('onceki_yildan_aktar')
                            ->label('Yeni yıl planı boşsa önceki yıldaki (ör. 2026) 4. bölümü ve karma modu aktar')
                            ->default(true),
                        ImzaSecenegi::alan()->inline(),
                    ])
                    ->action(function (array $data) {
                        $firmalar = Firma::query()
                            ->calismaPortfoyu()
                            ->where('aktif', true)
                            ->orderBy('unvan')
                            ->get();

                        if ($firmalar->isEmpty()) {
                            Notification::make()->title('Aktif firma bulunamadı')->warning()->send();

                            return null;
                        }

                        $hedefYil = (int) ($data['hedef_yil'] ?? $this->yil);
                        $sonuc = YillikPlanTopluIndirme::tumFirmalarEgitimZip(
                            $firmalar,
                            $hedefYil,
                            static::secilenTarih($data),
                            ImzaSecenegi::secili($data),
                            (bool) ($data['onceki_yildan_aktar'] ?? true),
                        );
                        $zip = $sonuc['zip_yolu'];

                        return response()->streamDownload(function () use ($zip) {
                            echo file_get_contents($zip);
                            @unlink($zip);
                        }, "tum-firmalar-yillik-egitim-planlari-{$hedefYil}.zip", ['Content-Type' => 'application/zip']);
                    }),

                Action::make('egitimWhatsapp')
                    ->label('WhatsApp ile Gönder')
                    ->icon('heroicon-o-chat-bubble-left-right')
                    ->color('success')
                    ->visible(fn () => ! $this->hekimMi() && $this->firma && IsverenWhatsApp::telefon($this->firma) !== null)
                    ->action(function (): void {
                        $analiz = $this->plan()->egitimAnalizi();
                        $ozet = YillikEgitimPlanlayici::ozet($this->plan()->egitimler ?? [], $this->firma);
                        $mesaj = "Sayın {$this->firma->unvan} Yetkilisi,\n\n"
                            ."{$this->yil} Yılı İSG Yıllık Eğitim Planı özeti ({$this->plan()->belgeNo('egitim')}):\n"
                            .'• RG 02.04.2026 Süre: '.YillikEgitimPlanlayici::saatMetni($ozet['ilk_toplam']).' ('.YillikEgitimPlanlayici::saatMetni($ozet['ilk_online']).' Online + '.YillikEgitimPlanlayici::saatMetni($ozet['ilk_yuz_yuze'])." Yüz Yüze)\n"
                            ."• Toplam Konu: {$analiz['satir_sayisi']} · Planlı: {$analiz['planlanan_toplam']} · Gerçekleşen: {$analiz['gerceklesen']}\n"
                            .'• Gerçekleşme Oranı: '.($analiz['oran'] !== null ? '%'.$analiz['oran'] : '—')."\n"
                            ."• Geçerlilik: 31.12.{$this->yil}\n\nMEHSE İSG";
                        $url = IsverenWhatsApp::url($this->firma, $mesaj);
                        $this->js('window.open('.json_encode($url).', "_blank")');
                    }),
            ])
                ->label('Çıktı Al')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('success')
                ->button()
                ->visible(fn () => $this->plan() !== null && $this->sekme === 'egitim'),

        ];
    }

    /** Toplu indirme, diğer firmalara uyarlama, önceki yıldan kopyalama, Excel içe aktarma. */
    protected function aktarimEylemleri(): array
    {
        return [
            Action::make('topluIndir')
                ->label('3 Planı Birlikte İndir')
                ->icon('heroicon-o-archive-box-arrow-down')
                ->color('success')
                ->tooltip('Yıllık Çalışma Planı, Yıllık Eğitim Planı ve Yıllık Değerlendirme Raporu tek ZIP dosyasında iner')
                ->visible(fn () => $this->plan() !== null)
                ->modalHeading(fn () => $this->yil.' yıllık planlarını birlikte indir')
                ->modalDescription('Üç belge tek ZIP dosyasında iner. Her belgenin hazırlanma tarihini ayrı girebilirsiniz.')
                ->modalSubmitActionLabel('İndir')
                ->modalWidth(Width::ThreeExtraLarge)
                ->schema([
                    // Tarihler yan yana: pencere kısa kalır, dizüstü ekranda kaydırma gerekmez.
                    Grid::make(['default' => 1, 'md' => 3])->schema([
                        static::hazirlanmaTarihiAlani('calisma_tarihi')->label('Çalışma Planı tarihi')->helperText(null),
                        static::hazirlanmaTarihiAlani('egitim_tarihi')->label('Eğitim Planı tarihi')->helperText(null),
                        static::hazirlanmaTarihiAlani('degerlendirme_tarihi')->label('Değerlendirme Raporu tarihi')->helperText(null),
                    ]),
                    Radio::make('bicim')
                        ->label('Değerlendirme raporu biçimi')
                        ->options([
                            'form' => 'İSG Plan ve Değerlendirme Formu (tek sayfa)',
                            'ydr' => 'İSG-YDR-01 (4 sayfa, yatay)',
                        ])
                        ->default('form')
                        ->inline()
                        ->required(),
                    ImzaSecenegi::alan()->inline(),
                ])
                ->action(fn (array $data) => YillikPlanTopluIndirme::indir(
                    $this->plan(),
                    static::secilenTarih($data, 'calisma_tarihi'),
                    static::secilenTarih($data, 'egitim_tarihi'),
                    static::secilenTarih($data, 'degerlendirme_tarihi'),
                    ($data['bicim'] ?? 'form') === 'ydr' ? 'ydr' : 'form',
                    ImzaSecenegi::secili($data),
                )),

            ActionGroup::make([
                Action::make('digerFirmalaraUyarla')
                    ->label('Diğer Firmalara Uyarla')
                    ->icon('heroicon-o-document-duplicate')
                    ->color('gray')
                    ->tooltip('Bu firmanın yıllık planlarını seçtiğiniz firmalara, her firmanın bilgilerine göre uyarlayarak kopyalar')
                    ->visible(fn () => $this->plan() !== null)
                    ->modalHeading(fn () => ($this->firma?->secimEtiketi() ?? '').' — '.$this->yil.' planlarını diğer firmalara uyarla')
                    ->modalDescription('Seçtiğiniz firmaların bu yıla ait seçili bölümleri, bu firmadaki planla değiştirilir. '
                        .'Her firmada: sözleşme başlangıcından önceki aylar boş kalır, İSG Kurulu ayları çalışan sayısı ve tehlike sınıfına göre yerleşir, '
                        .'gerçekleşenler o firmanın kendi kayıtlarından işlenir, değerlendirmede elle yazdığınız satırlar firma adı değiştirilerek kopyalanır. '
                        .'İnşaat firmaları önceden seçili gelir.')
                    ->modalWidth(Width::TwoExtraLarge)
                    ->modalSubmitActionLabel('Uyarla')
                    ->schema([
                        CheckboxList::make('bolumler')
                            ->label('Kopyalanacak bölümler')
                            ->options(YillikPlanUyarlayici::BOLUMLER)
                            ->default(array_keys(YillikPlanUyarlayici::BOLUMLER))
                            ->required(),
                        CheckboxList::make('firmalar')
                            ->label('Hedef firmalar')
                            ->options(fn () => $this->uyarlanabilirFirmalar())
                            ->default(fn () => $this->insaatFirmaIdleri())
                            ->searchable()
                            ->bulkToggleable()
                            ->required(),
                    ])
                    ->action(function (array $data): void {
                        abort_if($this->hekimMi(), 403);
                        $kaynak = $this->plan();
                        if (! $kaynak) {
                            return;
                        }

                        $hedefler = Firma::query()
                            ->calismaPortfoyu()
                            ->whereKeyNot($this->firmaId)
                            ->whereKey(array_map('intval', (array) ($data['firmalar'] ?? [])))
                            ->get();
                        $bolumler = array_values(array_intersect((array) ($data['bolumler'] ?? []), array_keys(YillikPlanUyarlayici::BOLUMLER)));

                        foreach ($hedefler as $hedef) {
                            YillikPlanUyarlayici::uyarla($kaynak, $hedef, $bolumler);
                        }

                        Notification::make()
                            ->title($hedefler->count().' firmaya uyarlandı')
                            ->body($hedefler->map(fn (Firma $f) => $f->secimEtiketi())->implode(', '))
                            ->success()
                            ->send();
                    }),

                Action::make('oncekiYildanKopyala')
                    ->label('Önceki Yıldan Kopyala')
                    ->icon('heroicon-o-arrow-uturn-left')
                    ->color('gray')
                    ->tooltip(fn () => ($this->yil - 1).' yılındaki özel satırları ve planlanan ayları '.$this->yil.' yılına aktarır')
                    ->visible(fn () => $this->plan() !== null && in_array($this->sekme, ['calisma', 'egitim'], true))
                    ->requiresConfirmation()
                    ->modalHeading(fn () => ($this->yil - 1).' Yılı Planından '.$this->yil.' Yılına Kopyala')
                    ->modalDescription(fn () => 'Bu firmanın '.($this->yil - 1).' yılına ait '.($this->sekme === 'egitim' ? 'Yıllık Eğitim Planı' : 'Yıllık Çalışma Planı')
                        .' satırları ve planlanan ayları '.$this->yil.' yılına kopyalanır (geçen yılın "Gerçekleşti" işaretleri yeni yılda "Planlandı" olarak aktarılır).')
                    ->modalSubmitActionLabel('Kopyala')
                    ->action(function (): void {
                        abort_if($this->hekimMi(), 403);
                        $hedef = $this->plan();
                        if (! $hedef || ! $this->firma) {
                            return;
                        }

                        $onceki = YillikPlanModel::where('firma_id', $this->firma->id)
                            ->where('yil', $this->yil - 1)
                            ->first();

                        if (! $onceki) {
                            Notification::make()
                                ->title(($this->yil - 1).' yılına ait kayıtlı bir plan bulunamadı')
                                ->warning()->send();

                            return;
                        }

                        $alan = $this->sekme === 'egitim' ? 'egitimler' : 'faaliyetler';
                        $satirlar = YillikPlanGecisServisi::satirlariYeniYilaHazirla(
                            (array) ($onceki->{$alan} ?? []),
                            $this->firma->planKilitAyIndeksi($this->yil),
                        );

                        if (! $satirlar) {
                            Notification::make()->title('Önceki yıl planında kopyalanacak satır yok')->warning()->send();

                            return;
                        }

                        $hedef->update([$alan => $satirlar]);
                        unset($this->plan, $this->calismaAnalizi);
                        $this->gerceklesmeleriIsle();

                        Notification::make()
                            ->title(($this->yil - 1).' yılı planı '.$this->yil.' yılına kopyalandı')
                            ->body(count($satirlar).' satır aktarıldı.')
                            ->success()->send();
                    }),

                Action::make('sablonuUygula')
                    ->label('Standart Şablonu Uygula')
                    ->icon('heroicon-o-arrow-path')
                    ->color('gray')
                    ->visible(fn () => $this->plan() !== null && in_array($this->sekme, ['calisma', 'egitim'], true))
                    ->requiresConfirmation()
                    ->modalHeading('Standart şablon uygulansın mı?')
                    ->modalDescription(fn () => 'Bu plandaki ('.($this->sekme === 'egitim' ? 'eğitim planı' : 'çalışma planı').') tüm satırlar standart şablonla değiştirilecek: '
                        .($this->sekme === 'egitim'
                            ? '5 bölümlü eğitim planı (4. bölüm "İşe ve İşyerine Özgü Riskler" yalnız inşaat firmalarında dolu gelir).'
                            : '36 faaliyet; ana konu, periyot, sorumlu ve mevzuat/kayıt notlarıyla.')
                        .' Sözleşme başlangıcından önceki aylar boş bırakılır.')
                    ->modalSubmitActionLabel('Uygula')
                    ->action(function (): void {
                        abort_if($this->hekimMi(), 403);
                        $p = $this->plan();
                        if (! $p || ! $this->firma) {
                            return;
                        }
                        $icerik = YillikPlanSablonu::icerik($this->firma, $this->yil);
                        $alan = $this->sekme === 'egitim' ? 'egitimler' : 'faaliyetler';
                        $p->update([$alan => $icerik[$alan]]);
                        unset($this->plan, $this->calismaAnalizi);

                        Notification::make()->title('Standart şablon uygulandı')->success()->send();
                    }),

                Action::make('excelYukleCalisma')
                    ->label('Excel’den Yükle')->tooltip('Çalışma Planı Excel’den Yükle')
                    ->icon('heroicon-o-arrow-up-tray')
                    ->color('gray')
                    ->visible(fn () => ! $this->hekimMi() && $this->plan() !== null && $this->sekme === 'calisma')
                    ->modalDescription('Kendi Yıllık Çalışma Planı Excel’inizi yükleyin. Satırlar isimle eşleştirilir: mevcut satır varsa ayları güncellenir, yoksa eklenir. Atanmış uzman öncesindeki aylar işaretlenmez.')
                    ->modalSubmitActionLabel('Yükle')
                    ->schema([static::dosyaAlani()])
                    ->action(fn (array $data) => $this->exceliIsle($data['dosya'], 'faaliyetler')),

                Action::make('excelYukleEgitim')
                    ->label('Eğitim Planı Excel’den Yükle')
                    ->icon('heroicon-o-arrow-up-tray')
                    ->color('gray')
                    ->visible(fn () => ! $this->hekimMi() && $this->plan() !== null && $this->sekme === 'egitim')
                    ->modalDescription('Kendi Yıllık Eğitim Planı Excel’inizi yükleyin (12 ay × 4 hafta düzeni desteklenir, ay bazına indirilir). Satırlar isimle eşleştirilir.')
                    ->modalSubmitActionLabel('Yükle')
                    ->schema([static::dosyaAlani()])
                    ->action(fn (array $data) => $this->exceliIsle($data['dosya'], 'egitimler')),
            ])
                ->label('Şablon / İşlemler')
                ->icon('heroicon-o-ellipsis-horizontal-circle')
                ->color('gray')
                ->button()
                ->visible(fn () => ! $this->hekimMi() && $this->plan() !== null),

            Action::make('degerlendirmeSistemdenDoldur')
                ->label('Sistemden Yenile')
                ->icon('heroicon-o-sparkles')
                ->color('primary')
                ->visible(fn () => ! $this->hekimMi() && $this->plan() !== null && $this->sekme === 'degerlendirme')
                ->modalHeading('Değerlendirmeyi sistem kayıtlarından yenile')
                ->modalDescription(fn () => 'Dönem: '.($this->firma ? YillikDegerlendirmeVerisi::donemMetni($this->firma, $this->yil) : '—')
                    .' (atandığınız tarih → yıl sonu). Risk değerlendirmesi, muayeneler, sağlık gözetimi, eğitimler, acil durum, tatbikat, ekipman kontrolleri, saha denetimi, DÖF, olaylar, KKD, kimyasallar, kurul ve görevlendirme kayıtlarından Tarih / Dönem ve Sonuç alanları yazılır. Kaydı olmayan satırlar şablon metniyle kalır.')
                ->schema([
                    Toggle::make('ustune_yaz')->label('Elle düzenlediğim satırların da üzerine yaz')->default(false),
                ])
                ->modalSubmitActionLabel('Yenile')
                ->action(function (array $data): void {
                    abort_if($this->hekimMi(), 403);
                    $p = $this->plan();

                    if (! $p) {
                        return;
                    }

                    $sonuc = YillikDegerlendirmeVerisi::planiDoldur($this->firma, $this->yil, $p->degerlendirmeler ?? [], (bool) ($data['ustune_yaz'] ?? false));
                    $p->update(['degerlendirmeler' => $sonuc['satirlar']]);
                    $this->ydRevizyon++;
                    unset($this->plan);

                    $bildirim = Notification::make()->title($sonuc['doldurulan'] > 0
                        ? $sonuc['doldurulan'].' satır sistem kayıtlarından dolduruldu'
                        : 'Bu dönem için eşleşen sistem kaydı bulunamadı');
                    ($sonuc['doldurulan'] > 0 ? $bildirim->success() : $bildirim->warning())->send();
                }),
        ];
    }

    private static function dosyaAlani(): FileUpload
    {
        return FileUpload::make('dosya')
            ->label('Excel dosyası (.xlsx / .xls)')
            ->disk('local')
            ->directory('excel-ice-aktarim')
            ->acceptedFileTypes([
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'application/vnd.ms-excel',
            ])
            ->maxSize(15360)
            ->required();
    }

    /** @param  'faaliyetler'|'egitimler'  $tip */
    private function exceliIsle(string $dosya, string $tip): void
    {
        abort_if($this->hekimMi(), 403);

        $p = $this->plan();

        if (! $p) {
            return;
        }

        $yol = Storage::disk('local')->path($dosya);

        try {
            $sonuc = YillikPlanExcelIceAktarici::iceAktar($yol, $p, $tip);
        } catch (Throwable $e) {
            Notification::make()->title('Dosya işlenemedi')->body($e->getMessage())->danger()->send();

            return;
        } finally {
            Storage::disk('local')->delete($dosya);
        }

        unset($this->plan);

        if ($sonuc['hatalar']) {
            Notification::make()->title('İçe aktarma tamamlanamadı')->body(implode(' ', $sonuc['hatalar']))->danger()->send();

            return;
        }

        Notification::make()
            ->title('Excel içe aktarıldı')
            ->body("{$sonuc['eklenen']} satır eklendi, {$sonuc['guncellenen']} satır güncellendi.")
            ->success()
            ->send();
    }
}
