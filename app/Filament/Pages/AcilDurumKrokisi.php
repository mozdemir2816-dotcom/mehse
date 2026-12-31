<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\SinirliErisim;
use App\Filament\Support\ImzaSecenegi;
use App\Models\AcilDurumKrokisi as KrokiModel;
use App\Models\Firma;
use App\Support\AcilDurumBelgeVerisi;
use App\Support\AcilDurumKrokisiUretici;
use App\Support\AcilEkipDurumu;
use App\Support\KrokiSembolKutuphanesi;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Acil Durum / Tahliye Krokisi Editörü (ISGCEO kroki editörü + isgsuite
 * referansı). Çizim tamamen tarayıcıda (Alpine + SVG): seç / taşı,
 * duvar (90° kenetli, zincirleme), oda / bölüm, kaçış yolu (oklu), metin,
 * ISO 7010 renk-biçim kurallarına uygun 57 işaret, döndür / boyut / çoğalt /
 * öne-arkaya, geri al / ileri al, yakınlaştırma, ızgara, altlık görseli,
 * otomatik lejant + resmî antet; PNG / proje (JSON) indir-yükle, yazdır.
 * Sunucu yalnız `kaydet()` ile temizlenmiş veriyi ve PNG görüntüsünü saklar;
 * PDF bu PNG'yi basar.
 */
class AcilDurumKrokisi extends Page
{
    use SinirliErisim;

    protected string $view = 'filament.pages.acil-durum-krokisi';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-map';

    protected static string|UnitEnum|null $navigationGroup = 'Acil Durum & Yangın';

    /** Menüde gizli — ana sayfasının sekme şeridinden açılır (App\Support\SayfaAileleri). */
    protected static bool $shouldRegisterNavigation = false;

    protected static ?int $navigationSort = 90;

    protected static ?string $slug = 'acil-durum-krokisi';

    protected static ?string $title = 'Acil Durum Krokisi';

    protected static ?string $navigationLabel = 'Acil Durum Krokisi';

    #[Url(as: 'firma')]
    public ?int $firmaId = null;

    /** 'klasik' (2B SVG editör) | '3b' (izometrik editör, yan yana çalışır). */
    public string $editor = '3b';

    public function mount(): void
    {
        $id = request()->integer('firma') ?: \App\Support\KomutaFirma::baslangic($this->firmalar);
        $this->firmaId = $id && array_key_exists($id, $this->firmalar) ? $id : null;
        $this->editor = in_array(request()->query('editor'), ['klasik', '3b'], true) ? request()->query('editor') : $this->varsayilanEditor();
    }

    /** Klasik editörde çizim varsa ve 3B boşsa klasik açılır; aksi halde (yeni / 3B çizimli) 3B. */
    private function varsayilanEditor(): string
    {
        $kroki = $this->firma ? KrokiModel::where('firma_id', $this->firma->id)->first() : null;

        return $kroki && ! $kroki->kroki3bVar() && (count($kroki->semboller ?? []) > 0 || count($kroki->duvarlar ?? []) > 0) ? 'klasik' : '3b';
    }

    public function editorSec(string $editor): void
    {
        $this->editor = $editor === 'klasik' ? 'klasik' : '3b';
    }

    #[Computed]
    public function firmalar(): array
    {
        return Firma::query()->calismaPortfoyu()->orderBy('unvan')->secenekler()->all();
    }

    #[Computed]
    public function firma(): ?Firma
    {
        return $this->firmaId ? Firma::query()->calismaPortfoyu()->find($this->firmaId) : null;
    }

    public function kroki(): ?KrokiModel
    {
        return $this->firma ? KrokiModel::firmaIcin($this->firma) : null;
    }

    /** Editör tarayıcıda yaşadığı için firma değişince sayfa yeniden yüklenir. */
    public function updatedFirmaId(): void
    {
        \App\Support\KomutaFirma::sec($this->firmaId);
        $this->editor = $this->varsayilanEditor();
        $this->redirect(static::getUrl($this->firmaId ? ['firma' => $this->firmaId] : []));
    }

