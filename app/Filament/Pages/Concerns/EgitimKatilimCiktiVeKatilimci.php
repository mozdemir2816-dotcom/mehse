<?php

namespace App\Filament\Pages\Concerns;

use App\Filament\Concerns\AileAnaSayfasi;
use App\Filament\Concerns\KaydetSecenegi;
use App\Filament\Concerns\SinirliErisim;
use App\Filament\Support\CiktiBicimi;
use App\Filament\Support\ImzaSecenegi;
use App\Filament\Support\PdfIndirmeSecenegi;
use App\Models\Calisan;
use App\Models\EgitimKatilim as EgitimKatilimModel;
use App\Models\Firma;
use App\Models\Sertifika;
use App\Models\YillikPlan;
use App\Support\EgitimFirmaIcerigi;
use App\Support\EgitimIcerikOlusturucu;
use App\Support\EgitimKatilimUretici;
use App\Support\EgitimKonulari;
use App\Support\EgitimSinavKagidiUretici;
use App\Support\GeminiIseOzguEgitimUretici;
use App\Support\IsKalemiKutuphanesi;
use App\Support\IseOzguEgitimKutuphanesi;
use App\Support\IseOzguSenkron;
use App\Support\KatilimciExcelOkuyucu;
use App\Support\SertifikaUretici;
use App\Support\SertifikaYildizGrupUretici;
use App\Support\SgkIseGirisOkuyucu;
use App\Support\YillikEgitimPlanlayici;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\WithFileUploads;
use UnitEnum;

/**
 * [M5] EgitimKatilim: Katılımcı yönetimi, sertifika kurulumu, geçmiş kayıtlar ve boş imza formu çıktıları.
 */
trait EgitimKatilimCiktiVeKatilimci
{
    public function calisanToggle(int $id): void
    {
        $this->secilenCalisanIdler = in_array($id, $this->secilenCalisanIdler, true)
            ? array_values(array_diff($this->secilenCalisanIdler, [$id]))
            : [...$this->secilenCalisanIdler, $id];
    }

    public function tumCalisanlar(bool $sec): void
    {
        $this->secilenCalisanIdler = $sec ? $this->calisanlar->pluck('id')->all() : [];
    }

    /*
    |--------------------------------------------------------------------------
    | Katılımcılar — manuel ekleme & Excel toplu yükleme
    |--------------------------------------------------------------------------
    */

    public function manuelEkle(): void
    {
        $this->yeniTc = preg_replace('/\s+/', '', (string) $this->yeniTc) ?: null;

        $this->validate(
            ['yeniAdSoyad' => 'required|string|max:190', 'yeniTc' => 'nullable|digits:11'],
            ['yeniTc.digits' => 'T.C. Kimlik No 11 haneli olmalı (yazılan: :input).'],
        );

        $this->manuelKatilimcilar[] = [
            'ad_soyad' => $this->yeniAdSoyad,
            'tc' => $this->yeniTc,
            'gorev' => $this->yeniGorev ?: null,
        ];

        $this->reset('yeniAdSoyad', 'yeniTc', 'yeniGorev');
    }

    public function manuelCikar(int $index): void
    {
        unset($this->manuelKatilimcilar[$index]);
        $this->manuelKatilimcilar = array_values($this->manuelKatilimcilar);
    }

    public function excelIceAktar(): void
    {
        $this->validate(['excelDosya' => 'required|file|mimes:xlsx,xls,csv']);

        try {
            $sonuc = KatilimciExcelOkuyucu::oku($this->excelDosya->getRealPath());
        } catch (\Throwable $e) {
            Notification::make()->title('Dosya okunamadı')->body($e->getMessage())->danger()->send();

            return;
        }

        $eklenen = 0;

        foreach ($sonuc['katilimcilar'] as $k) {
            $zaten = collect($this->manuelKatilimcilar)->contains(
                fn ($m) => mb_strtolower(trim($m['ad_soyad'])) === mb_strtolower(trim($k['ad_soyad'])),
            );

            if (! $zaten) {
                $this->manuelKatilimcilar[] = $k;
                $eklenen++;
            }
        }

        $this->excelHatalar = $sonuc['hatalar'];
        $this->excelDosya = null;

        Notification::make()->title($eklenen.' katılımcı eklendi')->success()->send();
    }

    public function excelSablonIndir()
    {
        return KatilimciExcelOkuyucu::sablonIndir();
    }

