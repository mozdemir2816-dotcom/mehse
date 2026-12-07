<?php

namespace App\Filament\Pages\Concerns;

use App\Filament\Pages\IseOzguEgitimKonulari;
use App\Filament\Pages\YillikPlan\YillikCalismaPlani;
use App\Filament\Pages\YillikPlan\YillikDegerlendirmeRaporu;
use App\Filament\Pages\YillikPlan\YillikEgitimPlani;
use App\Filament\Support\ImzaSecenegi;
use App\Models\Firma;
use App\Models\IseOzguEgitimKonusu;
use App\Models\YillikPlan as YillikPlanModel;
use App\Support\EgitimIcerikOlusturucu;
use App\Support\EgitimKonulari;
use App\Support\GeminiIseOzguEgitimUretici;
use App\Support\IsKalemiKutuphanesi;
use App\Support\IseOzguEgitimKutuphanesi;
use App\Support\IseOzguSenkron;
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
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Support\Enums\Width;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Throwable;
use UnitEnum;

/**
 * [M5] YillikPlanlar: Yıllık Değerlendirme Raporu (YDR) ve İşe Özgü Eğitim AI/Kütüphane aksiyonları.
 */
trait YillikPlanDegerlendirmeVeAi
{
    /*
    |--------------------------------------------------------------------------
    | Yıllık Değerlendirme Raporu (ay matrisi yok, satır bazlı serbest metin)
    |--------------------------------------------------------------------------
    */

    public function ydFiltreTemizle(): void
    {
        $this->ydFiltre = 'hepsi';
        $this->ydArama = '';
    }

    /** @return array<int, array<string, mixed>> */
    public function filtreliDegerlendirmeler(): array
    {
        $p = $this->plan();
        if (! $p) {
            return [];
        }

        $ara = mb_strtolower(str_replace(['İ', 'I'], ['i', 'ı'], trim($this->ydArama)), 'UTF-8');
        $sonuc = [];

        foreach (($p->degerlendirmeler ?? []) as $i => $d) {
            if (($d['tur'] ?? 'calisma') === 'genel') {
                continue;
            }

            $otomatik = ! empty($d['otomatik']);
            $elle = ! $otomatik && ! empty($d['elle']);
            $sablon = ! $otomatik && ! $elle;

            if ($this->ydFiltre !== 'hepsi') {
                $uygun = match ($this->ydFiltre) {
                    'otomatik' => $otomatik,
                    'elle' => $elle,
                    'sablon' => $sablon,
                    default => true,
                };
                if (! $uygun) {
                    continue;
                }
            }

            if ($ara !== '') {
                $metin = mb_strtolower(str_replace(['İ', 'I'], ['i', 'ı'], implode(' ', [
                    $d['calisma'] ?? '', $d['yapan_kisi'] ?? '', $d['yontem'] ?? '', $d['sonuc'] ?? '', $d['tarih'] ?? '',
                ])), 'UTF-8');
                if (! str_contains($metin, $ara)) {
                    continue;
                }
            }

            $sonuc[$i] = $d;
        }

        return $sonuc;
    }

    /** YDR sayfasındaki "Verilerimi Getir" hızlı yenileme butonu (elle düzenlemeleri korur). */
    public function degerlendirmeSistemdenHizliYenile(): void
    {
        $p = $this->plan();
        if (! $p || ! $this->firma) {
            return;
        }

        $sonuc = YillikDegerlendirmeVerisi::planiDoldur($this->firma, $this->yil, $p->degerlendirmeler ?? [], false);
        $p->update(['degerlendirmeler' => $sonuc['satirlar']]);
        $this->ydRevizyon++;
        unset($this->plan);

        Notification::make()
            ->title($sonuc['doldurulan'] > 0
                ? $sonuc['doldurulan'].' satır sistem kayıtlarından güncellendi'
                : 'Bu dönem için yeni sistem kaydı bulunamadı')
            ->color($sonuc['doldurulan'] > 0 ? 'success' : 'info')
            ->send();
    }

    public function degerlendirmeGuncelle(int $index, string $alan, string $deger): void
    {
        $p = $this->plan();
        $degerlendirmeler = $p?->degerlendirmeler ?? [];

        if (! $p || ! isset($degerlendirmeler[$index]) || ! in_array($alan, ['calisma', 'tarih', 'yapan_kisi', 'tekrar_sayisi', 'yontem', 'sonuc'], true)) {
            return;
        }

        $degerlendirmeler[$index][$alan] = $deger;
        // Elle değiştirilen satır artık otomatik yenilemede ezilmez ve "Elle" olarak işaretlenir.
        $degerlendirmeler[$index]['elle'] = true;
        $degerlendirmeler[$index]['otomatik'] = false;
        $p->update(['degerlendirmeler' => $degerlendirmeler]);
        unset($this->plan);
    }

