<?php

namespace App\Filament\Pages;

use App\Models\AcilEkip;
use App\Models\AcilEkipUyesi;
use App\Models\Calisan;
use App\Models\Firma;
use App\Support\AcilEkipDurumu;
use App\Support\EkipAtamaEgitim;
use App\Support\AcilEkipUretici;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Enums\Width;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Acil Durum Ekipleri / Destek Elemanları (isgsuite acil_ekipler):
 * söndürme, kurtarma, koruma, ilk yardım, tahliye ve haberleşme ekipleri;
 * asıl / yedek üye, lider, vardiya, eğitim belgesi ve geçerlilik takibi;
 * yasal asgari sayıya göre ekip yeterliliği, kontrol önerileri, üye
 * filtreleri, Excel / PDF ve silinenleri geri alma. Üyesi girilen ekip
 * Acil Durum Planı'na da yansır.
 */
class AcilDurumEkipleri extends Page
{
    use \App\Filament\Concerns\SinirliErisim;

    protected string $view = 'filament.pages.acil-durum-ekipleri';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-user-group';

    protected static string|UnitEnum|null $navigationGroup = '2. Plan ve Dokümanlar';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'acil-durum-ekipleri';

    protected static ?string $title = 'Acil Durum Ekipleri / Destek Elemanları';

    protected static ?string $navigationLabel = 'Acil Durum Ekipleri';

    #[Url(as: 'firma')]
    public ?int $firmaId = null;

    public string $arama = '';

    public string $ekipFiltre = '';

    public string $uyelikFiltre = '';

    public string $belgeFiltre = '';

    public string $vardiyaFiltre = '';

    public bool $silinenlerAcik = false;

    public function hekimMi(): bool
    {
        return (bool) Filament::auth()->user()?->hekimMi();
    }

    public function mount(): void
    {
        $id = request()->integer('firma') ?: \App\Support\KomutaFirma::baslangic($this->firmalar);
        $this->firmaId = $id && array_key_exists($id, $this->firmalar) ? $id : array_key_first($this->firmalar);
    }

    #[Computed]
    public function firmalar(): array
    {
        return Firma::query()->calismaPortfoyu()->where('aktif', true)->orderBy('unvan')->secenekler()->all();
    }

    #[Computed]
    public function firma(): ?Firma
    {
        return $this->firmaId && array_key_exists($this->firmaId, $this->firmalar) ? Firma::find($this->firmaId) : null;
    }

    /** @return Collection<int, AcilEkip> */
    #[Computed]
    public function ekipler(): Collection
    {
        return $this->firma ? AcilEkipDurumu::ekipler($this->firma) : collect();
    }

    #[Computed]
    public function ozet(): ?array
    {
        return $this->firma ? AcilEkipDurumu::ozet($this->firma, $this->ekipler) : null;
    }

    #[Computed]
    public function ilkyardimciKontenjani(): ?array
    {
        return $this->firma ? AcilEkipDurumu::ilkyardimciKontenjani($this->firma, $this->ekipler) : null;
    }

    /** @return array<int, string> */
    #[Computed]
    public function aktifSenaryolar(): array
    {
        return AcilEkipDurumu::firmaIcinAktifSenaryolar($this->firma);
    }

    /** @return array<int, string> */
    #[Computed]
    public function aktifSenaryoEtiketleri(): array
    {
        return \App\Support\KurtarmaSenaryoMalzemeHaritasi::katkiliSenaryoEtiketleri($this->aktifSenaryolar);
    }

    #[Computed]
    public function senaryoMalzemeSayisi(): int
    {
        return count(\App\Support\KurtarmaSenaryoMalzemeHaritasi::senaryolarIcin($this->aktifSenaryolar));
    }

    #[Computed]
    public function yuksektenDusmeVar(): bool
    {
        return in_array('yuksekten_dusme', $this->aktifSenaryolar, true);
    }

    /** @return array<int, array{ekipman: string, kategori: string, asgari: string, kontrol_periyodu: string, aciklama: string, kaynak?: string, kaynak_senaryolar?: array<int, string>, kaynak_etiketler?: array<int, string>}> */
    #[Computed]
    public function kurtarmaAraclari(): array
    {
        return AcilEkipDurumu::kurtarmaAraclariKatalogu(
            $this->firma?->tehlike_sinifi,
            $this->aktifSenaryolar,
            \App\Support\TatbikatPeriyodu::oedZorunluMu($this->firma),
            \App\Support\TatbikatPeriyodu::oedYururlukTarihi($this->firma),
        );
    }

