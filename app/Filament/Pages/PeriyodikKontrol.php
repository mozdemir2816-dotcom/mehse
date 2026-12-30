<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\AileAnaSayfasi;
use App\Filament\Concerns\SinirliErisim;
use App\Filament\Resources\RiskDegerlendirmesis\RiskDegerlendirmesiResource;
use App\Filament\Support\ImzaSecenegi;
use App\Models\Firma;
use App\Models\IsEkipmani;
use App\Models\IsEkipmaniBakimi;
use App\Models\IsEkipmaniKontrolu;
use App\Models\PeriyodikKontrol as PeriyodikKontrolKapsayici;
use App\Support\BildirimTarayici;
use App\Support\EkipmanAfisKutuphanesi;
use App\Support\EkipmanExcelIceAktarici;
use App\Support\EkipmanKatalogu;
use App\Support\EkipmanTalimatTaslagi;
use App\Support\EkipmanTebligPaketi;
use App\Support\GeminiTalimatUretici;
use App\Support\GunlukEkipmanKontrolUretici;
use App\Support\HaftalikEkipmanKontrolUretici;
use App\Support\MakineGuvenlikKartiUretici;
use App\Support\PeriyodikKontrolUretici;
use App\Support\TalimatUretici;
use App\Support\TebligServisi;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Ekipman & Periyodik Kontrol Motoru — isgpratik. Her iş ekipmanı kategori +
 * tip ile tanımlanır (tip seçilince yasal standart / deney / periyot otomatik
 * gelir); son muayene tarihi girilince "sonraki vize" hesaplanır. Vize durumu
 * (geçerli / yaklaşan / süresi dolan) KPI kartlarında ve listede gösterilir.
 */
class PeriyodikKontrol extends Page
{
    use AileAnaSayfasi;
    use SinirliErisim;

    protected string $view = 'filament.pages.periyodik-kontrol';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-wrench-screwdriver';

    protected static string|UnitEnum|null $navigationGroup = '3. Saha Denetim ve DÖF';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'periyodik-kontrol';

    protected static ?string $title = 'Ekipman & Periyodik Kontrol Motoru';

    /** Menüde "Ekipman & Ölçüm" tek girişi; Ortam Ölçümleri sekme şeridinden açılır (App\Support\SayfaAileleri, 'ekipman'). */
    protected static ?string $navigationLabel = 'Periyodik Kontroller';

    #[Url(as: 'firma')]
    public ?int $firmaId = null;

    public string $kategoriFiltre = '';

    public string $arama = '';

    public string $durumFiltre = '';

    public bool $eslesmeyenFiltre = false;

    public bool $eslesmeyenPanelAcik = false;

    /** @var array<int, array<string, mixed>> DB'den yüklenen, satır içi düzenlenebilen ekipman listesi */
    public array $satirlar = [];

    public ?string $genelNot = null;

    public function mount(): void
    {
        if ($firmaId = request()->integer('firma') ?: \App\Support\KomutaFirma::baslangic($this->firmalar)) {
            $this->firmaId = $firmaId;
            $this->updatedFirmaId();
        }
    }

    #[Computed]
    public function firmalar(): array
    {
        return Firma::calismaPortfoyu()
            ->orderBy('unvan')
            ->secenekler()
            ->all();
    }

    #[Computed]
    public function firma(): ?Firma
    {
        return $this->firmaId
            ? Firma::calismaPortfoyu()->find($this->firmaId)
            : null;
    }

    #[Computed]
    public function kapsayici(): ?PeriyodikKontrolKapsayici
    {
        return $this->firma ? PeriyodikKontrolKapsayici::firmaIcin($this->firma) : null;
    }

    #[Computed]
    public function kategoriler(): array
    {
        return config('isg.periyodik_kontrol.kategoriler', []);
    }

    #[Computed]
    public function sonuclar(): array
    {
        return config('isg.periyodik_kontrol.sonuclar', []);
    }

    #[Computed]
    public function periyotSecenekleri(): array
    {
        return config('isg.periyodik_kontrol.periyot_secenekleri', []);
    }

    /** @return Collection<int, IsEkipmani> Ham (filtresiz) ekipman listesi — KPI için. */
    #[Computed]
    public function tumEkipmanlar()
    {
        return $this->firma?->isEkipmanlari()->where('aktif', true)->get() ?? collect();
    }

    /** KPI kartları — filtreden bağımsız. */
    #[Computed]
    public function kpi(): array
    {
        $hepsi = $this->tumEkipmanlar;

        return [
            'toplam' => $hepsi->count(),
            'gecerli' => $hepsi->filter(fn (IsEkipmani $e) => $e->vizeDurumu() === 'gecerli')->count(),
            'yaklasan' => $hepsi->filter(fn (IsEkipmani $e) => $e->vizeDurumu() === 'yaklasan')->count(),
            'dolmus' => $hepsi->filter(fn (IsEkipmani $e) => in_array($e->vizeDurumu(), ['dolmus', 'bekliyor', 'uygun_degil'], true))->count(),
        ];
    }

    /** Kategori sekmelerinde gösterilecek sayaçlar. */
    #[Computed]
    public function kategoriSayaclari(): array
    {
        return $this->tumEkipmanlar->groupBy('kategori')->map->count()->all();
    }

    /** @return array<string, array<string, string>> */
    #[Computed]
    public function arsivTipSecenekleri(): array
    {
        return EkipmanKatalogu::arsivSecenekleri();
    }

    /** @return Collection<int, array{id: int, ekipman_adi: string, tip: ?string, konum: ?string, oneriler: array<int, array<string, mixed>>}> */
    #[Computed]
    public function eslesmeyenEkipmanlar(): Collection
    {
        return $this->tumEkipmanlar
            ->filter(fn (IsEkipmani $e): bool => ! $e->katalogEslesmisMi())
            ->map(fn (IsEkipmani $e): array => [
                'id' => (int) $e->id,
                'ekipman_adi' => (string) $e->ekipman_adi,
                'tip' => $e->tip,
                'konum' => $e->konum,
                'oneriler' => EkipmanKatalogu::yakinOneriler($e->tip ?: $e->ekipman_adi, 3),
            ])
            ->values();
    }

    /** Mevcut ekipman kaydının özel adını koruyarak yalnız katalog anahtarını (tip) eşleştirir. */
    public function kaydiArsivleEsle(int $ekipmanId, string $katalogTip): void
    {
        $katalogTip = trim($katalogTip);
        if (! $this->firma || $katalogTip === '') {
            return;
        }

        $ekipman = IsEkipmani::where('firma_id', $this->firma->id)->find($ekipmanId);
        if (! $ekipman) {
            return;
        }

        $bilgi = EkipmanKatalogu::arsivBilgisi($katalogTip);
        $guncel = ['tip' => $bilgi['tip']];
        if (blank($ekipman->yasal_standart)) {
            $guncel['yasal_standart'] = $bilgi['standart'];
        }
        if (blank($ekipman->deney_test) && $bilgi['deney'] !== '') {
            $guncel['deney_test'] = $bilgi['deney'];
        }

        $ekipman->update($guncel);
        unset($this->tumEkipmanlar, $this->kpi, $this->kategoriSayaclari, $this->eslesmeyenEkipmanlar);
        $this->satirlariYukle();

        Notification::make()
            ->title('Ekipman arşivle eşleştirildi')
            ->body("\"{$ekipman->ekipman_adi}\" → {$bilgi['tip']}")
            ->success()
            ->send();
    }

    public function updatedFirmaId(): void
    {
        \App\Support\KomutaFirma::sec($this->firmaId);
        $this->eslesmeyenFiltre = false;
        $this->eslesmeyenPanelAcik = false;
        unset($this->firma, $this->kapsayici, $this->tumEkipmanlar, $this->kpi, $this->kategoriSayaclari, $this->eslesmeyenEkipmanlar);
        $this->satirlariYukle();
        $this->genelNot = $this->kapsayici()?->genel_not;
    }

    public function updatedEslesmeyenFiltre(): void
    {
        $this->satirlariYukle();
    }

    public function updatedKategoriFiltre(): void
    {
        $this->satirlariYukle();
    }