    /** Elle düzenlenen satırı tekrar sistem kayıtlarından doldurur. */
    public function degerlendirmeOtomatigeDondur(int $index): void
    {
        $p = $this->plan();
        $satirlar = $p?->degerlendirmeler ?? [];

        if (! $p || ! isset($satirlar[$index])) {
            return;
        }

        $anahtar = $satirlar[$index]['anahtar'] ?? null;
        $sablon = collect(YillikDegerlendirmeVerisi::sablonSatirlari())->firstWhere('anahtar', $anahtar);
        $satirlar[$index] = $sablon ?? [...$satirlar[$index], 'elle' => false];
        $p->update(['degerlendirmeler' => YillikDegerlendirmeVerisi::planiDoldur($this->firma, $this->yil, $satirlar)['satirlar']]);
        $this->ydRevizyon++;
        unset($this->plan);
    }

    public function degerlendirmeEkle(): void
    {
        $p = $this->plan();

        if (! $p || blank($this->yeniDegerlendirmeCalisma)) {
            return;
        }

        $degerlendirmeler = $p->degerlendirmeler ?? [];
        // Ek çalışma satırı "Genel sonuç" bölümünden önce girer.
        $konum = collect($degerlendirmeler)->search(fn ($d) => ($d['tur'] ?? 'calisma') === 'genel');
        array_splice($degerlendirmeler, $konum === false ? count($degerlendirmeler) : $konum, 0, [[
            'tur' => 'calisma', 'anahtar' => 'ek_'.uniqid(), 'calisma' => $this->yeniDegerlendirmeCalisma,
            'yapan_kisi' => null, 'yontem' => null, 'sonuc' => null, 'tarih' => null, 'otomatik' => false, 'elle' => true,
        ]]);
        $p->update(['degerlendirmeler' => $degerlendirmeler]);
        $this->ydRevizyon++;
        unset($this->plan);

        $this->reset('yeniDegerlendirmeCalisma');
    }

    public function degerlendirmeSil(int $index): void
    {
        $p = $this->plan();
        $degerlendirmeler = $p?->degerlendirmeler ?? [];

        if (! $p || ! isset($degerlendirmeler[$index])) {
            return;
        }

        unset($degerlendirmeler[$index]);
        $p->update(['degerlendirmeler' => array_values($degerlendirmeler)]);
        $this->ydRevizyon++;
        unset($this->plan);
    }

    /*
    |--------------------------------------------------------------------------
    | Ortak
    |--------------------------------------------------------------------------
    */

    public function varsayilanaSifirla(): void
    {
        $p = $this->plan();

        if (! $p) {
            return;
        }

        // Standart şablon; 4. eğitim bölümü yalnız inşaat firmalarında.
        $icerik = YillikPlanSablonu::icerik($this->firma, $this->yil);

        match ($this->sekme) {
            'egitim' => $p->update(['egitimler' => $icerik['egitimler']]),
            'degerlendirme' => $p->update([
                'degerlendirmeler' => YillikDegerlendirmeVerisi::planiDoldur($this->firma, $this->yil, [])['satirlar'],
            ]),
            default => $p->update(['faaliyetler' => $icerik['faaliyetler']]),
        };

        $this->ydRevizyon++;
        unset($this->plan, $this->calismaAnalizi, $this->egitimAnalizi);

        Notification::make()->title('Plan varsayılan içeriğe sıfırlandı (otomatik dolduruldu)')->success()->send();
    }

    /*
    |--------------------------------------------------------------------------
    | İşe özgü konular (4. bölüm) — kütüphaneden seçim / kütüphaneye kayıt
    |--------------------------------------------------------------------------
    */

    /** Plandaki 4. bölüm satırlarının kütüphane anahtarları (eski satırlar ada göre eşlenir). */
    private function plandakiIseOzguAnahtarlari(): array
    {
        $tumu = IseOzguEgitimKutuphanesi::tumu(Filament::auth()->id());
        $adaGore = $tumu->mapWithKeys(fn ($k, $a) => [mb_strtolower(trim($k['ad'])) => $a]);

        return collect($this->plan()?->egitimler ?? [])->where('kategori', 'ise_ozgu')
            ->map(fn ($e) => ($e['kutuphane_anahtari'] ?? null) && $tumu->has($e['kutuphane_anahtari'])
                ? $e['kutuphane_anahtari']
                : ($adaGore[mb_strtolower(trim((string) ($e['konu'] ?? '')))] ?? null))
            ->filter()->unique()->values()->all();
    }