    /** Editörün ilk durumu (eski 1000x700 krokiler ölçeklenir). */
    public function editorVerisi(): array
    {
        $kroki = $this->kroki();
        $veri = $kroki?->editorVerisi() ?? ['duvarlar' => [], 'semboller' => [], 'ogeler' => ['odalar' => [], 'yollar' => [], 'metinler' => []], 'antet' => []];
        $firma = $this->firma;

        $veri['antet'] += [
            'baslik' => 'ACİL DURUM TAHLİYE KROKİSİ',
            'hazirlayan' => Filament::auth()->user()?->name,
        ];
        $veri['bilgi'] = [
            'firma' => $firma?->unvan,
            'adres' => trim(($firma?->adres ?? '').' '.($firma?->ilce ?? '').' '.($firma?->il ?? '')),
            'tarih' => ($kroki?->hazirlanma_tarihi ?? now())->format('d.m.Y'),
            'altlik' => $this->arkaPlanUrl(),
        ];

        return $veri;
    }

    /** 2B editör ayarları + yerel ISO 7010 / TS ISO 23601 SVG kütüphanesi. */
    public function editorAyar(): array
    {
        $ayar = \App\Support\IsgVerisi::al('kroki', []);
        $ayar['svgler'] = KrokiSembolKutuphanesi::tumSvgIcerikleri();
        $ayar['svg_urller'] = KrokiSembolKutuphanesi::tumUrller();
        $ayar['eski_harita'] = KrokiSembolKutuphanesi::ESKI_HARITA;

        return $ayar;
    }

    /**
     * Tarayıcıdan: kroki verisi + o anki görünümün PNG'si (data URL).
     * PNG en fazla ~8 MB kabul edilir.
     */
    public function kaydet(array $veri, ?string $png = null): void
    {
        $kroki = $this->kroki();

        if (! $kroki) {
            Notification::make()->title('Önce firma seçin')->danger()->send();

            return;
        }

        $temiz = KrokiModel::temizle($veri);
        $kroki->forceFill([...$temiz, 'hazirlanma_tarihi' => now()]);

        $this->pngYaz($kroki, $png);

        $kroki->save();

        Notification::make()->title('Kroki kaydedildi')->success()->send();
    }

    /** O anki görünümün PNG'sini (data URL, en fazla ~8 MB) diske yazar; PDF ve plan bunu basar. */
    private function pngYaz(KrokiModel $kroki, ?string $png): void
    {
        if (! $png || ! str_starts_with($png, 'data:image/png;base64,') || strlen($png) >= 11_000_000) {
            return;
        }

        $ikili = base64_decode(substr($png, 22), true);

        if ($ikili === false || ! str_starts_with($ikili, "\x89PNG")) {
            return;
        }

        $eski = $kroki->gorsel_yolu;
        $yol = 'acil-durum-kroki/'.$kroki->firma_id.'-'.now()->format('YmdHis').'.png';
        Storage::disk('public')->put($yol, $ikili);
        $kroki->gorsel_yolu = $yol;

        if ($eski && $eski !== $yol) {
            Storage::disk('public')->delete($eski);
        }
    }

    /** 3B editör iframe'inin başlangıç verisi: kayıtlı çizim + firma/plan bilgileri. */
    public function kroki3bVerisi(): array
    {
        $kroki = $this->kroki();
        $firma = $this->firma;
        $plan = $firma?->acilDurumPlani?->uygulama ?? [];

        return [
            'veri' => $kroki?->kroki3b,
            'bilgi' => [
                'firma' => $firma?->unvan,
                // Bölüm / kat ve çizen kişi Acil Durum Planı sihirbazından gelir (İGU krokiyi çizmez — 02.11.2026).
                'bolum' => $plan['kroki_kat'] ?? null,
                'tarih' => ($kroki?->hazirlanma_tarihi ?? now())->format('Y-m-d'),
                'haz' => $plan['kroki_hazirlayan'] ?? null,
                'onay' => $firma?->isveren_vekili ?: $firma?->isveren_ad,
                'igu' => $firma?->igu?->ad_soyad ?: Filament::auth()->user()?->name,
            ],
            'ekipler' => $firma ? $this->firmaEkipleri($firma) : [],
            'telefonlar' => $firma ? $this->acilTelefonlar($firma) : [],
        ];
    }