    /** @return Collection<int, AcilEkipUyesi> */
    #[Computed]
    public function uyeler(): Collection
    {
        $q = mb_strtolower(trim($this->arama));

        return $this->ekipler
            ->flatMap(fn (AcilEkip $e) => $e->uyeler->each(fn ($u) => $u->setRelation('ekip', $e)))
            ->filter(fn (AcilEkipUyesi $u) => ($this->ekipFiltre === '' || (string) $u->acil_ekip_id === $this->ekipFiltre)
                && ($this->uyelikFiltre === '' || $u->uyelik === $this->uyelikFiltre)
                && ($this->belgeFiltre === '' || $u->belgeDurumu() === $this->belgeFiltre)
                && ($this->vardiyaFiltre === '' || $u->vardiya === $this->vardiyaFiltre)
                && ($q === '' || str_contains(mb_strtolower(implode(' ', [$u->ad_soyad, $u->gorev, $u->bolum, $u->sicil_no])), $q)))
            ->values();
    }

    #[Computed]
    public function silinenler(): array
    {
        if (! $this->firma) {
            return ['ekipler' => collect(), 'uyeler' => collect()];
        }

        $ekipIdleri = AcilEkip::withTrashed()->where('firma_id', $this->firma->id)->pluck('id');

        return [
            'ekipler' => AcilEkip::onlyTrashed()->where('firma_id', $this->firma->id)->latest('deleted_at')->get(),
            'uyeler' => AcilEkipUyesi::onlyTrashed()->whereIn('acil_ekip_id', $ekipIdleri)->with('ekip')->latest('deleted_at')->get(),
        ];
    }

    public function updated(string $alan): void
    {
        if ($alan === 'firmaId') {
            \App\Support\KomutaFirma::sec($this->firmaId);
            $this->ekipFiltre = '';
            unset($this->firma);
        }

        $this->yenile();
    }

    /** Ekiplerin atama yazısı ve eğitim durumu (panel). @return array<int, array<string, mixed>> ekip id => durum */
    #[Computed]
    public function atamaEgitim(): array
    {
        return $this->firma
            ? EkipAtamaEgitim::acilEkipler($this->firma)->mapWithKeys(fn (AcilEkip $e) => [$e->id => [
                'ekip' => $e,
                'atama' => EkipAtamaEgitim::acilAtamaDurumu($e),
                'egitim' => EkipAtamaEgitim::acilEgitimDurumu($e),
                'planli' => EkipAtamaEgitim::acilPlanliEgitim($this->firma, $e->tur),
            ]])->all()
            : [];
    }

    /**
     * Ekip üyesi atandı / değişti / çıkarıldı: acil ekiplerin atama yazıları otomatik hazırlanır, eğitimi olmayan üyeler
     * hatırlatılır, ana sayfa görevleri yenilenir.
     */
    private function atamaVeEgitimiGuncelle(): void
    {
        unset($this->atamaEgitim, $this->ekipler, $this->ozet, $this->uyeler);

        if (! $this->firma) {
            return;
        }

        $hazirlanan = EkipAtamaEgitim::acilHepsiniHazirla($this->firma);
        $planlanan = EkipAtamaEgitim::acilHepsiniPlanla($this->firma);   // eğitimi olmayan üyeler Eğitim Katılım'da planlanır
        \App\Support\GorevDurumu::onbellegiTemizle(Filament::auth()->user());
        $bekleyen = collect($this->atamaEgitim)->sum(fn ($d) => $d['egitim']['eksik']->count());

        if ($hazirlanan) {
            Notification::make()->success()
                ->title('Ekip atama yazıları hazırlandı')
                ->body('Güncel üyelerle hazırlandı (ekip kartlarında "Atama Yazısı").'.($bekleyen ? " {$bekleyen} üyenin ekip eğitimi Eğitim Katılım'da planlandı ({$planlanan} kayıt)." : ''))
                ->send();
        }
    }