    public function iseOzguSecAction(): Action
    {
        return Action::make('iseOzguSec')
            ->label('İşe Özgü Konuları Seç')
            ->icon('heroicon-o-queue-list')
            ->modalHeading('İşe ve İşyerine Özgü Riskler — konu seçimi')
            ->modalDescription(fn () => $this->firma
                ? 'Firmanın '.(filled($this->firma->is_kalemleri) ? 'iş kalemlerine' : 'NACE koduna ('.($this->firma->nace_kodu ?: 'girilmemiş').')').' göre önerilenler ★ ile işaretli. Seçilen konular planın 4. bölümüne ve oradan Eğitim Katılım formunun işyerine özgü bölümüne girer.'
                : null)
            ->modalWidth(Width::FourExtraLarge)
            ->modalSubmitActionLabel('Plana uygula')
            ->fillForm(function (): array {
                $mevcut = $this->plandakiIseOzguAnahtarlari();

                return ['secilenler' => $mevcut ?: IseOzguEgitimKutuphanesi::firmaIcin($this->firma)->keys()->all()];
            })
            ->schema(function (): array {
                $onerilen = $this->firma ? IseOzguEgitimKutuphanesi::firmaIcin($this->firma)->keys()->all() : [];
                $tumu = IseOzguEgitimKutuphanesi::tumu(Filament::auth()->id())
                    ->sortBy(fn ($k, $a) => [in_array($a, $onerilen, true) ? 0 : 1, $k['kaynak'], $k['ad']]);

                return [
                    CheckboxList::make('secilenler')
                        ->label('Konular')
                        ->options($tumu->map(fn ($k, $a) => (in_array($a, $onerilen, true) ? '★ ' : '').$k['ad'])->all())
                        ->descriptions($tumu->map(fn ($k) => $k['kaynak']
                            .($k['nace'] ? ' · NACE '.IseOzguEgitimKutuphanesi::naceGoster($k['nace']) : '')
                            .' — '.Str::limit((string) $k['hedef'], 90))->all())
                        ->searchable()
                        ->bulkToggleable()
                        ->columns(2),
                ];
            })
            ->action(function (array $data): void {
                $this->iseOzguUygula($data['secilenler'] ?? []);
            });
    }

    /**
     * 4. bölümü seçilen kütüphane konularıyla günceller: seçili kalanların
     * işaretli ayları korunur, seçimden çıkarılan kütüphane konuları silinir,
     * kütüphanede olmayan (elle yazılmış) satırlar olduğu gibi kalır.
     */
    public function iseOzguUygula(array $secilenler): void
    {
        $p = $this->plan();

        if (! $p || ! $this->firma) {
            return;
        }

        $tumu = IseOzguEgitimKutuphanesi::tumu(Filament::auth()->id());
        $adaGore = $tumu->mapWithKeys(fn ($k, $a) => [mb_strtolower(trim($k['ad'])) => $a]);
        $kilit = $this->kilitAyIndeksi();

        $mevcutlar = collect($p->egitimler ?? [])->where('kategori', 'ise_ozgu')->values()->map(function ($e) use ($tumu, $adaGore) {
            $a = $e['kutuphane_anahtari'] ?? null;
            $e['_anahtar'] = $a && $tumu->has($a) ? $a : ($adaGore[mb_strtolower(trim((string) ($e['konu'] ?? '')))] ?? null);

            return $e;
        });

        $yeni = $mevcutlar->filter(fn ($e) => $e['_anahtar'] === null || in_array($e['_anahtar'], $secilenler, true));
        $varOlan = $yeni->pluck('_anahtar')->filter()->all();

        foreach ($secilenler as $a) {
            if ($tumu->has($a) && ! in_array($a, $varOlan, true)) {
                $yeni->push(IseOzguEgitimKutuphanesi::planSatiri($tumu[$a], $kilit));
            }
        }

        $satirlar = $yeni->map(function ($e) {
            if (array_key_exists('_anahtar', $e)) {
                $e['kutuphane_anahtari'] = $e['_anahtar'] ?? ($e['kutuphane_anahtari'] ?? null);
                unset($e['_anahtar']);
            }

            return $e;
        })->values()->all();

        $yeniPlan = YillikPlanSablonu::iseOzguYerlestir($p->egitimler ?? [], $satirlar);
        $yeniPlan = YillikEgitimPlanlayici::satirlaraUygula($yeniPlan, $this->firma, $this->egitimPlanModu);
        $p->update(['egitimler' => $yeniPlan]);
        unset($this->plan);

        Notification::make()->title('İşe özgü konular güncellendi')->body(count($satirlar).' konu planın 4. bölümünde.')->success()->send();
    }