    /**
     * Firmanın Acil Durum Ekipleri → editörün ekip lejandı (lider, üyeler, iletişim). Üyesi olmayan
     * ekipler atlanır (02.11.2026: elle tek tek yazma zorunluluğu kalksın).
     * Lider telefonu eksikse Calisan, EK-2 İç İletişim ve diğer ekiplerden otomatik tamamlanır;
     * Tahliye Ekibi etiketi EK-4 ile uyumlu "Kurtarma / Tahliye" olarak eşitlenir.
     *
     * @return array<int, array{n: string, c: string, lead: string, mem: string, tel: string}>
     */
    public function firmaEkipleri(Firma $firma): array
    {
        $renk = ['sondurme' => '#d62718', 'kurtarma' => '#e8a000', 'koruma' => '#1d4e89', 'ilk_yardim' => '#009a44', 'tahliye' => '#2e9e54', 'haberlesme' => '#6b4fbb', 'teknik' => '#5b6b80'];
        $ekipler = AcilEkipDurumu::ekipler($firma);
        $ekipler->each(fn ($e) => $e->uyeler->loadMissing('calisan:id,ad_soyad,telefon'));

        $normAd = static function (?string $ad): string {
            $temiz = preg_replace('/\([^)]*\)/u', '', (string) $ad) ?? '';

            return mb_strtolower(preg_replace('/\s+/u', ' ', trim($temiz)) ?? '', 'UTF-8');
        };
        $telHaritasi = [];
        $telEkle = static function (?string $ad, ?string $tel) use (&$telHaritasi, $normAd): void {
            $k = $normAd($ad);
            $t = trim((string) $tel);
            if ($k !== '' && $t !== '' && $t !== '112') {
                $telHaritasi[$k] ??= $t;
            }
        };

        // 1) Çalışan kayıtları ve tüm ekiplerdeki mevcut telefonlar
        foreach ($firma->calisanlar()->whereNotNull('telefon')->get(['ad_soyad', 'telefon']) as $c) {
            $telEkle($c->ad_soyad, $c->telefon);
        }
        foreach ($ekipler as $e) {
            foreach ($e->uyeler as $u) {
                $telEkle($u->ad_soyad, $u->telefon ?: $u->calisan?->telefon);
            }
        }
        // 2) ADEP EK-2 iç iletişim (koordinatör, işveren, ekip liderleri ve özel iletişim satırları)
        if ($plan = $firma->acilDurumPlani) {
            $d = AcilDurumBelgeVerisi::hazirla($plan);
            foreach ($d['ic_iletisim'] ?? [] as $satir) {
                $telEkle($satir['ad'] ?? null, $satir['tel'] ?? null);
            }
            foreach ((array) (($plan->uygulama ?? [])['iletisim'] ?? []) as $irt) {
                if (is_array($irt)) {
                    $telEkle($irt['ad'] ?? null, $irt['telefon'] ?? null);
                }
            }
        }

        return $ekipler
            ->filter(fn ($e) => $e->uyeler->isNotEmpty())
            ->map(function ($e) use ($renk, $telHaritasi, $normAd) {
                $asil = $e->uyeler->where('uyelik', '!=', 'yedek');
                $lider = $e->uyeler->firstWhere('lider', true) ?? $asil->first() ?? $e->uyeler->first();

                $tel = trim((string) ($lider->telefon ?? ''))
                    ?: trim((string) ($lider->calisan?->telefon ?? ''))
                    ?: ($telHaritasi[$normAd($lider->ad_soyad)] ?? '');

                if ($tel === '') {
                    foreach ($e->uyeler as $uye) {
                        $aday = trim((string) ($uye->telefon ?? ''))
                            ?: trim((string) ($uye->calisan?->telefon ?? ''))
                            ?: ($telHaritasi[$normAd($uye->ad_soyad)] ?? '');
                        if ($aday !== '') {
                            $tel = $aday;
                            break;
                        }
                    }
                }

                $hamAd = trim((string) ($e->ad ?: ($e->turBilgisi()['ad'] ?? 'Ekip')));
                $ekipAdi = ($e->tur === 'tahliye' && in_array(mb_strtolower($hamAd, 'UTF-8'), ['tahliye ekibi', 'tahliye'], true))
                    ? 'Kurtarma / Tahliye'
                    : $hamAd;

                return [
                    'n' => $ekipAdi,
                    'c' => $renk[$e->tur] ?? '#6b7280',
                    'lead' => (string) $lider->ad_soyad,
                    'mem' => $asil->reject(fn ($u) => $u->is($lider))->pluck('ad_soyad')->implode(', '),
                    'tel' => $tel,
                ];
            })->values()->all();
    }