    /** Eğitimi olmayan ekip üyelerini ekibin eğitim katılım formuna hazır aktarır. */
    public function ekipEgitimFormunaGit(int $ekipId)
    {
        abort_if($this->hekimMi(), 403);

        $aktarim = EkipAtamaEgitim::acilEgitimAktarimi($this->ekip($ekipId)->load('uyeler.calisan:id,tc'));

        if (! $aktarim) {
            Notification::make()->title('Eğitim bekleyen üye yok')->info()->send();

            return null;
        }

        session(['egitim_katilim_aktarim' => $aktarim]);

        return $this->redirect(\App\Filament\Pages\EgitimKatilim::getUrl(['firma' => $this->firma->id]));
    }

    private function yenile(): void
    {
        unset(
            $this->ekipler,
            $this->ozet,
            $this->uyeler,
            $this->silinenler,
            $this->aktifSenaryolar,
            $this->aktifSenaryoEtiketleri,
            $this->senaryoMalzemeSayisi,
            $this->yuksektenDusmeVar,
            $this->kurtarmaAraclari,
        );
    }

    private function ekip(int $id): AcilEkip
    {
        return AcilEkip::query()->where('firma_id', $this->firma?->id)->findOrFail($id);
    }

    private function uye(int $id): AcilEkipUyesi
    {
        return AcilEkipUyesi::query()->whereHas('ekip', fn ($q) => $q->where('firma_id', $this->firma?->id))->findOrFail($id);
    }

    /*
    |--------------------------------------------------------------------------
    | Ekip
    |--------------------------------------------------------------------------
    */

    /** @return array<int, mixed> */
    private function ekipSemasi(): array
    {
        return [
            Grid::make(2)->schema([
                Select::make('tur')->label('Ekip türü')->required()->native(false)
                    ->options(collect(config('isg.acil_durum.ekip_turleri'))->map(fn ($t) => $t['ad'])->all())
                    ->live()
                    ->afterStateUpdated(fn (?string $state, Set $set) => $state ? $set('ad', config('isg.acil_durum.ekip_turleri.'.$state.'.ad')) : null),
                TextInput::make('min_uye')->label('Minimum üye')->numeric()->integer()->minValue(1)->maxValue(500)
                    ->placeholder('Boş: yasal orandan')
                    ->helperText('Boş bırakılırsa tehlike sınıfı ve çalışan sayısına göre hesaplanır.'),
            ]),
            TextInput::make('ad')->label('Ekip adı')->required()->maxLength(255),
            Textarea::make('notlar')->label('Notlar')->rows(2),
        ];
    }

    public function yeniEkipAction(): Action
    {
        return Action::make('yeniEkip')
            ->label('Yeni Ekip')
            ->visible(fn () => ! $this->hekimMi())
            ->modalHeading('Yeni Acil Durum Ekibi')
            ->modalWidth(Width::Large)
            ->modalSubmitActionLabel('Kaydet')
            ->schema(fn () => $this->ekipSemasi())
            ->action(function (array $data): void {
                abort_if($this->hekimMi(), 403);
                AcilEkip::create([...$data, 'firma_id' => $this->firma->id]);
                $this->yenile();
                Notification::make()->success()->title('Ekip eklendi')->send();
            });
    }

    public function ekipDuzenleAction(): Action
    {
        return Action::make('ekipDuzenle')
            ->visible(fn () => ! $this->hekimMi())
            ->modalHeading('Ekibi Düzenle')
            ->modalWidth(Width::Large)
            ->modalSubmitActionLabel('Kaydet')
            ->fillForm(fn (array $arguments) => $this->ekip($arguments['id'])->only(['tur', 'ad', 'min_uye', 'notlar']))
            ->schema(fn () => $this->ekipSemasi())
            ->action(function (array $data, array $arguments): void {
                abort_if($this->hekimMi(), 403);
                $this->ekip($arguments['id'])->update($data);
                $this->yenile();
                Notification::make()->success()->title('Ekip güncellendi')->send();
            });
    }

    public function temelEkipler(): void
    {
        abort_if($this->hekimMi(), 403);

        $n = $this->firma ? AcilEkipDurumu::temelEkipleriOlustur($this->firma) : 0;
        $this->yenile();

        Notification::make()->success()->title($n ? "{$n} temel ekip oluşturuldu" : 'Temel ekiplerin hepsi zaten var')->send();
    }

    public function ekipSil(int $id): void
    {
        abort_if($this->hekimMi(), 403);

        $this->ekip($id)->delete();
        $this->yenile();
        $this->atamaVeEgitimiGuncelle();

        Notification::make()->success()->title('Ekip silindi')->body('"Silinenleri Geri Al" ile geri alınabilir.')->send();
    }