    /** @return array<int, array{ad_soyad: string, tc: ?string, gorev: ?string}> */
    private function katilimcilarTopla(): array
    {
        $firmaCalisanlari = $this->calisanlar
            ->whereIn('id', $this->secilenCalisanIdler)
            ->map(fn (Calisan $c) => [
                'ad_soyad' => $c->ad_soyad,
                'tc' => $c->tc,
                // Grup eğitiminde görev = gruptaki rolü (örn. İnsan Kaynakları Sorumlusu), çalışanın normal işi değil.
                'gorev' => $this->grupGorevleri[$c->id] ?? $c->gorev,
            ])
            ->values()
            ->all();

        return [...$firmaCalisanlari, ...$this->manuelKatilimcilar];
    }

    /**
     * Elle / Excel ile eklenen katılımcılardan firmanın çalışan listesinde
     * OLMAYANLARı (TC varsa TC'ye, yoksa ad-soyada göre) firmaya ekler.
     */
    /** eksikCalisanlariEkle() sırasında 11 hane olmadığı için çalışan kaydına yazılmayan T.C.'ler (yalnız bu istek). */
    private array $gecersizTcler = [];

    private function eksikCalisanlariEkle(): int
    {
        if (! $this->firma) {
            return 0;
        }

        $mevcut = $this->firma->calisanlar()->get(['tc', 'ad_soyad']);
        $eklenen = 0;

        foreach ($this->manuelKatilimcilar as $k) {
            $ad = trim((string) ($k['ad_soyad'] ?? ''));
            $tc = filled($k['tc'] ?? null) ? trim((string) $k['tc']) : null;

            // Çalışan kaydı 11 haneli T.C. kabul eder; hatalı T.C. indirmeyi düşürmesin (canlı 04.10.2026).
            if ($tc !== null && ! preg_match('/^\d{11}$/', $tc)) {
                $this->gecersizTcler[] = "{$ad}: {$tc}";
                $tc = null;
            }

            if ($ad === '' || ! empty($k['grup_uyesi'])) {
                continue;   // grup üyesi (kurul / ekip / temsilci) çalışan listesine eklenmez
            }

            $var = $mevcut->contains(function (Calisan $c) use ($ad, $tc) {
                if ($tc !== null && (string) $c->tc === $tc) {
                    return true;
                }

                return mb_strtolower((string) $c->ad_soyad) === mb_strtolower($ad);
            });

            if ($var) {
                continue;
            }

            $this->firma->calisanlar()->create([
                'ad_soyad' => $ad,
                'tc' => $tc,
                'gorev' => $k['gorev'] ?? null,
            ]);

            $mevcut->push(new Calisan(['ad_soyad' => $ad, 'tc' => $tc]));
            $eklenen++;
        }

        if ($eklenen > 0) {
            unset($this->calisanlar);
        }

        return $eklenen;
    }

    /**
     * Kayıtlı eğitim katılım formundan bir Sertifika modeli kurar (kaydedilmez;
     * yalnız PDF üretimi için). Eğitim başlığına göre sertifika tipi seçilir
     * (genel → isg, yüksekte_çalışma → yükseklik, kapalı_alan → kapali_alan).
     */
    /**
     * @param  array<int, string>|null  $egitimTarihleri  gün gün eğitim tarihleri (kullanıcı sorulunca);
     *                                                    boş ise belge tarihi gün sayısı kadar tekrarlanır
     */
    private function sertifikaKur(EgitimKatilimModel $kayit, ?array $egitimTarihleri = null): Sertifika
    {
        $tip = 'isg';

        foreach (config('isg.sertifika.tipler', []) as $anahtar => $tanim) {
            if (($tanim['icerik_anahtari'] ?? null) === $kayit->baslik_anahtari && $kayit->baslik_anahtari) {
                $tip = $anahtar;

                break;
            }
        }

        $gun = max(1, (int) ($kayit->sure_gun ?? 1));
        $belgeTarih = $kayit->belge_tarihi?->toDateString() ?? now()->toDateString();
        $tehlike = $kayit->firma?->tehlike_sinifi ?? 'az_tehlikeli';
        $dersSaati = $kayit->konu_secimleri['saat'] ?? null;

        $tarihler = collect($egitimTarihleri ?? [])
            ->filter()
            ->map(fn ($t) => Carbon::parse($t)->toDateString())
            ->values();

        // Kullanıcı sertifika tarihini vermediyse formda girilen gün tarihlerine düş.
        if ($tarihler->isEmpty()) {
            $tarihler = collect($kayit->gun_tarihleri ?: [])
                ->filter()
                ->map(fn ($t) => Carbon::parse($t)->toDateString())
                ->values();
        }

        if ($tarihler->isEmpty()) {
            $tarihler = collect(array_fill(0, $gun, $belgeTarih));
        }

        $sonTarih = $tarihler->last();

        $s = new Sertifika([
            'firma_id' => $kayit->firma_id,
            'tip' => $tip,
            'tur' => ($kayit->egitim_turu ?? 'ilk') === 'tekrar' ? 'tekrar' : 'ilk_defa',
            'sekil' => $kayit->egitim_sekli ?? 'yuz_yuze',
            'sektor_anahtari' => $tip === 'isg' ? $kayit->sektor_anahtari : null,
            'gun_sayisi' => max($gun, $tarihler->count()),
            'egitim_tarihleri' => $tarihler->all(),
            'gecerlilik_tarihi' => Carbon::parse($sonTarih)
                ->addYears((int) config('isg.sertifika.gecerlilik_yili.'.$tehlike, 1))
                ->toDateString(),
            'sure_metni' => $dersSaati ? $dersSaati.' Ders Saati' : null,
            'egitici_igu_dahil' => (bool) $kayit->isg_uzmani_var,
            'egitici_igu_adi' => $kayit->isg_uzmani_adi,
            'egitici_igu_kase' => $kayit->isg_uzmani_kase,
            'egitici_hekim_dahil' => (bool) $kayit->isyeri_hekimi_var,
            'egitici_hekim_adi' => $kayit->isyeri_hekimi_adi,
            'egitici_hekim_kase' => $kayit->isyeri_hekimi_kase,
            'logo_konumu' => 'sol',
            'cerceve' => 'sade',
            'konu_icerigi' => $kayit->konu_secimleri,
            'katilimcilar' => $kayit->belgeAlacakKatilimcilar(),
        ]);
        $s->belge_no = 'SRT · '.$kayit->belge_no;
        $s->setRelation('firma', $kayit->firma);

        return $s;
    }


