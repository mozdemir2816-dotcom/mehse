<?php

namespace App\Filament\Resources\RiskDegerlendirmesis\RelationManagers;

use App\Console\Commands\RiskOneriTamamla;
use App\Console\Commands\RiskPuanTamamla;
use App\Models\RiskMaddesi;
use App\Models\Tehlike;
use App\Filament\Resources\RiskDegerlendirmesis\Pages\ExcelYukle;
use App\Models\TehlikeKategorisi;
use App\Support\GeminiRiskPuanTamamlayici;
use App\Support\NaceGrubu;
use App\Support\RiskKutuphanesi;
use App\Support\RiskSkorlama;
use App\Support\RiskTebligServisi;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use App\Support\RiskAlanTamamlama;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class MaddelerRelationManager extends RelationManager
{
    protected static string $relationship = 'maddeler';

    protected static ?string $title = 'Risk Maddeleri';

    private function hekimMi(): bool
    {
        return (bool) (Filament::auth()->user()?->hekimMi() ?? false);
    }

    public function isReadOnly(): bool
    {
        return (bool) ($this->getOwnerRecord()?->kilitliMi()) || $this->hekimMi();
    }

    protected function yontem(): string
    {
        return $this->getOwnerRecord()->yontem;
    }

    /** Değerlendirmenin firma NACE'sinden sabit grup (config/risk_nace.php); yoksa null. */
    protected function firmaNaceGrubu(): ?string
    {
        $rd = $this->getOwnerRecord();

        return NaceGrubu::bul($rd->firma_nace ?: $rd->firma?->nace_kodu);
    }

    /** Her firmada beklenen klasörler: eğitim/sağlık + genel işyeri + tüm acil durum setleri (varsayılan ve sektör). */
    protected function herFirmaKategoriAnahtarlari(): array
    {
        return collect(config('ekipman_katalogu.her_firma_riskleri', []))
            ->merge(collect(config('ekipman_katalogu.her_firma_acil_durum', []))->flatten())
            ->unique()->values()->all();
    }

    protected function ucEksenli(): bool
    {
        return RiskSkorlama::ucEksenliMi($this->yontem());
    }

    public function form(Schema $schema): Schema
    {
        $yontem = $this->yontem();
        $ucEksenli = $this->ucEksenli();
        // HAZOP puansızdır: puan alanları (olasılık / şiddet / önlem sonrası) gösterilmez.
        $hazop = $this->yontem() === 'hazop';
        // Hastane formu: puanlar dosyadaki ölçekte (Ş 40 = ölüm, ara değerler) olduğu gibi tutulur → sayısal giriş.
        $hastane = $this->getOwnerRecord()->hastaneMi();
        $puan = fn (string $alan, string $etiket, bool $zorunlu = false) => TextInput::make($alan)->label($etiket)->numeric()->step('any')->minValue(0)->required($zorunlu);
        $etiket = RiskSkorlama::eksenEtiketleri($yontem);
        $yontemBasligi = config('isg.risk_yontemleri.'.$yontem, $yontem);

        return $schema->components([
            // HAZOP senaryosunun Excel alanları (kaynak düzenle aynı): düzenlemede görünsün.
            Section::make('HAZOP senaryosu')->columns(2)->visible($hazop)->schema([
                TextInput::make('hazop.dugum')->label('Düğüm'),
                TextInput::make('hazop.parametre')->label('Parametre'),
                TextInput::make('hazop.kilavuz')->label('Kılavuz kelime'),
                TextInput::make('hazop.sapma')->label('Sapma'),
                Textarea::make('hazop.neden')->label('Olası nedenler')->rows(2),
                Textarea::make('hazop.sonuc')->label('Olası sonuçlar')->rows(2),
                Textarea::make('hazop.korumalar')->label('Doğrulanacak korumalar')->rows(2),
                Textarea::make('hazop.oneri')->label('Öneri / aksiyon')->rows(2),
                TextInput::make('hazop.oncelik')->label('Öncelik'),
                TextInput::make('hazop.kapanis')->label('Kapanış kanıtı'),
                TextInput::make('hazop.durum')->label('Durum'),
            ]),

            // 12.11.2026 karşılaştırmalı düzen: ilişki formu varsayılan 2 sütunluydu, eski Grid yalnız birine
            // sığıyor, sağ yarı boş kalıyordu → tüm bloklar columnSpanFull. Karşılaştırılan alanlar yan yana:
            // tehlike ↔ risk, mevcut önlem ↔ önerilen önlem, mevcut puan ↔ önlem sonrası puan.
            Section::make('Tanım')->compact()->columnSpanFull()->columns(['default' => 1, 'md' => 6])->schema([
                TextInput::make('sira')->label('Sıra')->numeric()->columnSpan(['md' => 1])
                    ->default(fn () => (int) ($this->getOwnerRecord()->maddeler()->max('sira') ?? 0) + 1),
                // isgsuite "Bölümler": bu değerlendirmede kullanılan + önerilen bölüm adları
                TextInput::make('bolum')->label('Bölüm / Ünite')->columnSpan(['md' => 2])
                    ->datalist(fn () => $this->getOwnerRecord()->maddeler()->whereNotNull('bolum')->distinct()->pluck('bolum')
                        ->merge(config('risk_nace.bolum_onerileri', []))->unique()->values()->all()),
                TextInput::make('faaliyet')->label('Faaliyet')->columnSpan(['md' => 3]),
                Textarea::make('tehlike')->label('Tehlike')->rows(2)->autosize()->required()->columnSpan(['md' => 3]),
                Textarea::make('risk')->label('Risk / tehlikeli durum')->rows(2)->autosize()->columnSpan(['md' => 3]),
                Textarea::make('etki_alani')->label('Etki alanı')->rows(2)->autosize()->columnSpanFull()->visible($hastane),
            ]),

            Section::make('Önlemler')->compact()->columnSpanFull()->columns(['default' => 1, 'md' => 2])->schema([
                Textarea::make('mevcut_onlem')->label('Mevcut önlemler')->rows(3)->autosize(),
                Textarea::make('oneri')->label('Önerilen önlem')->rows(3)->autosize(),
                Textarea::make('mevzuat')->label('Mevzuat dayanağı')->rows(1)->autosize()->columnSpanFull()
                    ->hint('Çıktıda önerilen önlemin altında basılır'),
                Textarea::make('aciklama')->label('Açıklama')->rows(2)->autosize()->columnSpanFull()->visible($hastane),
                Grid::make(['default' => 1, 'sm' => 3])->columnSpanFull()->schema([
                    TextInput::make('sorumlu')->label('Sorumlu'),
                    TextInput::make('termin')->label('Termin')->placeholder('gg.aa.yyyy veya "Sürekli"'),
                    Select::make('durum')->label('Durum')->options(config('isg.risk_madde_durumlari'))->default('acik'),
                ]),
            ]),

            Grid::make(['default' => 1, 'lg' => 2])->columnSpanFull()->visible(! $hazop)->schema([
                Section::make("Mevcut Risk ({$yontemBasligi})")->compact()
                    ->columns(['default' => 1, 'sm' => $ucEksenli ? 3 : 2])
                    ->afterHeader([$this->puanOzeti('')])
                    ->schema(array_values(array_filter([
                        $hastane ? $puan('olasilik', 'Olasılık (O)', true) : Select::make('olasilik')->label($etiket['olasilik'])
                            ->options(RiskSkorlama::olcek($yontem, 'olasilik'))->native(false)->required()->live(),
                        $hastane ? $puan('frekans', 'Frekans (F)', true) : ($ucEksenli ? Select::make('frekans')->label($etiket['frekans'])
                            ->options(RiskSkorlama::olcek($yontem, 'frekans'))->native(false)->required()->live() : null),
                        $hastane ? $puan('siddet', 'Şiddet (Ş)', true) : Select::make('siddet')->label($etiket['siddet'])
                            ->options(RiskSkorlama::olcek($yontem, 'siddet'))->native(false)->required()->live(),
                    ]))),

                Section::make('Önlem Sonrası (Rezidüel)')->compact()
                    ->columns(['default' => 1, 'sm' => $ucEksenli ? 3 : 2])
                    ->afterHeader([$this->puanOzeti('son_')])
                    ->footer($hastane ? [] : [
                        Text::make('Boş bırakılan olasılık 1, diğerleri önlem öncesindeki değer kabul edilir.')->color('gray')->size('xs'),
                    ])
                    ->schema(array_values(array_filter([
                        $hastane ? $puan('son_olasilik', 'Olasılık (O)') : Select::make('son_olasilik')->label($etiket['olasilik'])
                            ->options(RiskSkorlama::olcek($yontem, 'olasilik'))->native(false)->default(1)->live(),
                        $hastane ? $puan('son_frekans', 'Frekans (F)') : ($ucEksenli ? Select::make('son_frekans')->label($etiket['frekans'])
                            ->options(RiskSkorlama::olcek($yontem, 'frekans'))->native(false)->live() : null),
                        $hastane ? $puan('son_siddet', 'Şiddet (Ş)') : Select::make('son_siddet')->label($etiket['siddet'])
                            ->options(RiskSkorlama::olcek($yontem, 'siddet'))->native(false)->live(),
                    ]))),
            ]),

            Section::make('Maruziyet ve analitik')->compact()->collapsible()->collapsed()->columnSpanFull()
                ->description('Etkilenenler, tehlike türü, maruz kalan kişi sayısı')
                ->columns(['default' => 1, 'md' => 4])->schema([
                    Toggle::make('etkilenen_calisan')->label('Çalışanlar etkilenir')->default(true),
                    Toggle::make('etkilenen_diger')->label('Taşeron / ziyaretçi etkilenir'),
                    // Tehlike ve Risk Analitiği: tür boşsa metinden tahmin edilir; dominans = puan × maruz kişi
                    Select::make('tehlike_turu')->label('Tehlike türü')->placeholder('Otomatik (metinden tahmin)')
                        ->options(collect(config('risk_nace.tehlike_turleri'))->map(fn ($t) => $t['ad'])->all()),
                    TextInput::make('maruz_kisi')->label('Maruz kalan kişi sayısı')->numeric()->minValue(0)->maxValue(100000),
                ]),
        ]);
    }

    /**
     * Bölüm başlığında canlı "Puan 270 · Yüksek Risk" rozeti (kaydetmeden görünür). Hastane formu kendi
     * harf ölçeğini kullanır, orada gösterilmez. Önlem sonrasında boş eksen modeldeki varsayımla hesaplanır.
     */
    private function puanOzeti(string $on): Text
    {
        $yontem = $this->yontem();
        $hesap = function (Get $get) use ($on, $yontem): array {
            $o = $get($on.'olasilik');
            $f = $get($on.'frekans');
            $s = $get($on.'siddet');
            if ($on === 'son_') {
                $s = filled($s) ? $s : $get('siddet');
                $f = filled($f) ? $f : $get('frekans');
                $o = filled($o) ? $o : (filled($get('olasilik')) ? RiskMaddesi::varsayilanSonOlasilik(
                    $yontem, (float) $get('olasilik'), filled($f) ? (float) $f : null, filled($s) ? (float) $s : null) : null);
            }

            return RiskSkorlama::hesapla($yontem, filled($o) ? (float) $o : null, filled($s) ? (float) $s : null, filled($f) ? (float) $f : null);
        };

        return Text::make(function (Get $get) use ($hesap): string {
            $h = $hesap($get);

            return $h['puan'] ? 'Puan '.rtrim(rtrim(number_format((float) $h['puan'], 1, ',', ''), '0'), ',').' · '.$h['duzey'] : 'Puan —';
        })
            ->badge()
            ->color(fn (Get $get) => ($p = $hesap($get)['puan']) ? static::rozetRengi(RiskSkorlama::bant($yontem, (float) $p)['renk']) : 'gray')
            ->visible(! $this->getOwnerRecord()->hastaneMi());
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('sira')->label('#')->sortable()->width(48),
                TextColumn::make('bolum')->label('Bölüm')->searchable()->placeholder('—')->toggleable()->extraCellAttributes(['style' => 'min-width: 9rem; white-space: normal;']),
                TextColumn::make('tehlike')->label('Tehlike')->searchable()->wrap()
                    ->extraHeaderAttributes(['style' => 'min-width: 24rem;'])
                    ->extraCellAttributes(['style' => 'min-width: 24rem; white-space: normal;']),
                TextColumn::make('hazop.kilavuz')->label('Kılavuz')->placeholder('—')
                    ->visible(fn (): bool => $this->yontem() === 'hazop'),
                TextColumn::make('hazop.sonuc')->label('Olası sonuçlar')->wrap()->limit(60)->placeholder('—')
                    ->visible(fn (): bool => $this->yontem() === 'hazop'),
                TextColumn::make('puan')->label('Puan')->badge()->alignCenter()
                    ->color(fn (RiskMaddesi $r) => static::rozetRengi($r->rengi()))
                    ->formatStateUsing(fn ($state, RiskMaddesi $r) => $state ? "{$state} · {$r->duzey}" : '—')
                    ->visible(fn (): bool => $this->yontem() !== 'hazop'),
                TextColumn::make('son_puan')->label('Rezidüel')->alignCenter()->placeholder('—')
                    ->formatStateUsing(fn ($state, RiskMaddesi $r) => $state ? "{$state} · {$r->son_duzey}" : '—')
                    ->visible(fn (): bool => $this->yontem() !== 'hazop'),
                TextColumn::make('kontrol_hiyerarsisi')->label('Kontrol')->badge()->alignCenter()
                    ->state(function (RiskMaddesi $r): string {
                        $h = \App\Models\RiskDegerlendirmesi::kontrolHiyerarsisiTahmin($r->oneri);

                        return \App\Models\SahaBulgusu::KONTROL_HIYERARSISI_KISA[$h] ?? 'İdari';
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'Eliminasyon', 'İkame' => 'success',
                        'Mühendislik' => 'info',
                        'İdari' => 'warning',
                        default => 'gray',
                    })
                    ->toggleable(),
                TextColumn::make('termin')->label('Termin')->placeholder('—')->toggleable()
                    ->formatStateUsing(fn ($state) => \App\Support\TerminBicimi::goster($state)),
                TextColumn::make('durum')->label('Durum')->badge()
                    ->formatStateUsing(fn (string $state) => config('isg.risk_madde_durumlari.'.$state, $state))
                    ->color(fn (string $state) => match ($state) {
                        'kapali' => 'success', 'devam' => 'warning', default => 'danger',
                    }),
            ])
            ->filters([
                SelectFilter::make('durum')->label('Durum')->options(config('isg.risk_madde_durumlari')),
                SelectFilter::make('bolum')->label('Bölüm')
                    ->options(fn () => $this->getOwnerRecord()->maddeler()->whereNotNull('bolum')->where('bolum', '!=', '')->distinct()->orderBy('bolum')->pluck('bolum', 'bolum')->all()),
                SelectFilter::make('duzey')->label('Risk Düzeyi')
                    ->visible(fn (): bool => $this->yontem() !== 'hazop')
                    ->options(fn () => $this->getOwnerRecord()->maddeler()->whereNotNull('duzey')->where('duzey', '!=', '')->distinct()->pluck('duzey', 'duzey')->all()),
                // 08.11.2026: boş alanlı maddeleri süz — elle doldurmak için.
                SelectFilter::make('bos_alan')->label('Boş alan')->visible(fn (): bool => $this->yontem() !== 'hazop')
                    ->options(RiskAlanTamamlama::bosAlanSecenekleri(mevzuat: true))
                    ->query(fn (Builder $query, array $data): Builder => RiskAlanTamamlama::bosAlanSuz($query, $data['value'] ?? null, RiskSkorlama::ucEksenliMi($this->yontem()))),
            ])
            ->headerActions([
                CreateAction::make()->label('Risk Maddesi Ekle')->modalWidth(Width::SixExtraLarge)
                    ->stickyModalHeader()->stickyModalFooter(),
                Action::make('kutuphanedenAktar')
                    ->label('Kütüphaneden Toplu Ekle')->icon('heroicon-o-book-open')->color('gray')
                    ->visible(fn () => ! $this->hekimMi() && ! $this->getOwnerRecord()->kilitliMi())
                    ->modalDescription('Birden fazla tehlike seçip tek seferde ekleyebilirsiniz (ör. yeni makine/ekipman geldiğinde ilgili tüm maddeler). Puan/önlem AI önerisi burada çalışmaz — eklendikten sonra "Eksik Puan/Önlemleri AI ile Tamamla" ile toplu tamamlayabilirsiniz.')
                    ->schema([
                        // 01.11.2026: ekipman/klasör seçince tüm maddeleri gelir (yeni makine geldiğinde tek tek seçmeye gerek yok).
                        Select::make('kategori_idler')->label('Ekipman / klasörün tüm maddeleri')
                            ->options(fn () => TehlikeKategorisi::query()->uygun($this->yontem(), $this->firmaNaceGrubu())
                                ->orWhere(fn ($q) => $q->whereNull('yontem')->where(fn ($w) => $w->where('anahtar', 'like', 'ekipman_%')->orWhere('anahtar', 'like', 'atolye_%')
                                    ->orWhereIn('anahtar', $this->herFirmaKategoriAnahtarlari())))
                                ->withCount('tehlikeler')->orderBy('ad')->get()
                                ->filter(fn (TehlikeKategorisi $k) => $k->tehlikeler_count > 0)
                                ->mapWithKeys(fn (TehlikeKategorisi $k) => [$k->id => $k->ad.' ('.$k->tehlikeler_count.' madde)']))
                            ->multiple()->searchable()
                            ->helperText('Analizde zaten bulunan kütüphane maddeleri tekrar eklenmez.'),
                        Select::make('tehlike_idler')->label('Tek tek tehlikeler')
                            ->options(fn () => Tehlike::query()->with('kategori')
                                ->whereHas('kategori', fn ($q) => $q->uygun($this->yontem(), $this->firmaNaceGrubu())
                                    ->orWhere(fn ($x) => $x->whereNull('yontem')->whereIn('anahtar', $this->herFirmaKategoriAnahtarlari())))
                                ->get()
                                ->mapWithKeys(fn (Tehlike $t) => [$t->id => "[{$t->kategori->ad}] ".Str::limit($t->tehlike, 70)]))
                            ->multiple()
                            ->searchable()
                            ->requiredWithout('kategori_idler'),
                    ])
                    ->action(function (array $data): void {
                        if ($this->getOwnerRecord()->kilitliMi()) {
                            Notification::make()->title('Kilitli risk değerlendirmesine madde eklenemez')->danger()->send();

                            return;
                        }
                        $idler = collect($data['tehlike_idler'] ?? [])
                            ->merge(Tehlike::whereIn('tehlike_kategorisi_id', $data['kategori_idler'] ?? [])->orderBy('tehlike_kategorisi_id')->orderBy('kod')->pluck('id'))
                            ->map(fn ($id) => (int) $id)->unique()
                            // Analizde zaten olan kütüphane maddesi mükerrer eklenmez.
                            ->diff($this->getOwnerRecord()->maddeler()->whereNotNull('tehlike_id')->pluck('tehlike_id')->map(fn ($id) => (int) $id))
                            ->values();
                        $tehlikeler = Tehlike::whereIn('id', $idler)->get()->keyBy('id');
                        $sira = (int) ($this->getOwnerRecord()->maddeler()->max('sira') ?? 0);
                        $satirlar = [];

                        foreach ($idler as $id) {
                            $t = $tehlikeler->get($id);

                            if (! $t) {
                                continue;
                            }

                            // Kütüphane maddesinin tüm alanları (HAZOP, O/F/Ş, son puanlar, tehlike_id) taşınır.
                            $sira++;
                            $satirlar[] = array_merge(
                                collect(RiskKutuphanesi::maddeyeCevir($t, $this->getOwnerRecord()->yontem))->except('anahtar', 'kaynak')->all(),
                                [
                                    'risk_degerlendirmesi_id' => $this->getOwnerRecord()->id,
                                    'sira' => $sira,
                                    'durum' => 'acik',
                                ],
                            );
                        }

                        if ($satirlar === []) {
                            Notification::make()->title('Eklenecek yeni tehlike yok')->body('Seçilenler analizde zaten var.')->warning()->send();

                            return;
                        }

                        foreach ($satirlar as $satir) {
                            RiskMaddesi::create($satir);
                        }
                        $this->getOwnerRecord()->pdfOnbellegiTemizle();
                        $this->getOwnerRecord()->saveQuietly();

                        Notification::make()
                            ->title(count($satirlar).' risk maddesi eklendi')
                            ->body('Puanları girmek veya AI ile tamamlamak için "Eksik Puan/Önlemleri AI ile Tamamla" butonunu kullanabilirsiniz.')
                            ->success()->send();
                    }),
                // Eski değerlendirmeyi koruyup yeni ekipman/madde geldiğinde Excel'den üstüne ekler.
                Action::make('excelleEkle')
                    ->label("Excel'den Toplu Ekle")->icon('heroicon-o-arrow-up-tray')->color('gray')
                    ->visible(fn () => ! $this->hekimMi() && ! $this->getOwnerRecord()->kilitliMi())
                    ->url(fn () => ExcelYukle::getUrl(['degerlendirme' => $this->getOwnerRecord()->id])),
                Action::make('yukseklerdenDofAc')
                    ->label('Yüksek Risklerden DÖF Aç')
                    ->icon('heroicon-o-clipboard-document-check')
                    ->color('warning')
                    ->visible(fn () => ! $this->hekimMi())
                    ->requiresConfirmation()
                    ->modalHeading('Yüksek / Çok Yüksek Risklerden Kapalı Devre DÖF Oluştur')
                    ->modalDescription('Bu değerlendirmedeki açık Yüksek ve Çok Yüksek risk maddeleri için (daha önce DÖF açılmamışsa) otomatik Saha Bulgusu / DÖF kaydı oluşturulur. DÖF kapatıldığında risk maddesi de otomatik "Kapandı" olarak güncellenir.')
                    ->action(function (): void {
                        abort_if($this->hekimMi(), 403);
                        $rd = $this->getOwnerRecord();
                        $mevcutIdler = \App\Models\SahaBulgusu::query()
                            ->where('firma_id', $rd->firma_id)
                            ->where('kaynak_tablo', 'risk_maddeleri')
                            ->pluck('kaynak_kayit_id')
                            ->map(fn ($id) => (int) $id)
                            ->all();

                        $olusturulan = 0;
                        foreach ($rd->maddeler()->where('durum', '!=', 'kapali')->get() as $m) {
                            if (in_array((int) $m->id, $mevcutIdler, true)) {
                                continue;
                            }
                            if (! in_array($m->duzeyKisa(), ['ÇY', 'YK', 'KR'], true)) {
                                continue;
                            }
                            static::riskMaddesindenDofKaydet($m);
                            $olusturulan++;
                        }

                        Notification::make()
                            ->title($olusturulan ? "{$olusturulan} yüksek risk için DÖF oluşturuldu" : 'Yeni DÖF açılacak açık yüksek risk yok')
                            ->body($olusturulan ? 'Saha Bulguları / DÖF ekranından takip edebilir, kapattığınızda risk maddesinin otomatik kapandığını görebilirsiniz.' : 'Tüm yüksek risklerin DÖF kaydı zaten mevcut.')
                            ->color($olusturulan ? 'success' : 'info')
                            ->send();
                    }),
                Action::make('yuksekleriTebligEt')
                    ->label('Yüksek Riskleri İşverene Tebliğ Et')
                    ->icon('heroicon-o-paper-airplane')
                    ->color('danger')
                    ->visible(fn () => ! $this->hekimMi() && $this->getOwnerRecord()->firma !== null)
                    ->requiresConfirmation()
                    ->modalHeading('Yüksek / Çok Yüksek Riskleri İşverene Tebliğ Et')
                    ->modalDescription('Bu değerlendirmedeki açık Yüksek ve Çok Yüksek risk maddeleri (SHA-256 içerik özeti ve IP/zaman damgasıyla) işverenin resmi Tebliğ Kutusu\'na gönderilir.')
                    ->modalSubmitActionLabel('Resmi Tebliğ Gönder')
                    ->action(function (): void {
                        abort_if($this->hekimMi(), 403);
                        $kullanici = auth()->user();
                        if (! $kullanici instanceof \App\Models\User) {
                            return;
                        }

                        $rd = $this->getOwnerRecord();
                        $yuksekler = $rd->maddeler()
                            ->where('durum', '!=', 'kapali')
                            ->orderByDesc('puan')
                            ->get()
                            ->filter(fn (RiskMaddesi $m) => in_array($m->duzeyKisa(), ['ÇY', 'YK', 'KR'], true))
                            ->values();

                        if ($yuksekler->isEmpty()) {
                            Notification::make()
                                ->title('Tebliğ edilecek açık yüksek/çok yüksek risk maddesi bulunmuyor')
                                ->warning()
                                ->send();

                            return;
                        }

                        $teblig = RiskTebligServisi::gonder($rd, $kullanici, $yuksekler, request());

                        Notification::make()
                            ->title($yuksekler->count().' yüksek risk işverene tebliğ edildi ('.$teblig->teblig_no.')')
                            ->body('SHA-256 doğrulama özeti ve IP logu kaydedildi.')
                            ->success()
                            ->send();
                    }),
                Action::make('bosOnerileriDoldur')
                    ->label('Boş Önerileri AI ile Doldur')
                    ->icon('heroicon-o-sparkles')
                    ->color('primary')
                    // Arka planda çalıştığı için kalan sayı rozetle izlenir (tablo da kendiliğinden yenilenir).
                    ->badge(fn () => $this->bosOneriSayisi() ?: null)
                    ->tooltip(fn () => $this->bosOneriSayisi() ? $this->bosOneriSayisi().' maddenin önerisi hâlâ boş' : 'Tüm önerileri dolu')
                    ->visible(fn () => ! $this->hekimMi() && ! $this->getOwnerRecord()->kilitliMi() && GeminiRiskPuanTamamlayici::aktifMi())
                    ->requiresConfirmation()
                    ->modalDescription(fn () => 'Bu rapordaki önerisi (düzeltici/önleyici faaliyet) boş '.RiskOneriTamamla::bosOneriSorgusu()->where('risk_degerlendirmesi_id', $this->getOwnerRecord()->id)->count().' madde sıraya alınır; arka planda dakikada 25 madde yapay zekâ ile doldurulur. Dolu önerilere dokunulmaz. Sayfayı birkaç dakika sonra yenileyin.')
                    ->action(function (): void {
                        $bos = RiskOneriTamamla::bosOneriSorgusu()->where('risk_degerlendirmesi_id', $this->getOwnerRecord()->id)->count();

                        if (! $bos) {
                            Notification::make()->title('Önerisi boş madde yok')->success()->send();

                            return;
                        }

                        RiskOneriTamamla::oncelikliyeAl($this->getOwnerRecord()->id);

                        Notification::make()
                            ->title($bos.' madde sıraya alındı')
                            ->body('Yaklaşık '.max(1, (int) ceil($bos / 25)).'-'.max(2, (int) ceil($bos / 25) * 2).' dakika içinde dolar; sayfayı yenileyerek takip edin.')
                            ->success()->send();
                    }),
                Action::make('eksikPuanlariTamamla')
                    ->label('Eksik Alanları AI ile Tamamla')
                    ->icon('heroicon-o-sparkles')
                    ->color('gray')
                    ->badge(fn () => $this->eksikPuanSayisi() ?: null)
                    ->visible(fn () => ! $this->hekimMi() && ! $this->getOwnerRecord()->kilitliMi() && GeminiRiskPuanTamamlayici::aktifMi() && in_array($this->getOwnerRecord()->yontem, ['fine_kinney', 'matris_5x5'], true))
                    ->requiresConfirmation()
                    ->modalDescription(fn () => 'Eksik alanı olan '.$this->eksikPuanSayisi().' madde yapay zekâ ile tamamlanır: risk tanımı, mevcut önlem, öneri (düzeltici/önleyici faaliyet), mevzuat dayanağı, rol bazlı sorumlu, Olasılık / '.($this->ucEksenli() ? 'Frekans / ' : '').'Şiddet ve önlem sonrası puanlar. Termin risk düzeyine göre (Derhal / 1 Ay / 3 Ay / Sürekli-Rutin) atanır. Yalnız BOŞ alanlar dolar, yazdıklarınıza dokunulmaz. Dolan alanlar Risk Kütüphanesindeki karşılığına da kaydedilir — bir sonraki analizde dolu gelir. İlk '.RiskPuanTamamla::PARTI.' madde hemen, kalanı arka planda dakikada '.RiskPuanTamamla::PARTI.' madde işlenir.')
                    ->action(function (): void {
                        @set_time_limit(app()->runningInConsole() ? 0 : 300);
                        GeminiRiskPuanTamamlayici::devreyiSifirla();
                        $rd = $this->getOwnerRecord();
                        $toplam = $this->eksikPuanSayisi();
                        RiskPuanTamamla::denemeleriSifirla($rd->id);

                        if (! $toplam) {
                            Notification::make()->title('Eksik alanı olan madde yok')->success()->send();

                            return;
                        }

                        // 25 madde tek istekte — madde başına istek ücretsiz kotayı birkaç maddede bitiriyordu.
                        $tamamlanan = RiskPuanTamamla::isle($rd);
                        $kalan = $this->eksikPuanSayisi();

                        if ($kalan > 0) {
                            RiskPuanTamamla::oncelikliyeAl($rd->id);
                        }
                        $rd->pdfOnbellegiTemizle();
                        $rd->saveQuietly();

                        $bildirim = Notification::make()->title($tamamlanan
                            ? "✓ {$tamamlanan} adet maddenin eksik alanları (öneri, mevzuat, ".($this->ucEksenli() ? 'Fine-Kinney ' : '').'puan, sorumlu, termin) yapay zekâ ile mevzuata uygun olarak tamamlandı ve kütüphaneye kaydedildi'
                            : 'Yapay zekâ şu an yanıt vermedi');

                        match (true) {
                            $tamamlanan && $kalan => $bildirim->body("Kalan {$kalan} madde arka planda tamamlanıyor (dakikada ".RiskPuanTamamla::PARTI." madde); tablo kendiliğinden yenilenir.")->success(),
                            $tamamlanan > 0 => $bildirim->success(),
                            default => $bildirim->body('Kota / yoğunluk olabilir. '.$kalan.' madde kuyruğa alındı; arka planda denenecek.')->warning(),
                        };
                        $bildirim->send();
                    }),
            ])
            ->recordActions([
                Action::make('tebligEt')
                    ->label('Tebliğ Et')
                    ->icon('heroicon-o-paper-airplane')
                    ->color('danger')
                    ->visible(fn (RiskMaddesi $record) => ! $this->hekimMi() && $this->getOwnerRecord()->firma !== null && in_array($record->duzeyKisa(), ['ÇY', 'YK', 'KR'], true))
                    ->requiresConfirmation()
                    ->modalHeading('Risk Maddesini İşverene Tebliğ Et')
                    ->modalDescription('Bu risk maddesi SHA-256 içerik özeti ve zaman damgasıyla işverenin resmi Tebliğ Kutusu\'na gönderilir.')
                    ->action(function (RiskMaddesi $record): void {
                        abort_if($this->hekimMi(), 403);
                        $kullanici = auth()->user();
                        if (! $kullanici instanceof \App\Models\User) {
                            return;
                        }

                        $teblig = RiskTebligServisi::gonder($this->getOwnerRecord(), $kullanici, collect([$record]), request());

                        Notification::make()
                            ->title('Madde işverene tebliğ edildi ('.$teblig->teblig_no.')')
                            ->success()
                            ->send();
                    }),
                Action::make('dofOlustur')
                    ->label('DÖF Aç')
                    ->icon('heroicon-o-clipboard-document-check')
                    ->color('warning')
                    ->visible(fn (RiskMaddesi $record) => ! $this->hekimMi() && $record->durum !== 'kapali')
                    ->action(function (RiskMaddesi $record): void {
                        abort_if($this->hekimMi(), 403);
                        $var = \App\Models\SahaBulgusu::query()
                            ->where('firma_id', $record->riskDegerlendirmesi?->firma_id)
                            ->where('kaynak_tablo', 'risk_maddeleri')
                            ->where('kaynak_kayit_id', $record->id)
                            ->first();

                        if ($var) {
                            Notification::make()->title('Bu madde için DÖF zaten açık ('.$var->bulgu_no.')')->info()->send();

                            return;
                        }

                        $bulgu = static::riskMaddesindenDofKaydet($record);
                        Notification::make()
                            ->title('Kapalı devre DÖF oluşturuldu ('.$bulgu->bulgu_no.')')
                            ->body('Bu DÖF kapatıldığında risk maddesi de otomatik kapatılır.')
                            ->success()
                            ->send();
                    }),
                EditAction::make()->modalWidth(Width::SixExtraLarge)
                    ->stickyModalHeader()->stickyModalFooter(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([DeleteBulkAction::make()]),
            ])
            ->defaultSort('sira')
            ->poll(fn () => $this->bosOneriSayisi() || RiskPuanTamamla::kuyruktaMi($this->getOwnerRecord()->id) ? '45s' : null)
            ->reorderable('sira');
    }

    /** Eksik alanı olan madde sayısı (RiskAlanTamamlama) — "Eksik Alanlar" rozeti ve sayaç. */
    private function eksikPuanSayisi(): int
    {
        return in_array($this->getOwnerRecord()->yontem, ['fine_kinney', 'matris_5x5'], true)
            ? RiskPuanTamamla::eksikSorgu($this->getOwnerRecord())->count()
            : 0;
    }

    /** Bu değerlendirmede önerisi (düzeltici/önleyici faaliyet) hâlâ boş madde sayısı. */
    private function bosOneriSayisi(): int
    {
        return RiskOneriTamamla::bosOneriSorgusu()->where('risk_degerlendirmesi_id', $this->getOwnerRecord()->id)->count();
    }

    /**
     * Bir risk maddesinden kapalı devre Saha Bulgusu / DÖF kaydı üretir.
     * DÖF kapatıldığında SahaBulgusu::updated() hook'u bu risk maddesini de otomatik kapatır.
     */
    public static function riskMaddesindenDofKaydet(RiskMaddesi $m): \App\Models\SahaBulgusu
    {
        $rd = $m->riskDegerlendirmesi;
        $kisa = $m->duzeyKisa();
        $oncelik = match ($kisa) {
            'ÇY', 'KR' => 'kritik',
            'YK' => 'yuksek',
            'ÖN', 'OD' => 'orta',
            default => 'dusuk',
        };
        [$olasilik, $siddet] = \App\Models\SahaBulgusu::onceliktenRisk($oncelik);

        $termin = null;
        if (filled($m->termin) && preg_match('/^(\d{2})\.(\d{2})\.(\d{4})$/', trim((string) $m->termin), $tm)) {
            $termin = "{$tm[3]}-{$tm[2]}-{$tm[1]}";
        } else {
            $termin = match ($oncelik) {
                'kritik' => now()->addDays(3)->toDateString(),
                'yuksek' => now()->addDays(14)->toDateString(),
                'orta' => now()->addDays(30)->toDateString(),
                default => now()->addDays(60)->toDateString(),
            };
        }

        return \App\Models\SahaBulgusu::create([
            'firma_id' => $rd?->firma_id,
            'kaynak' => 'risk_maddesi',
            'kaynak_tablo' => 'risk_maddeleri',
            'kaynak_kayit_id' => $m->id,
            'kaynak_sira' => $m->sira,
            'bolum' => $m->bolum ?: 'Genel',
            'gozlem_konumu' => $m->faaliyet ?: ($rd?->proje_adi ?: 'İşyeri Geneli'),
            'kategori' => 'Risk Değerlendirmesi ('.($rd?->belge_no ?: 'RD').')',
            'tehlike' => Str::limit((string) $m->tehlike, 240),
            'uygunsuzluk' => trim((string) $m->tehlike.(filled($m->risk) ? ' — '.$m->risk : '')),
            'mevcut_onlemler' => $m->mevcut_onlem,
            'yasal_gerekce' => $m->mevzuat ?: '6331 Sayılı İSG Kanunu Md. 10',
            'olasilik' => $olasilik,
            'siddet' => $siddet,
            'oncelik' => $oncelik,
            'kontrol_hiyerarsisi' => \App\Models\RiskDegerlendirmesi::kontrolHiyerarsisiTahmin($m->oneri),
            'hedef_olasilik' => 1,
            'hedef_siddet' => max(1, min(5, $siddet - 1)),
            'aksiyon' => $m->oneri ?: 'Risk değerlendirmesinde belirtilen kontrol önlemi uygulanacaktır.',
            'sorumlu' => $m->sorumluMetni(),
            'termin' => $termin,
            'durum' => 'acik',
            'kaydeden' => auth()->user()?->name ?? 'Sistem',
        ]);
    }

    private static function rozetRengi(string $hex): string
    {
        return match (strtolower($hex)) {
            '#7f1d1d', '#dc2626', '#ff0000' => 'danger',
            '#f59e0b', '#ffc000', '#ffff00' => 'warning',
            '#84cc16', '#22c55e', '#92d050' => 'success',
            '#00b0f0' => 'info',
            default => 'gray',
        };
    }
}