    /*
    |--------------------------------------------------------------------------
    | Üye (destek elemanı)
    |--------------------------------------------------------------------------
    */

    /** @return array<int, mixed> */
    private function uyeSemasi(): array
    {
        return [
            Grid::make(2)->schema([
                Select::make('acil_ekip_id')->label('Ekip')->required()->native(false)
                    ->options(fn () => $this->ekipler->pluck('ad', 'id')->all()),
                Select::make('calisan_id')->label('Personel (kayıtlı çalışan)')->searchable()
                    ->options(fn () => $this->firma?->calisanlar()->where('aktif', true)->orderBy('ad_soyad')->pluck('ad_soyad', 'id')->all() ?? [])
                    ->live()
                    ->afterStateUpdated(function (?string $state, Set $set): void {
                        if ($c = $state ? $this->firma?->calisanlar()->find($state) : null) {
                            $set('ad_soyad', $c->ad_soyad);
                            $set('gorev', $c->gorev);
                            $set('bolum', $c->sube ?: $c->departman);
                            $set('telefon', $c->telefon);
                        }
                    }),
                TextInput::make('ad_soyad')->label('Ad Soyad')->required()->maxLength(255),
                TextInput::make('gorev')->label('Görev')->maxLength(255),
                TextInput::make('bolum')->label('Bölüm')->maxLength(255),
                TextInput::make('sicil_no')->label('Sicil no')->maxLength(255),
                TextInput::make('telefon')->label('Telefon')->tel()->maxLength(255),
                Select::make('vardiya')->label('Vardiya')->native(false)
                    ->options(array_combine(config('isg.acil_durum.vardiyalar'), config('isg.acil_durum.vardiyalar'))),
                Select::make('uyelik')->label('Üyelik')->required()->native(false)->default('asil')
                    ->options(['asil' => 'Asıl', 'yedek' => 'Yedek']),
                Toggle::make('lider')->label('Ekip lideri')->inline(false),
                TextInput::make('belge_no')->label('Eğitim belgesi / sertifika no')->maxLength(255),
                DatePicker::make('belge_tarihi')->label('Belge tarihi'),
                DatePicker::make('belge_bitis')->label('Belge geçerlilik sonu')
                    ->helperText('Boşsa belge tarihinden hesaplanır (destek elemanı 1 yıl, ilkyardımcı 3 yıl).'),
            ]),
        ];
    }

    private function uyeKaydet(array $data, ?AcilEkipUyesi $uye = null): bool
    {
        abort_if($this->hekimMi(), 403);

        $ekip = $this->ekip((int) $data['acil_ekip_id']);
        $data['calisan_id'] = $data['calisan_id'] ?? null;

        // ADHY m.11: 10 ve üzeri çalışanlı işyerinde aynı personel Söndürme / Kurtarma / Koruma ekiplerinin
        // birden fazlasında asil görevlendirilerek yasal kota doldurulamaz.
        $cekirdekEkipler = ['sondurme', 'kurtarma', 'koruma'];
        $calisanSayisi = $this->firma ? AcilEkipDurumu::calisanSayisi($this->firma) : 0;
        if ($this->firma && $calisanSayisi >= 10 && ($data['uyelik'] ?? 'asil') !== 'yedek' && in_array($ekip->tur, $cekirdekEkipler, true)) {
            $adNorm = mb_strtolower(preg_replace('/\s+/u', ' ', trim((string) ($data['ad_soyad'] ?? ''))), 'UTF-8');
            $digerEkipler = AcilEkipUyesi::query()
                ->whereHas('ekip', fn ($q) => $q->where('firma_id', $this->firma->id)->whereIn('tur', $cekirdekEkipler)->where('id', '!=', $ekip->id))
                ->where('uyelik', '!=', 'yedek')
                ->when($uye, fn ($q) => $q->whereKeyNot($uye->id))
                ->get(['calisan_id', 'ad_soyad', 'acil_ekip_id']);

            $cakisan = $digerEkipler->first(function (AcilEkipUyesi $m) use ($data, $adNorm): bool {
                if (! empty($data['calisan_id']) && (int) $m->calisan_id === (int) $data['calisan_id']) {
                    return true;
                }
                $mAd = mb_strtolower(preg_replace('/\s+/u', ' ', trim((string) $m->ad_soyad)), 'UTF-8');

                return $adNorm !== '' && $mAd === $adNorm;
            });

            if ($cakisan) {
                Notification::make()
                    ->danger()
                    ->title('ADHY m.11 — Çapraz asil görevlendirme engeli')
                    ->body('10 ve üzeri çalışanlı işyerinde aynı personel birden fazla destek ekibinde (Söndürme / Kurtarma / Koruma) asil olarak görevlendirilemez.')
                    ->send();

                return false;
            }
        }

        $uye ? $uye->update($data) : $uye = AcilEkipUyesi::create($data);

        // Ekipte tek lider
        if ($uye->lider) {
            $ekip->uyeler()->whereKeyNot($uye->id)->update(['lider' => false]);
        }

        $this->yenile();
        $this->atamaVeEgitimiGuncelle();

        return true;
    }