    /** Geçmiş bir Eğitim Katılım kaydını düzenleme için forma geri yükler (4. bölüm süreleri ve İlk Defa/Yenileme türü korunur). */
    public function gecmisDuzenle(int $id): void
    {
        $kayit = $this->firma?->egitimKatilimlari()->find($id);

        if (! $kayit) {
            return;
        }

        $this->baslikAnahtari = $kayit->baslik_anahtari ?: 'genel';
        $this->egitimTuru = $kayit->egitim_turu ?: 'ilk';
        $this->egitimSekli = $kayit->egitim_sekli ?: 'yuz_yuze';
        $this->sektorAnahtari = $kayit->sektor_anahtari;
        $this->sektorElle = (bool) ($kayit->konu_secimleri['sektor_elle'] ?? false);
        $this->egitimYeri = $kayit->egitim_yeri;
        $this->isKolu = (string) ($kayit->is_kolu ?? '');
        $this->isKoluKalemleri = array_values((array) ($kayit->is_kolu_kalemleri ?? []));
        $this->belgeTarihi = $kayit->belge_tarihi?->toDateString();
        $this->sureGun = max(1, (int) ($kayit->sure_gun ?? 1));
        $this->gunTarihleri = array_values((array) ($kayit->gun_tarihleri ?? []));
        $this->isgUzmaniVar = (bool) $kayit->isg_uzmani_var;
        $this->isyeriHekimiVar = (bool) $kayit->isyeri_hekimi_var;
        $this->isyeriHekimiAdi = $kayit->isyeri_hekimi_adi;
        $this->icerik = (array) ($kayit->konu_secimleri ?? []);
        $this->dersSaati = isset($this->icerik['saat']) && $this->icerik['saat'] !== null
            ? (int) $this->icerik['saat']
            : null;
        $this->oncekidenYuklendi = false;
        $this->oncekiKaynak = null;

        $secilenIdler = [];
        $manuel = [];
        foreach ((array) ($kayit->katilimcilar ?? []) as $k) {
            $tc = filled($k['tc'] ?? null) ? trim((string) $k['tc']) : null;
            $ad = mb_strtolower(trim((string) ($k['ad_soyad'] ?? '')));
            $eslesen = $this->calisanlar->first(function (Calisan $c) use ($tc, $ad) {
                if ($tc !== null && trim((string) $c->tc) === $tc) {
                    return true;
                }

                return $ad !== '' && mb_strtolower(trim((string) $c->ad_soyad)) === $ad;
            });

            if ($eslesen) {
                $secilenIdler[] = $eslesen->id;
            } elseif ($ad !== '') {
                $manuel[] = [
                    'ad_soyad' => (string) ($k['ad_soyad'] ?? ''),
                    'tc' => $tc,
                    'gorev' => $k['gorev'] ?? null,
                ];
            }
        }

        $this->secilenCalisanIdler = array_values(array_unique($secilenIdler));
        $this->manuelKatilimcilar = $manuel;
        $this->uyelerOtomatik = false;
        $this->grupGorevleri = [];

        $this->kayitHatirla($kayit);
        $this->ciktiImzasi = null;
        unset($this->sureYasalUyarisi, $this->asgariDersSaati);

        Notification::make()
            ->title(($kayit->belge_no ?: 'Kayıt').' düzenleme için açıldı')
            ->body('İlk Defa / Yenileme türü ve diğer alanları düzenleyip Kaydet butonuna basabilirsiniz.')
            ->info()
            ->send();
    }