    /**
     * NACE'si gerçek işiyle tutmayan firma için elle "Gerçek İş Grubu" kaydeder;
     * $konulariYukle = true ise o grubun standart 4. bölüm konularını bu firmanın planına uygular (tamamlanan aylar korunur).
     */
    public function firmaEgitimGrubunuUygula(bool $konulariYukle = false): void
    {
        $p = $this->plan();
        if (! $p || ! $this->firma) {
            return;
        }

        $secili = filled($this->firmaEgitimGrubu) ? (string) $this->firmaEgitimGrubu : null;
        IseOzguSenkron::firmaGrubuKaydet($this->firma, $secili);
        unset($this->ayniIsGrubuFirmaSayisi);

        $etkin = IseOzguSenkron::etkinGrup($this->firma);

        if ($konulariYukle && $etkin) {
            $sablon = EgitimIcerikOlusturucu::olustur('genel', $etkin, $this->firma->tehlike_sinifi ?: 'tehlikeli', 'ilk');
            $maddeler = collect($sablon['isyerine_ozgu']['maddeler'] ?? [])
                ->pluck('madde')->map(fn ($m) => trim((string) $m))->filter()->unique()->values();

            if ($maddeler->isNotEmpty()) {
                $kilit = $this->kilitAyIndeksi();
                $mevcutlar = collect($p->egitimler ?? [])->where('kategori', 'ise_ozgu')
                    ->keyBy(fn ($e) => EgitimKonulari::normalize((string) ($e['konu'] ?? '')));

                $satirlar = $maddeler->map(function (string $konu) use ($mevcutlar, $kilit): array {
                    $norm = EgitimKonulari::normalize($konu);
                    if ($mevcutlar->has($norm)) {
                        $mevcut = $mevcutlar[$norm];
                        if (blank($mevcut['hedef'] ?? null)) {
                            $mevcut['hedef'] = IsKalemiKutuphanesi::hedefOlustur($konu);
                        }

                        return $mevcut;
                    }

                    return YillikPlanModel::maddeAylarIle([[
                        'konu' => $konu,
                        'kategori' => 'ise_ozgu',
                        'hedef' => IsKalemiKutuphanesi::hedefOlustur($konu),
                        'egitici' => IseOzguEgitimKutuphanesi::VARSAYILAN_EGITICI,
                        'hafta' => 2,
                        'varsayilan_aylar' => range(0, 11),
                    ]], $kilit)[0];
                })->all();

                $yeniPlan = YillikPlanSablonu::iseOzguYerlestir($p->egitimler ?? [], $satirlar);
                $yeniPlan = YillikEgitimPlanlayici::satirlaraUygula($yeniPlan, $this->firma, $this->egitimPlanModu);
                $p->update(['egitimler' => $yeniPlan]);
                unset($this->plan);
            }
        }

        $sektorAd = $etkin ? (EgitimIcerikOlusturucu::sektorler()[$etkin] ?? $etkin) : 'NACE Otomatik';
        Notification::make()
            ->title($konulariYukle ? '4. bölüm gerçek iş grubuna göre güncellendi' : 'Gerçek iş grubu kaydedildi')
            ->body('Etkin grup: '.$sektorAd.'. Eğitim Katılım Formu da aynı grubu kullanır.')
            ->success()
            ->send();
    }

    /** Bu firmanın 4. bölüm ("İşe ve İşyerine Özgü Riskler") konularını aynı iş grubundaki tüm firmalara tek tıkla eşitler. */
    public function dorduncuBolumuGrubaEsitle(): void
    {
        if (! $this->firma) {
            return;
        }

        $adet = IseOzguSenkron::dorduncuBolumuGrubaEsitle($this->firma, $this->yil);

        if ($adet === 0) {
            Notification::make()
                ->title('Eşitlenecek başka firma bulunamadı')
                ->body('Aynı NACE veya aynı "Gerçek İş Grubu"na sahip başka aktif firmanız yok.')
                ->warning()
                ->send();

            return;
        }

        Notification::make()
            ->title($adet.' firmanın 4. bölümü eşitlendi')
            ->body('Aynı iş grubundaki firmaların '.$this->yil.' Yıllık Eğitim Planı 4. bölümleri güncellendi (tamamlanmış G ayları ve tehlike sınıfı saatleri korundu).')
            ->success()
            ->send();
    }