    public function updatedDurumFiltre(): void
    {
        unset($this->portfoyEkipmanlari);
        $this->satirlariYukle();
    }

    public function updatedArama(): void
    {
        unset($this->portfoyEkipmanlari);
        $this->satirlariYukle();
    }

    private function satirlariYukle(): void
    {
        $q = $this->firma?->isEkipmanlari()->where('aktif', true)
            ->withCount(['bakimlar as acik_ariza_sayisi' => fn ($b) => $b->acik()])
            ->when($this->kategoriFiltre, fn ($q) => $q->where('kategori', $this->kategoriFiltre))
            ->when(filled($this->arama), fn ($q) => $q->where(fn ($q2) => $q2
                ->where('ekipman_adi', 'like', "%{$this->arama}%")
                ->orWhere('seri_no', 'like', "%{$this->arama}%")
                ->orWhere('marka_model', 'like', "%{$this->arama}%")))
            ->orderBy('kategori')->orderBy('ekipman_adi')
            ->get();

        // Firmadaki talimatlar başlığa göre — satırda "talimat var / yok" ve indirme bağlantısı (12.11.2026).
        $firmaTalimatlari = $this->firma
            ? $this->firma->talimatlar()->get(['id', 'baslik'])->keyBy(fn ($t) => EkipmanKatalogu::norm($t->baslik))
            : collect();

        $hazirAfisler = EkipmanAfisKutuphanesi::hazirAfisler();

        $satirlar = ($q ?? collect())
            ->filter(fn (IsEkipmani $e) => ! $this->durumFiltre || $e->vizeDurumu() === $this->durumFiltre)
            ->filter(fn (IsEkipmani $e) => ! $this->eslesmeyenFiltre || ! $e->katalogEslesmisMi())
            ->map(fn (IsEkipmani $e) => [
                'katalog_eslesti' => $e->katalogEslesmisMi(),
                'afis' => EkipmanAfisKutuphanesi::ekipmanAfisi($e, $hazirAfisler)?->id,
                'talimatlar' => collect(EkipmanKatalogu::talimatSablonlari($e->tip))
                    ->map(fn (array $s) => ['baslik' => $s['baslik'], 'id' => $firmaTalimatlari->get(EkipmanKatalogu::norm($s['baslik']))?->id])
                    ->all(),
                'gunluk_form' => EkipmanKatalogu::kontrolFormu($e->tip)['ad'] ?? null,
                'uyari' => $e->uyariSeviyesi(),
                'teblig' => $e->tebligDurumu(),
                'teblig_tarihi' => $e->teblig_tarihi?->format('d.m.Y'),
                'acik_ariza' => (int) ($e->acik_ariza_sayisi ?? 0),
                'id' => $e->id,
                'kategori' => $e->kategori,
                'kategori_adi' => $e->kategoriAdi(),
                'ekipman_adi' => $e->ekipman_adi,
                'tip' => $e->tip,
                'seri_no' => $e->seri_no,
                'marka_model' => $e->marka_model,
                'konum' => $e->konum,
                'kapasite' => $e->kapasite,
                'yasal_standart' => $e->yasal_standart,
                'muayene_periyodu_ay' => $e->muayene_periyodu_ay,
                'son_muayene_tarihi' => $e->son_muayene_tarihi?->toDateString(),
                'sonraki_vize_tarihi' => $e->sonraki_vize_tarihi?->toDateString(),
                'muayene_yapan' => $e->muayene_yapan,
                'rapor_no' => $e->rapor_no,
                'sonuc' => $e->sonuc,
                'ozel_notlar' => $e->ozel_notlar,
                'vize_durumu' => $e->vizeDurumu(),
                'kalan_gun' => $e->kalanGun(),
            ])
            ->values()
            ->all();

        $this->satirlar = $satirlar;
    }

    /** Satır içi düzenlenen alanları DB'ye yaz; sonraki vize yeniden hesaplanır. */
    public function kaydet(bool $sessiz = false): void
    {
        if (! $this->firma) {
            Notification::make()->title('Önce bir firma seçin')->danger()->send();

            return;
        }

        foreach ($this->satirlar as $s) {
            $ekipman = IsEkipmani::where('firma_id', $this->firma->id)->find($s['id']);

            if (! $ekipman) {
                continue;
            }

            $ekipman->fill([
                'son_muayene_tarihi' => $s['son_muayene_tarihi'] ?: null,
                'muayene_yapan' => $s['muayene_yapan'] ?: null,
                'rapor_no' => $s['rapor_no'] ?: null,
                'sonuc' => $s['sonuc'] ?? 'bekliyor',
                'muayene_periyodu_ay' => (int) ($s['muayene_periyodu_ay'] ?: 12),
            ]);

            // Son muayene tarihi elle temizlendiyse vize de sıfırlansın.
            if (empty($s['son_muayene_tarihi'])) {
                $ekipman->sonraki_vize_tarihi = null;
            } else {
                // Periyot ya da tarih değiştiyse sonraki vizeyi yeniden türet.
                $ekipman->sonraki_vize_tarihi = Carbon::parse($s['son_muayene_tarihi'])
                    ->addMonthsNoOverflow($ekipman->muayene_periyodu_ay);
            }

            $ekipman->save();
        }

        $this->kapsayici()?->update(['genel_not' => $this->genelNot]);

        unset($this->tumEkipmanlar, $this->kpi, $this->kategoriSayaclari);
        $this->satirlariYukle();

        if (! $sessiz) {
            Notification::make()->title('Muayene bilgileri kaydedildi')->success()->send();
        }
    }

    /** Satırdaki talimat bağlantısı — firmanın kayıtlı talimatının PDF'i. */
    public function talimatPdf(int $id)
    {
        $talimat = $this->firma?->talimatlar()->find($id);

        return $talimat ? TalimatUretici::pdf($talimat) : null;
    }

    /** Satırdaki "Günlük form" — yalnız bu makinenin boş günlük kontrol formu. */
    public function gunlukFormPdf(int $ekipmanId)
    {
        return $this->firma && $this->firma->isEkipmanlari()->whereKey($ekipmanId)->exists()
            ? GunlukEkipmanKontrolUretici::pdf($this->firma, $ekipmanId)
            : null;
    }

    /** Satırdaki "Güvenlik afişi" — firma logosu ve ekipman QR'ı ile A4 afiş (App\Support\EkipmanAfisKutuphanesi). */
    public function afisPdf(int $ekipmanId)
    {
        $e = $this->firma?->isEkipmanlari()->whereKey($ekipmanId)->first();
        $afis = $e ? EkipmanAfisKutuphanesi::ekipmanAfisi($e) : null;
        if (! $afis) {
            return null;
        }
        $icerik = EkipmanAfisKutuphanesi::pdfIcerik($afis, $e);

        return response()->streamDownload(fn () => print ($icerik), EkipmanAfisKutuphanesi::dosyaAdi($afis, $e), ['Content-Type' => 'application/pdf']);
    }

    /** Satırdaki birleşik "Makine Güvenlik Kartı" (Künye + Vize + ISO 7010 + Yap/Yapma + LOTO + Canlı QR). */
    public function guvenlikKartiPdf(int $ekipmanId, string $boyut = 'a4', string $dil = 'tr')
    {
        $e = $this->firma?->isEkipmanlari()->whereKey($ekipmanId)->first();

        return $e ? MakineGuvenlikKartiUretici::pdf($e, ['boyut' => $boyut, 'dil' => $dil]) : null;
    }

    /** WhatsApp paylaşımı için tek tık PNG Makine Güvenlik Kartı. */
    public function guvenlikKartiPng(int $ekipmanId, string $boyut = 'a4', string $dil = 'tr')
    {
        $e = $this->firma?->isEkipmanlari()->whereKey($ekipmanId)->first();

        return $e ? MakineGuvenlikKartiUretici::png($e, ['boyut' => $boyut, 'dil' => $dil]) : null;
    }

    /** Katalogda talimatı olup firmada eksik olanları ekler (satırdaki "Talimatı ekle"). */
    public function talimatlariTamamla(): void
    {
        if (! $this->firma) {
            return;
        }
        $eklenen = EkipmanKatalogu::talimatlariEkle($this->firma);
        $this->satirlariYukle();
        Notification::make()->title($eklenen ? count($eklenen).' talimat eklendi' : 'Eksik talimat yok')
            ->body(implode(', ', $eklenen) ?: null)->success()->send();
    }

