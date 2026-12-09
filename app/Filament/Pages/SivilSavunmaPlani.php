<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\SinirliErisim;
use App\Models\Firma;
use App\Models\SivilSavunmaPlani as SivilSavunmaPlaniModel;
use App\Support\AcilEkipDurumu;
use App\Support\SivilSavunmaPlaniUretici;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Sivil Savunma Planı (7126 sayılı Kanun & 6/3150 sayılı Tüzük) —
 * kalıcı kayıt, revizyon, 7 servis yönetimi (Acil Durum Ekiplerinden otomatik aktarım),
 * sığınak/toplanma alanı, öncelikli evrak listesi, PDF & Word (.docx) çıktısı.
 */
class SivilSavunmaPlani extends Page
{
    use SinirliErisim;

    protected string $view = 'filament.pages.sivil-savunma-plani';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-shield-check';

    protected static string|UnitEnum|null $navigationGroup = 'Acil Durum & Yangın';

    /** Menüde gizli — Acil Durum & Yangın sekme şeridinden açılır (App\Support\SayfaAileleri). */
    protected static bool $shouldRegisterNavigation = false;

    protected static ?int $navigationSort = 92;

    protected static ?string $slug = 'sivil-savunma-plani';

    protected static ?string $title = 'Sivil Savunma Planı (7126 s.K.)';

    protected static ?string $navigationLabel = 'Sivil Savunma Planı';

    /** Mevcut kullanıcılarda Acil Durum Planı yetkisiyle anında erişilebilir. */
    public static function canAccess(): bool
    {
        $kullanici = Filament::auth()->user();

        if (! $kullanici || ($kullanici instanceof \App\Models\User && $kullanici->hekimMi())) {
            return false;
        }

        return $kullanici->sayfaErisimiVarMi('acil-durum-plani');
    }

    #[Url(as: 'firma')]
    public ?int $firmaId = null;

    public ?int $duzenlenenId = null;

    public string $revizyonNo = '00';

    public string $durum = 'taslak';

    public ?string $hazirlamaTarihi = null;

    public ?string $gecerlilikTarihi = null;

    public ?string $onayTarihi = null;

    public ?string $tesisAdi = null;

    public ?string $faaliyetKonusu = null;

    public ?int $calisanSayisi = null;

    public int $vardiyaSayisi = 1;

    public ?string $sivilSavunmaAmiri = null;

    public ?string $sivilSavunmaUzmani = null;

    public ?string $iguAdi = null;

    public ?string $isyeriHekimiAdi = null;

    public ?string $isverenAdi = null;

    public ?string $siginakDurumu = null;

    public ?string $toplanmaAlani = null;

    public ?string $bolum1TesisBilgileri = null;

    public ?string $bolum2IkazAlarm = null;

    public ?string $bolum3TahliyeSiginak = null;

    public ?string $bolum4KorumaGuvenlik = null;

    public ?string $bolum5YanginKurtarma = null;

    public ?string $bolum6EgitimTatbikat = null;

    /** @var array<int, array{kod?: string, ad: string, amiri: string, personel: string, gorev: string}> */
    public array $servisler = [];

    /** @var array<int, array{ad: string, konum: string, oncelik: string, sorumlu: string}> */
    public array $onemliEvraklar = [];

    /** @var array<int, array{kurum: string, telefon: string, aciklama: string}> */
    public array $acilTelefonlar = [];

    public ?string $notlar = null;

    public function mount(): void
    {
        $this->hazirlamaTarihi = now()->toDateString();
        $this->gecerlilikTarihi = now()->addYear()->toDateString();

        if ($firmaId = request()->integer('firma') ?: \App\Support\KomutaFirma::baslangic($this->firmalar)) {
            $this->firmaId = $firmaId;
            $this->updatedFirmaId();
        }
    }

    #[Computed]
    public function firmalar(): array
    {
        return Firma::query()
            ->where('user_id', Filament::auth()->id())
            ->orderBy('unvan')
            ->secenekler()
            ->all();
    }

    #[Computed]
    public function firma(): ?Firma
    {
        return $this->firmaId
            ? Firma::where('user_id', Filament::auth()->id())->with(['igu', 'isyeriHekimi'])->find($this->firmaId)
            : null;
    }