    public function uyeEkleAction(): Action
    {
        return Action::make('uyeEkle')
            ->label('Destek Elemanı Ekle')
            ->visible(fn () => ! $this->hekimMi())
            ->modalHeading('Destek Elemanı Ekle')
            ->modalWidth(Width::ThreeExtraLarge)
            ->modalSubmitActionLabel('Kaydet')
            ->fillForm(fn (array $arguments) => ['acil_ekip_id' => $arguments['ekip'] ?? $this->ekipler->first()?->id, 'uyelik' => 'asil'])
            ->schema(fn () => $this->uyeSemasi())
            ->action(function (array $data): void {
                abort_if($this->hekimMi(), 403);
                if ($this->uyeKaydet($data)) {
                    Notification::make()->success()->title('Destek elemanı eklendi')->send();
                }
            });
    }

    public function uyeDuzenleAction(): Action
    {
        return Action::make('uyeDuzenle')
            ->visible(fn () => ! $this->hekimMi())
            ->modalHeading('Destek Elemanını Düzenle')
            ->modalWidth(Width::ThreeExtraLarge)
            ->modalSubmitActionLabel('Kaydet')
            ->fillForm(function (array $arguments): array {
                $u = $this->uye($arguments['id']);

                return [...$u->only(['acil_ekip_id', 'calisan_id', 'ad_soyad', 'gorev', 'bolum', 'sicil_no', 'telefon', 'vardiya', 'uyelik', 'lider', 'belge_no']),
                    'belge_tarihi' => $u->belge_tarihi?->toDateString(), 'belge_bitis' => $u->belge_bitis?->toDateString()];
            })
            ->schema(fn () => $this->uyeSemasi())
            ->action(function (array $data, array $arguments): void {
                abort_if($this->hekimMi(), 403);
                if ($this->uyeKaydet($data, $this->uye($arguments['id']))) {
                    Notification::make()->success()->title('Destek elemanı güncellendi')->send();
                }
            });
    }

    public function uyeSil(int $id): void
    {
        abort_if($this->hekimMi(), 403);

        $uye = $this->uye($id);
        $ad = $uye->ad_soyad;
        $uye->delete();
        $this->yenile();
        $this->atamaVeEgitimiGuncelle();

        Notification::make()->success()->title($ad.' ekipten çıkarıldı')->body('"Silinenleri Geri Al" ile geri alınabilir.')->send();
    }

    public function geriAl(string $tur, int $id): void
    {
        abort_if($this->hekimMi(), 403);

        $sinif = $tur === 'ekip' ? AcilEkip::class : AcilEkipUyesi::class;
        $kayit = $sinif::onlyTrashed()->find($id);

        $sahip = $kayit instanceof AcilEkip ? $kayit->firma_id : AcilEkip::withTrashed()->find($kayit?->acil_ekip_id)?->firma_id;

        if (! $kayit || $sahip !== $this->firma?->id) {
            return;
        }

        $kayit->restore();
        $this->yenile();
        $this->atamaVeEgitimiGuncelle();

        Notification::make()->success()->title('Geri alındı')->send();
    }

    public function filtreTemizle(): void
    {
        $this->reset('arama', 'ekipFiltre', 'uyelikFiltre', 'belgeFiltre', 'vardiyaFiltre');
        $this->yenile();
    }

    public function excel()
    {
        return $this->firma ? AcilEkipUretici::excel($this->firma, $this->ekipler) : null;
    }

    public function pdf()
    {
        return $this->firma ? AcilEkipUretici::pdf($this->firma, $this->ekipler) : null;
    }