    /** Gemini API ile firmanın sektörü/NACE/ekibine uygun 4. bölüm konularını üretip plana ekler ve saatleri günceller. */
    public function aiIseOzguUretAction(): Action
    {
        return Action::make('aiIseOzguUret')
            ->label('✨ AI ile 4. Bölüm Üret')
            ->modalHeading('✨ Yapay Zekâ (API) ile Bu Firmanın 4. Bölümünü Planla')
            ->modalDescription('Firmanın sektörüne/NACE koduna ve ekibine özel 4. Bölüm konularını üretir; toplam eğitim süresine göre satır saatlerini sıfırdan yeniden dağıtır. Eğitim Katılım, Boş Form ve Sertifikalar doğrudan bu plandan beslenir.')
            ->modalSubmitActionLabel('Üret ve Plana Uygula')
            ->fillForm(fn () => [
                'sektor' => ($this->firma ? IseOzguSenkron::etkinGrup($this->firma) : null) ?: 'insaat',
                'adet' => 5,
                'ekleme_sekli' => 'degistir',
                'kutuphaneye_kaydet' => false,
            ])
            ->schema([
                \Filament\Forms\Components\Select::make('sektor')
                    ->label('Sektör / İş Grubu')
                    ->options(GeminiIseOzguEgitimUretici::sektorSecenekleri())
                    ->searchable()
                    ->required(),
                \Filament\Forms\Components\TextInput::make('hedef_kitle')
                    ->label('Ekip / Çalışan Grubu Etiketi (Opsiyonel)')
                    ->placeholder('Örn: Kalıp Ekibi, Sıva Ekibi, Kaynak Atölyesi'),
                \Filament\Forms\Components\Textarea::make('ek_baglam')
                    ->label('Ek Saha / Ekipman Bilgisi (Opsiyonel)')
                    ->rows(2)
                    ->placeholder('Örn: CNC tezgâhları, tavan vinci, solvent bazlı boya'),
                Grid::make(2)->schema([
                    \Filament\Forms\Components\Select::make('adet')
                        ->label('Konu Sayısı')
                        ->options([3 => '3 konu', 4 => '4 konu', 5 => '5 konu', 6 => '6 konu', 8 => '8 konu'])
                        ->default(5)
                        ->required(),
                    Radio::make('ekleme_sekli')
                        ->label('Uygulama Şekli')
                        ->options([
                            'degistir' => '4. bölümü yenileriyle değiştir (önerilen — eski/yeni karışmaz)',
                            'ekle' => 'Mevcut 4. bölümün üzerine ekle',
                        ])
                        ->default('degistir')
                        ->required(),
                ]),
                Toggle::make('kutuphaneye_kaydet')
                    ->label('İşe Özgü Eğitim Kütüphanesi\'ne de kaydet (kapalıysa yalnız bu firmanın planında kalır)')
                    ->default(false),
            ])
            ->action(function (array $data): void {
                $p = $this->plan();
                if (! $p || ! $this->firma) {
                    return;
                }

                $sektorAnahtar = (string) ($data['sektor'] ?? '');
                $sektorler = GeminiIseOzguEgitimUretici::sektorSecenekleri();
                $sektorAd = $sektorler[$sektorAnahtar] ?? $sektorAnahtar;
                $hedefKitle = filled($data['hedef_kitle'] ?? null) ? trim((string) $data['hedef_kitle']) : null;
                $ekBaglam = filled($data['ek_baglam'] ?? null) ? trim((string) $data['ek_baglam']) : null;
                $adet = (int) ($data['adet'] ?? 5);

                $sonuc = GeminiIseOzguEgitimUretici::uret(
                    $sektorAd,
                    $this->firma->nace_kodu ?: GeminiIseOzguEgitimUretici::sektorNaceOnekleri($sektorAnahtar),
                    $this->firma->tehlike_sinifi,
                    $hedefKitle,
                    $ekBaglam,
                    $adet,
                );

                if ($sonuc['hata'] !== null) {
                    Notification::make()->title('Konu üretilemedi')->body($sonuc['hata'])->danger()->send();

                    return;
                }

                $kilit = $this->kilitAyIndeksi();
                // Mevcut G (tamamlandi) aylarını konu adına göre koru
                $mevcutG = [];
                foreach (collect($p->egitimler ?? [])->where('kategori', 'ise_ozgu') as $m) {
                    $norm = EgitimKonulari::normalize((string) ($m['konu'] ?? ''));
                    foreach (($m['aylar'] ?? []) as $ay => $durum) {
                        if ($durum === 'tamamlandi') {
                            $mevcutG[$norm][$ay] = true;
                        }
                    }
                }

                $mevcutlar = ($data['ekleme_sekli'] ?? 'degistir') === 'degistir'
                    ? collect()
                    : collect($p->egitimler ?? [])->where('kategori', 'ise_ozgu')->values();

                $mevcutAdlar = $mevcutlar->map(fn ($e) => EgitimKonulari::normalize((string) ($e['konu'] ?? '')))->flip();

                $naceSektor = EgitimIcerikOlusturucu::naceSektoru($this->firma->nace_kodu);
                $firmaOzelMi = ($naceSektor !== null && $sektorAnahtar !== $naceSektor) || filled($ekBaglam);

                foreach ($sonuc['konular'] as $k) {
                    $norm = EgitimKonulari::normalize($k['ad']);
                    if ($mevcutAdlar->has($norm)) {
                        continue;
                    }

                    $satir = YillikPlanModel::maddeAylarIle([[
                        'konu' => $k['ad'],
                        'kategori' => 'ise_ozgu',
                        'hedef' => $k['hedef'],
                        'hedef_kitle' => $hedefKitle,
                        'egitici' => $k['egitici'],
                        'firma_ozel' => $firmaOzelMi,
                        'hafta' => 2,
                        'varsayilan_aylar' => range(0, 11),
                    ]], $kilit)[0];

                    foreach (($mevcutG[$norm] ?? []) as $ay => $_) {
                        $satir['aylar'][$ay] = 'tamamlandi';
                    }

                    $mevcutlar->push($satir);
                    $mevcutAdlar->put($norm, true);
                }

                $yeniPlan = YillikPlanSablonu::iseOzguYerlestir($p->egitimler ?? [], $mevcutlar->all());
                $yeniPlan = YillikEgitimPlanlayici::satirlaraUygula($yeniPlan, $this->firma, $this->egitimPlanModu);
                $p->update(['egitimler' => $yeniPlan]);

                // Firmanın NACE'si (ör. İnşaat) olmasına rağmen farklı sektör / özel bağlam üretildiyse
                // yalnız bu firmada kayıtlı kalsın; diğer inşaat firmalarının şablonunu bozmasın!
                if ($firmaOzelMi) {
                    IseOzguSenkron::firmaOzelKaydet($this->firma, true);
                    unset($this->firmaEgitimOzelMi, $this->ayniIsGrubuFirmaSayisi);
                }

                unset($this->plan);

                $kaydedilen = 0;
                if (! empty($data['kutuphaneye_kaydet']) && ($userId = Filament::auth()->id())) {
                    // Kütüphaneye kaydederken seçilen sektörün kendi NACE'sini kullan (firmanın inşaat NACE'sine yazma!)
                    $nace = GeminiIseOzguEgitimUretici::sektorNaceOnekleri($sektorAnahtar);
                    $kaydedilen = GeminiIseOzguEgitimUretici::kutuphaneyeKaydet($userId, $sonuc['konular'], $nace, $hedefKitle);
                }

                Notification::make()
                    ->title(count($sonuc['konular']).' konu 4. bölüme uygulandı ve süreler yeniden dağıtıldı')
                    ->body($kaydedilen > 0 ? "{$kaydedilen} konu kütüphaneye de kaydedildi." : 'Eğitim Katılım Formu ve Boş Form artık doğrudan bu planı kullanır.')
                    ->success()
                    ->send();
            });
    }

