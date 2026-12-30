<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\SinirliErisim;
use App\Models\Firma;
use App\Models\JsaSablonu;
use App\Models\TehlikeKategorisi;
use App\Support\JsaExcelOkuyucu;
use App\Support\JsaRamsMotoru;
use App\Support\JsaUretici;
use App\Support\JsaWordUretici;
use App\Support\KomutaFirma;
use App\Support\YuksekRiskliIsler;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Throwable;
use UnitEnum;

/**
 * JSA — İşe Özgü Risk Değerlendirmesi kütüphanesi. Kullanıcı "İş Güvenliği
 * Analizi (JSA)" formatındaki Excel'lerini (bkz. örnek DUVAR ÖRME) yükleyip
 * biriktirir; ilerde bir firmaya lazım olduğunda buradan seçip PDF/Word alır.
 * Şablon bölünmez — her kayıt başlık + tüm iş adımları + notlar + imza bloğu.
 */
class JsaDegerlendirmesi extends Page
{
    use SinirliErisim;

    protected string $view = 'filament.pages.jsa-degerlendirmesi';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static string|UnitEnum|null $navigationGroup = 'Risk & Tehlike Yönetimi';

    /** Menüde gizli — Risk & Tehlike Yönetimi sekme şeridinden açılır (App\Support\SayfaAileleri). */
    protected static bool $shouldRegisterNavigation = false;

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'jsa';

    protected static ?string $title = 'JSA — İşe Özgü Risk Değerlendirmesi';

    protected static ?string $navigationLabel = 'JSA (İşe Özgü Risk)';

    /** Çıktı alınırken künyeye eklenecek firma (opsiyonel). */
    #[Url(as: 'firma')]
    public ?int $firmaId = null;

    public string $arama = '';

    /** @var array<int, string> toplu çıktı için işaretlenen JSA id'leri */
    public array $secili = [];

    // Web İçi RAMS (İş Yapım Metodu + JSA) Editörü
    public bool $editorAcik = false;

    public ?int $duzenlenenSablonId = null;

    public string $editorSekme = 'is'; // is | adimlar | donanim | belge

    public string $belgeTuru = 'ikisi'; // ikisi | metot | jsa

    /** @var array<string, mixed> */
    public array $form = [];

    public function mount(): void
    {
        if (! $this->firmaId && ($firmaId = KomutaFirma::baslangic($this->firmalar))) {
            $this->firmaId = $firmaId;
        }
    }

    public function updatedFirmaId(): void
    {
        KomutaFirma::sec($this->firmaId);
        unset($this->firma, $this->yuksekRiskliIsler, $this->onerilenSablonIdleri, $this->firmaCalisanlari);
    }

    /*
    |--------------------------------------------------------------------------
    | Hesaplanan veriler
    |--------------------------------------------------------------------------
    */