    /** "📝 Destek Ekibi Sınavı (10 Soru PDF)" — Acil Durum Yön. m.11 / İlkyardım Yön. m.19. */
    public function destekEgitimTesti()
    {
        return $this->firma ? \App\Support\EkipEgitimTestiUretici::pdf('destek_ekibi', $this->firma) : null;
    }

    /** "🧰 Kurtarma Araçları Envanteri (PDF)" — İlkyardımcı kontenjanı + 12 kalem acil ekipman kontrol listesi. */
    public function kurtarmaEnvanteriPdf()
    {
        return $this->firma ? AcilEkipUretici::kurtarmaEnvanteriPdf($this->firma, $this->ekipler) : null;
    }

    /** "📄 Tebellüğ Belgeleri (PDF)" — tüm üyeler; $uyeId ile tek üye (02.11.2026). */
    public function tebellugPdf(?int $uyeId = null)
    {
        $yanit = $this->firma ? AcilEkipUretici::tebellugPdf($this->firma, $this->ekipler, $uyeId) : null;

        if (! $yanit) {
            Notification::make()->warning()->title('Önce ekiplere destek elemanı ekleyin')->send();
        }

        return $yanit;
    }

    /** "⚡ Otomatik Dağıt & Lider Ata" (02.11.2026). */
    public function otomatikDagit(): void
    {
        abort_if($this->hekimMi(), 403);

        if (! $this->firma) {
            return;
        }

        $once = $this->ozet['tam'];
        $s = AcilEkipDurumu::otomatikTamamla($this->firma);
        $this->yenile();
        $this->atamaVeEgitimiGuncelle();
        $sonra = $this->ozet['tam'];

        $bildirim = Notification::make()
            ->title($s['lider'] || $s['yedek'] ? "{$s['lider']} ekibe lider, {$s['yedek']} ekibe yedek üye atandı" : 'Atanacak lider / yedek bulunmadı')
            ->body(collect([
                "Tam ekip: {$once} → {$sonra}.",
                $s['yedeksiz'] ? "{$s['yedeksiz']} ekibe yedek atanamadı — görevi olmayan çalışan kalmadı." : null,
                $s['yedek'] ? 'Yedek üyeler kayıtlı çalışanlardan seçildi; eğitim belgelerini girin.' : null,
                $this->ozet['kritik'] || $this->ozet['tam'] < $this->ekipler->count() ? 'Kalan uyarılar asıl üye sayısı veya eğitim belgesiyle ilgili; bunlar elle tamamlanır.' : null,
            ])->filter()->implode(' '));

        ($s['lider'] || $s['yedek'] ? $bildirim->success() : $bildirim->info())->send();
    }

    /** Kartlardaki "Atama Yazısı (PDF)": yazı ekibin güncel üyelerinden üretilir. */
    public function atamaPdf(int $ekipId)
    {
        $kayit = \App\Support\AcilEkipAtamaSenkron::ekiptenKayit($this->ekip($ekipId));

        if (! $kayit) {
            Notification::make()->warning()->title('Önce ekibe destek elemanı ekleyin')->send();

            return null;
        }

        return \App\Support\AtamaYazisiUretici::pdf($kayit);
    }

    /** Kartlardaki "Atama Yazısı (Word)". */
    public function atamaWord(int $ekipId)
    {
        $kayit = \App\Support\AcilEkipAtamaSenkron::ekiptenKayit($this->ekip($ekipId));

        if (! $kayit) {
            Notification::make()->warning()->title('Önce ekibe destek elemanı ekleyin')->send();

            return null;
        }

        $docx = \App\Support\AtamaYazisiWordUretici::docx($kayit);

        if (! $docx) {
            Notification::make()->warning()->title('Bu ekip için Word şablonu yok; PDF kullanın')->send();
        }

        return $docx;
    }

    /** Kartlardaki "👑 Lider Yap". */
    public function liderYap(int $uyeId): void
    {
        abort_if($this->hekimMi(), 403);

        $uye = AcilEkipUyesi::query()->whereIn('acil_ekip_id', $this->ekipler->pluck('id'))->findOrFail($uyeId);
        AcilEkipDurumu::liderYap($uye);
        $this->yenile();
        $this->atamaVeEgitimiGuncelle();

        Notification::make()->success()->title($uye->ad_soyad.' ekip lideri yapıldı')->send();
    }
}
