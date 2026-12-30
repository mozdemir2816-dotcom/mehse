<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\SinirliErisim;
use App\Models\Firma;
use App\Models\OrtamOlcumu as OrtamOlcumuModel;
use App\Models\TespitOneriDefteri as TespitOneriDefteriModel;
use App\Support\OrtamOlcumHesapMotoru;
use App\Support\OrtamOlcumuUretici;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/**
 * İş Hijyeni / Ortam Ölçümleri Takibi & Değerlendirme — işyerinde yapılması
 * gereken ölçümler (gürültü, titreşim, toz, kimyasal, aydınlatma, WBGT, PMV vb.)
 * mevzuat hesap motorlarıyla değerlendirilir, geçmiş/termin takibi yapılır ve
 * PDF / Word (.docx) / Excel (.xlsx) çıktıları ile DÖF & Onaylı Defter aktarımı sağlanır.
 */
class OrtamOlcumleri extends Page
{
    use SinirliErisim;

    protected string $view = 'filament.pages.ortam-olcumleri';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-beaker';

    protected static string|UnitEnum|null $navigationGroup = 'Saha Dışı Kayıtlar';

    /** Menüde gizli — Tesis Güvenliği, Ekipman & Dış Paydaş Merkezi sekme şeridinden açılır (App\Support\SayfaAileleri). */
    protected static bool $shouldRegisterNavigation = false;

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'ortam-olcumleri';

    protected static ?string $title = 'Ortam Ölçümleri Takibi';

    protected static ?string $navigationLabel = 'Ortam Ölçümleri';

    #[Url(as: 'firma')]
    public ?int $firmaId = null;

    /** @var array<int, array<string, mixed>> */
    public array $satirlar = [];

    public ?string $genelNot = null;

    // Aktif çalışma sekmesi: liste | hesaplayici | degerlendirme
    public string $aktifSekme = 'liste';

    // Laboratuvar İSGÜM/TÜRKAK yeterlik belgesi kontrolü: evet | bilmiyorum | hayir
    public string $labYetkiDurumu = 'evet';

    // Rapora basılacak düzenlenebilir değerlendirme görüşü
    public ?string $degerlendirmeGorusu = null;

    // Serbest ölçüm ekleme
    public ?string $yeniParametre = null;

    public ?string $yeniGrup = null;

    public int $yeniPeriyot = 24;

    // İş Hijyeni Hesap Motoru (7 kategori) alanları
    public string $hesapKategori = 'gurultu';

    public ?string $hBolge = null;

    public ?string $hCalisan = null;

    public ?string $hOlcumTarihi = null;

    public ?string $hLaboratuvar = null;

    public ?string $hRaporNo = null;

    public string $hSure = '8';

    public ?string $hGurultuDb = null;

    public ?string $hGurultuTepe = null;

    public ?string $hGurultuKkd = null;

    public string $hTitresimTip = 'el_kol';

    public ?string $hTitresimMs2 = null;

    public string $hTozKod = 'inert_solunabilir';

    public ?string $hTozDeger = null;

    public ?string $hTozOzelSinir = null;

    public string $hKimyasalKod = 'toluen';

    public string $hKimyasalBirim = 'mg/m³';

    public ?string $hKimyasalDeger = null;

    public ?string $hKimyasalStel = null;

    public ?string $hKimyasalOzelSinir = null;

    public string $hAydinlatmaKod = 'buro_calisma';

    public ?string $hAydinlatmaLux = null;

    public ?string $hAydinlatmaOzelHedef = null;

    public string $hWbgtMod = 'dogrudan';

    public ?string $hWbgtDogrudan = null;

    public ?string $hWbgtYas = null;

    public ?string $hWbgtKure = null;

    public ?string $hWbgtHava = null;

    public string $hWbgtIsYuku = 'orta';

    public bool $hWbgtAlismis = true;

    public ?string $hPmvDeger = null;

    // Excel'den 3 sütun toplu yapıştır
    public string $topluKategori = 'aydinlatma';

    public string $topluMetin = '';

