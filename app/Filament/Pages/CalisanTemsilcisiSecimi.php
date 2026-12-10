<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\SinirliErisim;
use App\Models\AtamaYazisi;
use App\Models\Calisan;
use App\Models\CalisanTemsilcisiSecimi as SecimModel;
use App\Models\Firma;
use App\Models\YillikPlan;
use App\Support\AtamaYazisiUretici;
use App\Support\CalisanTemsilcisiSecimiUretici;
use App\Support\EgitimTakibi;
use App\Support\EkipAtamaEgitim;
use App\Support\IsverenWhatsApp;
use App\Support\KurulAtamaEgitim;
use App\Support\YillikPlanGerceklesme;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Çalışan Temsilcisi Seçim süreci — isgpratik ATAMA YAZISI/ÇALIŞAN TEMSİLCİSİ
 * referansı. Atama Yazıları'ndaki direkt "atama" akışının aksine, burada
 * gerçek bir SEÇİM süreci yürütülür: duyuru → aday başvuruları → kesin aday
 * listesi → oy pusulası → seçim sonucu atama tutanağı.
 */
class CalisanTemsilcisiSecimi extends Page
{
    use SinirliErisim;

    protected string $view = 'filament.pages.calisan-temsilcisi-secimi';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-user-group';

    protected static string|UnitEnum|null $navigationGroup = 'Belgeler & Yazışmalar';

    /** Menüde gizli — Resmi Belge & Kurul Yönetim Merkezi sekme şeridinden açılır (App\Support\SayfaAileleri). */
    protected static bool $shouldRegisterNavigation = false;

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'calisan-temsilcisi-secimi';

    protected static ?string $title = 'Çalışan Temsilcisi Seçimi';

    protected static ?string $navigationLabel = 'Çalışan Temsilcisi Seçimi';

    #[Url(as: 'firma')]
    public ?int $firmaId = null;

    public ?string $adayBasvuruSonTarihi = null;

    public ?string $secimTarihi = null;

    public ?string $secimSaati = null;

    public ?string $secimYeri = null;

    public ?int $isyeriCalisanSayisi = null;

    public ?int $zorunluTemsilciSayisi = null;

    public ?string $gorevlendirmeTarihi = null;

    /** @var array<int, array{ad_soyad: string, unvan: ?string, oy?: ?int, secildi?: bool, bas_temsilci?: bool}> */
    public array $adaylar = [];

    public ?int $secilenAdayIndex = null;

    public ?int $seciliAdayCalisanId = null;

