<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\HizliArsivYukleme;
use App\Filament\Concerns\SahaHizliIslemleri;
use App\Filament\Concerns\SinirliErisim;
use App\Models\ArsivDosya;
use App\Models\DofRaporu;
use App\Models\Firma;
use App\Models\SahaAnalizi;
use App\Models\SahaBulgusu;
use App\Models\TespitOneriDefteri;
use App\Models\YillikPlan;
use App\Models\ZiyaretProgrami as ZiyaretProgramiModel;
use App\Support\ArsivKurali;
use App\Support\GorevDurumu;
use App\Support\GuvenliFoto;
use App\Support\IsverenWhatsApp;
use App\Support\KomutaFirma;
use App\Support\KullaniciAyarlari;
use BackedEnum;
use Barryvdh\DomPDF\Facade\Pdf;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Ziyaret Modu (kullanıcı isteği 04.10.2026: "sahadaki eksikleri görerek o
 * firmanın ziyaretinde tamamlamak") — telefonda firmaya girince tek ekran:
 * bu ayın yıllık plan maddeleri (gerçekleşti işareti), OSGB arşivindeki eksik
 * evraklar (📷 tek dokunuşla yükleme), açık saha bulguları ve DÖF maddeleri
 * (fotoğrafla "giderildi"), süresi geçen eğitim / sağlık / kontrol işleri,
 * hızlı aksiyonlar ve "Ziyareti Bitir" (ziyaret programına işler, özet paylaşılır).
 * Bugün ziyaret programında planlı tek firma varsa kendiliğinden açılır.
 */
class ZiyaretModu extends Page
{
    use HizliArsivYukleme;
    use SahaHizliIslemleri;
    use SinirliErisim;

    protected string $view = 'filament.pages.ziyaret-modu';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-map-pin';

    protected static string|UnitEnum|null $navigationGroup = 'Genel';

    /** Menüde gizli — ana sayfasının sekme şeridinden açılır (App\Support\SayfaAileleri). */
    protected static bool $shouldRegisterNavigation = false;

    protected static ?int $navigationSort = 95;

    protected static ?string $slug = 'ziyaret';

    protected static ?string $title = 'Ziyaret Modu';

    protected static ?string $navigationLabel = 'Ziyaret Modu (Bugün)';

    #[Url(as: 'firma')]
    public ?int $firmaId = null;

    /** Saha Ekranı kısayolu: ?islem=ptw (iş izni kapat) ya da ?islem=ramak (ramak kala) paneli açar. */
    #[Url(as: 'islem')]
    public ?string $islem = null;

    /** @var array<string, mixed> "b12" / "d5_2" → kapanış fotoğrafı */
    public array $kapanisFoto = [];

    /** @var array<string, string> "b12" / "d5_2" → kapanış notu */
    public array $kapanisNot = [];

    public ?string $acikKapanis = null;

    public bool $ozetAcik = false;

    public function mount(): void
    {
        if ($this->firmaId && ! array_key_exists($this->firmaId, $this->firmalar)) {
            $this->firmaId = null;
        }

        $this->firmaId ??= session('ziyaret_firma') && array_key_exists((int) session('ziyaret_firma'), $this->firmalar) && $this->bugunPlanli->isEmpty()
            ? (int) session('ziyaret_firma')
            : ($this->bugunPlanli->count() === 1 ? $this->bugunPlanli->first()['firma_id'] : null);

        // Saha modülü ortak firma bağlamı (App\Support\KomutaFirma): başka sayfada seçilen firma burada açılır.
        $this->firmaId ??= KomutaFirma::baslangic($this->firmalar);

        $this->firmaSecildi();

        if (in_array($this->islem, ['ptw', 'ramak'], true)) {
            $this->hizliIslemAc($this->islem);
        }
    }

    public function updatedFirmaId(): void
    {
        $this->firmaSecildi();
        $this->yenile();
    }

    private function firmaSecildi(): void
    {
        if ($this->firmaId) {
            // Alt menüdeki Saha Gözlem / Arşiv kısayolları bu firmayla açılır.
            session(['ziyaret_firma' => $this->firmaId]);
            KomutaFirma::sec($this->firmaId);
        }
    }

    private function yenile(): void
    {
        unset($this->firma, $this->planMaddeleri, $this->arsivDurumu, $this->acikBulgular, $this->acikDofler, $this->gorevler, $this->bugunYapilanlar, $this->bugunkuZiyaret, $this->aktifIzinler, $this->sonRamakKalalar);
    }

    protected function hizliArsivFirmasi(): ?Firma
    {
        return $this->firma;
    }

    protected function hizliArsivKaydedildi(ArsivDosya $d): void
    {
        $this->yenile();
    }

    /*
    |--------------------------------------------------------------------------
    | Veri
    |--------------------------------------------------------------------------
    */

    #[Computed]
    public function firmalar(): array
    {
        return Firma::query()->calismaPortfoyu()->where('aktif', true)->orderBy('unvan')->secenekler()->all();
    }

    /** @return Collection<int, array{firma_id: int, unvan: string, amac: ?string, durum: string}> bugün ziyaret programında planlı firmalar */
    #[Computed]
    public function bugunPlanli(): Collection
    {
        $bugun = Carbon::today();

        return ZiyaretProgramiModel::query()
            ->whereIn('firma_id', array_keys($this->firmalar))
            ->where('yil', $bugun->year)
            ->get()
            ->flatMap(fn (ZiyaretProgramiModel $p) => collect(ZiyaretProgramiModel::ayGirdileri(($p->ziyaretler ?? [])[$bugun->month - 1] ?? null))
                ->filter(fn ($g) => filled($g['tarih'] ?? null) && Carbon::parse($g['tarih'])->isSameDay($bugun))
                ->map(fn ($g) => ['firma_id' => $p->firma_id, 'unvan' => $this->firmalar[$p->firma_id], 'amac' => $g['amac'] ?? null, 'durum' => $g['durum'] ?? 'planlandi']))
            ->unique('firma_id')
            ->values();
    }

    #[Computed]
    public function firma(): ?Firma
    {
        return $this->firmaId ? Firma::query()->calismaPortfoyu()->find($this->firmaId) : null;
    }

    /** @return array{ay: int, maddeler: array<int, array<string, mixed>>, plan_var: bool} bu ayın yıllık plan maddeleri */
    #[Computed]
    public function planMaddeleri(): array
    {
        $ay = (int) now()->month - 1;
        $plan = $this->firma ? YillikPlan::query()->where('firma_id', $this->firma->id)->where('yil', now()->year)->first() : null;

        return ['ay' => $ay, 'maddeler' => $plan?->ayinYapilacaklari($ay) ?? [], 'plan_var' => (bool) $plan];
    }

    /** @return array<string, array<string, mixed>> takip edilen OSGB arşiv evraklarının durumu */
    #[Computed]
    public function arsivDurumu(): array
    {
        if (! $this->firma) {
            return [];
        }

        $kayitlar = ArsivDosya::query()->where('firma_id', $this->firma->id)->get()
            ->groupBy(fn (ArsivDosya $d) => ArsivKurali::kategori($d->kategori)['anahtar']);
        $haric = KullaniciAyarlari::arsivHaric();

        return collect(config('arsiv.kategoriler'))
            ->filter(fn ($k, $a) => $k['grup'] === config('arsiv.takip_grubu') && ! in_array($a, $haric, true))
            ->map(fn ($k, $a) => ArsivKurali::durum($this->firma, $a, $kayitlar->get($a, collect()), null, $haric) + ['ad' => $k['ad'], 'ikon' => $k['ikon']])
            ->all();
    }

    /** @return Collection<int, SahaBulgusu> */
    #[Computed]
    public function acikBulgular(): Collection
    {
        return $this->firma
            ? SahaBulgusu::query()->where('firma_id', $this->firma->id)->whereIn('durum', ['acik', 'devam_ediyor'])->orderByRaw('termin is null')->orderBy('termin')->get()
            : collect();
    }

    /**
     * Saha bulgusuna bağlanmamış (eski) açık DÖF maddeleri — bağlı olanlar
     * bulgu olarak listelenir, çift görünmez (BulguHavuzu, 08.10.2026).
     *
     * @return Collection<int, array{rapor_id: int, index: int, belge_no: ?string, madde: array<string, mixed>}>
     */
    #[Computed]
    public function acikDofler(): Collection
    {
        if (! $this->firma) {
            return collect();
        }

        return DofRaporu::query()->where('firma_id', $this->firma->id)->get()
            ->flatMap(fn (DofRaporu $r) => collect($r->maddeler ?? [])
                ->map(fn ($m, $i) => ['rapor_id' => $r->id, 'index' => $i, 'belge_no' => $r->belge_no, 'madde' => $m])
                ->filter(fn ($s) => ($s['madde']['durum'] ?? 'acik') !== 'tamamlandi' && empty($s['madde']['bulgu_id'])))
            ->sortBy(fn ($s) => $s['madde']['termin'] ?? '9999-12-31')
            ->values();
    }

    /** @return array<int, array<string, mixed>> eğitim / sağlık / periyodik kontrol / KKD / ölçüm (DÖF ayrı listede) */
    #[Computed]
    public function gorevler(): array
    {
        return $this->firma
            ? collect(GorevDurumu::tarihliGorevler($this->firma))->reject(fn ($g) => $g['baslik'] === 'DÖF')->values()->all()
            : [];
    }

    /** @return array<string, int|Collection> bugün bu firmada yapılanlar (özet için) */
    #[Computed]
    public function bugunYapilanlar(): array
    {
        if (! $this->firma) {
            return [];
        }

        $bugun = Carbon::today()->toDateString();

        return [
            'arsiv' => ArsivDosya::query()->saglikSuzgeci(\Filament\Facades\Filament::auth()->user())->where('firma_id', $this->firma->id)->whereDate('created_at', $bugun)->get(),
            'bulgu_kapanan' => SahaBulgusu::query()->where('firma_id', $this->firma->id)->whereDate('kapanis_tarihi', $bugun)->count(),
            'bulgu_yeni' => SahaBulgusu::query()->where('firma_id', $this->firma->id)->whereDate('created_at', $bugun)->count(),
            'dof_kapanan' => DofRaporu::query()->where('firma_id', $this->firma->id)->get()
                // Bulguya bağlı maddenin kapanışı bulgu_kapanan'da sayılır
                ->sum(fn (DofRaporu $r) => collect($r->maddeler ?? [])->where('kapatma_tarihi', $bugun)->filter(fn ($m) => empty($m['bulgu_id']))->count()),
            'gozlem' => SahaAnalizi::query()->where('firma_id', $this->firma->id)->whereDate('created_at', $bugun)->count(),
        ];
    }

    /** @return ?array{ay: int, sira: int, girdi: array<string, mixed>} ziyaret programında bugünün girdisi */
    #[Computed]
    public function bugunkuZiyaret(): ?array
    {
        if (! $this->firma) {
            return null;
        }

        $bugun = Carbon::today();
        $p = ZiyaretProgramiModel::query()->where('firma_id', $this->firma->id)->where('yil', $bugun->year)->first();

        foreach (ZiyaretProgramiModel::ayGirdileri(($p?->ziyaretler ?? [])[$bugun->month - 1] ?? null) as $sira => $g) {
            if (filled($g['tarih'] ?? null) && Carbon::parse($g['tarih'])->isSameDay($bugun)) {
                return ['ay' => $bugun->month - 1, 'sira' => $sira, 'girdi' => $g];
            }
        }

        return null;
    }

    /*
    |--------------------------------------------------------------------------
    | İşlemler
    |--------------------------------------------------------------------------
    */

    public function firmaSec(int $id): void
    {
        $this->firmaId = array_key_exists($id, $this->firmalar) ? $id : null;
        $this->updatedFirmaId();
    }

    public function planMaddesiIsaretle(string $alan, int $index): void
    {
        $plan = $this->firma ? YillikPlan::query()->where('firma_id', $this->firma->id)->where('yil', now()->year)->first() : null;
        $plan?->gerceklestiDegistir($alan, $index, (int) now()->month - 1);
        unset($this->planMaddeleri, $this->planGruplari);
    }

    /**
     * Ziyaret kontrol listesinin 4 kategorisi (29.10.2026): yıllık plandaki ~20 konu grubu (`grup`) sahada tek
     * akordeonda toplanır. Anahtar → [görünen ad, grup öneki listesi]; eşleşmeyen grup son kategoriye düşer.
     */
    public const PLAN_KATEGORILERI = [
        'risk' => ['Risk & Ekipman / İskele', ['RİSK YÖNETİMİ', 'İŞ EKİPMANLARI', 'ELEKTRİK', 'MAKİNE GÜVENLİĞİ', 'ARAÇ GÜVENLİĞİ', 'ALT İŞVEREN', 'KAZA', 'BELGELER']],
        'yangin' => ['Yangın & Acil Durum', ['ACİL DURUM', 'YANGIN']],
        'egitim' => ['Eğitim & KKD', ['EĞİTİM', 'KKD']],
        'ortam' => ['Ortam & Hijyen', ['İŞYERİ DÜZENİ', 'KİMYASAL', 'ERGONOMİ', 'SAĞLIK']],
    ];

    /**
     * Bu ayın plan maddeleri 4 kategoride.
     *
     * @return array<string, array{ad: string, maddeler: array<int, array<string, mixed>>, yapilan: int, toplam: int}>
     */
    #[Computed]
    public function planGruplari(): array
    {
        $gruplar = [];
        foreach (self::PLAN_KATEGORILERI as $kod => [$ad]) {
            $gruplar[$kod] = ['ad' => $ad, 'maddeler' => [], 'yapilan' => 0, 'toplam' => 0];
        }
        $son = array_key_last(self::PLAN_KATEGORILERI);

        foreach ($this->planMaddeleri['maddeler'] as $m) {
            $kod = $son;
            foreach (self::PLAN_KATEGORILERI as $k => [, $onekler]) {
                foreach ($onekler as $onek) {
                    if (str_starts_with(mb_strtoupper((string) ($m['grup'] ?? '')), $onek)) {
                        $kod = $k;
                        break 2;
                    }
                }
            }

            $gruplar[$kod]['maddeler'][] = $m;
            $gruplar[$kod]['toplam']++;
            $gruplar[$kod]['yapilan'] += $m['gerceklesti'] ? 1 : 0;
        }

        return array_filter($gruplar, fn (array $g) => $g['toplam'] > 0);
    }

    /** Bir kategorideki henüz işaretlenmemiş tüm maddeleri "uygun / yapıldı" yapar. */
    public function kategoriTumunuUygunIsaretle(string $kod): void
    {
        $plan = $this->firma ? YillikPlan::query()->where('firma_id', $this->firma->id)->where('yil', now()->year)->first() : null;

        foreach ($this->planGruplari[$kod]['maddeler'] ?? [] as $m) {
            if (! $m['gerceklesti']) {
                $plan?->gerceklestiDegistir($m['alan'], $m['index'], (int) now()->month - 1);
            }
        }

        unset($this->planMaddeleri, $this->planGruplari);
    }

    /** Tek tıkla uygunsuzluk: plan maddesi Hızlı Bulgu formuna taslak olarak taşınır. */
    public function planMaddesiUygunsuz(string $alan, int $index)
    {
        $madde = collect($this->planMaddeleri['maddeler'])->first(fn (array $m) => $m['alan'] === $alan && $m['index'] === $index);

        if (! $madde || ! $this->firmaId) {
            return null;
        }

        session(['hizli_bulgu_taslak' => [
            'firma_id' => $this->firmaId,
            'uygunsuzluk' => 'Plan maddesi uygulanmıyor / uygun değil: '.$madde['baslik'],
            'bolum' => $madde['grup'] ?? null,
        ]]);

        return $this->redirect(HizliSahaBulgusu::getUrl());
    }

    public function kapanisAc(?string $anahtar): void
    {
        $this->acikKapanis = $this->acikKapanis === $anahtar ? null : $anahtar;
    }

    private function kapanisFotografi(string $anahtar, string $klasor): ?string
    {
        $foto = $this->kapanisFoto[$anahtar] ?? null;

        return GuvenliFoto::yukle($foto, $klasor);
    }

    /** Saha bulgusunu sahada "giderildi" olarak kapatır (Yüksek/Kritik için fotoğraf veya not zorunlu). */
    public function bulguKapat(int $id): void
    {
        $b = $this->firma ? SahaBulgusu::query()->where('firma_id', $this->firma->id)->find($id) : null;

        if (! $b) {
            return;
        }

        $anahtar = 'b'.$id;
        $not = trim((string) ($this->kapanisNot[$anahtar] ?? ''));
        $foto = $this->kapanisFotografi($anahtar, 'saha-bulgu');

        // [K2 · 10.12.2026] DÖF / saha bulgusu kilidi: her kapanışta kapanış fotoğrafı zorunlu
        // (yeni çekilen ya da kayıtta zaten bulunan işveren/uzman kanıtı).
        $kanit = $foto ?: $b->mevcutKanitYolu();
        if (blank($kanit)) {
            Notification::make()
                ->title('Kapanış fotoğrafı zorunludur')
                ->body('Bulgunun giderildiğini gösteren fotoğrafı ekleyip yeniden kapatın.')
                ->danger()
                ->send();

            return;
        }

        $b->update([
            'durum' => 'kapandi',
            'kapanis_tarihi' => Carbon::today()->toDateString(),
            'kapanis_notu' => $not ?: 'Ziyarette yerinde kontrol edildi, giderildi.',
            'kapanis_kaniti_dosya' => $kanit,
            'fotograflar' => $foto ? [...($b->fotograflar ?? []), $foto] : $b->fotograflar,
        ]);

        unset($this->kapanisFoto[$anahtar], $this->kapanisNot[$anahtar]);
        $this->acikKapanis = null;
        unset($this->acikBulgular, $this->bugunYapilanlar);
        Notification::make()->title('Bulgu kapatıldı')->success()->send();
    }

    /** DÖF maddesini sahada tamamlandı yapar (Yüksek/Kritik için fotoğraf veya not zorunlu). */
    public function dofKapat(int $raporId, int $index): void
    {
        $r = $this->firma ? DofRaporu::query()->where('firma_id', $this->firma->id)->find($raporId) : null;

        if (! $r || ! isset($r->maddeler[$index])) {
            return;
        }

        $anahtar = 'd'.$raporId.'_'.$index;
        $maddeler = $r->maddeler;
        $not = trim((string) ($this->kapanisNot[$anahtar] ?? ''));
        $foto = $this->kapanisFotografi($anahtar, 'dof-foto');

        // [K2 · 10.12.2026] DÖF Oluştur ekranıyla aynı kural: kapanış fotoğrafı zorunlu. Fotoğrafsız
        // kapatılan madde bağlı saha bulgusunu açık bırakıp iki kayıt arasında çelişki yaratıyordu.
        if (! $foto && blank($maddeler[$index]['kapatma_foto'] ?? null)) {
            Notification::make()
                ->title('Kapanış fotoğrafı zorunludur')
                ->body('DÖF maddesinin giderildiğini gösteren fotoğrafı ekleyip yeniden kapatın.')
                ->danger()
                ->send();

            return;
        }

        $maddeler[$index]['durum'] = 'tamamlandi';
        $maddeler[$index]['kapatma_tarihi'] = Carbon::today()->toDateString();
        $maddeler[$index]['closed_at'] = now()->toIso8601String();
        $maddeler[$index]['closed_by'] = Filament::auth()->id();
        $maddeler[$index]['closed_by_name'] = Filament::auth()->user()?->name;
        $maddeler[$index]['kapatma_notu'] = $not ?: 'Ziyarette yerinde kontrol edildi, tamamlandı.';

        if ($foto) {
            $maddeler[$index]['kapatma_foto'] = $foto;
        }

        $r->update(['maddeler' => $maddeler]);

        unset($this->kapanisFoto[$anahtar], $this->kapanisNot[$anahtar]);
        $this->acikKapanis = null;
        unset($this->acikDofler, $this->bugunYapilanlar);
        Notification::make()->title('DÖF maddesi tamamlandı')->success()->send();
    }

    /** Ziyareti ziyaret programına "tamamlandı" işler ve özeti açar. */
    public function ziyaretiBitir(): void
    {
        if (! $this->firma) {
            return;
        }

        $bugun = Carbon::today();
        $p = ZiyaretProgramiModel::firmaYilIcin($this->firma, $bugun->year);
        $aylar = $p->ziyaretler ?? [];
        $ayIndex = $bugun->month - 1;
        $girdiler = ZiyaretProgramiModel::ayGirdileri($aylar[$ayIndex] ?? null);

        $sira = collect($girdiler)->search(fn ($g) => filled($g['tarih'] ?? null) && Carbon::parse($g['tarih'])->isSameDay($bugun));
        // Bugüne tarih verilmemişse, bu ayın tarihsiz planlı / boş ilk satırı kullanılır; yoksa yeni satır.
        $sira = $sira !== false ? $sira : collect($girdiler)->search(fn ($g) => blank($g['tarih'] ?? null));

        if ($sira === false) {
            $girdiler[] = ZiyaretProgramiModel::bosGirdi();
            $sira = array_key_last($girdiler);
        }

        $girdiler[$sira] = array_merge(ZiyaretProgramiModel::bosGirdi(), $girdiler[$sira], [
            'tarih' => $bugun->toDateString(),
            'durum' => 'tamamlandi',
            'amac' => $girdiler[$sira]['amac'] ?? null ?: 'Saha ziyareti',
        ]);
        $aylar[$ayIndex] = array_values($girdiler);
        $p->update(['ziyaretler' => $aylar]);

        // Bugünün saha bulguları Tespit ve Öneri Defteri'ne kendiliğinden işlenir (13.11.2026).
        $defter = TespitOneriDefteri::bugununBulgulariniEkle($this->firma);

        unset($this->bugunkuZiyaret, $this->bugunPlanli, $this->arsivDurumu, $this->gorevler);
        $this->ozetAcik = true;
        Notification::make()->title('Ziyaret tamamlandı olarak işlendi')
            ->body('Ziyaret Programı\'na yazıldı.'.($defter ? " {$defter} bugünkü bulgu Tespit ve Öneri Defteri'ne eklendi." : ''))->success()->send();
    }

    /** Ziyaret özeti (WhatsApp / paylaşım metni). Görevli adı yazılmaz (04.10.2026); işverene gönderimde imza ayrıca eklenir. */
    public function ozetMetni(): string
    {
        if (! $this->firma) {
            return '';
        }

        $y = $this->bugunYapilanlar;
        $plan = collect($this->planMaddeleri['maddeler']);
        $satir = fn (string $s) => '• '.$s;

        $yapilanlar = array_filter([
            $plan->where('gerceklesti', true)->isNotEmpty() ? $satir('Yıllık plan: '.$plan->where('gerceklesti', true)->pluck('baslik')->implode(', ')) : null,
            $y['gozlem'] ? $satir('Saha gözlem raporu: '.$y['gozlem']) : null,
            $y['bulgu_yeni'] ? $satir('Yeni tespit: '.$y['bulgu_yeni']) : null,
            $y['bulgu_kapanan'] + $y['dof_kapanan'] ? $satir('Giderilen uygunsuzluk: '.($y['bulgu_kapanan'] + $y['dof_kapanan'])) : null,
            $y['arsiv']->isNotEmpty() ? $satir('Arşive eklenen: '.$y['arsiv']->map(fn ($d) => $d->kategoriEtiketi())->unique()->implode(', ')) : null,
        ]);

        $eksik = collect($this->arsivDurumu)->filter(fn ($d) => in_array($d['durum'], ['eksik', 'gecikmis'], true))->pluck('ad');
        $kalanlar = array_filter([
            $plan->where('gerceklesti', false)->isNotEmpty() ? $satir('Bu ayın plan maddeleri: '.$plan->where('gerceklesti', false)->pluck('baslik')->implode(', ')) : null,
            $this->acikBulgular->count() + $this->acikDofler->count() ? $satir('Açık uygunsuzluk: '.($this->acikBulgular->count() + $this->acikDofler->count())) : null,
            $eksik->isNotEmpty() ? $satir('Eksik evrak: '.$eksik->implode(', ')) : null,
            ...collect($this->gorevler)->where('durum', 'gecikmis')->map(fn ($g) => $satir($g['baslik'].': '.$g['aciklama']))->all(),
        ]);

        return trim(implode("\n", [
            '*'.$this->firma->unvan.'*',
            'İSG ziyaret özeti — '.Carbon::today()->format('d.m.Y'),
            '',
            '✅ Yapılanlar',
            $yapilanlar ? implode("\n", $yapilanlar) : '• —',
            '',
            '⚠️ Kalan eksikler',
            $kalanlar ? implode("\n", $kalanlar) : '• Eksik yok',
        ]));
    }

    /** Yalnız "İşverene WhatsApp ile Gönder"de özetin sonuna eklenen kapanış + İGU imzası (02.11.2026). */
    public function isverenImzasi(): string
    {
        return "Bilgilerinize sunar, iyi çalışmalar dileriz.\n".IsverenWhatsApp::imza($this->firma);
    }

    /** Bugünkü ziyaret Ziyaret Programı'nda zaten "Tamamlandı" mı (02.11.2026: Bitir düğmesi yerine rapor düğmeleri). */
    public function ziyaretTamamlandiMi(): bool
    {
        return ($this->bugunkuZiyaret['girdi']['durum'] ?? null) === 'tamamlandi';
    }

    /** Ziyaret özetinden künyeli ve imzalı tek sayfalık PDF. */
    public function ozetPdf()
    {
        if (! $this->firma) {
            return null;
        }

        $pdf = Pdf::loadView('pdf.ziyaret-ozeti', [
            'firma' => $this->firma,
            'tarih' => Carbon::today()->format('d.m.Y'),
            'ozet' => $this->ozetMetni(),
        ])->setPaper('a4');

        return response()->streamDownload(fn () => print ($pdf->output()),
            'ziyaret-raporu-'.Str::slug($this->firma->unvan).'-'.Carbon::today()->format('Y-m-d').'.pdf');
    }

    /** İşverenin cep telefonu (905xxxxxxxxx) — yoksa null; özet penceresindeki düğme buna göre. */
    public function isverenWhatsappNo(): ?string
    {
        return IsverenWhatsApp::telefon($this->firma);
    }
}