    /**
     * Acil Durum Planı'ndaki koordinatör ve dış iletişim numaraları → "Acil durum telefonları" notu.
     * 112'ye bağlı kurumlar tek satırda toplanır (TS ISO 23601 / tek acil çağrı).
     *
     * @return array<int, string>
     */
    public function acilTelefonlar(Firma $firma): array
    {
        $satirlar = ['Tek acil çağrı (itfaiye / ambulans / polis / jandarma / AFAD): 112'];
        $plan = $firma->acilDurumPlani;

        if (! $plan) {
            return [...$satirlar, 'Doğalgaz acil: 187', 'Elektrik arıza: 186', 'Zehir danışma (UZEM): 114'];
        }

        $d = AcilDurumBelgeVerisi::hazirla($plan);
        if (filled($d['koordinator']['ad'] ?? null)) {
            $satirlar[] = 'Acil durum koordinatörü: '.$d['koordinator']['ad'].(filled($d['koordinator']['tel'] ?? null) ? ' – '.$d['koordinator']['tel'] : '');
        }
        foreach ($d['dis_iletisim'] ?? [] as $s) {
            $tel = trim((string) ($s['tel'] ?? ''));
            if ($tel !== '' && $tel !== '112') {
                $ad = mb_convert_case(mb_strtolower(str_replace('I', 'ı', (string) $s['birim']), 'UTF-8'), MB_CASE_TITLE, 'UTF-8');
                $satirlar[] = $ad.(filled($s['aciklama'] ?? null) && $s['birim'] === 'EN YAKIN HASTANE' ? ' ('.$s['aciklama'].')' : '').': '.$tel;
            }
        }

        return $satirlar;
    }

    /** Editörün "PDF İndir" düğmesi: kaydedilen kroki görüntüsünden PDF. */
    public function pdfIndir()
    {
        $kroki = $this->kroki();

        return $kroki ? AcilDurumKrokisiUretici::pdf($kroki) : null;
    }

    /** 3B editör sayfasının HTML'i (iframe srcdoc — başlangıç verisi doğrudan gömülü). */
    #[Computed]
    public function editor3bHtml(): string
    {
        return view('kroki3b.editor', [
            'baslangicVeri' => $this->kroki3bVerisi(),
        ])->render();
    }