    /** @return Collection<int, SivilSavunmaPlaniModel> */
    #[Computed]
    public function kayitliPlanlar(): Collection
    {
        return $this->firma
            ? SivilSavunmaPlaniModel::query()->where('firma_id', $this->firma->id)->latest('id')->get()
            : collect();
    }

    public function updatedFirmaId(): void
    {
        \App\Support\KomutaFirma::sec($this->firmaId);
        unset($this->firma, $this->kayitliPlanlar);

        if (! $this->firma) {
            return;
        }

        if ($son = $this->kayitliPlanlar->first()) {
            $this->planiYukle($son);

            return;
        }

        $this->yeniPlanHazirla();
    }

    public function yeniPlanHazirla(): void
    {
        $this->duzenlenenId = null;
        $this->revizyonNo = '00';
        $this->durum = 'taslak';
        $this->hazirlamaTarihi = now()->toDateString();
        $this->gecerlilikTarihi = now()->addYear()->toDateString();
        $this->onayTarihi = null;

        $f = $this->firma;
        $this->tesisAdi = $f?->unvan;
        $this->faaliyetKonusu = $f?->faaliyet_alani;
        $this->calisanSayisi = $f ? AcilEkipDurumu::calisanSayisi($f) : null;
        $this->vardiyaSayisi = 1;
        $this->sivilSavunmaAmiri = $f?->isveren_vekili ?: $f?->isveren_ad;
        $this->sivilSavunmaUzmani = $f?->igu?->ad_soyad;
        $this->iguAdi = $f?->igu?->ad_soyad;
        $this->isyeriHekimiAdi = $f?->isyeriHekimi?->ad_soyad;
        $this->isverenAdi = $f?->isveren_vekili ?: $f?->isveren_ad;
        $this->siginakDurumu = 'Tesis sığınak / kapalı korunak alanı mevcuttur (veya belirlenen açık toplanma alanı kullanılacaktır).';
        $this->toplanmaAlani = 'Ana Giriş Önü / Güvenli Açık Otopark Toplanma Alanı';

        $bolumler = SivilSavunmaPlaniUretici::varsayilanBolumler($f);
        $this->bolum1TesisBilgileri = $bolumler['bolum_1_tesis_bilgileri'];
        $this->bolum2IkazAlarm = $bolumler['bolum_2_ikaz_alarm'];
        $this->bolum3TahliyeSiginak = $bolumler['bolum_3_tahliye_siginak'];
        $this->bolum4KorumaGuvenlik = $bolumler['bolum_4_koruma_guvenlik'];
        $this->bolum5YanginKurtarma = $bolumler['bolum_5_yangin_kurtarma'];
        $this->bolum6EgitimTatbikat = $bolumler['bolum_6_egitim_tatbikat'];

        $this->servisler = SivilSavunmaPlaniUretici::varsayilanServisler($f);
        $this->onemliEvraklar = SivilSavunmaPlaniUretici::varsayilanEvraklar();
        $this->acilTelefonlar = SivilSavunmaPlaniUretici::varsayilanTelefonlar();
        $this->notlar = null;
    }

    public function planiYukle(SivilSavunmaPlaniModel $p): void
    {
        $this->duzenlenenId = $p->id;
        $this->revizyonNo = $p->revizyon_no ?: '00';
        $this->durum = $p->durum ?: 'taslak';
        $this->hazirlamaTarihi = $p->hazirlama_tarihi?->toDateString();
        $this->gecerlilikTarihi = $p->gecerlilik_tarihi?->toDateString();
        $this->onayTarihi = $p->onay_tarihi?->toDateString();
        $this->tesisAdi = $p->tesis_adi;
        $this->faaliyetKonusu = $p->faaliyet_konusu;
        $this->calisanSayisi = $p->calisan_sayisi;
        $this->vardiyaSayisi = $p->vardiya_sayisi ?: 1;
        $this->sivilSavunmaAmiri = $p->sivil_savunma_amiri;
        $this->sivilSavunmaUzmani = $p->sivil_savunma_uzmani;
        $this->iguAdi = $p->igu_adi;
        $this->isyeriHekimiAdi = $p->isyeri_hekimi_adi;
        $this->isverenAdi = $p->isveren_adi;
        $this->siginakDurumu = $p->siginak_durumu;
        $this->toplanmaAlani = $p->toplanma_alani;
        $this->bolum1TesisBilgileri = $p->bolum_1_tesis_bilgileri;
        $this->bolum2IkazAlarm = $p->bolum_2_ikaz_alarm;
        $this->bolum3TahliyeSiginak = $p->bolum_3_tahliye_siginak;
        $this->bolum4KorumaGuvenlik = $p->bolum_4_koruma_guvenlik;
        $this->bolum5YanginKurtarma = $p->bolum_5_yangin_kurtarma;
        $this->bolum6EgitimTatbikat = $p->bolum_6_egitim_tatbikat;
        $this->servisler = $p->servisler ?: SivilSavunmaPlaniUretici::varsayilanServisler($this->firma);
        $this->onemliEvraklar = $p->onemli_evraklar ?: [];
        $this->acilTelefonlar = $p->acil_telefonlar ?: [];
        $this->notlar = $p->notlar;
    }