    /** Kütüphanede talimatı olmayan makine için yapay zekâ taslağı (kütüphaneye + firmaya eklenir). */
    public function talimatTaslagiHazirla(int $id): void
    {
        $e = $this->ekipman($id);
        if (! GeminiTalimatUretici::aktifMi()) {
            Notification::make()->title('Yapay zekâ anahtarı tanımlı değil')->danger()->send();

            return;
        }
        if (blank(trim((string) $e->tip))) {
            Notification::make()->title('Önce ekipman tipini girin')->warning()->send();

            return;
        }

        $sablon = EkipmanTalimatTaslagi::olustur($e->tip);
        $this->listeyiYenile();

        $sablon
            ? Notification::make()->title('Talimat taslağı hazırlandı')->body($sablon->baslik.' — firmaya eklendi. Talimat Oluştur\'dan gözden geçirip düzenleyin.')->success()->send()
            : Notification::make()->title('Taslak hazırlanamadı')->body('Yapay zekâ yanıt vermedi; biraz sonra tekrar deneyin.')->warning()->send();
    }

    public function ekipmanSil(int $id): void
    {
        $this->firma?->isEkipmanlari()->find($id)?->delete();
        unset($this->tumEkipmanlar, $this->kpi, $this->kategoriSayaclari);
        $this->satirlariYukle();
        Notification::make()->title('Ekipman silindi')->success()->send();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('ekipnetPasaport')
                ->label('🪪 EKİPNET & QR Emniyet Pasaportu')
                ->icon('heroicon-o-qr-code')
                ->color('info')
                ->outlined()
                ->visible(fn () => $this->firma !== null)
                ->modalHeading('EKİPNET Doğrulama & Makine QR Emniyet Pasaportu')
                ->modalDescription('Ekipmanı seçip makine üzerine asılabilir A5 QR Emniyet Pasaportu (PDF) indirin. İsteğe bağlı EKİPNET kayıt numarası format kontrolü yapar.')
                ->modalSubmitActionLabel('QR Emniyet Pasaportu İndir (PDF)')
                ->schema([
                    Select::make('ekipman_id')
                        ->label('İş Ekipmanı')
                        ->options(fn () => $this->firma?->isEkipmanlari()->orderBy('ekipman_adi')->pluck('ekipman_adi', 'id')->all() ?? [])
                        ->searchable()
                        ->required(),
                    TextInput::make('ekipnet_no')
                        ->label('Kontrol Eden EKİPNET Kayıt No (Opsiyonel)')
                        ->placeholder('Örn: K12345678 veya EKP-2026001')
                        ->helperText(new HtmlString('Resmî doğrulama: <a href="https://ekipnet.csgb.gov.tr/" target="_blank" rel="noopener" style="color:#2563eb;text-decoration:underline">ekipnet.csgb.gov.tr ↗</a>')),
                ])
                ->action(function (array $data) {
                    $ekipman = IsEkipmani::where('firma_id', $this->firmaId)->findOrFail($data['ekipman_id']);
                    $ekipnet = trim((string) ($data['ekipnet_no'] ?? ''));

                    if ($ekipnet !== '' && ! \App\Support\EkipmanPasaportUretici::ekipnetNoGecerliMi($ekipnet)) {
                        Notification::make()
                            ->title('EKİPNET numarası format uyarısı')
                            ->body("'{$ekipnet}' standart EKİPNET biçimine (K + rakamlar) uymuyor; yine de pasaporta yazıldı, ekipnet.csgb.gov.tr'den teyit edin.")
                            ->warning()
                            ->send();
                    }

                    return \App\Support\EkipmanPasaportUretici::pdf($ekipman, $ekipnet ?: null);
                }),

            Action::make('matbuEvrak')
                ->label('Matbu Evrak Paketi')
                ->icon('heroicon-o-printer')
                ->color('gray')
                ->tooltip('Ekipman ve kimyasalların tüm evrakını tek PDF olarak indir')
                ->visible(fn () => $this->firma !== null)
                ->url(fn () => MatbuEvrakPaketi::getUrl(['firma' => $this->firmaId])),

            Action::make('kaydet')
                ->label('Kaydet')
                ->icon('heroicon-o-check')
                ->visible(fn () => $this->firma !== null && filled($this->satirlar))
                ->action(fn () => $this->kaydet()),

            Action::make('yeniEkipman')
                ->label('Yeni Ekipman Tanımla')
                ->icon('heroicon-o-plus')
                ->visible(fn () => $this->firma !== null)
                ->modalHeading('Yeni İş Ekipmanı Tanımla')
                ->modalDescription('Periyodik kontrol ve muayene takip künyesi. Katalogdaki ekipmanlar risk değerlendirmesine ve ekipman kontrol formuna da bağlanır.')
                ->schema([
                    Select::make('kategori')
                        ->label('Ekipman Kategorisi')
                        ->options(collect(config('isg.periyodik_kontrol.kategoriler'))->except('is_hijyeni')->map(fn ($k) => $k['ad'])->all())
                        ->helperText(new HtmlString('İş hijyeni / ortam ölçümleri (gürültü, toz, aydınlatma vb.) için <a href="'.e(OrtamOlcumleri::getUrl($this->firmaId ? ['firma' => $this->firmaId] : [])).'" style="color:#2563eb;text-decoration:underline">Ortam Ölçümleri →</a> sekmesini kullanın.'))
                        ->live()
                        ->required(),

                    Select::make('tip')
                        ->label('Ekipman Tipi (Arşiv / Katalog)')
                        ->searchable()
                        ->options(function (Get $get): array {
                            $kat = $get('kategori');
                            $seciliTipler = $kat ? EkipmanKatalogu::arsivSecenekleri($kat) : [];
                            $tum = EkipmanKatalogu::arsivSecenekleri();

                            if (! $kat || $seciliTipler === []) {
                                return $tum;
                            }

                            $katAd = (string) config("isg.periyodik_kontrol.kategoriler.{$kat}.ad", $kat);
                            $diger = [];
                            foreach ($tum as $grup => $tipler) {
                                if ($grup === $katAd) {
                                    continue;
                                }
                                $diger[$grup] = $tipler;
                            }

                            return [$katAd => $seciliTipler] + $diger;
                        })
                        ->live()
                        ->afterStateUpdated(function (Set $set, Get $get, ?string $state): void {
                            if (blank($state)) {
                                return;
                            }

                            $bilgi = EkipmanKatalogu::arsivBilgisi($state);
                            $kategoriler = collect(config('isg.periyodik_kontrol.kategoriler'))->except('is_hijyeni')->keys()->all();

                            if (in_array($bilgi['kategori'], $kategoriler, true) && $get('kategori') !== $bilgi['kategori']) {
                                $set('kategori', $bilgi['kategori']);
                            }

                            $set('muayene_periyodu_ay', (string) $bilgi['periyot_ay']);

                            if (blank($get('ekipman_adi'))) {
                                $set('ekipman_adi', $bilgi['tip']);
                            }
                        })
                        ->helperText('Arşivdeki tüm makineler içinde arama yapabilirsiniz. Listede yoksa boş bırakıp "Ekipman Tanımı" alanını elle doldurun.'),

                    Placeholder::make('standart_bilgi')
                        ->label('Yasal Standart / Deney')
                        ->content(function (Get $get) {
                            if (blank($get('tip'))) {
                                return 'Tip seçilince otomatik gelir.';
                            }

                            $bilgi = EkipmanKatalogu::arsivBilgisi((string) $get('tip'));

                            return new HtmlString(
                                '<strong>'.e($bilgi['standart']).'</strong>'
                                .($bilgi['deney'] !== '' ? '<br><span style="color:#666">'.e($bilgi['deney']).'</span>' : '')
                            );
                        }),

                    Select::make('muayene_periyodu_ay')
                        ->label('Muayene Periyodu (Ay)')
                        ->options(config('isg.periyodik_kontrol.periyot_secenekleri'))
                        ->default('12')
                        ->visible(fn (Get $get) => EkipmanKatalogu::periyodikMi($get('kategori'), $get('tip')))
                        ->required(),

                    TextInput::make('ekipman_adi')
                        ->label('Ekipman Tanımı / İsmi')
                        ->live(debounce: 400)
                        ->required(),

                    Placeholder::make('arsiv_eslesme_durumu')
                        ->label('Arşiv Eşleşme Durumu')
                        ->visible(fn (Get $get): bool => filled($get('tip')) || filled($get('ekipman_adi')))
                        ->content(function (Get $get): HtmlString {
                            $eslesen = EkipmanKatalogu::tipBul($get('tip') ?: $get('ekipman_adi'));

                            if ($eslesen !== null) {
                                $bilgi = EkipmanKatalogu::arsivBilgisi($eslesen);
                                $belgeler = $bilgi['belgeler'] !== []
                                    ? ' · Bağlanacak belgeler: <strong>'.e(implode(', ', $bilgi['belgeler'])).'</strong>'
                                    : '';

                                return new HtmlString(
                                    '<span style="color:#15803d;font-weight:600">✓ Arşivle eşleşti: '.e($bilgi['tip']).'</span>'
                                    .'<span style="color:#4b5563">'.$belgeler.'</span>'
                                );
                            }

                            return new HtmlString(
                                '<span style="color:#b45309;font-weight:600">⚠ Yazılan ad arşivdeki bir makineyle eşleşmedi.</span> '
                                .'<span style="color:#4b5563">Aşağıdan arşivdeki en yakın makineyle eşleştirebilir veya serbest adla kaydedebilirsiniz.</span>'
                            );
                        }),

                    Select::make('arsiv_eslestir')
                        ->label('Arşivdeki Makineyle Eşleştir (İsteğe Bağlı)')
                        ->placeholder('Yakın makinelerden seçin veya tüm arşivde arayın...')
                        ->searchable()
                        ->live()
                        ->dehydrated(false)
                        ->visible(fn (Get $get): bool => filled($get('ekipman_adi')) && EkipmanKatalogu::tipBul($get('tip') ?: $get('ekipman_adi')) === null)
                        ->options(function (Get $get): array {
                            $oneriler = EkipmanKatalogu::yakinOneriler((string) $get('ekipman_adi'), 5);
                            $secenekler = [];

                            if ($oneriler !== []) {
                                $oneriGrubu = [];
                                foreach ($oneriler as $o) {
                                    $ek = $o['belgeler'] !== [] ? ' ('.implode(' · ', $o['belgeler']).')' : '';
                                    $oneriGrubu[$o['tip']] = $o['tip'].$ek;
                                }
                                $secenekler['Önerilen Yakın Makineler'] = $oneriGrubu;
                            }

                            return $secenekler + EkipmanKatalogu::arsivSecenekleri();
                        })
                        ->afterStateUpdated(function (Set $set, Get $get, ?string $state): void {
                            if (blank($state)) {
                                return;
                            }

                            $bilgi = EkipmanKatalogu::arsivBilgisi($state);
                            $kategoriler = collect(config('isg.periyodik_kontrol.kategoriler'))->except('is_hijyeni')->keys()->all();

                            $set('tip', $bilgi['tip']);
                            if (in_array($bilgi['kategori'], $kategoriler, true)) {
                                $set('kategori', $bilgi['kategori']);
                            }
                            $set('muayene_periyodu_ay', (string) $bilgi['periyot_ay']);
                            $set('arsiv_eslestir', null);
                        })
                        ->helperText('Eşleştirme yaptığınızda yazdığınız "Ekipman Tanımı" korunur; risk analizi, talimat, kontrol formu ve güvenlik afişi seçilen arşiv makinesine bağlanır.'),
                    TextInput::make('seri_no')->label('Seri No / Şasi / Plaka')->placeholder('Örn: VNC-2023-8874'),
                    TextInput::make('marka_model')->label('Marka / Model / Yıl')->placeholder('Örn: Linde H30D (2021)'),
                    TextInput::make('konum')->label('Bulunduğu Konum / Bölüm')->placeholder('Örn: Ana Depo / Pres Bölümü'),
                    TextInput::make('kapasite')->label('Kapasite / İşletme Değeri')->placeholder('Örn: 5 Ton / 500 Litre 11 Bar'),
                    ...$this->operatorAlanlari(),
                    DatePicker::make('son_muayene_tarihi')
                        ->label('Son Yapılan Muayene Tarihi (Varsa)')
                        ->visible(fn (Get $get) => EkipmanKatalogu::periyodikMi($get('kategori')))
                        ->helperText('Girilirse sonraki vize tarihi otomatik hesaplanır.'),
                    Textarea::make('ozel_notlar')->label('Özel Notlar / Emniyet Talimatları')->rows(2)
                        ->placeholder('Operatör ehliyeti zorunludur, çift halatlı tambur vb.'),
                ])
                ->action(fn (array $data) => $this->ekipmanKaydet($data)),

            Action::make('ekipmanSablonIndir')
                ->label('Excel Şablonu İndir')
                ->icon('heroicon-o-document-arrow-down')
                ->color('gray')
                ->visible(fn () => $this->firma !== null)
                ->action(fn () => EkipmanExcelIceAktarici::sablonIndir()),

            Action::make('ekipmanExcelYukle')
                ->label('Excel ile Toplu Ekipman Ekle')
                ->icon('heroicon-o-arrow-up-tray')
                ->color('gray')
                ->visible(fn () => $this->firma !== null)
                ->modalHeading('Excel ile Toplu İş Ekipmanı Yükle')
                ->modalDescription('İlk satır başlık kabul edilir. "Ekipman Adı / Tanımı" zorunludur; kategori veya tip belirtilmişse yasal standart ve periyot otomatik doldurulur. Seri No doluysa mevcut ekipman güncellenir.')
                ->modalSubmitActionLabel('Yükle')
                ->schema([
                    FileUpload::make('dosya')
                        ->label('Excel / CSV dosyası')
                        ->disk('local')
                        ->directory('excel-ice-aktarim')
                        ->acceptedFileTypes([
                            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                            'application/vnd.ms-excel',
                            'text/csv',
                        ])
                        ->maxSize(15360)
                        ->required()
                        ->helperText('Beklenen sütunlar: '.implode(', ', EkipmanExcelIceAktarici::SABLON_BASLIKLARI)),
                ])
                ->action(function (array $data): void {
                    if (! $this->firma) {
                        return;
                    }

                    $yol = Storage::disk('local')->path($data['dosya']);

                    try {
                        $sonuc = EkipmanExcelIceAktarici::iceAktar($yol, $this->firma);
                    } catch (\Throwable $e) {
                        Storage::disk('local')->delete($data['dosya']);
                        Notification::make()->title('Dosya okunamadı')->body($e->getMessage())->danger()->send();

                        return;
                    }

                    Storage::disk('local')->delete($data['dosya']);
                    $this->listeyiYenile();

                    $baslik = $sonuc['basarili'].' ekipman eklendi'.($sonuc['guncellenen'] > 0 ? ', '.$sonuc['guncellenen'].' ekipman güncellendi' : '');
                    $bildirim = Notification::make()->title($baslik);

                    if ($sonuc['hatalar']) {
                        $bildirim->body(implode("\n", array_slice($sonuc['hatalar'], 0, 10)));
                    }

                    ($sonuc['basarili'] + $sonuc['guncellenen']) > 0 ? $bildirim->success()->send() : $bildirim->danger()->send();
                }),

            Action::make('portfoy_excel')
                ->label('Tüm Firmalar Excel')
                ->icon('heroicon-o-table-cells')
                ->color('gray')
                ->visible(fn () => $this->firma === null && $this->portfoyEkipmanlari->isNotEmpty())
                ->action(fn () => PeriyodikKontrolUretici::portfoyExcel($this->portfoyEkipmanlari)),

            // Firma çıktıları tek menüde — başlık dar sütuna sıkışmasın.
            ActionGroup::make([
                Action::make('gunlukKontrolFormu')
                    ->label('Günlük Kontrol Formu')
                    ->icon('heroicon-o-clipboard-document-list')
                    ->visible(fn () => $this->firma !== null && GunlukEkipmanKontrolUretici::sayfalar($this->firma) !== [])
                    ->tooltip('Her ekipman için ayrı sayfa: kullanım öncesi Uygun / Uygun Değil / Uygulanamaz, kullanıma uygunluk kararı ve imzalar')
                    ->action(fn () => GunlukEkipmanKontrolUretici::pdf($this->firma)),

                Action::make('kontrolFormu')
                    ->label('Haftalık Kontrol Formu')
                    ->icon('heroicon-o-clipboard-document-check')
                    ->visible(fn () => $this->firma !== null && EkipmanKatalogu::kontrolFormuIndeksleri($this->firma) !== [])
                    ->tooltip('Firmanın ekipmanlarına ait boş kullanım öncesi / haftalık kontrol formları (her tip ayrı sayfa)')
                    ->action(fn () => HaftalikEkipmanKontrolUretici::pdf(EkipmanKatalogu::kontrolFormuIndeksleri($this->firma), $this->firma->unvan)),

                Action::make('pdf')
                    ->label('Müfettiş Teftiş Paketi (PDF)')
                    ->icon('heroicon-o-document-arrow-down')
                    ->visible(fn () => $this->firma !== null && $this->tumEkipmanlar->isNotEmpty())
                    ->action(function () {
                        $this->kaydet(sessiz: true);

                        return PeriyodikKontrolUretici::pdf($this->kapsayici());
                    }),

                Action::make('excel')
                    ->label('Müfettiş Teftiş Paketi (Excel)')
                    ->icon('heroicon-o-table-cells')
                    ->visible(fn () => $this->firma !== null && $this->tumEkipmanlar->isNotEmpty())
                    ->action(function () {
                        $this->kaydet(sessiz: true);

                        return PeriyodikKontrolUretici::excel($this->kapsayici());
                    }),
            ])
                ->label('Çıktı Al')
                ->icon('heroicon-o-printer')
                ->color('gray')
                ->button(),
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Tüm firmalar termin listesi (isgsuite "Periyodik Kontrol Sicili")
    |--------------------------------------------------------------------------
    */

    /**
     * Firma seçilmeden: tüm firmalardaki aktif ekipmanlar, en yakın termin
     * önce. Durum filtresi ve arama burada da geçerli.
     *
     * @return Collection<int, IsEkipmani>
     */
    #[Computed]
    public function portfoyEkipmanlari(): Collection
    {
        $aranan = mb_strtolower(trim($this->arama));

        return IsEkipmani::query()
            ->whereIn('firma_id', array_keys($this->firmalar))
            ->where('aktif', true)
            ->with('firma')
            ->orderByRaw('sonraki_vize_tarihi is null')
            ->orderBy('sonraki_vize_tarihi')
            ->get()
            // Site denetimi 22.11 madde 10 (11.12.2026): periyodik muayenesi olmayan ("muaf") makineler termin listesine
            // girmez; yalnız durum filtresinde "Periyodik Muayene Yok" seçilince listelenir.
            ->filter(fn (IsEkipmani $e) => $this->durumFiltre ? $e->vizeDurumu() === $this->durumFiltre : $e->vizeDurumu() !== 'muaf')
            ->filter(fn (IsEkipmani $e) => $aranan === '' || str_contains(
                mb_strtolower(implode(' ', [$e->ekipman_adi, $e->seri_no, $e->konum, $e->marka_model, $e->firma?->unvan])),
                $aranan,
            ))
            ->values();
    }

    public function firmaSec(int $id): void
    {
        $this->firmaId = $id;
        $this->updatedFirmaId();
    }

    /*
    |--------------------------------------------------------------------------
    | Kontrol girişi ve geçmişi
    |--------------------------------------------------------------------------
    */

    private function ekipman(int $id): IsEkipmani
    {
        return IsEkipmani::query()->whereIn('firma_id', array_keys($this->firmalar))->findOrFail($id);
    }

    /** Yeni periyodik kontrol: ekipmanın son kontrolü güncellenir, eskisi geçmişte kalır, rapor dosyası eklenir. */
    public function kontrolGirAction(): Action
    {
        return Action::make('kontrolGir')
            ->label('Kontrol Gir')
            ->modalHeading(fn (array $arguments) => 'Periyodik Kontrol — '.$this->ekipman($arguments['id'])->ekipman_adi)
            ->modalDescription('Önceki kontrol geçmişte saklanır. Sonraki termin boş bırakılırsa periyottan hesaplanır.')
            ->modalSubmitActionLabel('Kontrolü Kaydet')
            ->fillForm(fn (array $arguments): array => [
                'kontrol_tarihi' => now()->toDateString(),
                'kontrol_eden' => $this->ekipman($arguments['id'])->muayene_yapan,
                'sonuc' => 'uygun',
            ])
            ->schema([
                DatePicker::make('kontrol_tarihi')->label('Kontrol tarihi')->required()->maxDate(now()),
                TextInput::make('kontrol_eden')->label('Kontrol firması / yetkili kişi'),
                TextInput::make('ekipnet_no')
                    ->label('EKİPNET Kayıt No (Opsiyonel)')
                    ->placeholder('Örn: K12345678')
                    ->helperText('İş Ekipmanları Yön. gereği yetkili muayene personeli EKİPNET kayıt numarası.'),
                TextInput::make('rapor_no')->label('Rapor no'),
                Select::make('sonuc')->label('Sonuç')->options(fn () => $this->sonuclar)->required(),
                DatePicker::make('sonraki_tarih')->label('Sonraki termin (isteğe bağlı)')->afterOrEqual('kontrol_tarihi'),
                FileUpload::make('dosya')
                    ->label('Kontrol raporu (PDF / görsel)')
                    ->disk('public')
                    ->directory(fn () => 'periyodik-kontrol/'.($this->firmaId ?: 'gecici').'/'.now()->format('Y'))
                    ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png'])
                    ->maxSize(20480),
                Textarea::make('notu')->label('Not')->rows(2),
            ])
            ->action(function (array $data, array $arguments): void {
                $e = $this->ekipman($arguments['id']);
                $dosyaYolu = $data['dosya'] ?? null;
                if (filled($dosyaYolu)) {
                    $beklenenOnEk = 'periyodik-kontrol/'.$e->firma_id.'/';
                    if (! str_starts_with((string) $dosyaYolu, $beklenenOnEk) && Storage::disk('public')->exists((string) $dosyaYolu)) {
                        $hedefYol = $beklenenOnEk.now()->format('Y').'/'.basename((string) $dosyaYolu);
                        Storage::disk('public')->move((string) $dosyaYolu, $hedefYol);
                        $dosyaYolu = $hedefYol;
                    }
                }
                $ekipnet = trim((string) ($data['ekipnet_no'] ?? ''));
                $kontrolEden = trim((string) ($data['kontrol_eden'] ?? ''));
                if ($ekipnet !== '' && ! str_contains($kontrolEden, $ekipnet)) {
                    $kontrolEden = trim($kontrolEden.' [EKİPNET: '.$ekipnet.']');
                }

                $e->fill([
                    'son_muayene_tarihi' => $data['kontrol_tarihi'],
                    'sonraki_vize_tarihi' => filled($data['sonraki_tarih'] ?? null)
                        ? $data['sonraki_tarih']
                        : Carbon::parse($data['kontrol_tarihi'])->addMonths($e->muayene_periyodu_ay)->toDateString(),
                    'muayene_yapan' => $kontrolEden ?: null,
                    'rapor_no' => $data['rapor_no'] ?: null,
                    'sonuc' => $data['sonuc'],
                ]);
                $e->save();

                $kayit = $e->kontroller()->whereDate('kontrol_tarihi', $data['kontrol_tarihi'])->first();
                $kayit?->update([
                    'notu' => $data['notu'] ?: null,
                    ...(filled($dosyaYolu) ? ['dosya_yolu' => $dosyaYolu, 'dosya_adi' => basename((string) $dosyaYolu)] : []),
                ]);

                unset($this->tumEkipmanlar, $this->kpi, $this->kategoriSayaclari, $this->portfoyEkipmanlari);
                $this->satirlariYukle();

                Notification::make()->title('Kontrol kaydedildi')->body($e->ekipman_adi.' — sonraki: '.$e->sonraki_vize_tarihi?->format('d.m.Y'))->success()->send();
            });
    }

    /**
     * Operatör / bakım alanları (12.11.2026) — yeni ekipman ve "Ayarlar" formunda ortak.
     *
     * @return array<int, Field>
     */
    private function operatorAlanlari(bool $duzenleme = false): array
    {
        return [
            TextInput::make('uretim_yili')->label('Üretim yılı')->numeric()->minValue(1950)->maxValue((int) date('Y') + 1),
            TextInput::make('bakim_sorumlusu')->label('Bakım sorumlusu')->placeholder('Arıza bildirimi bu kişiye gider'),
            TextInput::make('bakim_sorumlusu_eposta')->label('Bakım sorumlusu e-postası')->email(),
            TextInput::make('qr_pin')
                ->label('Operatör PIN (isteğe bağlı)')
                ->password()->revealable()->minLength(4)->maxLength(12)->regex('/^\d+$/')
                ->helperText($duzenleme
                    ? 'Boş bırakılırsa mevcut PIN değişmez. QR okutan operatör, PIN tanımlıysa önce PIN girer.'
                    : 'Boş bırakılırsa QR okutan herkes talimatı görür ve günlük kontrolü doldurabilir.'),
        ];
    }

    /** @param  array<string, mixed>  $data */
    private function pinHazirla(array $data): array
    {
        if (filled($data['qr_pin'] ?? null)) {
            $data['qr_pin'] = Hash::make($data['qr_pin']);
        } else {
            unset($data['qr_pin']);
        }
        if (array_key_exists('uretim_yili', $data) && blank($data['uretim_yili'])) {
            $data['uretim_yili'] = null;
        }

        return $data;
    }

    private function listeyiYenile(): void
    {
        unset($this->tumEkipmanlar, $this->kpi, $this->kategoriSayaclari, $this->portfoyEkipmanlari);
        $this->satirlariYukle();
    }

    /** Ekipman detayı: QR, belgeler / tebliğ, günlük kontroller, bakım-arıza kayıtları. */
    public function ekipmanDetayAction(): Action
    {
        return Action::make('ekipmanDetay')
            ->label('Detay')
            ->modalHeading(fn (array $arguments) => $this->ekipman($arguments['id'])->ekipman_adi)
            ->modalDescription(fn (array $arguments) => collect([$this->ekipman($arguments['id'])->tip, $this->ekipman($arguments['id'])->seri_no])->filter()->implode(' · ') ?: null)
            ->modalWidth('5xl')
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Kapat')
            // İçerikteki düğmeler (Ayarlar, İmzalı nüsha, Kapat) bu pencerenin alt penceresi olarak açılır.
            ->registerModalActions([$this->ekipmanAyarAction(), $this->tebligYukleAction(), $this->bakimKapatAction()])
            ->modalContent(function (array $arguments) {
                $e = $this->ekipman($arguments['id']);

                return view('filament.pages.partials.ekipman-detay', [
                    'e' => $e,
                    'talimat' => EkipmanKatalogu::firmaTalimati($e),
                    'form' => EkipmanKatalogu::kontrolFormu($e->tip),
                    'gunlukler' => $e->gunlukKontroller()->limit(30)->get(),
                    'bakimlar' => $e->bakimlar()->get(),
                ]);
            });
    }

    public function ekipmanAyarAction(): Action
    {
        return Action::make('ekipmanAyar')
            ->label('Ayarlar')
            ->modalHeading(fn (array $arguments) => 'Ekipman ayarları — '.$this->ekipman($arguments['id'])->ekipman_adi)
            ->fillForm(fn (array $arguments) => $this->ekipman($arguments['id'])->only(['ekipman_adi', 'tip', 'seri_no', 'marka_model', 'uretim_yili', 'konum', 'kapasite', 'bakim_sorumlusu', 'bakim_sorumlusu_eposta']))
            ->schema(fn () => [
                TextInput::make('ekipman_adi')->label('Ekipman tanımı / ismi')->required(),
                Select::make('tip')
                    ->label('Arşivdeki makineyle eşleştir (Ekipman tipi)')
                    ->placeholder('Seçilmedi — arşivden makine seçin veya arayın')
                    ->searchable()
                    ->options(function (Get $get): array {
                        $oneriler = EkipmanKatalogu::yakinOneriler((string) ($get('tip') ?: $get('ekipman_adi')), 5);
                        $secenekler = [];

                        if ($oneriler !== []) {
                            $oneriGrubu = [];
                            foreach ($oneriler as $o) {
                                $ek = $o['belgeler'] !== [] ? ' ('.implode(' · ', $o['belgeler']).')' : '';
                                $oneriGrubu[$o['tip']] = $o['tip'].$ek;
                            }
                            $secenekler['Önerilen Yakın Makineler'] = $oneriGrubu;
                        }

                        return $secenekler + EkipmanKatalogu::arsivSecenekleri();
                    })
                    ->helperText('Eşleştirme yapıldığında bu makinenin talimat, risk analizi, kontrol formu ve güvenlik afişi bağlanır.'),
                TextInput::make('seri_no')->label('Seri no / şasi / plaka'),
                TextInput::make('marka_model')->label('Marka / model'),
                TextInput::make('konum')->label('Konum / bölüm'),
                TextInput::make('kapasite')->label('Kapasite'),
                ...$this->operatorAlanlari(true),
                Toggle::make('pin_kaldir')->label('PIN\'i kaldır'),
                Toggle::make('qr_yenile')->label('QR kodunu yenile')
                    ->helperText('Eski QR etiketleri çalışmaz olur; yeni etiketi yazdırıp makineye asın.'),
            ])
            ->action(function (array $data, array $arguments): void {
                $e = $this->ekipman($arguments['id']);
                $pinKaldir = (bool) ($data['pin_kaldir'] ?? false);
                $qrYenile = (bool) ($data['qr_yenile'] ?? false);
                unset($data['pin_kaldir'], $data['qr_yenile']);

                if (filled($data['tip'] ?? null)) {
                    $bilgi = EkipmanKatalogu::arsivBilgisi((string) $data['tip']);
                    $data['tip'] = $bilgi['tip'];
                    if (blank($e->yasal_standart)) {
                        $data['yasal_standart'] = $bilgi['standart'];
                    }
                    if (blank($e->deney_test) && $bilgi['deney'] !== '') {
                        $data['deney_test'] = $bilgi['deney'];
                    }
                }

                $e->fill($this->pinHazirla($data));
                if ($pinKaldir) {
                    $e->qr_pin = null;
                }
                if ($qrYenile) {
                    $e->qr_anahtar = IsEkipmani::yeniQrAnahtari();
                }
                $e->save();
                $this->listeyiYenile();
                Notification::make()->title('Ekipman güncellendi')->success()->send();
            });
    }

    public function tebligYukleAction(): Action
    {
        return Action::make('tebligYukle')
            ->label('İmzalı nüshayı yükle')
            ->modalHeading(fn (array $arguments) => 'İmzalı tebliğ nüshası — '.$this->ekipman($arguments['id'])->ekipman_adi)
            ->modalDescription('İşverene imzalatılan tebliğ tutanağının (ve varsa talimatın) fotoğrafını ya da PDF\'ini yükleyin; ekipman "Tebliğ edildi" olur.')
            ->modalSubmitActionLabel('Yükle ve tebliğ edildi say')
            ->fillForm(['teblig_tarihi' => now()->toDateString()])
            ->schema([
                FileUpload::make('dosya')
                    ->label('İmzalı nüsha (fotoğraf / PDF)')
                    ->disk('local')
                    ->directory(fn () => EkipmanTebligPaketi::IMZALI_KLASOR.'/'.now()->format('Y'))
                    ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png', 'image/webp', 'image/heic'])
                    ->maxSize(20480)
                    ->required(),
                DatePicker::make('teblig_tarihi')->label('Tebliğ tarihi')->required()->maxDate(now()),
            ])
            ->action(function (array $data, array $arguments): void {
                $e = $this->ekipman($arguments['id']);
                EkipmanTebligPaketi::imzaliKaydet($e, $data['dosya'], $data['teblig_tarihi']);
                $this->listeyiYenile();
                Notification::make()->title('Tebliğ edildi olarak işaretlendi')->body($e->ekipman_adi)->success()->send();
            });
    }

    public function tebligPaketiIndir(int $id)
    {
        $yanit = EkipmanTebligPaketi::indir($this->ekipman($id));
        $this->listeyiYenile();

        return $yanit;
    }

    public function imzaliNushaIndir(int $id)
    {
        $e = $this->ekipman($id);
        if (! $e->imzali_belge_yolu || ! Storage::disk('local')->exists($e->imzali_belge_yolu)) {
            Notification::make()->title('Dosya bulunamadı')->danger()->send();

            return null;
        }

        return Storage::disk('local')->download($e->imzali_belge_yolu, 'imzali-teblig-'.Str::slug($e->ekipman_adi).'.'.pathinfo($e->imzali_belge_yolu, PATHINFO_EXTENSION));
    }

    public function bakimKapatAction(): Action
    {
        return Action::make('bakimKapat')
            ->label('Kapat')
            ->modalHeading('Arıza / bakım kaydını kapat')
            ->modalDescription('Onarım yapıldı ve makine kullanıma uygun mu? Kapatılan kayıt geçmişte kalır.')
            ->schema([Textarea::make('kapanis_notu')->label('Yapılan işlem')->rows(3)->required()])
            ->action(function (array $data, array $arguments): void {
                $b = IsEkipmaniBakimi::query()
                    ->whereIn('is_ekipmani_id', IsEkipmani::query()->whereIn('firma_id', array_keys($this->firmalar))->select('id'))
                    ->findOrFail($arguments['id']);
                $b->update(['durum' => 'kapali', 'kapanis_zamani' => now(), 'kapanis_notu' => $data['kapanis_notu']]);
                if ($this->firma && auth()->user()) {
                    BildirimTarayici::tara(auth()->user(), $this->firma->id);
                }
                $this->listeyiYenile();
                Notification::make()->title('Kayıt kapatıldı')->success()->send();
            });
    }

    public function kontrolGecmisiAction(): Action
    {
        return Action::make('kontrolGecmisi')
            ->label('Geçmiş')
            ->modalHeading(fn (array $arguments) => 'Kontrol Geçmişi — '.$this->ekipman($arguments['id'])->ekipman_adi)
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Kapat')
            ->modalContent(fn (array $arguments) => view('filament.pages.partials.ekipman-kontrol-gecmisi', [
                'kontroller' => $this->ekipman($arguments['id'])->kontroller()->get(),
            ]));
    }

    public function kontrolRaporuIndir(int $kontrolId)
    {
        $k = IsEkipmaniKontrolu::query()
            ->whereIn('is_ekipmani_id', IsEkipmani::query()->whereIn('firma_id', array_keys($this->firmalar))->select('id'))
            ->findOrFail($kontrolId);

        if (! $k->dosya_yolu || ! Storage::disk('public')->exists($k->dosya_yolu)) {
            Notification::make()->title('Dosya bulunamadı')->danger()->send();

            return null;
        }

        return Storage::disk('public')->download($k->dosya_yolu, $k->dosya_adi);
    }

    public function ekipmanKaydet(array $data): void
    {
        if (! $this->firma) {
            return;
        }

        $data['firma_id'] = $this->firma->id;
        $data['muayene_periyodu_ay'] = (int) (($data['muayene_periyodu_ay'] ?? null) ?: 12);
        $data['aktif'] = true;
        $data['kategori_adi'] = config('isg.periyodik_kontrol.kategoriler.'.$data['kategori'].'.ad');

        if (blank($data['tip'] ?? null) && filled($data['ekipman_adi'] ?? null)) {
            $data['tip'] = EkipmanKatalogu::tipBul((string) $data['ekipman_adi']);
        } elseif (filled($data['tip'] ?? null)) {
            $data['tip'] = EkipmanKatalogu::tipBul((string) $data['tip']) ?? trim((string) $data['tip']);
        }

        // Tip seçildiyse yasal standart / deney config'ten çekilir.
        $tanim = collect(config('isg.periyodik_kontrol.tipler.'.$data['kategori'], []))
            ->firstWhere('ad', $data['tip'] ?? null);

        if ($tanim) {
            $data['yasal_standart'] = $tanim['standart'];
            $data['deney_test'] = $tanim['deney'];
        } elseif (filled($data['tip'] ?? null)) {
            $bilgi = EkipmanKatalogu::arsivBilgisi((string) $data['tip']);
            $data['yasal_standart'] = $bilgi['standart'];
            if ($bilgi['deney'] !== '') {
                $data['deney_test'] = $bilgi['deney'];
            }
        }

        $data = $this->pinHazirla($data);
        $ekipman = IsEkipmani::create($data);

        unset($this->tumEkipmanlar, $this->kpi, $this->kategoriSayaclari);
        $this->satirlariYukle();

        Notification::make()->title('Ekipman tanımlandı')->body($data['ekipman_adi'])->success()->send();
        $this->ekipmanBaglantiUyarisi($ekipman);
    }

    /**
     * Muayene sonucu "Uygun Değil" veya "Süresi Dolan" ekipmandan tek tıkla DÖF açar
     * (DofOlustur sayfasına ekipman bilgisi önceden doldurulmuş şekilde aktarır).
     */
    public function ekipmandanDofAc(int $id)
    {
        if (! $this->firma) {
            return null;
        }

        $ekipman = IsEkipmani::query()
            ->where('firma_id', $this->firma->id)
            ->findOrFail($id);

        $vize = $ekipman->vizeDurumu();
        $uygunsuz = $ekipman->sonuc === 'uygun_degil' || $vize === 'uygun_degil';
        $ekBilgi = collect([
            $ekipman->seri_no ? 'Seri/Plaka: '.$ekipman->seri_no : null,
            $ekipman->konum ? 'Konum: '.$ekipman->konum : null,
            $ekipman->sonraki_vize_tarihi ? 'Son Vize: '.$ekipman->sonraki_vize_tarihi->format('d.m.Y') : null,
            $ekipman->rapor_no ? 'Rapor No: '.$ekipman->rapor_no : null,
        ])->filter()->implode(' · ');

        $tespit = $uygunsuz
            ? "Periyodik muayene sonucu UYGUN DEĞİL (Ağır Kusur): {$ekipman->ekipman_adi}".($ekBilgi ? " ({$ekBilgi})" : '').'. Ekipman kusurlar giderilip yeniden uygunluk raporu alınana kadar kullanım dışı bırakılmalıdır.'
            : "Periyodik kontrol süresi dolmuş ekipman: {$ekipman->ekipman_adi}".($ekBilgi ? " ({$ekBilgi})" : '').'. İş Ekipmanları Yönetmeliği EK-III uyarınca yetkili kişi/kuruluş tarafından periyodik muayene yaptırılmalıdır.';

        $oneri = $uygunsuz
            ? 'Ekipmanı derhal kilitleyip etiketleyerek (LOTO) kullanım dışı bırakın; tespit edilen ağır kusurları giderip akredite muayene kuruluşundan yeni uygunluk raporu alın.'
            : 'Akredite/yetkili muayene kuruluşu ile periyodik kontrolü ivedilikle yaptırın ve raporu EKİPNET/dosya kaydına işleyin.';

        session(['dof_aktarim' => [
            'firma_id' => $this->firma->id,
            'kaynak' => 'Periyodik Kontrol',
            'maddeler' => [[
                'tespit' => $tespit,
                'oncelik' => $uygunsuz ? 'kritik' : 'yuksek',
                'oneri' => $oneri,
                'sorumlu' => 'İşveren / İşveren Vekili',
                'termin' => now()->addDays($uygunsuz ? 3 : 7)->toDateString(),
                'durum' => 'acik',
            ]],
        ]]);

        return $this->redirect(DofOlustur::getUrl(['firma' => $this->firma->id]));
    }

    /**
     * Muayene sonucu "Uygun Değil" veya "Süresi Dolan" ekipman için SHA-256 + IP loglu
     * resmi İşveren Tebliği oluşturur ve gönderir.
     */
    public function ekipmandanTebligEt(int $id): void
    {
        if (! $this->firma) {
            return;
        }

        $kullanici = auth()->user();
        if (! $kullanici) {
            return;
        }

        $ekipman = IsEkipmani::query()
            ->where('firma_id', $this->firma->id)
            ->findOrFail($id);

        $vize = $ekipman->vizeDurumu();
        $uygunsuz = $ekipman->sonuc === 'uygun_degil' || $vize === 'uygun_degil';

        $baslik = $uygunsuz
            ? "ACİL: {$ekipman->ekipman_adi} — Periyodik Muayene Uygun Değil (Kullanım Dışı Bırakılmalıdır)"
            : "Periyodik Kontrol Süresi Dolan Ekipman Tebliği — {$ekipman->ekipman_adi}";

        $detaylar = collect([
            'Ekipman: '.$ekipman->ekipman_adi,
            $ekipman->tip && $ekipman->tip !== $ekipman->ekipman_adi ? 'Tip: '.$ekipman->tip : null,
            $ekipman->seri_no ? 'Seri No / Plaka: '.$ekipman->seri_no : null,
            $ekipman->konum ? 'Konum: '.$ekipman->konum : null,
            $ekipman->yasal_standart ? 'Yasal Standart: '.$ekipman->yasal_standart : null,
            $ekipman->son_muayene_tarihi ? 'Son Muayene Tarihi: '.$ekipman->son_muayene_tarihi->format('d.m.Y') : null,
            $ekipman->sonraki_vize_tarihi ? 'Sonraki Vize Tarihi: '.$ekipman->sonraki_vize_tarihi->format('d.m.Y') : null,
            $ekipman->rapor_no ? 'Rapor No: '.$ekipman->rapor_no : null,
        ])->filter()->implode("\n");

        $icerik = ($uygunsuz
            ? "6331 sayılı İş Sağlığı ve Güvenliği Kanunu ve İş Ekipmanlarının Kullanımında Sağlık ve Güvenlik Şartları Yönetmeliği (EK-III) uyarınca aşağıda bilgileri yer alan iş ekipmanının periyodik muayene sonucu UYGUN DEĞİL olarak tespit edilmiştir.\n\nAğır kusurlar giderilip yetkili kişi/kuruluş tarafından yeniden uygunluk raporu düzenleninceye kadar ekipmanın derhal kullanım dışı bırakılması hususu işverene resmi olarak tebliğ olunur."
            : "6331 sayılı İş Sağlığı ve Güvenliği Kanunu ve İş Ekipmanlarının Kullanımında Sağlık ve Güvenlik Şartları Yönetmeliği (EK-III) uyarınca aşağıda bilgileri yer alan iş ekipmanının periyodik kontrol süresi dolmuştur.\n\nYetkili kişi/akredite muayene kuruluşu tarafından periyodik kontrolün ivedilikle yaptırılması ve raporun İSG dosyasına eklenmesi hususu işverene resmi olarak tebliğ olunur.")
            ."\n\n".$detaylar;

        $taslak = TebligServisi::taslakOlustur($this->firma, $kullanici, [
            'category' => $uygunsuz ? 'HAYATI_TEHLIKE' : 'DOF_EKSIKLIK',
            'title' => $baslik,
            'content' => $icerik,
            'due_date' => now()->addDays($uygunsuz ? 3 : 7)->toDateString(),
        ], request());

        $teblig = TebligServisi::gonder($taslak, $kullanici, request());

        Notification::make()
            ->title('İşverene resmi tebliğ gönderildi')
            ->body("{$teblig->teblig_no} · SHA-256 doğrulamalı tebliğ kaydı oluşturuldu.")
            ->success()
            ->actions([
                Action::make('tebligKutusu')
                    ->label('Tebliğ Kutusunu Aç')
                    ->button()
                    ->url(TebligKutusu::getUrl()),
            ])
            ->send();
    }

    /**
     * Yeni ekipman/makine eklendiğinde: yürürlükteki Risk Değerlendirmesinde madde yoksa
     * net uyarı + tek tıkla "Risk Analizine Ekle (Kütüphane/AI)" aksiyonu, ayrıca eksik
     * talimat/günlük kontrol/afiş varsa Toplu Makine Paketi yönlendirmesi gösterir.
     */
    private function ekipmanBaglantiUyarisi(IsEkipmani $ekipman): void
    {
        if (! $this->firma) {
            return;
        }

        $tanim = EkipmanKatalogu::tanim($ekipman->tip);
        $riskDurum = EkipmanKatalogu::ekipmanRiskteVarMi($this->firma, $ekipman);
        $satirlar = [];
        $aksiyonlar = [];

        if (! $riskDurum['var']) {
            $satirlar[] = 'Bu ekipman için aktif risk değerlendirmesinde madde bulunmuyor.';
            $aksiyonlar[] = Action::make('ekipmanRiskEkle')
                ->label('Risk Analizine Ekle (Kütüphane/AI)')
                ->button()
                ->url(EkipmanKatalogu::ekipmanRiskEkleUrl(
                    $this->firma,
                    $ekipman,
                    $riskDurum['rd'],
                    $riskDurum['kutuphanede_var'],
                ));
        } elseif ($riskDurum['eksik_adet'] > 0 && $riskDurum['rd']) {
            $satirlar[] = 'Risk değerlendirmesinde bu ekipmana ait '.$riskDurum['eksik_adet'].' ek kütüphane maddesi daha mevcut.';
            $aksiyonlar[] = Action::make('riskAc')
                ->label('Risk değerlendirmesini aç')
                ->button()
                ->url(RiskDegerlendirmesiResource::getUrl('edit', ['record' => $riskDurum['rd']]));
        }

        $talimatYok = EkipmanKatalogu::talimatSablonlari($ekipman->tip) === [];
        $gunlukYok = EkipmanKatalogu::kontrolFormu($ekipman->tip) === null;
        $afisYok = EkipmanAfisKutuphanesi::ekipmanAfisi($ekipman, EkipmanAfisKutuphanesi::hazirAfisler()) === null;
        $eksikBelgeler = array_values(array_filter([
            $talimatYok ? 'Talimat' : null,
            $gunlukYok ? 'Günlük kontrol formu' : null,
            $afisYok ? 'Güvenlik afişi' : null,
        ]));

        if ($eksikBelgeler !== []) {
            $satirlar[] = 'Eksik ekipman belgeleri: '.implode(', ', $eksikBelgeler).'.';
            if (TopluMakinePaketi::canAccess()) {
                $aksiyonlar[] = Action::make('topluMakinePaketi')
                    ->label('Toplu Makine Paketi ile Üret')
                    ->button()
                    ->url(TopluMakinePaketi::getUrl(['makine' => $ekipman->tip ?: $ekipman->ekipman_adi]));
            }
        }

        if ($tanim) {
            if ($talimat = EkipmanKatalogu::talimatSablonu($ekipman->tip)) {
                $satirlar[] = 'Talimat firmanın talimatlarında: '.$talimat['baslik'].' (teslim tutanağına dahil).';
            }

            if ($tanim['kontrol_formu']) {
                $satirlar[] = 'Kontrol formu: "Çıktı Al → Günlük / Haftalık Kontrol Formu".';
            }

            $satirlar[] = EkipmanKatalogu::periyodikMi($ekipman->kategori)
                ? ($ekipman->son_muayene_tarihi ? 'Periyodik muayene takibi başladı.' : 'Periyodik muayene tarihi girilmedi — tarih girilene kadar uyarı verilir.')
                : 'Periyodik muayene yükümlülüğü yok (kullanım öncesi kontrol formuyla takip).';
        }

        if ($satirlar === []) {
            return;
        }

        $baslik = ($ekipman->tip ?: $ekipman->ekipman_adi).' — bağlantılı işler';

        Notification::make()
            ->title($baslik)
            ->body(new HtmlString(collect($satirlar)->map(fn ($s) => e($s))->implode('<br>')))
            ->warning()
            ->persistent()
            ->actions($aksiyonlar)
            ->send();
    }
}
