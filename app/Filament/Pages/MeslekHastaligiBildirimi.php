<?php

namespace App\Filament\Pages;

use App\Models\Calisan;
use App\Models\Firma;
use App\Models\MeslekHastaligiBildirimi as MeslekHastaligiBildirimiModel;
use App\Support\MeslekHastaligiBildirimiUretici;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use UnitEnum;

use App\Filament\Concerns\SinirliErisim;
/**
 * Meslek Hastalığı Bildirimi — 6331 s.K. m.14: hastalığın meslek hastalığı
 * olduğunun işyeri hekimi/sağlık kuruluşu/sigortalı tarafından öğrenildiği
 * tarihten itibaren işveren 3 iş günü içinde SGK'ya bildirmekle yükümlüdür.
 */
class MeslekHastaligiBildirimi extends Page
{
    use \App\Filament\Concerns\SinirliErisim;
    use \App\Filament\Concerns\KaydetSecenegi;

    /** KVKK m.6 & 6331 m.15/5: tanı bilgisi yalnız işyeri hekimi ve sahip hesabına açıktır. */
    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof \App\Models\User && $user->aktif && $user->tibbiVeriGorebilirMi();
    }

    private function tibbiYetkiSart(): void
    {
        abort_unless((bool) Filament::auth()->user()?->tibbiVeriGorebilirMi(), 403);
    }

    protected string $view = 'filament.pages.meslek-hastaligi-bildirimi';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-heart';

    protected static string|UnitEnum|null $navigationGroup = 'Sağlık & Olaylar';

    /** Menüde gizli — ana sayfasının sekme şeridinden açılır (App\Support\SayfaAileleri). */
    protected static bool $shouldRegisterNavigation = false;

    protected static ?int $navigationSort = 92;

    protected static ?string $slug = 'meslek-hastaligi-bildirimi';

    protected static ?string $title = 'Meslek Hastalığı Bildirimi';

    protected static ?string $navigationLabel = 'Meslek Hastalığı Bildirimi';

    #[Url(as: 'firma')]
    public ?int $firmaId = null;

    public ?int $calisanHizliSecId = null;

    public ?string $calisanAdSoyad = null;

    public ?string $calisanTc = null;

    public ?string $calisanGorevi = null;

    public string $ogrenmeKaynagi = 'isyeri_hekimi';

    public ?string $ogrenmeTarihi = null;

    public ?string $taniHastane = null;

    public ?string $taniTarihi = null;

    public ?string $saglikKuruluRaporNo = null;

    public ?string $meslekHastaligiTanisi = null;

    public string $icdArama = '';

    public bool $sgkBildirimiYapildi = false;

    public ?string $sgkBildirimTarihi = null;

    public ?string $sgkBildirimYontemi = null;

    public string $sgkKurulOnayDurumu = 'bekliyor';

    public ?string $meslekteKazanmaGucuKaybiYuzde = null;

    public ?string $notlar = null;

    public function mount(): void
    {
        $this->ogrenmeTarihi = now()->toDateString();

        if ($firmaId = request()->integer('firma') ?: \App\Support\KomutaFirma::baslangic($this->firmalar)) {
            $this->firmaId = $firmaId;
            $this->updatedFirmaId();
        }
    }

    #[Computed]
    public function firmalar(): array
    {
        return Firma::query()
            ->where('aktif', true)
            ->orderBy('unvan')
            ->secenekler()
            ->all();
    }

    #[Computed]
    public function firma(): ?Firma
    {
        return $this->firmaId
            ? Firma::query()->where('aktif', true)->find($this->firmaId)
            : null;
    }

    /** @return Collection<int, Calisan> */
    #[Computed]
    public function calisanlar(): Collection
    {
        return $this->firma?->calisanlar()->where('aktif', true)->orderBy('ad_soyad')->get() ?? collect();
    }

    #[Computed]
    public function ogrenmeKaynaklari(): array
    {
        return config('isg.meslek_hastaligi.ogrenme_kaynaklari');
    }

    /** @return array<int, array{kod: string, ad: string, grup: string}> */
    #[Computed]
    public function icdSonuclari(): array
    {
        if (trim($this->icdArama) === '') {
            return [];
        }

        return \App\Support\TibbiKatalog::icd10Ara($this->icdArama, null, 8);
    }

    public function icdSec(string $kod, string $ad): void
    {
        $this->meslekHastaligiTanisi = "[{$kod}] {$ad}";
        $this->icdArama = '';
    }

    #[Computed]
    public function bildirimYontemleri(): array
    {
        return config('isg.meslek_hastaligi.bildirim_yontemleri');
    }

    #[Computed]
    public function kurulOnayDurumlari(): array
    {
        return config('isg.meslek_hastaligi.kurul_onay_durumlari');
    }

    /** Öğrenme tarihinden itibaren 3 iş günü (resmî ve dinî tatiller hariç) — canlı önizleme. */
    #[Computed]
    public function bildirimSonTarihiOnizleme(): ?string
    {
        return blank($this->ogrenmeTarihi)
            ? null
            : \App\Support\SgkBildirimSayaci::isGunuEkle(\Illuminate\Support\Carbon::parse($this->ogrenmeTarihi), 3)->format('d.m.Y');
    }

    /** @return Collection<int, MeslekHastaligiBildirimiModel> */
    #[Computed]
    public function gecmisKayitlar(): Collection
    {
        if (! Filament::auth()->user()?->tibbiVeriGorebilirMi()) {
            return collect();
        }

        return $this->firma?->meslekHastaligiBildirimleri()->latest('ogrenme_tarihi')->latest()->get() ?? collect();
    }

    public function updatedFirmaId(): void
    {
        \App\Support\KomutaFirma::sec($this->firmaId);
        $this->kayitUnut();

        unset($this->firma, $this->calisanlar, $this->gecmisKayitlar);
    }

    public function updatedCalisanHizliSecId(): void
    {
        $c = $this->calisanHizliSecId ? $this->calisanlar->firstWhere('id', $this->calisanHizliSecId) : null;

        $this->calisanAdSoyad = $c?->ad_soyad;
        $this->calisanTc = $c?->tc;
        $this->calisanGorevi = $c?->gorev;
    }

    private function kaydet(): ?MeslekHastaligiBildirimiModel
    {
        $this->tibbiYetkiSart();

        if (! $this->firma) {
            Notification::make()->title('Önce firma seçin')->danger()->send();

            return null;
        }

        if (blank($this->calisanAdSoyad) || blank($this->ogrenmeTarihi)) {
            Notification::make()->title('Çalışan adı ve öğrenme tarihi zorunlu')->danger()->send();

            return null;
        }

        $m = $this->kayitIcin(MeslekHastaligiBildirimiModel::class, [
            'firma_id' => $this->firma->id,
            // Yalnız seçili firmanın çalışanı bağlanabilir (ayrılmış çalışan için bildirim de mümkündür).
            'calisan_id' => $this->calisanHizliSecId && $this->firma->calisanlar()->whereKey($this->calisanHizliSecId)->exists()
                ? $this->calisanHizliSecId
                : null,
            'calisan_ad_soyad' => $this->calisanAdSoyad,
            'calisan_tc' => $this->calisanTc,
            'calisan_gorevi' => $this->calisanGorevi,
            'ogrenme_kaynagi' => $this->ogrenmeKaynagi,
            'ogrenme_tarihi' => $this->ogrenmeTarihi,
            'tani_hastane' => $this->taniHastane,
            'tani_tarihi' => $this->taniTarihi,
            'saglik_kurulu_rapor_no' => $this->saglikKuruluRaporNo,
            'meslek_hastaligi_tanisi' => $this->meslekHastaligiTanisi,
            'sgk_bildirimi_yapildi' => $this->sgkBildirimiYapildi,
            'sgk_bildirim_tarihi' => $this->sgkBildirimiYapildi ? $this->sgkBildirimTarihi : null,
            'sgk_bildirim_yontemi' => $this->sgkBildirimiYapildi ? $this->sgkBildirimYontemi : null,
            'sgk_kurul_onay_durumu' => $this->sgkKurulOnayDurumu,
            'meslekte_kazanma_gucu_kaybi_yuzde' => $this->meslekteKazanmaGucuKaybiYuzde ?: null,
            'notlar' => $this->notlar,
        ]);
        $m->save();

        unset($this->gecmisKayitlar);

        return $m;
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->kaydetAction(),
            $this->yeniKayitAction(),
            Action::make('hastaneSevkPdf')
                ->label('Yetkili Hastaneye Sevk Yazısı (PDF)')
                ->icon('heroicon-o-building-office-2')
                ->color('warning')
                ->visible(fn () => $this->firma !== null)
                ->action(function () {
                    $kayit = $this->kaydet();

                    return $kayit ? \App\Support\ResmiBildirimUretici::meslekHastaligiSevkPdf($kayit) : null;
                }),

            Action::make('pdf')
                ->label('Bildirimi Kaydet ve PDF Oluştur')
                ->icon('heroicon-o-document-arrow-down')
                ->visible(fn () => $this->firma !== null)
                ->action(function () {
                    $m = $this->kaydet();

                    if (! $m) {
                        return null;
                    }

                    $this->ciktiAlindi();   // aynı formun diğer çıktıları aynı belgeyi kullanır

                    Notification::make()->title('Meslek hastalığı bildirimi kaydedildi')->body($m->belge_no)->success()->send();

                    return MeslekHastaligiBildirimiUretici::pdf($m);
                }),
        ];
    }

    public function duzenle(int $id): void
    {
        $this->tibbiYetkiSart();

        $m = $this->firma?->meslekHastaligiBildirimleri()->find($id);
        if (! $m) {
            return;
        }

        $this->calisanHizliSecId = $m->calisan_id;
        $this->calisanAdSoyad = $m->calisan_ad_soyad;
        $this->calisanTc = $m->calisan_tc;
        $this->calisanGorevi = $m->calisan_gorevi;
        $this->ogrenmeKaynagi = $m->ogrenme_kaynagi;
        $this->ogrenmeTarihi = $m->ogrenme_tarihi?->toDateString();
        $this->taniHastane = $m->tani_hastane;
        $this->taniTarihi = $m->tani_tarihi?->toDateString();
        $this->saglikKuruluRaporNo = $m->saglik_kurulu_rapor_no;
        $this->meslekHastaligiTanisi = $m->meslek_hastaligi_tanisi;
        $this->sgkBildirimiYapildi = (bool) $m->sgk_bildirimi_yapildi;
        $this->sgkBildirimTarihi = $m->sgk_bildirim_tarihi?->toDateString();
        $this->sgkBildirimYontemi = $m->sgk_bildirim_yontemi;
        $this->sgkKurulOnayDurumu = $m->sgk_kurul_onay_durumu;
        $this->meslekteKazanmaGucuKaybiYuzde = $m->meslekte_kazanma_gucu_kaybi_yuzde;
        $this->notlar = $m->notlar;

        $this->kayitHatirla($m);
        $this->ciktiImzasi = null;

        Notification::make()
            ->title('Meslek hastalığı kaydı düzenleme için yüklendi')
            ->body($m->belge_no.' — güncellemeleri yapıp Kaydet\'e basın.')
            ->info()
            ->send();
    }

    public function gecmisPdf(int $id)
    {
        $this->tibbiYetkiSart();

        $m = $this->firma?->meslekHastaligiBildirimleri()->find($id);

        return $m ? MeslekHastaligiBildirimiUretici::pdf($m) : null;
    }

    public function gecmisSil(int $id): void
    {
        $this->tibbiYetkiSart();

        $this->firma?->meslekHastaligiBildirimleri()->find($id)?->delete();
        unset($this->gecmisKayitlar);
        Notification::make()->title('Kayıt silindi')->success()->send();
    }
}