    public function planSec(int $id): void
    {
        if (! $this->firma) {
            return;
        }

        if ($p = SivilSavunmaPlaniModel::query()->where('firma_id', $this->firma->id)->find($id)) {
            $this->planiYukle($p);
            Notification::make()->title($p->belge_no.' (Rev.'.$p->revizyon_no.') yüklendi')->success()->send();
        }
    }

    public function planSil(int $id): void
    {
        if (! $this->firma) {
            return;
        }

        SivilSavunmaPlaniModel::query()->where('firma_id', $this->firma->id)->find($id)?->delete();
        if ($this->duzenlenenId === $id) {
            $this->duzenlenenId = null;
        }
        unset($this->kayitliPlanlar);
        Notification::make()->title('Sivil Savunma Planı kaydı silindi')->success()->send();
    }

    public function acilEkiplerdenServisDoldur(): void
    {
        if (! $this->firma) {
            return;
        }

        $this->servisler = SivilSavunmaPlaniUretici::varsayilanServisler($this->firma);
        Notification::make()->title('7 Sivil Savunma Servisi mevcut Acil Durum Ekiplerinden dolduruldu')->success()->send();
    }

    public function servisEkle(): void
    {
        $this->servisler[] = ['kod' => 'ozel', 'ad' => '', 'amiri' => '', 'personel' => '', 'gorev' => ''];
    }

    public function servisSil(int $index): void
    {
        unset($this->servisler[$index]);
        $this->servisler = array_values($this->servisler);
    }

    public function evrakEkle(): void
    {
        $this->onemliEvraklar[] = ['ad' => '', 'konum' => '', 'oncelik' => '1. Öncelik', 'sorumlu' => ''];
    }

    public function evrakSil(int $index): void
    {
        unset($this->onemliEvraklar[$index]);
        $this->onemliEvraklar = array_values($this->onemliEvraklar);
    }

    public function telefonEkle(): void
    {
        $this->acilTelefonlar[] = ['kurum' => '', 'telefon' => '', 'aciklama' => ''];
    }

    public function telefonSil(int $index): void
    {
        unset($this->acilTelefonlar[$index]);
        $this->acilTelefonlar = array_values($this->acilTelefonlar);
    }