    public function gecmisPdf(int $id)
    {
        $kayit = $this->firma?->egitimKatilimlari()->find($id);

        return $kayit ? EgitimKatilimUretici::pdf($kayit) : null;
    }

    public function gecmisExcel(int $id)
    {
        $kayit = $this->firma?->egitimKatilimlari()->find($id);

        return $kayit ? EgitimKatilimUretici::excel($kayit) : null;
    }

    public function gecmisWord(int $id)
    {
        $kayit = $this->firma?->egitimKatilimlari()->find($id);

        return $kayit ? EgitimKatilimUretici::word($kayit) : null;
    }

    public function gecmisSertifika(int $id, bool $imzali = true, bool $tekTek = false)
    {
        $kayit = $this->firma?->egitimKatilimlari()->find($id);

        if (! $kayit) {
            return null;
        }

        $kayit->setRelation('firma', $this->firma);

        return SertifikaUretici::indir($this->sertifikaKur($kayit), $imzali, false, false, $tekTek);
    }

    /** Geçmiş kayıttan katılımcı sertifikası — toplu / tek tek (isimle ayrı PDF) ve imzalı / imzasız sorulur. */
    public function gecmisSertifikaAction(): Action
    {
        return Action::make('gecmisSertifika')
            ->modalHeading('Katılımcı Sertifikaları (PDF)')
            ->modalSubmitActionLabel('İndir')
            ->schema([PdfIndirmeSecenegi::alan(), ImzaSecenegi::alan()])
            ->action(fn (array $data, array $arguments) => $this->gecmisSertifika((int) $arguments['id'], ImzaSecenegi::secili($data), PdfIndirmeSecenegi::tekTekMi($data)));
    }

    public function gecmisYildizGrup(int $id, bool $imzali = true, string $bicim = 'xlsx', bool $tekTek = false)
    {
        $kayit = $this->firma?->egitimKatilimlari()->find($id);

        if (! $kayit) {
            return null;
        }

        $kayit->setRelation('firma', $this->firma);

        return SertifikaYildizGrupUretici::cikti($this->sertifikaKur($kayit), $imzali, $bicim, $tekTek);
    }

    /** Geçmiş kayıttan Yıldız Grup sertifikası — biçim, PDF toplu/tek tek ve imzalı / imzasız sorulur. */
    public function gecmisYildizGrupAction(): Action
    {
        return Action::make('gecmisYildizGrup')
            ->modalHeading('Yıldız Grup Eğitim Sertifikası')
            ->modalSubmitActionLabel('İndir')
            ->schema([CiktiBicimi::alan(), PdfIndirmeSecenegi::pdfSeciliyseAlan(), ImzaSecenegi::alan()])
            ->action(fn (array $data, array $arguments) => $this->gecmisYildizGrup((int) $arguments['id'], ImzaSecenegi::secili($data), CiktiBicimi::secili($data), PdfIndirmeSecenegi::tekTekMi($data)));
    }

    public function gecmisSil(int $id): void
    {
        $this->firma?->egitimKatilimlari()->find($id)?->delete();
        unset($this->gecmisKayitlar);
        Notification::make()->title('Kayıt silindi')->success()->send();
    }

    /*
    |--------------------------------------------------------------------------
    | Boş İmza Formu — firma/katılımcı seçmeden, her konu için tek tıkla indir
    |--------------------------------------------------------------------------
    */

    public string $bosFormTehlikeSinifi = 'az_tehlikeli';

    public string $bosFormTuru = 'ilk';

    public ?string $bosFormSektor = null;

    public function bosFormIndir(string $baslikAnahtari)
    {
        return EgitimKatilimUretici::bosFormPdf(
            $baslikAnahtari,
            $baslikAnahtari === 'genel' ? $this->bosFormSektor : null,
            $this->bosFormTehlikeSinifi,
            $this->bosFormTuru,
        );
    }
}