    public function mount(): void
    {
        if ($firmaId = $this->firmaId ?: (request()->integer('firma') ?: \App\Support\KomutaFirma::baslangic($this->firmalar))) {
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
    public function olcum(): ?OrtamOlcumuModel
    {
        return $this->firma ? OrtamOlcumuModel::firmaIcin($this->firma) : null;
    }

    #[Computed]
    public function katalog(): array
    {
        return config('isg.ortam_olcum.katalog', []);
    }

    #[Computed]
    public function sonuclar(): array
    {
        return config('isg.ortam_olcum.sonuclar', []);
    }

    #[Computed]
    public function kimyasalSinerji(): array
    {
        return OrtamOlcumHesapMotoru::kimyasalToplamEtkiAnalizi($this->satirlar);
    }

    #[Computed]
    public function kategoriOzeti(): array
    {
        return OrtamOlcumHesapMotoru::kategoriOzeti($this->satirlar);
    }

    #[Computed]
    public function hesapOnizleme(): ?array
    {
        return $this->aktifHesaplamayiCalistir();
    }

    public function updatedFirmaId(): void
    {
        \App\Support\KomutaFirma::sec($this->firmaId);
        unset($this->firma, $this->olcum, $this->kimyasalSinerji, $this->kategoriOzeti);

        $olcum = $this->olcum();
        $this->satirlar = $olcum?->olcumler ?? [];
        $this->genelNot = $olcum?->genel_not;

        // Mevcut satırlardan lab yetki durumu varsa oku, yoksa varsayılan 'evet'
        $bulunanYetki = collect($this->satirlar)->pluck('lab_yetki_durumu')->filter()->first();
        $this->labYetkiDurumu = in_array($bulunanYetki, ['evet', 'bilmiyorum', 'hayir'], true) ? $bulunanYetki : 'evet';
        $this->degerlendirmeGorusu = null;
    }

    public function katalogdanEkle(string $grup, string $ad): void
    {
        $madde = collect(config('isg.ortam_olcum.katalog.'.$grup, []))->firstWhere('ad', $ad);

        $this->satirlar[] = [
            'parametre' => $ad,
            'grup' => $grup,
            'olcum_tipi' => str_contains(mb_strtolower($ad, 'UTF-8'), 'kişisel') ? 'kisisel' : 'ortam',
            'bolge' => null,
            'periyot_ay' => $madde['periyot_ay'] ?? 24,
            'olcum_tarihi' => null,
            'sonraki_olcum_tarihi' => null,
            'laboratuvar' => null,
            'yetki_no' => null,
            'rapor_no' => null,
            'olculen_deger' => null,
            'belirsizlik' => null,
            'calisan_ad' => null,
            'sinir_deger' => $madde['sinir_deger'] ?? null,
            'birim' => $madde['birim'] ?? null,
            'sonuc' => 'bekliyor',
            'not' => null,
            'lab_yetki_durumu' => $this->labYetkiDurumu,
        ];
    }

    public function serbestOlcumEkle(): void
    {
        if (blank($this->yeniParametre)) {
            Notification::make()->title('Ölçüm parametresi gerekli')->danger()->send();

            return;
        }

        $this->satirlar[] = [
            'parametre' => $this->yeniParametre,
            'grup' => $this->yeniGrup ?: 'Diğer',
            'olcum_tipi' => 'ortam',
            'bolge' => null,
            'periyot_ay' => max(1, $this->yeniPeriyot),
            'olcum_tarihi' => null,
            'sonraki_olcum_tarihi' => null,
            'laboratuvar' => null,
            'yetki_no' => null,
            'rapor_no' => null,
            'olculen_deger' => null,
            'belirsizlik' => null,
            'calisan_ad' => null,
            'sinir_deger' => null,
            'birim' => null,
            'sonuc' => 'bekliyor',
            'not' => null,
            'lab_yetki_durumu' => $this->labYetkiDurumu,
        ];

        $this->reset('yeniParametre', 'yeniGrup', 'yeniPeriyot');
        $this->yeniPeriyot = 24;
    }

    /** Hesaplayıcıda üretilen sonucu tek tıkla firmanın ölçüm listesine aktarır. */
    public function hesapSonucunuListeyeEkle(): void
    {
        $hesap = $this->aktifHesaplamayiCalistir();

        if (! $hesap) {
            Notification::make()->title('Önce geçerli bir ölçüm değeri girin')->warning()->send();

            return;
        }

        $katBilgi = OrtamOlcumHesapMotoru::kategoriler()[$this->hesapKategori] ?? null;

        $parametre = match ($this->hesapKategori) {
            'gurultu' => 'Gürültü Maruziyeti (LEX,8h)',
            'titresim' => $this->hTitresimTip === 'tum_vucut' ? 'Tüm Vücut Titreşimi (A(8))' : 'El-Kol Titreşimi (A(8))',
            'toz' => (string) ($hesap['ad'] ?? 'Toz Maruziyeti'),
            'kimyasal' => (string) ($hesap['ad'] ?? 'Kimyasal Maruziyet'),
            'aydinlatma' => (string) ($hesap['ad'] ?? 'Aydınlatma Şiddeti'),
            'wbgt' => 'Sıcak Ortam — WBGT (TS EN ISO 7243)',
            'pmv' => 'Termal Konfor — PMV/PPD (TS EN ISO 7730)',
            default => 'Ortam Ölçümü',
        };

        $this->satirlar[] = [
            'parametre' => $parametre,
            'grup' => $katBilgi['grup'] ?? 'Fiziksel Etkenler',
            'kategori_kod' => $this->hesapKategori,
            'olcum_tipi' => filled($this->hCalisan) ? 'kisisel' : 'ortam',
            'bolge' => $this->hBolge ?: null,
            'calisan_ad' => $this->hCalisan ?: null,
            'periyot_ay' => ! empty($hesap['kanserojen']) ? 12 : 24,
            'olcum_tarihi' => $this->hOlcumTarihi ?: null,
            'sonraki_olcum_tarihi' => null,
            'laboratuvar' => $this->hLaboratuvar ?: null,
            'yetki_no' => null,
            'rapor_no' => $this->hRaporNo ?: null,
            'olculen_deger' => (string) $hesap['deger'],
            'sinir_deger' => isset($hesap['sinir']) && $hesap['sinir'] !== null ? (string) $hesap['sinir'] : '—',
            'birim' => (string) ($hesap['birim'] ?? ''),
            'belirsizlik' => null,
            'sonuc' => (string) ($hesap['sonuc'] ?? 'bekliyor'),
            'not' => (string) ($hesap['aciklama'] ?? ''),
            'lab_yetki_durumu' => $this->labYetkiDurumu,
            'eylem_onlemler' => null,
            'eylem_sorumlu' => null,
            'eylem_termin' => null,
        ];

        $this->kaydet(sessiz: true);

        Notification::make()
            ->title('Hesaplanan ölçüm listeye eklendi')
            ->body($parametre.' ('.$hesap['deger'].' '.$hesap['birim'].') — '.$hesap['etiket'])
            ->success()
            ->send();
    }

    /** Excel / metin yapıştırarak çoklu ölçüm satırı ekler. */
    public function topluListedenEkle(): void
    {
        if (blank($this->topluMetin)) {
            Notification::make()->title('Yapıştırılacak ölçüm satırı bulunamadı')->warning()->send();

            return;
        }

        $yeniSatirlar = OrtamOlcumHesapMotoru::topluMetindenSatirlar($this->topluMetin, $this->topluKategori);

        if ($yeniSatirlar === []) {
            Notification::make()->title('Geçerli satır ayrıştırılamadı')->warning()->send();

            return;
        }

        foreach ($yeniSatirlar as $sat) {
            $sat['lab_yetki_durumu'] = $this->labYetkiDurumu;
            $this->satirlar[] = $sat;
        }

        $this->topluMetin = '';
        $this->kaydet(sessiz: true);

        Notification::make()
            ->title(count($yeniSatirlar).' ölçüm noktası eklendi')
            ->success()
            ->send();
    }

    /** Kategoriye özel önerilen önlem çipini ilgili satırın aksiyon listesine ekler. */
    public function onlemCipiEkle(int $index, string $onlem): void
    {
        if (! isset($this->satirlar[$index])) {
            return;
        }

        $mevcut = trim((string) ($this->satirlar[$index]['eylem_onlemler'] ?? ''));
        if ($mevcut !== '' && str_contains($mevcut, $onlem)) {
            return;
        }

        $this->satirlar[$index]['eylem_onlemler'] = $mevcut === '' ? $onlem : $mevcut."\n".$onlem;
    }

    public function otomatikGorusuDoldur(): void
    {
        $this->degerlendirmeGorusu = OrtamOlcumHesapMotoru::otomatikDegerlendirmeGorusu(
            $this->satirlar,
            $this->labYetkiDurumu,
        );
    }

    private function aktifHesaplamayiCalistir(): ?array
    {
        $sure = OrtamOlcumHesapMotoru::sayiyaCevir($this->hSure) ?? 8.0;

        return match ($this->hesapKategori) {
            'gurultu' => ($db = OrtamOlcumHesapMotoru::sayiyaCevir($this->hGurultuDb)) !== null
                ? OrtamOlcumHesapMotoru::gurultuHesapla(
                    $db,
                    $sure,
                    OrtamOlcumHesapMotoru::sayiyaCevir($this->hGurultuTepe),
                    OrtamOlcumHesapMotoru::sayiyaCevir($this->hGurultuKkd),
                ) : null,

            'titresim' => ($av = OrtamOlcumHesapMotoru::sayiyaCevir($this->hTitresimMs2)) !== null
                ? OrtamOlcumHesapMotoru::titresimHesapla($av, $this->hTitresimTip, $sure)
                : null,

            'toz' => ($td = OrtamOlcumHesapMotoru::sayiyaCevir($this->hTozDeger)) !== null
                ? OrtamOlcumHesapMotoru::tozHesapla(
                    $td,
                    $this->hTozKod,
                    $sure,
                    OrtamOlcumHesapMotoru::sayiyaCevir($this->hTozOzelSinir),
                ) : null,

            'kimyasal' => ($kd = OrtamOlcumHesapMotoru::sayiyaCevir($this->hKimyasalDeger)) !== null
                ? OrtamOlcumHesapMotoru::kimyasalHesapla(
                    $kd,
                    $this->hKimyasalKod,
                    $this->hKimyasalBirim,
                    $sure,
                    OrtamOlcumHesapMotoru::sayiyaCevir($this->hKimyasalStel),
                    OrtamOlcumHesapMotoru::sayiyaCevir($this->hKimyasalOzelSinir),
                ) : null,

            'aydinlatma' => ($lx = OrtamOlcumHesapMotoru::sayiyaCevir($this->hAydinlatmaLux)) !== null
                ? OrtamOlcumHesapMotoru::aydinlatmaHesapla(
                    $lx,
                    $this->hAydinlatmaKod,
                    OrtamOlcumHesapMotoru::sayiyaCevir($this->hAydinlatmaOzelHedef),
                ) : null,

            'wbgt' => $this->wbgtOnizlemeHesapla(),

            'pmv' => ($pmv = OrtamOlcumHesapMotoru::sayiyaCevir($this->hPmvDeger)) !== null
                ? OrtamOlcumHesapMotoru::pmvHesapla($pmv)
                : null,

            default => null,
        };
    }

    private function wbgtOnizlemeHesapla(): ?array
    {
        if ($this->hWbgtMod === 'dogrudan') {
            $d = OrtamOlcumHesapMotoru::sayiyaCevir($this->hWbgtDogrudan);

            return $d !== null
                ? OrtamOlcumHesapMotoru::wbgtHesapla($d, $this->hWbgtIsYuku, $this->hWbgtAlismis)
                : null;
        }

        $yas = OrtamOlcumHesapMotoru::sayiyaCevir($this->hWbgtYas);
        $kure = OrtamOlcumHesapMotoru::sayiyaCevir($this->hWbgtKure);
        $hava = OrtamOlcumHesapMotoru::sayiyaCevir($this->hWbgtHava);

        if ($yas === null || $kure === null) {
            return null;
        }
        if ($this->hWbgtMod === 'gunes' && $hava === null) {
            return null;
        }

        return OrtamOlcumHesapMotoru::wbgtHesapla(
            null,
            $this->hWbgtIsYuku,
            $this->hWbgtAlismis,
            $this->hWbgtMod === 'gunes' ? 'gunes' : 'golge',
            $yas,
            $kure,
            $hava,
        );
    }

    /** Ölçülen / sınır değer değişince sonuç sayısal karşılaştırmadan otomatik güncellenir. */
    public function updatedSatirlar(mixed $deger, string $anahtar): void
    {
        [$i, $alan] = array_pad(explode('.', $anahtar, 2), 2, null);

        if (! in_array($alan, ['olculen_deger', 'sinir_deger'], true) || ! isset($this->satirlar[$i])) {
            return;
        }

        $oto = OrtamOlcumuModel::otomatikSonuc(
            $this->satirlar[$i]['olculen_deger'] ?? null,
            $this->satirlar[$i]['sinir_deger'] ?? null,
            $this->satirlar[$i]['birim'] ?? null,
            $this->satirlar[$i]['parametre'] ?? null,
        );

        if ($oto) {
            $this->satirlar[$i]['sonuc'] = $oto;
        }
    }

    /**
     * Periyodik yeni ölçüm: mevcut sonuç satırın geçmişine taşınır, ölçüm
     * alanları boşaltılır (parametre, nokta, sınır, birim, laboratuvar kalır).
     */
    public function yeniOlcum(int $index): void
    {
        $s = $this->satirlar[$index] ?? null;

        if (! $s || blank($s['olcum_tarihi'] ?? null)) {
            Notification::make()->title('Bu satırda henüz ölçüm yok — tarih ve değeri doğrudan girin')->warning()->send();

            return;
        }

        $s['gecmis'] = [
            ...($s['gecmis'] ?? []),
            collect($s)->only(['olcum_tarihi', 'laboratuvar', 'rapor_no', 'rapor_dosyasi', 'rapor_dosya_adi', 'olculen_deger', 'belirsizlik', 'sinir_deger', 'birim', 'sonuc'])->all(),
        ];
        $s['olcum_tarihi'] = null;
        $s['sonraki_olcum_tarihi'] = null;
        $s['rapor_no'] = null;
        $s['rapor_dosyasi'] = null;
        $s['rapor_dosya_adi'] = null;
        $s['olculen_deger'] = null;
        $s['belirsizlik'] = null;
        $s['sonuc'] = 'bekliyor';

        $this->satirlar[$index] = $s;

        Notification::make()
            ->title('Önceki ölçüm geçmişe alındı')
            ->body('Yeni ölçüm tarihini ve değerini girip Kaydet\'e basın.')
            ->success()
            ->send();
    }

    /** Akredite laboratuvar ölçüm raporu PDF dosyasını gizli (local) diske yükler. */
    public function labRaporuYukleAction(): Action
    {
        return Action::make('labRaporuYukle')
            ->modalHeading('Akredite Laboratuvar Ölçüm Raporu (PDF) Yükle')
            ->modalDescription('TÜRKAK / İSGÜM akredite laboratuvar ölçüm raporu gizli (private) dizinde saklanır.')
            ->modalSubmitActionLabel('Raporu Kaydet')
            ->schema([
                FileUpload::make('rapor_dosyasi')
                    ->label('Ölçüm Raporu (PDF, maks. 15 MB)')
                    ->disk('local')
                    ->directory(fn () => 'ortam-olcum-rapor/'.($this->firma?->id ?? 0))
                    ->visibility('private')
                    ->acceptedFileTypes(['application/pdf'])
                    ->maxSize(15360)
                    ->storeFileNamesIn('rapor_dosya_adi')
                    ->required(),
            ])
            ->action(function (array $data, array $arguments): void {
                $index = (int) ($arguments['index'] ?? -1);
                if (! $this->firma || ! isset($this->satirlar[$index])) {
                    return;
                }

                $eski = $this->satirlar[$index]['rapor_dosyasi'] ?? null;
                $yeni = (string) ($data['rapor_dosyasi'] ?? '');
                if ($yeni === '' || ! str_starts_with($yeni, 'ortam-olcum-rapor/'.$this->firma->id.'/')) {
                    Notification::make()->title('Geçersiz dosya yolu')->danger()->send();

                    return;
                }

                $this->satirlar[$index]['rapor_dosyasi'] = $yeni;
                $this->satirlar[$index]['rapor_dosya_adi'] = (string) ($data['rapor_dosya_adi'] ?? basename($yeni));
                $this->kaydet(sessiz: true);

                if (filled($eski) && $eski !== $yeni && str_starts_with((string) $eski, 'ortam-olcum-rapor/'.$this->firma->id.'/')) {
                    Storage::disk('local')->delete((string) $eski);
                }

                Notification::make()
                    ->title('Laboratuvar ölçüm raporu yüklendi')
                    ->body($this->satirlar[$index]['parametre'].' için PDF rapor kaydedildi.')
                    ->success()
                    ->send();
            });
    }

    /** Yetkili firma için gizli (local) diskteki laboratuvar PDF raporunu indirir. */
    public function labRaporuIndir(int $index): ?StreamedResponse
    {
        if (! $this->firma || ! isset($this->satirlar[$index])) {
            return null;
        }

        $yol = (string) ($this->satirlar[$index]['rapor_dosyasi'] ?? '');
        abort_unless($yol !== '' && str_starts_with($yol, 'ortam-olcum-rapor/'.$this->firma->id.'/'), 403);

        if (! Storage::disk('local')->exists($yol)) {
            Notification::make()->title('Rapor dosyası bulunamadı')->danger()->send();

            return null;
        }

        $ad = Str::slug((string) ($this->satirlar[$index]['parametre'] ?? 'ortam-olcum-raporu')).'.pdf';

        return Storage::disk('local')->download($yol, $ad);
    }

    public function olcumSil(int $index): void
    {
        $eski = $this->satirlar[$index]['rapor_dosyasi'] ?? null;
        if (filled($eski) && $this->firma && str_starts_with((string) $eski, 'ortam-olcum-rapor/'.$this->firma->id.'/')) {
            Storage::disk('local')->delete((string) $eski);
        }

        unset($this->satirlar[$index]);
        $this->satirlar = array_values($this->satirlar);
        $this->kaydet(sessiz: true);
    }

    public function kaydet(bool $sessiz = false): void
    {
        $olcum = $this->olcum();

        if (! $olcum) {
            Notification::make()->title('Önce bir firma seçin')->danger()->send();

            return;
        }

        // Ölçüm tarihi temizlendiyse sıfırla; tarih/periyot doluysa sonraki ölçüm tarihini güncelle.
        $satirlar = array_map(function (array $s): array {
            if (empty($s['olcum_tarihi'])) {
                $s['sonraki_olcum_tarihi'] = null;
            } elseif (! empty($s['periyot_ay']) && (int) $s['periyot_ay'] > 0) {
                $s['sonraki_olcum_tarihi'] = \Illuminate\Support\Carbon::parse($s['olcum_tarihi'])
                    ->addMonthsNoOverflow((int) $s['periyot_ay'])
                    ->toDateString();
            }
            $s['lab_yetki_durumu'] = $this->labYetkiDurumu;

            return $s;
        }, $this->satirlar);

        $olcum->update(['olcumler' => $satirlar, 'genel_not' => $this->genelNot]);

        $this->satirlar = $olcum->fresh()->olcumler ?? [];
        unset($this->kimyasalSinerji, $this->kategoriOzeti);

        if (! $sessiz) {
            Notification::make()->title('Ortam ölçümleri listesi kaydedildi')->success()->send();
        }
    }

    /**
     * Sınır değer aşımı bulunan ölçüm satırlarını tek tıkla DÖF Oluştur sayfasına aktarır.
     * $index verilirse yalnızca ilgili satır, null ise tüm aşım satırları aktarılır.
     */
    public function asimlariDofaAktar(?int $index = null): void
    {
        if (! $this->firma) {
            Notification::make()->title('Önce bir firma seçin')->danger()->send();

            return;
        }

        $this->kaydet(sessiz: true);

        $hedef = $this->asimSatirlari($index);

        if ($hedef === []) {
            Notification::make()->title('Aktarılacak sınır değer aşımı bulunamadı')->warning()->send();

            return;
        }

        $maddeler = array_map(function (array $s): array {
            $hazir = $this->asimMaddesiHazirla($s);

            return [
                'tespit' => $hazir['tespit'],
                'oncelik' => 'yuksek',
                'oneri' => $hazir['oneri'],
                'sorumlu' => filled($s['eylem_sorumlu'] ?? null) ? $s['eylem_sorumlu'] : null,
                'termin' => filled($s['eylem_termin'] ?? null) ? $s['eylem_termin'] : now()->addDays(15)->toDateString(),
                'durum' => 'acik',
            ];
        }, $hedef);

        session([
            'dof_aktarim' => [
                'firma_id' => $this->firmaId,
                'kaynak' => 'Ortam Ölçümleri',
                'maddeler' => $maddeler,
            ],
        ]);

        $this->redirect(DofOlustur::getUrl());
    }

    /**
     * Sınır değer aşımı bulunan ölçüm satırlarını firmanın Onaylı Defterine
     * (Tespit ve Öneri Defteri) mevzuat dayanağı ile birlikte işler.
     */
    public function asimlariDeftereAktar(?int $index = null): void
    {
        if (! $this->firma) {
            Notification::make()->title('Önce bir firma seçin')->danger()->send();

            return;
        }

        $this->kaydet(sessiz: true);

        $hedef = $this->asimSatirlari($index);

        if ($hedef === []) {
            Notification::make()->title('Deftere işlenecek sınır değer aşımı bulunamadı')->warning()->send();

            return;
        }

        $defter = TespitOneriDefteriModel::firmaIcin($this->firma);
        $mevcut = $defter->maddeler ?? [];

        foreach ($hedef as $s) {
            $hazir = $this->asimMaddesiHazirla($s);
            $mevcut[] = [
                'tespit' => $hazir['tespit'],
                'oneri' => $hazir['oneri'],
                'dayanak' => $hazir['dayanak'],
                'oncelik' => 'yuksek',
                'foto_yolu' => null,
            ];
        }

        $defter->update(['maddeler' => $mevcut]);

        Notification::make()
            ->title(count($hedef).' sınır değer aşımı Onaylı Deftere işlendi')
            ->success()
            ->send();

        $this->redirect(TespitOneriDefteri::getUrl(['firma' => $this->firmaId]));
    }

    /** @return array<int, array<string, mixed>> */
    private function asimSatirlari(?int $index): array
    {
        if ($index !== null) {
            return isset($this->satirlar[$index]) ? [$this->satirlar[$index]] : [];
        }

        return array_values(array_filter(
            $this->satirlar,
            fn (array $s): bool => ($s['sonuc'] ?? '') === 'asim',
        ));
    }

    /** @return array{tespit: string, oneri: string, dayanak: string} */
    private function asimMaddesiHazirla(array $s): array
    {
        $parametre = trim((string) ($s['parametre'] ?? 'Ortam Ölçümü'));
        $bolge = trim((string) ($s['bolge'] ?? ''));
        $birim = trim((string) ($s['birim'] ?? ''));
        $olculen = trim((string) ($s['olculen_deger'] ?? ''));
        $sinir = trim((string) ($s['sinir_deger'] ?? ''));
        // Eski satırlarda gürültü sınırı 85 (eylem değeri) kayıtlı olabilir; belgeye yasal sınır yazılır.
        if (OrtamOlcumuModel::gurultuMu($birim, $parametre) && is_numeric($s87 = str_replace(',', '.', $sinir)) && (float) $s87 < OrtamOlcumuModel::GURULTU_SINIR_DB) {
            $sinir = (string) (int) OrtamOlcumuModel::GURULTU_SINIR_DB;
        }
        $raporNo = trim((string) ($s['rapor_no'] ?? ''));
        $tarih = filled($s['olcum_tarihi'] ?? null)
            ? \Illuminate\Support\Carbon::parse($s['olcum_tarihi'])->format('d.m.Y')
            : '';

        $detay = [];
        if ($olculen !== '') {
            $detay[] = 'ölçülen: '.trim($olculen.' '.$birim);
        }
        if ($sinir !== '') {
            $detay[] = 'sınır değer: '.trim($sinir.' '.$birim);
        }
        if ($tarih !== '') {
            $detay[] = 'tarih: '.$tarih;
        }
        if ($raporNo !== '') {
            $detay[] = 'rapor: '.$raporNo;
        }

        $tespit = 'Ortam ölçümü sınır değer aşımı — '.$parametre
            .($bolge !== '' ? ' ('.$bolge.')' : '')
            .($detay !== [] ? ': '.implode(', ', $detay).'.' : '.');

        $ozelOneri = trim((string) ($s['eylem_onlemler'] ?? ''));
        $oneri = $ozelOneri !== ''
            ? str_replace("\n", '; ', $ozelOneri).' — Önlem sonrası akredite laboratuvar ile kontrol ölçümü tekrarlanmalıdır.'
            : 'Aşımın kaynağı incelenerek mühendislik ve toplu koruma önlemleri (havalandırma, yalıtım, bakım, kaynak kontrolü) uygulanmalı; önlem tamamlanıncaya kadar maruz kalan çalışanlara uygun KKD kullandırılmalı ve akredite laboratuvar ile kontrol ölçümü tekrarlanmalıdır.';

        return [
            'tespit' => $tespit,
            'oneri' => $oneri,
            'dayanak' => '6331 sayılı Kanun m.10 · İş Hijyeni Ölçüm, Test ve Analizleri Hakkında Yönetmelik',
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('kaydet')
                ->label('Kaydet')
                ->icon('heroicon-o-check')
                ->visible(fn () => $this->firma !== null)
                ->action(fn () => $this->kaydet()),

            Action::make('asimDof')
                ->label("Aşımları DÖF'e Aktar")
                ->icon('heroicon-o-arrow-right-circle')
                ->color('danger')
                ->visible(fn () => $this->firma !== null && collect($this->satirlar)->contains(fn (array $s) => ($s['sonuc'] ?? '') === 'asim'))
                ->action(fn () => $this->asimlariDofaAktar()),

            Action::make('pdf')
                ->label('PDF Rapor')
                ->icon('heroicon-o-document-arrow-down')
                ->color('gray')
                ->visible(fn () => filled($this->olcum()?->olcumler))
                ->action(function () {
                    $this->kaydet(sessiz: true);

                    return OrtamOlcumuUretici::pdf($this->olcum(), $this->degerlendirmeGorusu, $this->labYetkiDurumu);
                }),

            Action::make('word')
                ->label('Word (.docx)')
                ->icon('heroicon-o-document-text')
                ->color('gray')
                ->visible(fn () => filled($this->olcum()?->olcumler))
                ->action(function () {
                    $this->kaydet(sessiz: true);

                    return OrtamOlcumuUretici::word($this->olcum(), $this->degerlendirmeGorusu, $this->labYetkiDurumu);
                }),

            Action::make('excel')
                ->label('Excel')
                ->icon('heroicon-o-table-cells')
                ->color('gray')
                ->visible(fn () => filled($this->olcum()?->olcumler))
                ->action(function () {
                    $this->kaydet(sessiz: true);

                    return OrtamOlcumuUretici::excel($this->olcum());
                }),
        ];
    }
}