    /**
     * Portföydeki tüm (veya seçili) firmaların yıllık eğitim planlarını sektör/Gerçek İş Grubuna göre
     * AI ile tek seferde planlar; aynı iş grubundaki firmalar aynı 4. bölüm konularını paylaşır, her firmanın
     * tehlike sınıfı saatleri ve tamamlanmış G ayları korunur.
     */
    public function aiTopluFirmaPlanlaAction(): Action
    {
        return Action::make('aiTopluFirmaPlanla')
            ->label('✨ AI ile Tüm Firmaları Planla')
            ->modalHeading('✨ AI ile Firmaların Yıllık Eğitim Planlarını Toplu Planla')
            ->modalDescription('Her firmanın NACE / Gerçek İş Grubuna göre 4. Bölüm konularını AI ile üretir, Karma (Online + Yüz Yüze) saatlerini dağıtır. Aynı iş grubundaki firmalar tek API çağrısıyla birebir aynı 4. bölümü alır; Eğitim Katılım, Boş Form ve Sertifikalar doğrudan bu planlardan beslenir.')
            ->modalSubmitActionLabel('Toplu Planlamayı Başlat')
            ->schema([
                Radio::make('kapsam')
                    ->label('Hangi Firmalar Planlansın?')
                    ->options([
                        'tumu' => 'Tüm aktif firmalarım',
                        'secili' => 'Seçeceğim firmalar',
                    ])
                    ->default('tumu')
                    ->live()
                    ->required(),
                \Filament\Forms\Components\Select::make('firma_idler')
                    ->label('Firmalar')
                    ->multiple()
                    ->searchable()
                    ->options(fn () => $this->firmalar)
                    ->visible(fn ($get) => ($get('kapsam') ?? 'tumu') === 'secili')
                    ->required(fn ($get) => ($get('kapsam') ?? 'tumu') === 'secili'),
                Grid::make(2)->schema([
                    \Filament\Forms\Components\Select::make('adet')
                        ->label('Firma / Grup Başına 4. Bölüm Konu Sayısı')
                        ->options([4 => '4 konu', 5 => '5 konu', 6 => '6 konu'])
                        ->default(5)
                        ->required(),
                    \Filament\Forms\Components\Select::make('mod')
                        ->label('Online / Yüz Yüze Planlama Modu')
                        ->options(YillikEgitimPlanlayici::MODLAR)
                        ->default(YillikEgitimPlanlayici::VARSAYILAN_MOD)
                        ->required(),
                ]),
            ])
            ->action(function (array $data): void {
                $userId = (int) Filament::auth()->id();
                $sorgu = Firma::query()->where('user_id', $userId)->where('aktif', true)->orderBy('unvan');
                if (($data['kapsam'] ?? 'tumu') === 'secili') {
                    $sorgu->whereIn('id', array_map('intval', (array) ($data['firma_idler'] ?? [])));
                }
                $firmalar = $sorgu->get();

                if ($firmalar->isEmpty()) {
                    Notification::make()->title('Planlanacak firma bulunamadı')->warning()->send();

                    return;
                }

                $adet = (int) ($data['adet'] ?? 5);
                $mod = (string) ($data['mod'] ?? YillikEgitimPlanlayici::VARSAYILAN_MOD);
                $sektorler = GeminiIseOzguEgitimUretici::sektorSecenekleri();
                $grupOnbellek = [];
                $planlanan = 0;
                $hatalar = [];

                foreach ($firmalar as $firma) {
                    // Firmaya özel NACE dışı konu tanımlanmış firmalar toplu eşitlemede atlanır (özel içeriği bozulmaz).
                    if (IseOzguSenkron::firmaOzelMi($firma)) {
                        continue;
                    }

                    $etkinGrup = IseOzguSenkron::etkinGrup($firma);
                    $cacheAnahtar = $etkinGrup ?: ('nace_'.substr(preg_replace('/\D/', '', (string) $firma->nace_kodu), 0, 4) ?: 'genel_'.$firma->id);

                    if (! array_key_exists($cacheAnahtar, $grupOnbellek)) {
                        $sektorAd = $etkinGrup
                            ? ($sektorler[$etkinGrup] ?? $etkinGrup)
                            : ($firma->faaliyet_alani ?: 'Genel İşyeri (NACE '.($firma->nace_kodu ?: '—').')');
                        $nace = $etkinGrup
                            ? GeminiIseOzguEgitimUretici::sektorNaceOnekleri($etkinGrup, $firma->nace_kodu)
                            : $firma->nace_kodu;

                        $sonuc = GeminiIseOzguEgitimUretici::uret($sektorAd, $nace, $firma->tehlike_sinifi, null, null, $adet);
                        $grupOnbellek[$cacheAnahtar] = $sonuc;
                    }

                    $sonuc = $grupOnbellek[$cacheAnahtar];
                    if ($sonuc['hata'] !== null || $sonuc['konular'] === []) {
                        $hatalar[] = $firma->unvan.': '.($sonuc['hata'] ?? 'konu üretilemedi');

                        continue;
                    }

                    $plan = YillikPlanModel::firmaYilIcin($firma, $this->yil);
                    $kilit = $firma->planKilitAyIndeksi($this->yil);

                    $mevcutG = [];
                    foreach (collect($plan->egitimler ?? [])->where('kategori', 'ise_ozgu') as $m) {
                        $norm = EgitimKonulari::normalize((string) ($m['konu'] ?? ''));
                        foreach (($m['aylar'] ?? []) as $ay => $durum) {
                            if ($durum === 'tamamlandi') {
                                $mevcutG[$norm][$ay] = true;
                            }
                        }
                    }

                    $yeniOzgu = [];
                    foreach ($sonuc['konular'] as $k) {
                        $norm = EgitimKonulari::normalize($k['ad']);
                        $satir = YillikPlanModel::maddeAylarIle([[
                            'konu' => $k['ad'],
                            'kategori' => 'ise_ozgu',
                            'hedef' => $k['hedef'],
                            'egitici' => $k['egitici'],
                            'hafta' => 2,
                            'varsayilan_aylar' => range(0, 11),
                        ]], $kilit)[0];

                        foreach (($mevcutG[$norm] ?? []) as $ay => $_) {
                            $satir['aylar'][$ay] = 'tamamlandi';
                        }
                        $yeniOzgu[] = $satir;
                    }

                    $tum = YillikPlanSablonu::iseOzguYerlestir($plan->egitimler ?? [], $yeniOzgu);
                    $tum = YillikEgitimPlanlayici::satirlaraUygula($tum, $firma, $mod);
                    $plan->update(['egitimler' => $tum]);
                    $planlanan++;
                }

                unset($this->plan);
                $this->egitimPlanModunuSenkronla();

                if ($planlanan === 0) {
                    Notification::make()
                        ->title('Toplu planlama yapılamadı')
                        ->body(implode(' | ', array_slice($hatalar, 0, 3)))
                        ->danger()
                        ->send();

                    return;
                }

                Notification::make()
                    ->title("{$planlanan} firmanın {$this->yil} Yıllık Eğitim Planı AI ile hazırlandı")
                    ->body('Aynı iş grubundaki firmalar aynı 4. bölüm konularını aldı; Eğitim Katılım, Boş Form ve Sertifikalar doğrudan bu planlardan beslenir.')
                    ->success()
                    ->send();
            });
    }