    /**
     * 3B editörden: çizim (S/G/I) + ilk sayfanın PNG'si. Aynı PNG alanına yazılır; böylece kroki PDF'i,
     * Acil Durum Planı tahliye sayfası ve hazırlık kontrolü klasik editörle aynı yoldan çalışır.
     */
    public function kaydet3b(array $veri, ?string $png = null): void
    {
        $kroki = $this->kroki();

        if (! $kroki) {
            Notification::make()->title('Önce firma seçin')->danger()->send();

            return;
        }

        $temiz = KrokiModel::temizle3b($veri);

        if ($temiz === null) {
            Notification::make()->title('Kroki verisi geçersiz veya çok büyük')->danger()->send();

            return;
        }

        $kroki->forceFill(['kroki3b' => $temiz, 'hazirlanma_tarihi' => now()]);
        $this->pngYaz($kroki, $png);
        $kroki->save();

        Notification::make()->title('3B kroki kaydedildi')->success()->send();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('arkaPlan')
                ->label('Plan Altlığı')
                ->icon('heroicon-o-photo')
                ->color('gray')
                ->visible(fn () => $this->firma !== null)
                ->modalDescription('Mimari plan / kat planı görselini krokinin altına yerleştirin; çizimi üzerine yapın. Kaydettikten sonra sayfa yenilenir — önce krokiyi kaydedin.')
                ->fillForm(fn (): array => ['arka_plan_gorseli' => $this->kroki()?->arka_plan_gorseli])
                ->schema([
                    FileUpload::make('arka_plan_gorseli')
                        ->label('Mimari plan / kat planı görseli (boş bırakırsanız kaldırılır)')
                        ->image()
                        ->disk('public')->directory('acil-durum-kroki-arkaplan')->maxSize(4096),
                ])
                ->action(function (array $data): void {
                    $this->kroki()?->forceFill(['arka_plan_gorseli' => $data['arka_plan_gorseli'] ?? null])->save();
                    Notification::make()->title('Plan altlığı kaydedildi')->success()->send();
                    $this->redirect(static::getUrl(['firma' => $this->firmaId]));
                }),

            Action::make('svg')
                ->label('📐 Vektör SVG (A4/A3/A0)')
                ->icon('heroicon-o-arrows-pointing-out')
                ->color('info')
                ->outlined()
                ->visible(fn () => $this->firma !== null && $this->editor === 'klasik')   // 10.12.2026: '2b' diye bir mod yoktu, düğme hiç görünmüyordu
                ->modalHeading('Vektör SVG Kroki İndir (Otomatik Lejant Sayacı)')
                ->modalDescription('Büyük boy baskı (A4 / A3 / A0) için kayıpsız vektör SVG ve otomatik ISO 7010 sembol sayacı lejantı üretir.')
                ->schema([
                    \Filament\Forms\Components\Radio::make('boyut')
                        ->label('Kağıt / Pano Boyutu')
                        ->options(collect(AcilDurumKrokisiUretici::SVG_BOYUTLAR)->mapWithKeys(fn ($v, $k) => [$k => $v['etiket']])->all())
                        ->default('A3')
                        ->required(),
                ])
                ->action(fn (array $data) => AcilDurumKrokisiUretici::svg($this->kroki(), (string) ($data['boyut'] ?? 'A3'))),

            Action::make('ekKatKrokisi')
                ->label('Ek Kat / Bina Krokisi')
                ->icon('heroicon-o-building-office-2')
                ->color('gray')
                ->visible(fn () => $this->firma !== null)
                ->modalHeading('Çok Katlı / Çok Binalı Tahliye Krokisi Ekle (ADHY m.12/3)')
                ->modalDescription('Her kat veya ayrı bina için hazırlanan ek tahliye krokilerini (PDF / PNG / JPG) yükleyin; tüm krokiler Denetim Klasörü arşivine otomatik eklenir.')
                ->schema([
                    \Filament\Forms\Components\TextInput::make('kat_bina')
                        ->label('Kat / Bina / Bölüm Adı')
                        ->placeholder('Örn. 2. Kat İdari Bina / B Blok Üretim')
                        ->required()
                        ->maxLength(120),
                    FileUpload::make('dosya')
                        ->label('Tahliye Krokisi Dosyası (PDF / Görsel)')
                        ->disk('public')
                        ->directory(fn () => 'arsiv/tahliye-krokisi/'.($this->firma?->id ?? 0))
                        ->storeFileNamesIn('dosya_adi')
                        ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png', 'image/webp'])
                        ->maxSize(10240)
                        ->required(),
                ])
                ->action(function (array $data): void {
                    if (! $this->firma || ! \Illuminate\Support\Facades\Schema::hasTable('arsiv_dosyalari')) {
                        return;
                    }
                    $yol = (string) ($data['dosya'] ?? '');
                    \App\Models\ArsivDosya::create([
                        'firma_id' => $this->firma->id,
                        'kategori' => 'tahliye_krokisi',
                        'baslik' => 'Tahliye Krokisi — '.trim((string) $data['kat_bina']),
                        'dosya_adi' => $data['dosya_adi'] ?: basename($yol),
                        'dosya_yolu' => $yol,
                        'boyut' => Storage::disk('public')->exists($yol) ? Storage::disk('public')->size($yol) : 0,
                        'baslangic_tarihi' => now()->toDateString(),
                        'aktif' => true,
                        'asama' => \App\Models\ArsivDosya::DOSYADA,
                        'yil' => (int) now()->year,
                    ]);
                    Notification::make()->title('Ek kat/bina krokisi arşivlendi')->body((string) $data['kat_bina'])->success()->send();
                }),

            Action::make('qrOnizle')
                ->label('📱 Mobil QR')
                ->icon('heroicon-o-qr-code')
                ->color('success')
                ->outlined()
                ->visible(fn () => $this->firma !== null && filled($this->kroki()?->qrUrl()))
                ->url(fn () => (string) $this->kroki()?->qrUrl(), shouldOpenInNewTab: true),

            Action::make('pdf')
                ->label('Kroki PDF (A3/A4)')
                ->icon('heroicon-o-document-arrow-down')
                ->visible(fn () => $this->firma !== null)
                ->modalHeading('Tahliye Krokisi PDF Çıktı Ayarları (TS ISO 23601)')
                ->modalDescription('PDF, en son "Kaydet" ile kaydedilen kroki görüntüsünden üretilir. Bakan kişiye göre döndürme (0°–270°) ile krokiyi asılacağı duvara uygun yönlendirebilirsiniz.')
                ->schema([
                    \Filament\Forms\Components\Radio::make('boyut')
                        ->label('Kağıt Boyutu')
                        ->options(AcilDurumKrokisiUretici::PDF_BOYUTLAR)
                        ->default('a3')
                        ->required(),
                    \Filament\Forms\Components\Select::make('aci')
                        ->label('Plan Yönü (Bakan Kişiye Göre — TS ISO 23601)')
                        ->options(AcilDurumKrokisiUretici::PLAN_YONLERI)
                        ->default(0)
                        ->required(),
                    \Filament\Forms\Components\Toggle::make('cift_dilli')
                        ->label('Çift Dilli Çıktı (Türkçe / İngilizce başlık & lejant)')
                        ->default(false),
                    \Filament\Forms\Components\Toggle::make('qr_goster')
                        ->label('Canlı Mobil QR Kodu Ekle (Güncel Acil Ekipler, Toplanma Alanı & 112)')
                        ->default(true),
                ])
                ->action(fn (array $data) => AcilDurumKrokisiUretici::pdf($this->kroki(), [
                    'boyut' => (string) ($data['boyut'] ?? 'a3'),
                    'aci' => (int) ($data['aci'] ?? 0),
                    'cift_dilli' => (bool) ($data['cift_dilli'] ?? false),
                    'qr_goster' => (bool) ($data['qr_goster'] ?? true),
                ])),
        ];
    }

    public function arkaPlanUrl(): ?string
    {
        $yol = $this->kroki()?->arka_plan_gorseli;

        return $yol ? Storage::disk('public')->url($yol) : null;
    }
}