    private function kaydet(bool $yeniRevizyon = false): ?SivilSavunmaPlaniModel
    {
        if (! $this->firma) {
            Notification::make()->title('Önce bir firma seçin')->danger()->send();

            return null;
        }

        $mevcut = $this->duzenlenenId
            ? SivilSavunmaPlaniModel::query()->where('firma_id', $this->firma->id)->find($this->duzenlenenId)
            : null;

        $veri = [
            'firma_id' => $this->firma->id,
            'user_id' => Filament::auth()->id(),
            'revizyon_no' => $yeniRevizyon && $mevcut ? $mevcut->sonrakiRevizyon() : ($this->revizyonNo ?: '00'),
            'durum' => $this->durum ?: 'taslak',
            'hazirlama_tarihi' => $this->hazirlamaTarihi ?: now()->toDateString(),
            'gecerlilik_tarihi' => $this->gecerlilikTarihi,
            'onay_tarihi' => $this->onayTarihi,
            'tesis_adi' => $this->tesisAdi ?: $this->firma->unvan,
            'faaliyet_konusu' => $this->faaliyetKonusu,
            'calisan_sayisi' => $this->calisanSayisi,
            'vardiya_sayisi' => max(1, (int) $this->vardiyaSayisi),
            'sivil_savunma_amiri' => $this->sivilSavunmaAmiri,
            'sivil_savunma_uzmani' => $this->sivilSavunmaUzmani,
            'igu_adi' => $this->iguAdi,
            'isyeri_hekimi_adi' => $this->isyeriHekimiAdi,
            'isveren_adi' => $this->isverenAdi,
            'siginak_durumu' => $this->siginakDurumu,
            'toplanma_alani' => $this->toplanmaAlani,
            'bolum_1_tesis_bilgileri' => $this->bolum1TesisBilgileri,
            'bolum_2_ikaz_alarm' => $this->bolum2IkazAlarm,
            'bolum_3_tahliye_siginak' => $this->bolum3TahliyeSiginak,
            'bolum_4_koruma_guvenlik' => $this->bolum4KorumaGuvenlik,
            'bolum_5_yangin_kurtarma' => $this->bolum5YanginKurtarma,
            'bolum_6_egitim_tatbikat' => $this->bolum6EgitimTatbikat,
            'servisler' => collect($this->servisler)->filter(fn ($s) => filled(trim((string) ($s['ad'] ?? ''))))->values()->all(),
            'onemli_evraklar' => collect($this->onemliEvraklar)->filter(fn ($e) => filled(trim((string) ($e['ad'] ?? ''))))->values()->all(),
            'acil_telefonlar' => collect($this->acilTelefonlar)->filter(fn ($t) => filled(trim((string) ($t['kurum'] ?? ''))))->values()->all(),
            'notlar' => $this->notlar,
        ];

        if ($mevcut && ! $yeniRevizyon) {
            $mevcut->update($veri);
            $kayit = $mevcut->fresh();
        } else {
            if ($yeniRevizyon && $mevcut) {
                $mevcut->update(['durum' => 'arsiv']);
            }
            $kayit = SivilSavunmaPlaniModel::create($veri);
            $this->duzenlenenId = $kayit->id;
            $this->revizyonNo = $kayit->revizyon_no;
        }

        unset($this->kayitliPlanlar);

        return $kayit;
    }

    public function planPdf(int $id)
    {
        $p = $this->firma ? SivilSavunmaPlaniModel::query()->where('firma_id', $this->firma->id)->find($id) : null;

        return $p ? SivilSavunmaPlaniUretici::pdf($p) : null;
    }

    public function planWord(int $id)
    {
        $p = $this->firma ? SivilSavunmaPlaniModel::query()->where('firma_id', $this->firma->id)->find($id) : null;

        return $p ? SivilSavunmaPlaniUretici::word($p) : null;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('kaydet')
                ->label('Kaydet')
                ->icon('heroicon-o-check')
                ->color('primary')
                ->visible(fn () => $this->firma !== null)
                ->action(function (): void {
                    if ($k = $this->kaydet(false)) {
                        Notification::make()->title('Sivil Savunma Planı kaydedildi')->body("{$k->belge_no} (Rev.{$k->revizyon_no})")->success()->send();
                    }
                }),

            Action::make('yeniRevizyon')
                ->label('Yeni Revizyon Kaydet')
                ->icon('heroicon-o-document-duplicate')
                ->color('warning')
                ->visible(fn () => $this->firma !== null && $this->duzenlenenId !== null)
                ->action(function (): void {
                    if ($k = $this->kaydet(true)) {
                        Notification::make()->title('Yeni revizyon oluşturuldu')->body("{$k->belge_no} (Rev.{$k->revizyon_no})")->success()->send();
                    }
                }),

            Action::make('pdf')
                ->label('PDF İndir')
                ->icon('heroicon-o-document-arrow-down')
                ->color('danger')
                ->visible(fn () => $this->firma !== null)
                ->action(fn () => ($k = $this->kaydet(false)) ? SivilSavunmaPlaniUretici::pdf($k) : null),

            Action::make('word')
                ->label('Word (.docx) İndir')
                ->icon('heroicon-o-document-text')
                ->color('info')
                ->visible(fn () => $this->firma !== null)
                ->action(fn () => ($k = $this->kaydet(false)) ? SivilSavunmaPlaniUretici::word($k) : null),
        ];
    }
}