    #[Computed]
    public function firmalar(): array
    {
        return Firma::query()
            ->calismaPortfoyu()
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

    /**
     * Seçili firmanın risk değerlendirmesindeki izin gerektiren işler (sıcak iş, kapalı alan, yüksekte çalışma…) —
     * her biri tek tıkla iş izni formu / talimat kartına dönüşür.
     *
     * @return array<int, array{tur: string, ad: string, adet: int, en_yuksek: float, ornek: string}>
     */
    #[Computed]
    public function yuksekRiskliIsler(): array
    {
        return $this->firma ? YuksekRiskliIsler::firma($this->firma) : [];
    }

    /**
     * Seçili firmanın risk değerlendirmesindeki yüksek riskli işlerle (yüksekte çalışma, sıcak iş,
     * elektrik, kapalı alan, kaldırma, kazı vb.) eşleşen JSA şablon kimlikleri — listede öne çıkar.
     *
     * @return array<int, int>
     */
    #[Computed]
    public function onerilenSablonIdleri(): array
    {
        if (! $this->firma || $this->yuksekRiskliIsler === []) {
            return [];
        }

        $anahtarKelimeler = [
            'yukseklik' => ['yüksek', 'yuksek', 'iskele', 'çatı', 'cati', 'platform', 'sepet'],
            'sicak_is' => ['kaynak', 'sıcak', 'sicak', 'kesme', 'taşlama', 'taslama', 'oksijen'],
            'elektrik' => ['elektrik', 'pano', 'enerji', 'loto', 'trafo', 'kablo'],
            'kapali_alan' => ['kapalı', 'kapali', 'kuyu', 'tank', 'silo', 'menhol'],
            'kaldirma' => ['vinç', 'vinc', 'kaldırma', 'kaldirma', 'forklift', 'sapan'],
            'kazi' => ['kazı', 'kazi', 'hafriyat', 'hendek', 'iksa'],
            'kimyasal' => ['kimyasal', 'boya', 'solvent', 'asit', 'gaz'],
        ];

        $kelimeler = collect($this->yuksekRiskliIsler)
            ->flatMap(fn (array $is) => $anahtarKelimeler[$is['tur']] ?? [mb_strtolower((string) $is['ad'], 'UTF-8')])
            ->unique()
            ->values()
            ->all();

        if ($kelimeler === []) {
            return [];
        }

        return JsaSablonu::query()
            ->sahip((int) Filament::auth()->id())
            ->get(['id', 'baslik', 'kapsam'])
            ->filter(function (JsaSablonu $s) use ($kelimeler): bool {
                $metin = mb_strtolower($s->baslik.' '.($s->kapsam ?? ''), 'UTF-8');

                return collect($kelimeler)->contains(fn (string $k) => str_contains($metin, $k));
            })
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    /** @return Collection<int, JsaSablonu> */
    #[Computed]
    public function sablonlar(): Collection
    {
        $onerilen = $this->onerilenSablonIdleri;

        return JsaSablonu::query()
            ->sahip((int) Filament::auth()->id())
            ->with('firmalar:id,unvan')
            ->when($this->arama !== '', fn ($q) => $q->where('baslik', 'like', '%'.$this->arama.'%'))
            ->latest()
            ->get()
            ->sortByDesc(fn (JsaSablonu $s) => in_array((int) $s->id, $onerilen, true) ? 1 : 0)
            ->values();
    }

    /** 10 hazır sektörel RAMS / JSA şablonu. */
    #[Computed]
    public function hazirSablonlar(): array
    {
        return JsaRamsMotoru::hazirSablonlar();
    }

    /** Seçili KKD'lere göre canlı çalışan SVG silüeti. */
    #[Computed]
    public function kkdCalisanSvg(): string
    {
        return JsaRamsMotoru::kkdCalisanSvg((array) ($this->form['kkd'] ?? []));
    }

    /** Seçili firmanın çalışan listesi ("Okudum, Anladım" tebliğ tablosu için). */
    #[Computed]
    public function firmaCalisanlari(): Collection
    {
        return $this->firma?->calisanlar()->orderBy('ad_soyad')->get(['id', 'ad_soyad', 'gorev']) ?? collect();
    }

    /** Editördeki kalıntı riski yüksek (≥15) kalan adım sayısı. */
    #[Computed]
    public function editorYuksekKalintiSayisi(): int
    {
        return collect($this->form['adimlar'] ?? [])->filter(function (array $a): bool {
            $k = JsaRamsMotoru::riskHesapla((int) ($a['kal_o'] ?? 0) ?: null, (int) ($a['kal_s'] ?? 0) ?: null);

            return $k['baslanamaz'];
        })->count();
    }

    /*
    |--------------------------------------------------------------------------
    | Web İçi RAMS (İş Yapım Metodu + JSA) Editörü
    |--------------------------------------------------------------------------
    */

    public function yeniRamsBaslat(): void
    {
        $this->duzenlenenSablonId = null;
        $this->editorSekme = 'is';
        $this->editorAcik = true;
        $this->form = [
            'baslik' => '',
            'dokuman_ref' => 'RAMS-'.now()->format('Y').'-01',
            'revizyon' => '00',
            'belge_tarihi' => now()->format('d.m.Y'),
            'kapsam' => '',
            'yer' => '',
            'sorumlu' => $this->firma?->isveren_vekili ?: ($this->firma?->isveren_ad ?: ''),
            'ekip_sayisi' => '2',
            'belge_turu' => $this->belgeTuru,
            'kkd' => ['baret', 'eldiven', 'is_ayakkabisi'],
            'izinler' => [],
            'ekipman' => '',
            'acil_durum' => 'Acil durumda çalışma derhâl durdurulur, enerji kesilir, 112 ve işyeri acil durum ekibine haber verilir.',
            'ekip_uyeleri_metin' => '',
            'notlar_metin' => '',
            'adimlar' => [
                [
                    'is_adimi' => 'İş öncesi alan kontrolü ve izin onayı',
                    'nasil_yapilir' => '',
                    'tehlikeler' => '',
                    'sonuclar' => '',
                    'bas_o' => 3,
                    'bas_s' => 4,
                    'kontrol_tedbirleri' => '',
                    'kal_o' => 1,
                    'kal_s' => 4,
                    'sorumlu' => 'Saha Sorumlusu',
                ],
            ],
        ];
    }

    public function hazirSablonYukle(string $anahtar, bool $direktKaydet = false): void
    {
        $s = JsaRamsMotoru::hazirSablonlar()[$anahtar] ?? null;
        if (! $s) {
            return;
        }

        $this->duzenlenenSablonId = null;
        $this->editorSekme = 'is';
        $this->editorAcik = ! $direktKaydet;
        $this->form = [
            'baslik' => $s['baslik'],
            'dokuman_ref' => $s['kod'],
            'revizyon' => '00',
            'belge_tarihi' => now()->format('d.m.Y'),
            'kapsam' => $s['kapsam'],
            'yer' => $s['yer'],
            'sorumlu' => $this->firma?->isveren_vekili ?: ($this->firma?->isveren_ad ?: 'Saha Sorumlusu'),
            'ekip_sayisi' => $s['ekip_sayisi'],
            'belge_turu' => 'ikisi',
            'kkd' => $s['kkd'],
            'izinler' => $s['izinler'],
            'ekipman' => $s['ekipman'],
            'acil_durum' => $s['acil_durum'],
            'ekip_uyeleri_metin' => '',
            'notlar_metin' => 'Bu İş Yapım Metodu ve JSA işe başlamadan önce tüm ekibe tebliğ edilmelidir.',
            'adimlar' => $s['adimlar'],
        ];

        if ($direktKaydet) {
            $this->ramsKaydet();
        } else {
            Notification::make()
                ->title("Hazır şablon editöre yüklendi: {$s['baslik']}")
                ->body('Adımları, 5×5 risk puanlarını ve KKD seçimini özelleştirip kaydedebilirsiniz.')
                ->success()
                ->send();
        }
    }

    public function sablonDuzenle(int $id): void
    {
        $sablon = JsaSablonu::sahip((int) Filament::auth()->id())->find($id);
        if (! $sablon) {
            return;
        }

        $rams = $sablon->ramsMeta();
        $adimlar = collect($sablon->adimlar ?? [])->map(function (array $a): array {
            $varsayilanO = match (JsaSablonu::riskRengi($a['baslangic_risk'] ?? null)) {
                'kritik', 'yuksek' => 4, 'orta' => 3, 'dusuk' => 1, default => 3,
            };
            $varsayilanKO = match (JsaSablonu::riskRengi($a['kalinti_risk'] ?? null)) {
                'kritik', 'yuksek' => 4, 'orta' => 2, 'dusuk' => 1, default => 1,
            };

            return [
                'is_adimi' => (string) ($a['is_adimi'] ?? ''),
                'nasil_yapilir' => (string) ($a['nasil_yapilir'] ?? ''),
                'tehlikeler' => (string) ($a['tehlikeler'] ?? ''),
                'sonuclar' => (string) ($a['sonuclar'] ?? ''),
                'bas_o' => (int) ($a['bas_o'] ?? $varsayilanO),
                'bas_s' => (int) ($a['bas_s'] ?? 4),
                'kontrol_tedbirleri' => (string) ($a['kontrol_tedbirleri'] ?? ''),
                'kal_o' => (int) ($a['kal_o'] ?? $varsayilanKO),
                'kal_s' => (int) ($a['kal_s'] ?? 4),
                'sorumlu' => (string) ($a['sorumlu'] ?? ''),
            ];
        })->values()->all();

        if ($adimlar === []) {
            $adimlar[] = [
                'is_adimi' => '', 'nasil_yapilir' => '', 'tehlikeler' => '', 'sonuclar' => '',
                'bas_o' => 3, 'bas_s' => 4, 'kontrol_tedbirleri' => '', 'kal_o' => 1, 'kal_s' => 4, 'sorumlu' => '',
            ];
        }

        $this->duzenlenenSablonId = $sablon->id;
        $this->editorSekme = 'adimlar';
        $this->editorAcik = true;
        $this->belgeTuru = $rams['belge_turu'];
        $this->form = [
            'baslik' => (string) $sablon->baslik,
            'dokuman_ref' => (string) ($sablon->dokuman_ref ?? ''),
            'revizyon' => (string) ($sablon->revizyon ?? '00'),
            'belge_tarihi' => (string) ($sablon->belge_tarihi ?? now()->format('d.m.Y')),
            'kapsam' => (string) ($sablon->kapsam ?? ''),
            'yer' => $rams['yer'],
            'sorumlu' => $rams['sorumlu'],
            'ekip_sayisi' => $rams['ekip_sayisi'],
            'belge_turu' => $rams['belge_turu'],
            'kkd' => $rams['kkd'],
            'izinler' => $rams['izinler'],
            'ekipman' => $rams['ekipman'],
            'acil_durum' => $rams['acil_durum'],
            'ekip_uyeleri_metin' => implode("\n", $rams['ekip_uyeleri']),
            'notlar_metin' => implode("\n", $sablon->temizNotlar()),
            'adimlar' => $adimlar,
        ];
    }

    public function editorKapat(): void
    {
        $this->editorAcik = false;
        $this->duzenlenenSablonId = null;
        $this->form = [];
    }

    public function adimEkle(): void
    {
        $this->form['adimlar'][] = [
            'is_adimi' => '',
            'nasil_yapilir' => '',
            'tehlikeler' => '',
            'sonuclar' => '',
            'bas_o' => 3,
            'bas_s' => 4,
            'kontrol_tedbirleri' => '',
            'kal_o' => 1,
            'kal_s' => 4,
            'sorumlu' => '',
        ];
    }

    public function adimSil(int $idx): void
    {
        unset($this->form['adimlar'][$idx]);
        $this->form['adimlar'] = array_values($this->form['adimlar'] ?? []);
    }

    public function adimTasi(int $idx, int $yon): void
    {
        $hedef = $idx + $yon;
        $adimlar = $this->form['adimlar'] ?? [];
        if (! isset($adimlar[$idx], $adimlar[$hedef])) {
            return;
        }
        [$adimlar[$idx], $adimlar[$hedef]] = [$adimlar[$hedef], $adimlar[$idx]];
        $this->form['adimlar'] = array_values($adimlar);
    }

    public function hizliTehlikeEkle(int $adimIdx, int $chipIdx): void
    {
        $chip = JsaRamsMotoru::HIZLI_TEHLIKELER[$chipIdx] ?? null;
        if (! $chip || ! isset($this->form['adimlar'][$adimIdx])) {
            return;
        }

        $a = &$this->form['adimlar'][$adimIdx];
        $ekle = fn (string $mevcut, string $yeni): string => trim($mevcut) === '' ? $yeni : (str_contains($mevcut, $yeni) ? $mevcut : trim($mevcut)."\n".$yeni);
        $a['tehlikeler'] = $ekle((string) ($a['tehlikeler'] ?? ''), $chip['tehlike']);
        $a['sonuclar'] = $ekle((string) ($a['sonuclar'] ?? ''), $chip['sonuc']);
        $a['kontrol_tedbirleri'] = $ekle((string) ($a['kontrol_tedbirleri'] ?? ''), $chip['onlem']);
        $a['bas_o'] = max((int) ($a['bas_o'] ?? 1), $chip['o']);
        $a['bas_s'] = max((int) ($a['bas_s'] ?? 1), $chip['s']);
        $a['kal_o'] = min((int) ($a['kal_o'] ?? 1), 1);
        $a['kal_s'] = $a['bas_s'];
        unset($a);
    }

    public function kkdToggle(string $kod): void
    {
        $mevcut = (array) ($this->form['kkd'] ?? []);
        if (in_array($kod, $mevcut, true)) {
            $this->form['kkd'] = array_values(array_diff($mevcut, [$kod]));
        } else {
            $mevcut[] = $kod;
            $this->form['kkd'] = array_values(array_unique($mevcut));
        }
    }

    public function izinToggle(string $kod): void
    {
        $mevcut = (array) ($this->form['izinler'] ?? []);
        if (in_array($kod, $mevcut, true)) {
            $this->form['izinler'] = array_values(array_diff($mevcut, [$kod]));
        } else {
            $mevcut[] = $kod;
            $this->form['izinler'] = array_values(array_unique($mevcut));
        }
    }

    public function firmaCalisaniniEkibeEkle(string $adSoyad): void
    {
        $ad = trim($adSoyad);
        if ($ad === '') {
            return;
        }
        $mevcut = preg_split('/\r?\n/', (string) ($this->form['ekip_uyeleri_metin'] ?? '')) ?: [];
        $mevcut = array_values(array_filter(array_map('trim', $mevcut), fn ($x) => $x !== ''));
        if (! in_array($ad, $mevcut, true)) {
            $mevcut[] = $ad;
            $this->form['ekip_uyeleri_metin'] = implode("\n", $mevcut);
        }
    }

    public function tumFirmaCalisanlariniEkibeEkle(): void
    {
        foreach ($this->firmaCalisanlari as $c) {
            $this->firmaCalisaniniEkibeEkle($c->ad_soyad.($c->gorev ? " ({$c->gorev})" : ''));
        }
        Notification::make()->title('Firma çalışanları tebliğ listesine eklendi')->success()->send();
    }

    public function ramsKaydet(): ?JsaSablonu
    {
        $baslik = trim((string) ($this->form['baslik'] ?? ''));
        if ($baslik === '') {
            Notification::make()->title('İşin / Analizin adı zorunludur')->danger()->send();

            return null;
        }

        $adimlar = [];
        $sira = 1;
        foreach ((array) ($this->form['adimlar'] ?? []) as $a) {
            $ad = trim((string) ($a['is_adimi'] ?? ''));
            $nasil = trim((string) ($a['nasil_yapilir'] ?? ''));
            $teh = trim((string) ($a['tehlikeler'] ?? ''));
            if ($ad === '' && $nasil === '' && $teh === '') {
                continue;
            }
            $bO = max(1, min(5, (int) ($a['bas_o'] ?? 3)));
            $bS = max(1, min(5, (int) ($a['bas_s'] ?? 4)));
            $kO = max(1, min(5, (int) ($a['kal_o'] ?? 1)));
            $kS = max(1, min(5, (int) ($a['kal_s'] ?? $bS)));
            $bas = JsaRamsMotoru::riskHesapla($bO, $bS);
            $kal = JsaRamsMotoru::riskHesapla($kO, $kS);

            $adimlar[] = [
                'sira' => (string) $sira++,
                'is_adimi' => $ad ?: 'Adım '.($sira - 1),
                'nasil_yapilir' => $nasil,
                'tehlikeler' => $teh,
                'sonuclar' => trim((string) ($a['sonuclar'] ?? '')),
                'bas_o' => $bO,
                'bas_s' => $bS,
                'bas_skor' => $bas['skor'],
                'baslangic_risk' => $bas['etiket'],
                'kontrol_tedbirleri' => trim((string) ($a['kontrol_tedbirleri'] ?? '')),
                'kal_o' => $kO,
                'kal_s' => $kS,
                'kal_skor' => $kal['skor'],
                'kalinti_risk' => $kal['etiket'],
                'sorumlu' => trim((string) ($a['sorumlu'] ?? '')),
            ];
        }

        $notlarSatir = preg_split('/\r?\n/', (string) ($this->form['notlar_metin'] ?? '')) ?: [];
        $ekipSatir = preg_split('/\r?\n/', (string) ($this->form['ekip_uyeleri_metin'] ?? '')) ?: [];

        $notlarBirlesik = JsaSablonu::notlarVeRamsBirlestir($notlarSatir, [
            'belge_turu' => $this->form['belge_turu'] ?? $this->belgeTuru,
            'yer' => $this->form['yer'] ?? '',
            'sorumlu' => $this->form['sorumlu'] ?? '',
            'ekip_sayisi' => $this->form['ekip_sayisi'] ?? '',
            'kkd' => $this->form['kkd'] ?? [],
            'izinler' => $this->form['izinler'] ?? [],
            'ekipman' => $this->form['ekipman'] ?? '',
            'acil_durum' => $this->form['acil_durum'] ?? '',
            'ekip_uyeleri' => $ekipSatir,
        ]);

        $veri = [
            'baslik' => $baslik,
            'dokuman_ref' => filled($this->form['dokuman_ref'] ?? null) ? trim((string) $this->form['dokuman_ref']) : null,
            'revizyon' => filled($this->form['revizyon'] ?? null) ? trim((string) $this->form['revizyon']) : '00',
            'belge_tarihi' => filled($this->form['belge_tarihi'] ?? null) ? trim((string) $this->form['belge_tarihi']) : now()->format('d.m.Y'),
            'kapsam' => filled($this->form['kapsam'] ?? null) ? trim((string) $this->form['kapsam']) : null,
            'adimlar' => $adimlar,
            'notlar' => $notlarBirlesik,
        ];

        if ($this->duzenlenenSablonId && $mevcut = JsaSablonu::sahip((int) Filament::auth()->id())->find($this->duzenlenenSablonId)) {
            $mevcut->update($veri);
            $sablon = $mevcut->fresh();
        } else {
            $sablon = JsaSablonu::create($veri + [
                'user_id' => Filament::auth()->id(),
                'imza_rolleri' => JsaSablonu::VARSAYILAN_IMZA_ROLLERI,
            ]);
            if ($this->firma) {
                $sablon->firmalar()->syncWithoutDetaching([$this->firma->id]);
            }
            $this->duzenlenenSablonId = $sablon->id;
        }

        unset($this->sablonlar);
        Notification::make()
            ->title('İş Yapım Metodu / JSA kaydedildi')
            ->body($sablon->baslik.' — '.count($adimlar).' iş adımı')
            ->success()
            ->send();

        return $sablon;
    }

    /*
    |--------------------------------------------------------------------------
    | Kütüphane işlemleri
    |--------------------------------------------------------------------------
    */

    public function pdf(int $id, ?string $mod = null)
    {
        $sablon = JsaSablonu::sahip((int) Filament::auth()->id())->find($id);
        if (! $sablon) {
            return null;
        }
        $etkinMod = $mod ?? ($sablon->ramsVarMi() ? $this->belgeTuru : null);

        return JsaUretici::pdf($sablon, $this->firma, true, $etkinMod);
    }

    public function word(int $id, ?string $mod = null)
    {
        $sablon = JsaSablonu::sahip((int) Filament::auth()->id())->find($id);
        if (! $sablon) {
            return null;
        }
        $etkinMod = $mod ?? ($sablon->ramsVarMi() ? $this->belgeTuru : null);

        return JsaWordUretici::word($sablon, $this->firma, true, $etkinMod);
    }

    public function excel(int $id, ?string $mod = null)
    {
        $sablon = JsaSablonu::sahip((int) Filament::auth()->id())->find($id);
        if (! $sablon) {
            return null;
        }
        $etkinMod = $mod ?? ($sablon->ramsVarMi() ? $this->belgeTuru : null);

        return JsaUretici::excel($sablon, $this->firma, $etkinMod);
    }

    public function sil(int $id): void
    {
        JsaSablonu::sahip((int) Filament::auth()->id())->find($id)?->delete();
        $this->secili = array_values(array_diff($this->secili, [(string) $id]));
        unset($this->sablonlar);
        Notification::make()->title('JSA kütüphaneden silindi')->success()->send();
    }

    /**
     * Kütüphanedeki bir JSA'nın künyesini (başlık, doküman ref, revizyon, tarih,
     * kapsam) düzenler. Excel'den gelen künye eksik/yanlışsa buradan elle
     * düzeltilir; iş adımları, notlar ve imza bloğu bu aksiyonla değişmez.
     */
    public function kunyeDuzenleAction(): Action
    {
        return Action::make('kunyeDuzenle')
            ->label('Künyeyi Düzenle')
            ->icon('heroicon-o-pencil-square')
            ->modalHeading('JSA Künyesini Düzenle')
            ->modalDescription('Bu bilgiler PDF/Word çıktısının üst künyesinde görünür. İş adımlarına, notlara ve imza bloğuna dokunulmaz.')
            ->modalSubmitActionLabel('Kaydet')
            ->fillForm(fn (array $arguments): array => JsaSablonu::sahip((int) Filament::auth()->id())
                ->findOrFail($arguments['id'])
                ->only(['baslik', 'dokuman_ref', 'revizyon', 'belge_tarihi', 'kapsam', 'tehlike_kategorileri']))
            ->schema([
                TextInput::make('baslik')
                    ->label('Başlık')
                    ->required()
                    ->maxLength(255),
                TextInput::make('dokuman_ref')
                    ->label('Doküman Ref / No')
                    ->maxLength(255),
                TextInput::make('revizyon')
                    ->label('Revizyon No')
                    ->maxLength(255)
                    ->helperText('Örn. 00, 01, A'),
                TextInput::make('belge_tarihi')
                    ->label('Belge / Revizyon Tarihi')
                    ->maxLength(255)
                    ->helperText('Serbest metin — örn. “31 Temmuz 2026” veya “31.07.2026”. Boşsa çıktıda o günün tarihi yazılır.'),
                Textarea::make('kapsam')
                    ->label('Kapsam')
                    ->rows(2),
                Select::make('tehlike_kategorileri')
                    ->label('Risk Kütüphanesi kategorileri (eşleştirme)')
                    ->helperText('Bu JSA hangi işi kapsıyor? İşaretlenen kategoriden Risk Sihirbazı\'nda madde eklenince bu JSA önerilir.')
                    ->multiple()
                    ->searchable()
                    ->preload()
                    ->options(fn () => TehlikeKategorisi::query()->orderBy('ad')->pluck('ad', 'anahtar')),
            ])
            ->action(function (array $data, array $arguments): void {
                $sablon = JsaSablonu::sahip((int) Filament::auth()->id())->findOrFail($arguments['id']);

                $sablon->update([
                    'baslik' => trim($data['baslik']),
                    'dokuman_ref' => filled($data['dokuman_ref']) ? trim($data['dokuman_ref']) : null,
                    'revizyon' => filled($data['revizyon']) ? trim($data['revizyon']) : null,
                    'belge_tarihi' => filled($data['belge_tarihi']) ? trim($data['belge_tarihi']) : null,
                    'kapsam' => filled($data['kapsam']) ? trim($data['kapsam']) : null,
                    'tehlike_kategorileri' => filled($data['tehlike_kategorileri'] ?? null) ? array_values($data['tehlike_kategorileri']) : null,
                ]);

                unset($this->sablonlar);

                Notification::make()->title('JSA künyesi güncellendi')->success()->send();
            });
    }

    /**
     * Bir JSA'yı bir veya birden çok firmaya atar (örn. "Kazı" analizini Düzyaka
     * + diğer şantiyelere). Atanan JSA, firmanın "Evrakları İndir" toplu ZIP'inde
     * ve Profilim > Raporlar'da çıkar. İşareti kaldırılan firmadan çıkarılır.
     */
    public function firmalaraEkleAction(): Action
    {
        return Action::make('firmalaraEkle')
            ->label('Firmalara Ekle')
            ->icon('heroicon-o-building-office-2')
            ->modalHeading('Bu JSA’yı Firmalara Ekle')
            ->modalDescription('Seçtiğiniz firmaların evrakına bu JSA eklenir; firma sayfasındaki “Evrakları İndir” ile toplu ZIP’e ve Raporlar listesine dahil olur. İşaretini kaldırdığınız firmadan çıkarılır — üretilmiş belge silinmez, bağ kaldırılır.')
            ->modalSubmitActionLabel('Kaydet')
            ->fillForm(fn (array $arguments): array => [
                'firmalar' => JsaSablonu::sahip((int) Filament::auth()->id())
                    ->findOrFail($arguments['id'])
                    ->firmalar()->pluck('firmalar.id')->all(),
            ])
            ->schema([
                CheckboxList::make('firmalar')
                    ->label('Firmalar')
                    ->options(fn (): array => $this->firmalar)
                    ->searchable()
                    ->bulkToggleable()
                    ->columns(1)
                    ->noSearchResultsMessage('Firma bulunamadı.')
                    ->helperText('Liste boşsa önce Firmalar sayfasından firma ekleyin.'),
            ])
            ->action(function (array $data, array $arguments): void {
                $sablon = JsaSablonu::sahip((int) Filament::auth()->id())->findOrFail($arguments['id']);

                // Yalnız kullanıcının kendi firmaları — yabancı id enjeksiyonuna karşı.
                $gecerli = array_map('intval', array_keys($this->firmalar));
                $secilen = array_values(array_intersect(array_map('intval', $data['firmalar'] ?? []), $gecerli));

                $sonuc = $sablon->firmalar()->sync($secilen);

                unset($this->sablonlar);

                $eklenen = count($sonuc['attached']);
                $cikarilan = count($sonuc['detached']);

                Notification::make()
                    ->title('Firma ataması güncellendi')
                    ->body(trim(
                        ($eklenen ? "+{$eklenen} firma eklendi. " : '').
                        ($cikarilan ? "-{$cikarilan} firma çıkarıldı." : '')
                    ) ?: 'Değişiklik yok.')
                    ->success()
                    ->send();
            });
    }

    /*
    |--------------------------------------------------------------------------
    | Toplu seçim (firmada birden çok iş: kazı + elektrik tesisatı gibi)
    |--------------------------------------------------------------------------
    */

    public function tumunuSec(): void
    {
        $this->secili = $this->sablonlar->pluck('id')->map(fn ($id) => (string) $id)->all();
    }

    public function secimiTemizle(): void
    {
        $this->secili = [];
    }

    /** @return Collection<int, JsaSablonu> */
    private function seciliKayitlar(): Collection
    {
        return JsaSablonu::query()
            ->sahip((int) Filament::auth()->id())
            ->whereIn('id', array_filter($this->secili))
            ->latest()
            ->get();
    }

    public function topluPdf()
    {
        $kayitlar = $this->seciliKayitlar();

        if ($kayitlar->isEmpty()) {
            Notification::make()->title('Önce en az bir JSA işaretleyin')->warning()->send();

            return null;
        }

        return JsaUretici::topluPdf($kayitlar, $this->firma);
    }

    public function topluWord()
    {
        $kayitlar = $this->seciliKayitlar();

        if ($kayitlar->isEmpty()) {
            Notification::make()->title('Önce en az bir JSA işaretleyin')->warning()->send();

            return null;
        }

        return JsaWordUretici::topluWord($kayitlar, $this->firma);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('yeniRams')
                ->label('+ Yeni İş Yapım Metodu / JSA')
                ->icon('heroicon-o-plus-circle')
                ->color('success')
                ->action(fn () => $this->yeniRamsBaslat()),

            Action::make('sablonIndir')
                ->label('Boş Şablon İndir (Excel)')
                ->icon('heroicon-o-document-arrow-down')
                ->color('gray')
                ->action(fn () => JsaExcelOkuyucu::sablonIndir()),

            Action::make('excelYukle')
                ->label('Excel’den Yükle')
                ->icon('heroicon-o-arrow-up-tray')
                ->modalDescription('“İş Güvenliği Analizi (JSA)” formatında bir Excel yükleyin (örnek: DUVAR ÖRME). Dosya bölünmeden kütüphaneye eklenir — tüm iş adımları, notlar ve imza bloğu birlikte.')
                ->modalSubmitActionLabel('Yükle')
                ->schema([
                    FileUpload::make('dosya')
                        ->label('JSA Excel dosyası (.xlsx)')
                        ->disk('local')
                        ->directory('excel-ice-aktarim')
                        ->acceptedFileTypes([
                            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                            'application/vnd.ms-excel',
                        ])
                        ->maxSize(15360)
                        ->required(),
                ])
                ->action(function (array $data): void {
                    $yol = Storage::disk('local')->path($data['dosya']);

                    try {
                        $sonuc = JsaExcelOkuyucu::oku($yol);
                    } catch (Throwable $e) {
                        Storage::disk('local')->delete($data['dosya']);
                        Notification::make()->title('Dosya okunamadı')->body($e->getMessage())->danger()->send();

                        return;
                    }

                    Storage::disk('local')->delete($data['dosya']);

                    if (! $sonuc['ok']) {
                        Notification::make()->title('JSA çözümlenemedi')->body($sonuc['hata'])->danger()->send();

                        return;
                    }

                    $sablon = JsaSablonu::create([
                        'user_id' => Filament::auth()->id(),
                        'baslik' => $sonuc['baslik'],
                        'dokuman_ref' => $sonuc['dokuman_ref'],
                        'revizyon' => $sonuc['revizyon'],
                        'belge_tarihi' => $sonuc['belge_tarihi'],
                        'kapsam' => $sonuc['kapsam'],
                        'adimlar' => $sonuc['adimlar'],
                        'notlar' => $sonuc['notlar'],
                        'imza_rolleri' => $sonuc['imza_rolleri'],
                    ]);

                    unset($this->sablonlar);

                    Notification::make()
                        ->title('JSA kütüphaneye eklendi')
                        ->body($sablon->baslik.' — '.count($sablon->adimlar).' iş adımı')
                        ->success()
                        ->send();
                }),
        ];
    }
}