    /** Plandaki bir 4. bölüm satırını kendi kütüphaneme kaydeder (başka firmalarda da seçilebilsin). */
    public function kutuphaneyeKaydetAction(): Action
    {
        return Action::make('kutuphaneyeKaydet')
            ->modalHeading('Konuyu kütüphaneye kaydet')
            ->modalDescription('Kaydedilen konu, NACE kodu veya iş kalemi eşleşen diğer firmaların planına otomatik önerilir.')
            ->modalSubmitActionLabel('Kaydet')
            ->fillForm(function (array $arguments): array {
                $e = ($this->plan()?->egitimler ?? [])[$arguments['index'] ?? -1] ?? [];
                $nace = preg_replace('/\D/', '', (string) $this->firma?->nace_kodu);

                return [
                    'ad' => $e['konu'] ?? null,
                    'hedef' => $e['hedef'] ?? null,
                    'egitici' => $e['egitici'] ?? IseOzguEgitimKutuphanesi::VARSAYILAN_EGITICI,
                    'nace' => strlen($nace) >= 4 ? substr($nace, 0, 2).'.'.substr($nace, 2, 2) : null,
                    'is_kalemleri' => array_values($this->firma?->is_kalemleri ?? []),
                ];
            })
            ->schema(fn () => IseOzguEgitimKonulari::konuSemasi())
            ->action(function (array $data, array $arguments): void {
                $k = IseOzguEgitimKonusu::create([
                    'user_id' => Filament::auth()->id(),
                    'ad' => $data['ad'], 'hedef' => $data['hedef'] ?? null, 'egitici' => $data['egitici'] ?? null,
                    'nace_onekleri' => IseOzguEgitimKutuphanesi::naceHazirla($data['nace'] ?? null),
                    'is_kalemleri' => array_values($data['is_kalemleri'] ?? []) ?: null,
                ]);

                $p = $this->plan();
                $egitimler = $p?->egitimler ?? [];
                if (isset($egitimler[$arguments['index'] ?? -1])) {
                    $egitimler[$arguments['index']]['kutuphane_anahtari'] = 'ozel_'.$k->id;
                    $p->update(['egitimler' => $egitimler]);
                }

                Notification::make()->title('Konu kütüphaneye kaydedildi')->success()->send();
            });
    }

}
