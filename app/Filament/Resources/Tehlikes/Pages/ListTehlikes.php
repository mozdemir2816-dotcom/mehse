<?php

namespace App\Filament\Resources\Tehlikes\Pages;

use App\Filament\Resources\Tehlikes\TehlikeResource;
use App\Support\FineKinneyKutuphaneIceAktarici;
use App\Support\TehlikeExcelIceAktarici;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Enums\Width;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ListTehlikes extends ListRecords
{
    protected static string $resource = TehlikeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ActionGroup::make([
            Action::make('excelSablon')
                ->label('Excel Şablonu İndir')
                ->icon('heroicon-o-document-arrow-down')
                ->action(fn () => TehlikeExcelIceAktarici::sablonIndir()),

            Action::make('excelYukle')
                ->label('Toplu Kütüphane Yükle')
                ->icon('heroicon-o-arrow-up-tray')
                ->visible(fn (): bool => (bool) auth()->user()?->sahipMi())
                ->modalDescription('İlk satır başlık kabul edilir. "Kategori" mevcut değilse otomatik oluşturulur — böylece "Kazı Çalışmaları", "Cam Üretimi" gibi yeni iş/sektör kategorilerini de bu yolla ekleyebilirsiniz. Aynı kategoride aynı tehlike metni tekrar yüklenirse üzerine güncellenir.')
                ->modalSubmitActionLabel('Yükle')
                ->schema([
                    FileUpload::make('dosya')
                        ->label('Excel / CSV dosyası')
                        ->disk('local')
                        ->directory('excel-ice-aktarim')
                        ->acceptedFileTypes([
                            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                            'application/vnd.ms-excel',
                            'text/csv',
                        ])
                        ->maxSize(20480)
                        ->required()
                        ->helperText('Beklenen sütunlar (şablonu indirin): '.implode(', ', TehlikeExcelIceAktarici::SABLON_BASLIKLARI)),
                    \Filament\Forms\Components\Toggle::make('yeni_klasor')
                        ->label('Benzer klasör olsa da yeni klasör aç')
                        ->helperText('Kapalıyken: dosyadaki klasör adı kütüphanede yoksa ama aynı ekipman / iş için benzer bir klasör varsa (ör. "manito" ↔ "Manitou / teleskopik yükleyici") o satırlar yüklenmez, benzer klasörler gösterilir.')
                        ->default(false),
                ])
                ->action(function (array $data): void {
                    abort_unless(auth()->user()?->sahipMi(), 403);
                    $yol = Storage::disk('local')->path($data['dosya']);

                    try {
                        $sonuc = TehlikeExcelIceAktarici::iceAktar($yol, (bool) ($data['yeni_klasor'] ?? false));
                    } catch (Throwable $e) {
                        Storage::disk('local')->delete($data['dosya']);
                        Notification::make()->title('Dosya okunamadı')->body($e->getMessage())->danger()->send();

                        return;
                    }

                    // Şablon sütunları (Kategori + Tehlike) yoksa dosya büyük olasılıkla hazır bir
                    // Fine-Kinney risk analizidir (İ/F/Ş sütunlu): onu Fine-Kinney aktarıcısıyla dene.
                    if ($sonuc['basarili'] === 0 && $sonuc['cakisma'] === 0 && empty($sonuc['benzerKlasorler'])) {
                        try {
                            $fk = FineKinneyKutuphaneIceAktarici::iceAktar($yol);
                        } catch (Throwable $e) {
                            $fk = ['basarili' => 0];
                        }

                        if ($fk['basarili'] > 0) {
                            Storage::disk('local')->delete($data['dosya']);
                            Notification::make()
                                ->title($fk['basarili'].' tehlike Fine-Kinney risk analizi olarak kütüphaneye eklendi/güncellendi'
                                    .($fk['yeniKategori'] > 0 ? ' ('.$fk['yeniKategori'].' yeni kategori)' : ''))
                                ->success()->send();

                            return;
                        }
                    }

                    Storage::disk('local')->delete($data['dosya']);

                    $baslik = $sonuc['basarili'].' tehlike eklendi/güncellendi';
                    if ($sonuc['yeniKategori'] > 0) {
                        $baslik .= ' ('.$sonuc['yeniKategori'].' yeni kategori oluşturuldu)';
                    }
                    if ($sonuc['cakisma'] > 0) {
                        $baslik .= ' — '.$sonuc['cakisma'].' madde mevcuda çok benzediği için "Kütüphane Çakışmaları" sayfasına ayrıldı';
                    }

                    $bildirim = Notification::make()->title($baslik);
                    $govde = [];

                    // Aynı ekipman / iş için klasör zaten var: o satırlar yüklenmedi (13.11.2026).
                    foreach ($sonuc['benzerKlasorler'] ?? [] as $dosyadaki => $benzerler) {
                        $govde[] = '"'.$dosyadaki.'" klasörü kütüphanede yok ama benzerleri var: '.implode(' · ', $benzerler)
                            .'. Bu satırlar YÜKLENMEDİ — Kategori sütununu mevcut klasörün adıyla değiştirip tekrar yükleyin ya da "Benzer klasör olsa da yeni klasör aç"ı işaretleyin.';
                    }

                    if ($sonuc['hatalar']) {
                        $govde[] = implode("\n", array_slice($sonuc['hatalar'], 0, 10));
                    }

                    if ($govde) {
                        $bildirim->body(implode("\n\n", $govde));
                    }

                    if (! empty($sonuc['benzerKlasorler'])) {
                        $bildirim->warning()->persistent()->send();

                        return;
                    }

                    $sonuc['basarili'] > 0 || $sonuc['cakisma'] > 0 ? $bildirim->success()->send() : $bildirim->danger()->send();
                }),

            Action::make('fineKinneyYukle')
                ->label('Fine-Kinney Aktar')
                ->icon('heroicon-o-table-cells')
                ->visible(fn (): bool => (bool) auth()->user()?->sahipMi())
                ->modalDescription('Sektörel bir Fine-Kinney risk analizi Excel\'i (ör. "İnşaat İSG Risk Analizi ve Fine-Kinney Programı"). Başlık satırı ve sütunlar otomatik bulunur; "Faaliyet Alanı / Ana Kategori" değeri kütüphane kategorisi olur, Olasılık / Frekans / Şiddet de yüklenir. Risk Sihirbazı → Manuel Seçim\'de kategoriye göre süzüp ilgili maddeleri seçersiniz. Aynı kategoride aynı tehlike tekrar yüklenirse güncellenir.')
                ->modalSubmitActionLabel('Yükle')
                ->schema([
                    FileUpload::make('dosya')
                        ->label('Fine-Kinney Excel dosyası')
                        ->disk('local')
                        ->directory('excel-ice-aktarim')
                        ->acceptedFileTypes([
                            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                            'application/vnd.ms-excel',
                        ])
                        ->maxSize(20480)
                        ->required()
                        ->helperText('Olasılık, Frekans ve Şiddet sütunları bulunan risk tablosu. Büyük dosyalarda yükleme birkaç dakika sürebilir.'),
                ])
                ->action(function (array $data): void {
                    abort_unless(auth()->user()?->sahipMi(), 403);
                    $yol = Storage::disk('local')->path($data['dosya']);

                    try {
                        $sonuc = FineKinneyKutuphaneIceAktarici::iceAktar($yol);
                    } catch (Throwable $e) {
                        Storage::disk('local')->delete($data['dosya']);
                        Notification::make()->title('Dosya okunamadı')->body($e->getMessage())->danger()->send();

                        return;
                    }

                    Storage::disk('local')->delete($data['dosya']);

                    if ($sonuc['basarili'] === 0) {
                        Notification::make()->title('Madde bulunamadı')
                            ->body($sonuc['hatalar'][0] ?? 'Dosyada tanınabilir bir Fine-Kinney risk tablosu yok.')
                            ->danger()->send();

                        return;
                    }

                    $baslik = $sonuc['basarili'].' tehlike kütüphaneye eklendi/güncellendi';
                    if ($sonuc['yeniKategori'] > 0) {
                        $baslik .= ' ('.$sonuc['yeniKategori'].' yeni kategori)';
                    }

                    Notification::make()->title($baslik)->success()->send();
                }),

                // 12.11.2026: eksik alanları Gemini sohbetiyle elle doldurma (API kotasına takılmadan).
                Action::make('eksikExcelIndir')
                    ->label('Eksikleri Excel indir (Gemini ile doldurmak için)')
                    ->icon('heroicon-o-table-cells')
                    ->modalHeading('Eksik kütüphane maddelerini indir')
                    ->modalDescription(fn () => \App\Support\KutuphaneEksikExcel::eksikSorgu()->count().' maddede boş alan var (mevcut önlem hariç). Gemini sohbeti tek seferde ~100 satırı rahat işler; dosyayı parça parça indirin. Dosyadaki "Gemini istemi" sayfasında adımlar ve yapıştırılacak metin var.')
                    ->modalSubmitActionLabel('İndir')
                    ->schema([
                        \Filament\Forms\Components\Select::make('boyut')->label('Parça büyüklüğü (satır)')
                            ->options([50 => '50', 100 => '100', 200 => '200', 300 => '300', 500 => '500', 1000 => '1000'])->default(100)->required()->live(),
                        \Filament\Forms\Components\TextInput::make('parca')->label('Parça no')->numeric()->minValue(1)->default(1)->required()
                            ->helperText(fn (\Filament\Schemas\Components\Utilities\Get $get) => 'Toplam '.\App\Support\KutuphaneEksikExcel::parcaSayisi((int) ($get('boyut') ?: 100)).' parça. Doldurup yükledikçe eksikler azalır — her seferinde 1. parçayı indirmeniz yeterli.'),
                    ])
                    ->action(fn (array $data) => \App\Support\KutuphaneEksikExcel::indir((int) $data['parca'], (int) $data['boyut'])),

                Action::make('eksikExcelYukle')
                    ->label('Eksikleri doldurulmuş Excel\'i yükle')
                    ->icon('heroicon-o-arrow-up-on-square')
                    ->visible(fn (): bool => (bool) auth()->user()?->sahipMi())
                    ->modalDescription('Yalnız boş alanlar doldurulur; dolu alanlar değişmez. Puanlar Fine-Kinney ölçeğindeki en yakın değere çekilir, termin risk düzeyinden hesaplanır.')
                    ->modalSubmitActionLabel('Yükle')
                    ->schema([
                        FileUpload::make('dosya')->label('Doldurulmuş Excel')->disk('local')->directory('excel-ice-aktarim')
                            ->acceptedFileTypes(['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/vnd.ms-excel', 'text/csv'])
                            ->maxSize(20480)
                            ->required(),
                    ])
                    ->action(function (array $data): void {
                        abort_unless(auth()->user()?->sahipMi(), 403);
                        try {
                            $s = \App\Support\KutuphaneEksikExcel::yukle(Storage::disk('local')->path($data['dosya']));
                        } catch (Throwable $e) {
                            Notification::make()->title('Dosya okunamadı')->body($e->getMessage())->danger()->send();

                            return;
                        } finally {
                            Storage::disk('local')->delete($data['dosya']);
                        }
                        Notification::make()
                            ->title($s['dolan'].' kütüphane maddesi güncellendi ('.$s['alan'].' alan)')
                            ->body($s['satir'].' satır okundu'.($s['bulunamayan'] ? ', '.$s['bulunamayan'].' madde bulunamadı (silinmiş olabilir)' : '')
                                .($s['uyusmayan'] ? ', '.$s['uyusmayan'].' satır ATLANDI — Tehlike metni madde numarasıyla uyuşmuyor (Gemini satırları kaydırmış olabilir)' : '').'. Kalan eksik: '.\App\Support\KutuphaneEksikExcel::eksikSorgu()->count().'.')
                            ->success()->persistent()->send();
                    }),

                Action::make('ekipmanRiskYukle')
                    ->label('Ekipman Risk Analizi Yükle (Excel)')
                    ->icon('heroicon-o-wrench-screwdriver')
                    ->visible(fn (): bool => (bool) auth()->user()?->sahipMi())
                    ->url(fn () => EkipmanRiskYukle::getUrl()),
            ])
                ->label('İçe / Dışa Aktar')
                ->dropdownPlacement('bottom-end')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->button(),

            CreateAction::make()->label('Yeni Tehlike / Ekipman Tanımla')->icon('heroicon-o-plus')
                ->modal()->modalWidth(Width::ThreeExtraLarge),
        ];
    }
}