    public function mount(): void
    {
        if ($firmaId = \App\Support\KomutaFirma::baslangic($this->firmalar)) {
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
            ? Firma::where('user_id', Filament::auth()->id())->find($this->firmaId)
            : null;
    }

    /** @return Collection<int, Calisan> */
    #[Computed]
    public function calisanlar(): Collection
    {
        return $this->firma?->calisanlar()->where('aktif', true)->orderBy('ad_soyad')->get() ?? collect();
    }

    public function secim(): ?SecimModel
    {
        return $this->firma ? SecimModel::firmaIcin($this->firma) : null;
    }

    /** 4 kartlı koyu-mod uyumlu SaaS KPI özeti. @return array<int, array{etiket: string, deger: string, alt: string, ton: string}> */
    #[Computed]
    public function ustKpi(): array
    {
        if (! $this->firma) {
            return [];
        }

        $secim = $this->secim();
        $gecerlilik = $secim ? $secim->gecerlilikOzeti() : ['bitis' => null, 'kalan_gun' => null, 'doldu' => false, 'yaklasiyor' => false];
        $calisanSayisi = (int) ($this->isyeriCalisanSayisi ?? $this->firma->calisan_sayisi ?? 0);
        $kota = (int) ($this->zorunluTemsilciSayisi ?? SecimModel::zorunluTemsilciSayisi($calisanSayisi));
        $secilenSayi = collect($this->adaylar)->filter(fn ($a) => ! empty($a['secildi']) && filled($a['ad_soyad'] ?? null))->count();
        $toplamOy = collect($this->adaylar)->sum(fn ($a) => is_numeric($a['oy'] ?? null) ? (int) $a['oy'] : 0);
        $uyum = $this->atamaEgitim;
        $egitimTam = collect($uyum)->where('egitim_yok', false)->count();

        $yenilemeDeger = $gecerlilik['bitis'] ? $gecerlilik['bitis']->format('d.m.Y') : 'Belirlenmedi';
        $yenilemeAlt = match (true) {
            $gecerlilik['doldu'] => abs((int) $gecerlilik['kalan_gun']).' gün geçti — yenileme seçimi yapın',
            $gecerlilik['yaklasiyor'] => $gecerlilik['kalan_gun'].' gün kaldı (Tebliğ m.8/5)',
            $gecerlilik['kalan_gun'] !== null => $gecerlilik['kalan_gun'].' gün kaldı (5 yıllık süre)',
            default => 'Görevlendirme tarihi girilince hesaplanır',
        };
        $yenilemeTon = $gecerlilik['doldu'] ? 'kirmizi' : ($gecerlilik['yaklasiyor'] ? 'sari' : ($gecerlilik['bitis'] ? 'yesil' : 'notr'));

        $kotaDeger = $kota === 0 ? 'Muaf (<2)' : "{$secilenSayi} / {$kota}";
        $kotaTon = $kota === 0 ? 'yesil' : ($secilenSayi >= $kota ? 'yesil' : ($secilenSayi > 0 ? 'sari' : 'kirmizi'));

        return [
            ['etiket' => '5 Yıllık Yenileme (m.8/5)', 'deger' => $yenilemeDeger, 'alt' => $yenilemeAlt, 'ton' => $yenilemeTon],
            ['etiket' => 'Temsilci Kotası (6331 m.20)', 'deger' => $kotaDeger, 'alt' => $calisanSayisi.' çalışan · '.($kota >= 2 ? 'Baş temsilci zorunlu' : ($kota === 1 ? 'Tek temsilci yeterli' : '1 çalışanda muaf')), 'ton' => $kotaTon],
            ['etiket' => 'Atama & Eğitim Uyumu', 'deger' => count($uyum) > 0 ? "{$egitimTam} / ".count($uyum) : '—', 'alt' => count($uyum) > 0 ? (count($uyum) - $egitimTam === 0 ? 'Tüm temsilcilerin eğitimi tam' : (count($uyum) - $egitimTam).' temsilci eğitim bekliyor') : 'Temsilci seçilince izlenir', 'ton' => count($uyum) > 0 && $egitimTam === count($uyum) ? 'yesil' : (count($uyum) > 0 ? 'sari' : 'notr')],
            ['etiket' => 'Aday & Kullanılan Oy', 'deger' => count($this->adaylar).' aday', 'alt' => $toplamOy > 0 ? "Toplam {$toplamOy} geçerli oy kaydedildi" : 'Aday satırından oy sayısı girilebilir', 'ton' => 'mavi'],
        ];
    }

    public function updatedFirmaId(): void
    {
        \App\Support\KomutaFirma::sec($this->firmaId);
        unset($this->firma, $this->calisanlar, $this->atamaEgitim, $this->ustKpi);
        $this->seciliAdayCalisanId = null;

        $secim = $this->secim();

        if (! $secim) {
            $this->reset(
                'adayBasvuruSonTarihi', 'secimTarihi', 'secimSaati', 'secimYeri',
                'isyeriCalisanSayisi', 'zorunluTemsilciSayisi', 'gorevlendirmeTarihi',
                'adaylar', 'secilenAdayIndex'
            );

            return;
        }

        $this->adayBasvuruSonTarihi = $secim->aday_basvuru_son_tarihi?->toDateString();
        $this->secimTarihi = $secim->secim_tarihi?->toDateString();
        $this->secimSaati = $secim->secim_saati;
        $this->secimYeri = $secim->secim_yeri;
        $this->isyeriCalisanSayisi = $secim->isyeri_calisan_sayisi;
        $this->zorunluTemsilciSayisi = $secim->zorunlu_temsilci_sayisi;
        $this->gorevlendirmeTarihi = $secim->gorevlendirme_tarihi?->toDateString();
        $this->adaylar = $secim->adaylarListesi();
        $this->secilenAdayIndex = $secim->secilen_aday_index;
    }

    public function adayEkle(): void
    {
        $this->adaylar[] = ['ad_soyad' => '', 'unvan' => '', 'oy' => null, 'secildi' => false, 'bas_temsilci' => false];
    }

    /** Aktif firma çalışanlarından tek tıkla aday ekler (mükerrer kontrolü ile). */
    public function calisanAdayEkle(): void
    {
        if (! $this->seciliAdayCalisanId) {
            return;
        }

        $c = $this->calisanlar->firstWhere('id', $this->seciliAdayCalisanId);
        $this->seciliAdayCalisanId = null;

        if (! $c) {
            return;
        }

        $anahtar = EgitimTakibi::adAnahtari($c->ad_soyad);
        if (collect($this->adaylar)->contains(fn ($a) => EgitimTakibi::adAnahtari($a['ad_soyad'] ?? '') === $anahtar)) {
            Notification::make()->title($c->ad_soyad.' zaten aday listesinde')->info()->send();

            return;
        }

        $this->adaylar[] = [
            'ad_soyad' => $c->ad_soyad,
            'unvan' => $c->gorev ?: '',
            'oy' => null,
            'secildi' => false,
            'bas_temsilci' => false,
        ];
    }

    public function adaySil(int $index): void
    {
        // 10.12.2026: Eski kayıtlarda seçim yalnız secilenAdayIndex ile tutulur ('secildi' bayrağı yok);
        // silme sonrası hizalama bayraktan çalıştığı için önce seçili adayı işaretle, yoksa seçim kaybolur.
        if ($this->secilenAdayIndex !== null && $this->secilenAdayIndex !== $index
            && isset($this->adaylar[$this->secilenAdayIndex])
            && ! collect($this->adaylar)->contains(fn ($a) => ! empty($a['secildi']))) {
            $this->adaylar[$this->secilenAdayIndex]['secildi'] = true;
        }

        unset($this->adaylar[$index]);
        $this->adaylar = array_values($this->adaylar);

        $this->secilenIndexiHizala();
    }

    public function kazananSec(int $index): void
    {
        if (! isset($this->adaylar[$index])) {
            return;
        }

        $kota = max(1, (int) ($this->zorunluTemsilciSayisi ?? 1));

        if ($kota <= 1) {
            $zaten = ! empty($this->adaylar[$index]['secildi']) || $this->secilenAdayIndex === $index;
            foreach ($this->adaylar as $i => $a) {
                $this->adaylar[$i]['secildi'] = false;
                $this->adaylar[$i]['bas_temsilci'] = false;
            }
            if (! $zaten) {
                $this->adaylar[$index]['secildi'] = true;
                // 6331 m.20/2: Baş temsilci yalnızca birden fazla temsilci varsa seçilir.
                $this->adaylar[$index]['bas_temsilci'] = false;
            }
        } else {
            $aktif = ! empty($this->adaylar[$index]['secildi']);
            $this->adaylar[$index]['secildi'] = ! $aktif;
            if ($aktif) {
                $this->adaylar[$index]['bas_temsilci'] = false;
            } elseif (! collect($this->adaylar)->contains(fn ($a) => ! empty($a['bas_temsilci']))) {
                $this->adaylar[$index]['bas_temsilci'] = true;
            }
        }

        $this->secilenIndexiHizala();
    }

    /** 6331 m.20/2: 2+ çalışan temsilcisi seçildiğinde Baş Temsilci'yi belirler. */
    public function basTemsilciSec(int $index): void
    {
        if (! isset($this->adaylar[$index])) {
            return;
        }

        foreach ($this->adaylar as $i => $a) {
            $this->adaylar[$i]['bas_temsilci'] = false;
        }

        $this->adaylar[$index]['secildi'] = true;
        $this->adaylar[$index]['bas_temsilci'] = true;
        $this->secilenIndexiHizala();
    }

    private function secilenIndexiHizala(): void
    {
        $seciliSayi = collect($this->adaylar)->filter(fn ($a) => ! empty($a['secildi']))->count();
        $basTemsilciGecerli = $seciliSayi >= 2 || (int) ($this->zorunluTemsilciSayisi ?? 0) >= 2;

        if (! $basTemsilciGecerli) {
            foreach ($this->adaylar as $i => $a) {
                $this->adaylar[$i]['bas_temsilci'] = false;
            }
        }

        $bas = collect($this->adaylar)->search(fn ($a) => ! empty($a['secildi']) && ! empty($a['bas_temsilci']));
        if ($bas !== false) {
            $this->secilenAdayIndex = (int) $bas;

            return;
        }

        $ilk = collect($this->adaylar)->search(fn ($a) => ! empty($a['secildi']));
        if ($ilk !== false) {
            if ($basTemsilciGecerli) {
                $this->adaylar[$ilk]['bas_temsilci'] = true;
            }
            $this->secilenAdayIndex = (int) $ilk;

            return;
        }

        $this->secilenAdayIndex = null;
    }

    private function kaydet(): ?SecimModel
    {
        $secim = $this->secim();

        if (! $secim) {
            Notification::make()->title('Önce firma seçin')->danger()->send();

            return null;
        }

        $herhangiSecili = collect($this->adaylar)->contains(fn ($x) => ! empty($x['secildi']));
        $temizAdaylar = collect($this->adaylar)
            ->values()
            ->map(function ($a, int $i) use ($herhangiSecili) {
                $hamOy = $a['oy'] ?? ($a['oy_sayisi'] ?? null);
                $oy = ($hamOy !== null && $hamOy !== '') ? max(0, (int) $hamOy) : null;

                return [
                    'ad_soyad' => trim((string) ($a['ad_soyad'] ?? '')),
                    'unvan' => trim((string) ($a['unvan'] ?? '')) ?: null,
                    'oy' => $oy,
                    'secildi' => ! empty($a['secildi']) || ($this->secilenAdayIndex !== null && $this->secilenAdayIndex === $i && ! $herhangiSecili),
                    'bas_temsilci' => ! empty($a['bas_temsilci']),
                ];
            })
            ->filter(fn ($a) => filled($a['ad_soyad']))
            ->values()
            ->all();

        $seciliSayi = collect($temizAdaylar)->filter(fn ($a) => $a['secildi'])->count();
        $basTemsilciGecerli = $seciliSayi >= 2 || (int) ($this->zorunluTemsilciSayisi ?? 0) >= 2;
        if (! $basTemsilciGecerli) {
            $temizAdaylar = array_map(fn ($a) => [...$a, 'bas_temsilci' => false], $temizAdaylar);
        }

        $basIndex = collect($temizAdaylar)->search(fn ($a) => $a['secildi'] && $a['bas_temsilci']);
        $ilkIndex = collect($temizAdaylar)->search(fn ($a) => $a['secildi']);
        $secilenIndex = $basIndex !== false ? (int) $basIndex : ($ilkIndex !== false ? (int) $ilkIndex : null);

        if ($basTemsilciGecerli && $secilenIndex !== null && $basIndex === false) {
            $temizAdaylar[$secilenIndex]['bas_temsilci'] = true;
        }

        $secim->forceFill([
            'aday_basvuru_son_tarihi' => $this->adayBasvuruSonTarihi ?: null,
            'secim_tarihi' => $this->secimTarihi ?: null,
            'secim_saati' => $this->secimSaati ?: null,
            'secim_yeri' => $this->secimYeri ?: null,
            'isyeri_calisan_sayisi' => $this->isyeriCalisanSayisi,
            'zorunlu_temsilci_sayisi' => $this->zorunluTemsilciSayisi,
            'gorevlendirme_tarihi' => $this->gorevlendirmeTarihi ?: null,
            'adaylar' => $temizAdaylar,
            'secilen_aday_index' => $secilenIndex,
        ])->save();

        $this->adaylar = $temizAdaylar;
        $this->secilenAdayIndex = $secilenIndex;

        $this->temsilciAtamasiniHazirla();
        $this->yillikPlaniSenkronla();
        unset($this->ustKpi);

        return $secim;
    }

    /** Seçilen çalışan temsilcisini / baş temsilcisini tek tıkla İSG Kuruluna üye olarak ekler. */
    public function kurulaAktar(): void
    {
        $secim = $this->kaydet();
        if (! $secim || ! $this->firma) {
            return;
        }

        $temsilci = $secim->basTemsilci();
        if (! $temsilci) {
            Notification::make()->title('Önce seçilen çalışan temsilcisini işaretleyin')->warning()->send();

            return;
        }

        $anahtar = EgitimTakibi::adAnahtari($temsilci['ad_soyad']);
        $mevcut = $this->firma->kurulUyeleri()->where('aktif', true)->where('rol', 'calisan_temsilcisi')->get()
            ->first(fn ($u) => EgitimTakibi::adAnahtari($u->ad_soyad) === $anahtar);

        if ($mevcut) {
            Notification::make()->title($temsilci['ad_soyad'].' zaten İSG Kurulunda kayıtlı')->info()->send();

            return;
        }

        $calisanId = $this->calisanlar->first(fn ($c) => EgitimTakibi::adAnahtari($c->ad_soyad) === $anahtar)?->id;
        $this->firma->kurulUyeleri()->create([
            'rol' => 'calisan_temsilcisi',
            'ad_soyad' => $temsilci['ad_soyad'],
            'gorev' => $temsilci['unvan'] ?: ($temsilci['bas_temsilci'] ? 'Baş Temsilci' : 'Çalışan Temsilcisi'),
            'calisan_id' => $calisanId,
            'aktif' => true,
        ]);

        KurulAtamaEgitim::atamaYazisiHazirla($this->firma);

        Notification::make()->success()
            ->title($temsilci['ad_soyad'].' İSG Kuruluna eklendi')
            ->body('Kurul üye listesi ve kurul atama yazısı güncellendi.')
            ->send();
    }

    private function yillikPlaniSenkronla(): void
    {
        if (! $this->firma) {
            return;
        }

        $yil = $this->gorevlendirmeTarihi ? (int) substr($this->gorevlendirmeTarihi, 0, 4) : now()->year;
        $yp = YillikPlan::where('firma_id', $this->firma->id)->where('yil', $yil)->first();
        if ($yp) {
            YillikPlanGerceklesme::isle($yp);
        }
    }

    /** Kazanan seçildiyse atama yazısı otomatik hazırlanır (aynı kişinin son 2 yıldaki yazısı varsa yenisi açılmaz); eğitim hatırlatılır. */
    private function temsilciAtamasiniHazirla(): void
    {
        unset($this->atamaEgitim);

        if (! $this->firma) {
            return;
        }

        $yazi = EkipAtamaEgitim::temsilciAtamaHazirla($this->firma);
        $planli = EkipAtamaEgitim::temsilciEgitimPlanla($this->firma);   // eğitimi olmayan temsilciler Eğitim Katılım'da planlanır
        \App\Support\GorevDurumu::onbellegiTemizle(Filament::auth()->user());
        unset($this->atamaEgitim);

        if ($yazi) {
            $bekleyen = EkipAtamaEgitim::temsilciEgitimDurumu($this->firma)['eksik']->count();

            Notification::make()->success()
                ->title('Çalışan temsilcisi atama yazısı hazırlandı')
                ->body(($yazi->uyeler[0]['ad_soyad'] ?? '').' için hazırlandı (Atama Yazıları > Çalışan Temsilcisi).'.($bekleyen ? " {$bekleyen} temsilcinin eğitimi Eğitim Katılım'da planlandı".($planli ? ' ('.$planli->belge_no.')' : '').'.' : ''))
                ->send();
        }
    }

    /** Temsilcilerin atama yazısı ve eğitim durumu (panel). @return array<int, array<string, mixed>> */
    #[Computed]
    public function atamaEgitim(): array
    {
        if (! $this->firma) {
            return [];
        }

        $egitim = EkipAtamaEgitim::temsilciEgitimDurumu($this->firma);
        $eksikAnahtar = $egitim['eksik']->pluck('ad_soyad')->map(fn ($a) => \App\Support\EgitimTakibi::adAnahtari($a))->flip();

        return EkipAtamaEgitim::temsilciler($this->firma)->map(fn (array $t) => [
            ...$t,
            'atama' => EkipAtamaEgitim::temsilciAtamaVar($this->firma, $t['ad_soyad']),
            'egitim_yok' => $eksikAnahtar->has(\App\Support\EgitimTakibi::adAnahtari($t['ad_soyad'])),
        ])->all();
    }

    /** Seçilen kazanan için atama yazısını (yoksa hazırlayıp) indirir. */
    public function temsilciAtamaPdf()
    {
        $secim = $this->kaydet();
        if (! $secim || $secim->secilenAday() === null) {
            Notification::make()->title('Önce aday listesinden kazananı işaretleyip kaydedin')->warning()->send();

            return null;
        }

        $ad = EgitimTakibi::adAnahtari($secim->secilenAday()['ad_soyad']);
        $yazi = $this->firma->atamaYazilari()->where('rol_anahtari', EkipAtamaEgitim::TEMSILCI_ROL)->latest('id')->get()
            ->first(fn ($y) => collect((array) $y->uyeler)->contains(fn ($u) => EgitimTakibi::adAnahtari($u['ad_soyad'] ?? null) === $ad));

        return $yazi ? AtamaYazisiUretici::pdf($yazi) : null;
    }

    /** Eğitimi olmayan çalışan temsilcilerini eğitim katılım formuna hazır aktarır. */
    public function temsilciEgitimFormunaGit()
    {
        $aktarim = $this->firma ? EkipAtamaEgitim::temsilciEgitimAktarimi($this->firma) : null;

        if (! $aktarim) {
            Notification::make()->title('Eğitim bekleyen çalışan temsilcisi yok')->info()->send();

            return null;
        }

        session(['egitim_katilim_aktarim' => $aktarim]);

        return $this->redirect(\App\Filament\Pages\EgitimKatilim::getUrl(['firma' => $this->firma->id]));
    }

    public function kaydetVeBildir(): void
    {
        if ($this->kaydet()) {
            Notification::make()->title('Çalışan temsilcisi seçim bilgileri kaydedildi')->success()->send();
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('kaydetUst')
                ->label('Kaydet')
                ->icon('heroicon-o-check')
                ->color('primary')
                ->visible(fn () => $this->firma !== null)
                ->action(fn () => $this->kaydetVeBildir()),

            ActionGroup::make([
                Action::make('duyuru')
                    ->label('Seçim Duyuru İlanı')
                    ->icon('heroicon-o-megaphone')
                    ->visible(fn () => $this->firma !== null)
                    ->action(fn () => ($kayit = $this->kaydet()) ? CalisanTemsilcisiSecimiUretici::duyuruPdf($kayit) : null),

                Action::make('basvuru')
                    ->label('Aday Başvuru Dilekçesi (Boş)')
                    ->icon('heroicon-o-document-text')
                    ->color('gray')
                    ->visible(fn () => $this->firma !== null)
                    ->action(fn () => ($kayit = $this->kaydet()) ? CalisanTemsilcisiSecimiUretici::basvuruDilekcesiPdf($kayit) : null),

                Action::make('adayListesi')
                    ->label('Kesin Aday Listesi')
                    ->icon('heroicon-o-list-bullet')
                    ->color('gray')
                    ->visible(fn () => $this->firma !== null)
                    ->action(fn () => ($kayit = $this->kaydet()) ? CalisanTemsilcisiSecimiUretici::adayListesiPdf($kayit) : null),

                Action::make('oyPusulasi')
                    ->label('Oy Pusulası')
                    ->icon('heroicon-o-check-badge')
                    ->color('gray')
                    ->visible(fn () => $this->firma !== null)
                    ->action(fn () => ($kayit = $this->kaydet()) ? CalisanTemsilcisiSecimiUretici::oyPusulasiPdf($kayit) : null),

                Action::make('tutanak')
                    ->label('Atama Tutanağı')
                    ->icon('heroicon-o-clipboard-document-check')
                    ->color('success')
                    ->visible(fn () => $this->firma !== null)
                    ->disabled(fn () => $this->secilenAdayIndex === null)
                    ->tooltip(fn () => $this->secilenAdayIndex === null ? 'Önce aday listesinden kazananı işaretleyin' : null)
                    ->action(fn () => ($kayit = $this->kaydet()) ? CalisanTemsilcisiSecimiUretici::tutanakPdf($kayit) : null),

                Action::make('sonucDuyurusu')
                    ->label('📢 İlan Panosu Duyurusu (B4)')
                    ->icon('heroicon-o-megaphone')
                    ->color('gray')
                    ->visible(fn () => $this->firma !== null)
                    ->action(fn () => ($kayit = $this->kaydet()) ? CalisanTemsilcisiSecimiUretici::secimSonucDuyurusuPdf($kayit) : null),
            ])
                ->label('Seçim Evrakları (PDF)')
                ->icon('heroicon-o-document-arrow-down')
                ->color('danger')
                ->button()
                ->visible(fn () => $this->firma !== null),

            ActionGroup::make([
                Action::make('secimsizAtama')
                    ->label('Seçimsiz Atama (6331 m.20)')
                    ->icon('heroicon-o-identification')
                    ->color('warning')
                    ->visible(fn () => $this->firma !== null)
                    ->modalHeading('Çalışan Temsilcisi Seçimsiz Atama Tutanağı (6331 m.20/1-2)')
                    ->modalDescription('İşyerinde aday çıkmaması veya seçim yapılamaması halinde işveren tarafından atama yoluyla görevlendirme tutanağı üretir ve atama kaydını veritabanına işler.')
                    ->modalSubmitActionLabel('Kaydet & Tutanağı İndir (PDF)')
                    ->schema([
                        \Filament\Forms\Components\TextInput::make('atanan_ad_soyad')->label('Atanan Çalışan Adı Soyadı')->placeholder('Boş bırakılırsa elle doldurulabilir'),
                        \Filament\Forms\Components\TextInput::make('atanan_tc')->label('T.C. Kimlik No')->maxLength(11),
                        \Filament\Forms\Components\TextInput::make('atanan_unvan')->label('Görevi / Bölümü'),
                        \Filament\Forms\Components\DatePicker::make('atama_tarihi')->label('Atama Tarihi')->default(now()->toDateString()),
                        \Filament\Forms\Components\Textarea::make('gerekce')->label('Seçimsiz Atama Gerekçesi')->rows(2)
                            ->default('Seçim duyurusu ilan edilmiş olmasına rağmen yasal başvuru süresi sonunda aday çıkmaması / seçim yapılamaması'),
                    ])
                    ->action(function (array $data) {
                        $atananAd = trim((string) ($data['atanan_ad_soyad'] ?? ''));
                        if ($atananAd !== '') {
                            $anahtar = EgitimTakibi::adAnahtari($atananAd);
                            $mevcutIdx = collect($this->adaylar)->search(fn ($a) => EgitimTakibi::adAnahtari($a['ad_soyad'] ?? '') === $anahtar);
                            if ($mevcutIdx === false) {
                                $this->adaylar[] = [
                                    'ad_soyad' => $atananAd,
                                    'unvan' => trim((string) ($data['atanan_unvan'] ?? '')) ?: null,
                                    'oy' => null,
                                    'secildi' => true,
                                    'bas_temsilci' => false,
                                ];
                            } else {
                                $this->adaylar[$mevcutIdx]['secildi'] = true;
                            }
                            if (filled($data['atama_tarihi'] ?? null)) {
                                $this->gorevlendirmeTarihi = (string) $data['atama_tarihi'];
                            }
                            $this->secilenIndexiHizala();
                        }

                        $kayit = $this->kaydet();
                        if (! $kayit) {
                            return null;
                        }

                        if ($atananAd !== '' && $this->firma && ! EkipAtamaEgitim::temsilciAtamaVar($this->firma, $atananAd)) {
                            AtamaYazisi::create([
                                'firma_id' => $this->firma->id,
                                'rol_anahtari' => EkipAtamaEgitim::TEMSILCI_ROL,
                                'tarih' => ($data['atama_tarihi'] ?? null) ?: today(),
                                'isveren_vekili_adi' => $this->firma->isveren_vekili ?: $this->firma->isveren_ad,
                                'gorev_baslangic' => ($data['atama_tarihi'] ?? null) ?: today(),
                                'uyeler' => [[
                                    'ad_soyad' => $atananAd,
                                    'tc' => trim((string) ($data['atanan_tc'] ?? '')) ?: null,
                                    'gorev' => trim((string) ($data['atanan_unvan'] ?? '')) ?: null,
                                    'bas_uye' => false,
                                ]],
                            ]);
                        }

                        return CalisanTemsilcisiSecimiUretici::secimsizAtamaPdf($kayit, $data);
                    }),

                Action::make('bosSablon')
                    ->label('Boş Şablon Seti (ZIP)')
                    ->icon('heroicon-o-document-duplicate')
                    ->color('gray')
                    ->tooltip('Firma adı ve aday listesi boş — elle doldurmak için 5 belgenin tamamı')
                    ->action(fn () => CalisanTemsilcisiSecimiUretici::bosSablonZip($this->firma)),

                Action::make('temsilciEgitimTesti')
                    ->label('📝 Temsilci Sınavı (10 Soru PDF)')
                    ->icon('heroicon-o-academic-cap')
                    ->color('info')
                    ->visible(fn () => $this->firma !== null)
                    ->action(fn () => \App\Support\EkipEgitimTestiUretici::pdf('calisan_temsilcisi', $this->firma)),

                Action::make('whatsapp')
                    ->label('WhatsApp ile Paylaş')
                    ->icon('heroicon-o-chat-bubble-left-right')
                    ->color('success')
                    ->visible(fn () => $this->firma !== null)
                    ->url(function (): string {
                        $f = $this->firma;
                        $secilenler = collect($this->adaylar)->filter(fn ($a) => ! empty($a['secildi']))->pluck('ad_soyad')->filter()->implode(', ');
                        $mesaj = ($f?->unvan ?? '')." — Çalışan Temsilcisi Seçimi (6331 m.20)\n"
                            .($this->secimTarihi ? 'Seçim Tarihi: '.\Illuminate\Support\Carbon::parse($this->secimTarihi)->format('d.m.Y')."\n" : '')
                            .($secilenler !== '' ? 'Seçilen Temsilci(ler): '.$secilenler."\n" : '')
                            .'Geçerlilik Süresi: 5 yıl (Tebliğ m.8/5).';

                        return IsverenWhatsApp::url($f, $mesaj, true);
                    }, shouldOpenInNewTab: true),
            ])
                ->label('Şablon, Sınav & Paylaş')
                ->icon('heroicon-o-ellipsis-horizontal-circle')
                ->color('gray')
                ->button(),
        ];
    }
}
