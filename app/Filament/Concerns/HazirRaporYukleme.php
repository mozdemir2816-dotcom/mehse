<?php

namespace App\Filament\Concerns;

use App\Models\ArsivDosya;
use App\Models\Firma;
use App\Support\ArsivKurali;
use App\Filament\Pages\DofOlustur;
use App\Filament\Support\DosyaKabul;
use App\Support\ArsivYukleyici;
use App\Support\DofTabloOkuyucu;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;

/**
 * Dışarıda hazırlanmış (Excel / Word / PDF) raporu, sayfanın madde/AI
 * akışına girmeden olduğu gibi firmanın Arşiv'ine kaydeder — DÖF Oluştur ve
 * Saha Gözlem Raporu sayfaları. Kayıt Arşiv'de de görünür ve kategorinin
 * takip kuralına (ör. saha gözlem 3 ayda bir) sayılır.
 * Görünüm: filament.components.hazir-raporlar.
 *
 * Kullanan sayfa $firmaId ve firma() computed'ını sağlar.
 */
trait HazirRaporYukleme
{
    /** @return array<int, string> */
    protected static function hazirRaporUzantilari(): array
    {
        return ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'jpg', 'jpeg', 'png', 'webp'];
    }

    /** Arşiv kategori anahtarı (config/arsiv.php). */
    abstract protected function hazirRaporKategorisi(): string;

    protected function hazirRaporYukleAction(): Action
    {
        $ad = ArsivKurali::kategori($this->hazirRaporKategorisi())['ad'];

        return Action::make('hazirRaporYukle')
            ->label('Hazır Rapor Yükle (Excel/Word)')
            ->icon('heroicon-o-arrow-up-tray')
            ->color('gray')
            ->visible(fn () => $this->firma !== null)
            ->modalHeading('Hazır Rapor Yükle')
            ->modalDescription('Kendi hazırladığınız Excel, Word veya PDF raporunu olduğu gibi bu firmanın arşivine ("'.$ad.'") kaydedin.')
            ->modalSubmitActionLabel('Kaydet')
            ->stickyModalFooter()
            ->schema([
                // MIME yerine uzantıyla sınırlanır — gerekçe DosyaKabul'de.
                DosyaKabul::uygula(FileUpload::make('dosyalar')->storeFileNamesIn('dosya_adlari')
                    ->label('Dosya')
                    ->multiple()
                    ->disk('public')->directory('arsiv/gecici'), static::hazirRaporUzantilari())
                    ->maxSize(20480)
                    ->maxFiles(25)
                    ->helperText('Birden fazla dosya seçerseniz tek ZIP olarak (yalnız fotoğraflarsa tek PDF) saklanır. Gemini\'nin DÖF / saha tablosunu yüklüyorsanız fotoğrafları da (1.jpg, 2.jpg…) birlikte seçin: Fotoğraf No\'ya göre maddelere yerleşir.')
                    ->required(),
                DatePicker::make('tarih')->label('Rapor tarihi')->default(now())->required(),
                Textarea::make('aciklama')->label('Not (opsiyonel)')->rows(1),
            ])
            ->action(fn (array $data) => $this->hazirRaporKaydet($data));
    }

    public function hazirRaporKaydet(array $data): void
    {
        $firma = $this->firma;

        if (! $firma) {
            Notification::make()->title('Önce firma seçin')->danger()->send();

            return;
        }

        // DÖF tablosu formatındaki Word/Excel (ör. yapay zekaya hazırlatılan rapor)
        // olduğu gibi arşivlenmez; maddeler sisteme aktarılır ve çıktı sistemin
        // standart DÖF raporu olur (kullanıcı 08.10.2026: "yüklediğim gibi iniyor").
        // 13.12.2026: tabloyla birlikte seçilen fotoğraflar (Gemini'ye eklenenler) da
        // Fotoğraf No'ya göre maddelere bağlanır; önceden birden çok dosya seçilince
        // tablo okunmadan hepsi arşive ZIP olarak kaydediliyordu.
        if ($parca = $this->hazirRaporTabloParcalari($data)) {
            if ($this->hazirRaporOzelTablo($parca)) {
                return;
            }

            if ($tablo = $this->hazirRaporDofTablosu($parca)) {
                $this->dofTablosunuAktar($tablo);

                return;
            }
        }

        $kategori = ArsivKurali::kategori($this->hazirRaporKategorisi());
        $baslik = $kategori['ad'].' — '.Carbon::parse($data['tarih'])->format('d.m.Y');
        $dosya = ArsivYukleyici::birlestir((array) ($data['dosyalar'] ?? []), $firma, $baslik, (array) ($data['dosya_adlari'] ?? []));

        if (! $dosya) {
            Notification::make()->title('Dosya yüklenemedi')->danger()->send();

            return;
        }

        ArsivDosya::create($dosya + [
            'firma_id' => $firma->id,
            'kategori' => $kategori['anahtar'],
            'baslik' => $baslik,
            'aciklama' => $data['aciklama'] ?? null,
            'yil' => (int) Carbon::parse($data['tarih'])->format('Y'),
            'baslangic_tarihi' => $data['tarih'],
            'aktif' => true,
            'asama' => ArsivDosya::DOSYADA,
            'kaynak' => 'yukleme',
        ]);

        unset($this->hazirRaporlar);
        Notification::make()->title('Rapor arşive kaydedildi')->body($dosya['dosya_adi'])->success()->send();
    }

    /**
     * Yüklenenler tek bir tablo (Word/Excel) ve isteğe bağlı fotoğraflardan oluşuyorsa
     * parçalarını döner; aksi halde null (normal arşivleme).
     *
     * @return array{tablo: string, uzanti: string, fotolar: array<int, string>, adlar: array<string, string>}|null
     */
    protected function hazirRaporTabloParcalari(array $data): ?array
    {
        $yollar = array_values(array_filter((array) ($data['dosyalar'] ?? []), 'is_string'));
        $adlar = (array) ($data['dosya_adlari'] ?? []);
        $uzanti = fn (string $y) => strtolower(pathinfo((string) ($adlar[$y] ?? $y), PATHINFO_EXTENSION));

        $tablolar = array_values(array_filter($yollar, fn ($y) => in_array($uzanti($y), ['docx', 'xlsx', 'xls', 'csv'], true)));
        $fotolar = array_values(array_filter($yollar, fn ($y) => in_array($uzanti($y), ['jpg', 'jpeg', 'png', 'webp'], true)));

        if (count($tablolar) !== 1 || count($tablolar) + count($fotolar) !== count($yollar)
            || ! Storage::disk('public')->exists($tablolar[0])) {
            return null;
        }

        return ['tablo' => $tablolar[0], 'uzanti' => $uzanti($tablolar[0]), 'fotolar' => $fotolar, 'adlar' => $adlar];
    }

    /** Sayfaya özgü tablo biçimi (ör. saha gözlem tablosu) işlendiyse true. */
    protected function hazirRaporOzelTablo(array $parca): bool
    {
        return false;
    }

    /**
     * Fotoğrafları hedef klasöre taşır; özgün adlar yeni yollara göre döner.
     *
     * @return array{0: array<int, string>, 1: array<string, string>}
     */
    protected function hazirRaporFotolariniTasi(array $parca, string $klasor): array
    {
        $yollar = [];
        $adlar = [];

        foreach ($parca['fotolar'] as $eski) {
            $yeni = $klasor.'/'.basename($eski);
            if (Storage::disk('public')->exists($eski) && Storage::disk('public')->move($eski, $yeni)) {
                $yollar[] = $yeni;
                $adlar[$yeni] = (string) ($parca['adlar'][$eski] ?? basename($eski));
            }
        }

        return [$yollar, $adlar];
    }

    /**
     * Tablo DÖF biçimindeyse (Tespit / Öneri sütunlu) okunmuş sonucu döner, fotoğraflar
     * Fotoğraf No'ya göre bağlanmış olarak; aksi halde null (normal arşivleme).
     *
     * @return array{bilgi: array<string, string>, maddeler: array<int, array<string, mixed>>}|null
     */
    protected function hazirRaporDofTablosu(array $parca): ?array
    {
        try {
            $sonuc = DofTabloOkuyucu::oku(Storage::disk('public')->path($parca['tablo']), $parca['uzanti']);
        } catch (\Throwable $e) {
            report($e);

            return null;
        }

        if (! $sonuc['maddeler']) {
            return null;
        }

        Storage::disk('public')->delete($parca['tablo']);
        [$fotolar, $adlar] = $this->hazirRaporFotolariniTasi($parca, 'dof-foto');
        $sonuc = DofTabloOkuyucu::fotograflariBagla($sonuc, $fotolar, $adlar, $this->dofIlkMaddeNo());

        if ($uyari = \App\Support\SahaBulguExcelOkuyucu::fotoUyarisi($sonuc['fotosuz'], count($fotolar))) {
            Notification::make()->title('Bazı maddeler fotoğrafsız eklendi')->body($uyari)->warning()->persistent()->send();
        }

        return $sonuc;
    }

    /** Aktarılan ilk maddenin rapordaki numarası (çember numarası); DÖF Oluştur kendi listesine göre ezer. */
    protected function dofIlkMaddeNo(): int
    {
        return 1;
    }

    /**
     * Varsayılan: DÖF Oluştur'a yönlendirip maddeleri orada açar. DÖF Oluştur
     * sayfası bunu ezer ve doğrudan kendi listesine ekler.
     *
     * @param  array{bilgi: array<string, string>, maddeler: array<int, array<string, mixed>>}  $tablo
     */
    protected function dofTablosunuAktar(array $tablo)
    {
        session()->put('dof_aktarim', ['firma_id' => $this->firma->id, 'tablo' => $tablo]);

        return $this->redirect(DofOlustur::getUrl());
    }

    /** Bu firmanın, sayfanın kategorisindeki arşiv dosyaları (yeniden eskiye). */
    #[Computed]
    public function hazirRaporlar(): Collection
    {
        return $this->firma
            ? ArsivDosya::query()
                ->saglikSuzgeci(\Filament\Facades\Filament::auth()->user())
                ->where('firma_id', $this->firma->id)
                ->where('kategori', $this->hazirRaporKategorisi())
                ->whereNotNull('dosya_yolu')
                ->latest('baslangic_tarihi')->latest('id')
                ->get()
            : collect();
    }

    public function hazirRaporIndir(int $id)
    {
        $d = $this->hazirRaporlar->firstWhere('id', $id);

        if (! $d || ! Storage::disk('public')->exists($d->dosya_yolu)) {
            Notification::make()->title('Dosya bulunamadı')->danger()->send();

            return null;
        }

        return Storage::disk('public')->download($d->dosya_yolu, $d->dosya_adi);
    }

    public function hazirRaporSil(int $id): void
    {
        $d = $this->hazirRaporlar->firstWhere('id', $id);

        if (! $d) {
            return;
        }

        Storage::disk('public')->delete($d->dosya_yolu);
        $d->delete();
        unset($this->hazirRaporlar);
        Notification::make()->title('Rapor silindi')->success()->send();
    }
}
