<?php

namespace App\Filament\Resources\RiskDegerlendirmesis\Pages;

use App\Filament\Concerns\KaydetUstte;
use App\Filament\Resources\RiskDegerlendirmesis\RiskDegerlendirmesiResource;
use App\Filament\Support\ImzaSecenegi;
use App\Models\RiskDegerlendirmesi;
use App\Models\Tehlike;
use App\Support\EkipmanKatalogu;
use App\Support\HastaneRiskExcelUretici;
use App\Support\HastaneRiskPdfUretici;
use App\Support\RiskDegerlendirmesiOfisUretici;
use App\Support\RiskDegerlendirmesiUretici;
use App\Support\RiskTebligServisi;
use App\Support\RiskYontemDonusturucu;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\CheckboxList;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class EditRiskDegerlendirmesi extends EditRecord
{
    use KaydetUstte;
    use \App\Filament\Concerns\WhatsAppGonderir;

    protected static string $resource = RiskDegerlendirmesiResource::class;

    protected Width|string|null $maxContentWidth = Width::Full;

    private function hekimMi(): bool
    {
        return (bool) (Filament::auth()->user()?->hekimMi() ?? false);
    }

    public function form(Schema $schema): Schema
    {
        return parent::form($schema)->disabled(fn () => $this->hekimMi());
    }

    protected function getFormActions(): array
    {
        return $this->hekimMi() ? [] : parent::getFormActions();
    }

    private ?bool $pdfBuyukCache = null;

    private function pdfBuyukMu(): bool
    {
        return $this->pdfBuyukCache ??= $this->record->maddeler()->count() > RiskDegerlendirmesi::PDF_ARKA_PLAN_ESIGI;
    }

    /** @var array{rd: ?RiskDegerlendirmesi, gruplar: array<string, Collection<int, Tehlike>>, toplam: int}|null */
    private ?array $ekipmanEksikCache = null;

    private function ekipmanEksikleri(): array
    {
        return $this->ekipmanEksikCache ??= $this->record->firma
            ? EkipmanKatalogu::riskEksikleri($this->record->firma, $this->record)
            : ['rd' => $this->record, 'gruplar' => [], 'toplam' => 0];
    }

    /**
     * Firmaya eklenen ekipmanların (Periyodik Kontrol) kütüphane maddelerinden bu
     * değerlendirmede olmayanlar. İşareti kaldırılan "gerekmiyor" sayılır, bir daha gelmez.
     */
    private function ekipmanEksikleriAksiyonu(): Action
    {
        return Action::make('ekipmanEksikleri')
            ->label(fn () => 'Eksik Maddeler ('.$this->ekipmanEksikleri()['toplam'].')')
            ->icon('heroicon-o-wrench-screwdriver')
            ->color('danger')
            ->visible(fn () => ! $this->hekimMi() && ! $this->record->kilitliMi() && $this->ekipmanEksikleri()['toplam'] > 0)
            ->modalHeading('Eksik Maddeler — Revize Et')
            ->modalDescription('Firmaya tanımlı ekipmanların ve her firmada beklenen ortak eğitim / acil durum setinin kütüphanede olup bu değerlendirmede bulunmayan maddeleri. İşaretli olanlar eklenir; işaretini kaldırdıklarınız bu değerlendirme için "gerekmiyor" sayılır ve bir daha önerilmez. Değerlendirmede zaten olan maddeler (elle yazdıklarınız dahil) listelenmez.')
            ->modalSubmitActionLabel('Seçilenleri Ekle')
            ->modalWidth('5xl')
            ->schema(fn () => collect(array_values($this->ekipmanEksikleri()['gruplar']))
                ->map(fn ($tehlikeler, int $i) => CheckboxList::make('grup_'.$i)
                    ->label(array_keys($this->ekipmanEksikleri()['gruplar'])[$i].' — '.$tehlikeler->count().' madde')
                    ->options($tehlikeler->mapWithKeys(fn (Tehlike $t) => [$t->id => trim(($t->faaliyet ? $t->faaliyet.' — ' : '').$t->tehlike)])->all())
                    ->descriptions($tehlikeler->mapWithKeys(fn (Tehlike $t) => [$t->id => (string) $t->risk])->all())
                    ->default($tehlikeler->pluck('id')->all())
                    ->bulkToggleable()
                    ->columns(2))
                ->all())
            ->action(function (array $data) {
                abort_if($this->hekimMi(), 403);
                if ($this->record->kilitliMi()) {
                    Notification::make()->title('Kilitli risk değerlendirmesi değiştirilemez')->danger()->send();

                    return;
                }
                $gruplar = $this->ekipmanEksikleri()['gruplar'];
                $listelenen = collect($gruplar)->flatten()->map(fn (Tehlike $t) => $t->id)->all();
                $secilen = collect($data)->flatten()->map(fn ($id) => (int) $id)->intersect($listelenen)->values()->all();
                $ekipmanlar = collect($gruplar)->keys()->reject(fn ($ad) => in_array($ad, EkipmanKatalogu::ORTAK_GRUPLAR, true))->values()->all();

                $eklenen = EkipmanKatalogu::revizeEt($this->record, $secilen, array_values(array_diff($listelenen, $secilen)), $ekipmanlar);
                $gerekmeyen = count($listelenen) - count($secilen);

                Notification::make()
                    ->title($eklenen.' madde eklendi')
                    ->body(($eklenen ? 'Revizyon no ve nedeni güncellendi. Puanları firmaya göre gözden geçirin.' : '').($gerekmeyen ? ' '.$gerekmeyen.' madde "gerekmiyor" olarak işaretlendi.' : ''))
                    ->success()
                    ->send();

                $this->redirect(RiskDegerlendirmesiResource::getUrl('edit', ['record' => $this->record]));
            });
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->ustKaydet()->visible(fn () => ! $this->hekimMi() && ! $this->record->kilitliMi()),
            Action::make('imzalaKilitle')
                ->label('İmzala & Kilitle')
                ->icon('heroicon-o-lock-closed')
                ->color('success')
                ->visible(fn () => ! $this->hekimMi() && ! $this->record->kilitliMi())
                ->requiresConfirmation()
                ->modalHeading('Risk Değerlendirmesini İmzala ve Kilitle')
                ->modalDescription(function (): string {
                    $eksikler = $this->record->md6EkipEksikleri();
                    $metin = 'Bu işlem risk değerlendirmesini yürürlüğe alır ve değiştirilemez (kilitli) sürüm olarak mühürler. Sonradan değişiklik gerektiğinde "Yeni Versiyon Aç" ile v'.((int) ($this->record->revizyon_no ?? 0) + 1).' oluşturulur.';

                    if ($eksikler) {
                        $metin .= "\n\n⚠️ Yönetmelik Md. 6 Eksik Zorunlu Roller:\n• ".implode("\n• ", $eksikler);
                    }

                    if (\App\Support\KullaniciAyarlari::islakImzaZorunluMu()) {
                        $metin .= "\n\n✍️ OSGB Politikası: Islak / canlı imza taraması zorunludur — imzalattıktan sonra taranmış belgeyi Arşiv'e yüklemeyi unutmayın.";
                    }

                    return $metin;
                })
                ->modalSubmitActionLabel('Onayla ve Kilitle')
                ->action(function (): void {
                    abort_if($this->hekimMi(), 403);
                    $this->record->kilitle(auth()->id());
                    Notification::make()
                        ->title('Risk değerlendirmesi kilitlendi (v'.($this->record->revizyon_no ?? 0).')')
                        ->body('Artık geriye dönük değiştirilemez. Değişiklik için "Yeni Versiyon Aç" kullanabilirsiniz.')
                        ->success()
                        ->send();

                    $this->redirect(RiskDegerlendirmesiResource::getUrl('edit', ['record' => $this->record]));
                }),
            Action::make('isvereneTebligEt')
                ->label('İşverene Tebliğ Et')
                ->icon('heroicon-o-paper-airplane')
                ->color('warning')
                ->visible(fn () => ! $this->hekimMi() && $this->record->firma !== null)
                ->requiresConfirmation()
                ->modalHeading('Risk Değerlendirmesini İşveren Tebliğ Kutusuna Gönder')
                ->modalDescription('Bu değerlendirme (yüksek/kritik risk maddeleri ve SHA-256 belge özetiyle birlikte) işverenin resmi Tebliğ Kutusu\'na gönderilir; gönderim zamanı, IP ve SHA-256 özeti hukuki ispat kaydı olarak saklanır.')
                ->modalSubmitActionLabel('Resmi Tebliğ Gönder')
                ->action(function (): void {
                    abort_if($this->hekimMi(), 403);
                    $kullanici = auth()->user();
                    if (! $kullanici instanceof \App\Models\User) {
                        return;
                    }

                    $teblig = RiskTebligServisi::gonder($this->record, $kullanici, null, request());

                    Notification::make()
                        ->title('İşverene resmi tebliğ gönderildi ('.$teblig->teblig_no.')')
                        ->body('SHA-256 özeti ve IP/zaman damgası kaydedildi; işveren Tebliğ Kutusu\'nda görüntüleyip tebellüğ edebilir.')
                        ->success()
                        ->send();
                }),
            Action::make('yeniVersiyonAc')
                ->label(fn () => 'Yeni Versiyon Aç (v'.((int) ($this->record->revizyon_no ?? 0) + 1).')')
                ->icon('heroicon-o-document-duplicate')
                ->color('warning')
                ->visible(fn () => ! $this->hekimMi() && $this->record->kilitliMi())
                ->modalHeading('Kilitli Sürümden Yeni Versiyon Aç')
                ->modalDescription('Mevcut kilitli sürüm arşivde aynen korunur; tüm maddeleriyle yeni bir taslak revizyon oluşturulur.')
                ->schema([
                    \Filament\Forms\Components\TextInput::make('neden')
                        ->label('Revizyon Nedeni')
                        ->placeholder('Örn: Yeni ekipman alımı / periyodik gözden geçirme / saha bulgusu')
                        ->maxLength(200),
                ])
                ->modalSubmitActionLabel('Yeni Versiyonu Oluştur')
                ->action(function (array $data): void {
                    abort_if($this->hekimMi(), 403);
                    $yeni = $this->record->yeniVersiyonAc($data['neden'] ?? null);
                    Notification::make()
                        ->title('Yeni revizyon açıldı (v'.$yeni->revizyon_no.')')
                        ->body('Önceki sürüm değişmeden arşivde saklandı.')
                        ->success()
                        ->send();

                    $this->redirect(RiskDegerlendirmesiResource::getUrl('edit', ['record' => $yeni]));
                }),
            $this->ekipmanEksikleriAksiyonu(),
            ActionGroup::make([
                Action::make('hastanePdf')
                    ->label('PDF İndir')
                    ->icon('heroicon-o-document-arrow-down')
                    ->color('gray')
                    ->visible(fn () => $this->record->hastaneMi())
                    ->action(fn () => HastaneRiskPdfUretici::pdf($this->record)),
                Action::make('hastaneExcel')
                    ->label('Excel İndir')
                    ->icon('heroicon-o-table-cells')
                    ->color('success')
                    ->visible(fn () => $this->record->hastaneMi())
                    ->action(fn () => HastaneRiskExcelUretici::excel($this->record)),
                Action::make('pdf')
                    ->visible(fn () => ! $this->record->hastaneMi())
                    ->label(fn () => $this->pdfBuyukMu() && ! $this->record->pdfHazirMi() ? 'PDF Hazırla' : 'PDF İndir')
                    ->icon('heroicon-o-document-arrow-down')
                    ->color('gray')
                    ->schema([ImzaSecenegi::alan()])
                    ->action(function (array $data) {
                        // Küçük/orta raporlar: tıklama anında üretilip doğrudan indirilir (eskisi gibi).
                        if (! $this->pdfBuyukMu()) {
                            return RiskDegerlendirmesiUretici::pdf($this->record, ImzaSecenegi::secili($data));
                        }

                        // Büyük rapor + önbellekte güncel bir PDF hazır: seçilen nüshayı (imzalı/imzasız) diskten indir.
                        $imzali = ImzaSecenegi::secili($data);

                        if ($this->record->pdfHazirMi($imzali)) {
                            $ad = 'risk-degerlendirmesi-'.Str::slug($this->record->firma_unvan ?: 'firma').($imzali ? '' : '-imzasiz').'.pdf';

                            return response()->download(Storage::disk('local')->path($this->record->pdfDosyasi($imzali)), $ad);
                        }

                        $bekleyen = $this->record->pdf_talep_edildi_at;
                        $hazir = $this->record->pdf_hazir_at;
                        $islenmedi = $bekleyen && (! $hazir || $hazir->lt($bekleyen));
                        if ($islenmedi && $bekleyen->between(now()->subMinutes(15), now()->subMinutes(5))) {
                            Notification::make()
                                ->title('PDF hâlâ hazırlanmadı')
                                ->body('Talep '.$bekleyen->diffForHumans().' verildi ama arka plan görevi henüz işlemedi; sunucudaki zamanlanmış görev (cron) çalışmıyor olabilir. Bu arada Excel veya Word olarak indirebilirsiniz.')
                                ->warning()
                                ->persistent()
                                ->send();

                            return null;
                        }

                        $this->record->forceFill(['pdf_talep_edildi_at' => now()])->saveQuietly();

                        Notification::make()
                            ->title('PDF hazırlanıyor')
                            ->body('Bu rapor '.RiskDegerlendirmesi::PDF_ARKA_PLAN_ESIGI.' maddeden büyük olduğu için hazırlanması yaklaşık 1 dakika sürüyor. Birazdan tekrar "PDF Hazırla"ya tıklayın.')
                            ->info()
                            ->send();

                        return null;
                    }),
                Action::make('excel')
                    ->visible(fn () => ! $this->record->hastaneMi())
                    ->label('Excel İndir')
                    ->icon('heroicon-o-table-cells')
                    ->color('success')
                    ->schema([ImzaSecenegi::alan()])
                    ->action(fn (array $data) => RiskDegerlendirmesiOfisUretici::excel($this->record, ImzaSecenegi::secili($data))),
                Action::make('word')
                    ->visible(fn () => ! $this->record->hastaneMi())
                    ->label('Word İndir')
                    ->icon('heroicon-o-document-text')
                    ->color('info')
                    ->schema([ImzaSecenegi::alan()])
                    ->action(fn (array $data) => RiskDegerlendirmesiOfisUretici::word($this->record, ImzaSecenegi::secili($data))),
                Action::make('whatsapp')
                    ->label('📲 WhatsApp ile İşverene Gönder')
                    ->icon('heroicon-o-chat-bubble-left-right')
                    ->color('success')
                    ->visible(fn () => ! $this->hekimMi())
                    ->action(fn () => $this->whatsappAc(\App\Support\IsverenWhatsApp::url($this->record->firma, \App\Support\IsverenWhatsApp::riskMesaji($this->record)), 'Risk değerlendirmesi')),
                Action::make('fineKinneyeDonustur')
                    ->label('Fine-Kinney\'e Dönüştür')
                    ->icon('heroicon-o-arrow-path')
                    ->color('gray')
                    ->visible(fn () => ! $this->hekimMi() && $this->record->yontem === 'matris_5x5' && ! $this->record->hastaneMi())
                    ->requiresConfirmation()
                    ->modalDescription('Bu değerlendirmenin Fine-Kinney yöntemiyle YENİ bir kopyası oluşturulur (bu kayıt değişmez). Frekans, mevcut Olasılık değerinden tahmini olarak türetilir — yeni kayıtta puanları gözden geçirin.')
                    ->action(function () {
                        abort_if($this->hekimMi(), 403);
                        $yeni = RiskYontemDonusturucu::matristenFineKinneye($this->record);

                        Notification::make()
                            ->title('Fine-Kinney kopyası oluşturuldu')
                            ->body('Puanlar tahminidir, gözden geçirip düzeltin.')
                            ->success()
                            ->send();

                        $this->redirect(RiskDegerlendirmesiResource::getUrl('edit', ['record' => $yeni]));
                    }),
                Action::make('matriseDonustur')
                    ->label('Matris (5x5)\'e Dönüştür')
                    ->icon('heroicon-o-arrow-path')
                    ->color('gray')
                    ->visible(fn () => ! $this->hekimMi() && $this->record->yontem === 'fine_kinney' && ! $this->record->hastaneMi())
                    ->requiresConfirmation()
                    ->modalDescription('Bu değerlendirmenin Matris (5x5) yöntemiyle YENİ bir kopyası oluşturulur (bu kayıt değişmez). Frekans ekseni Matris\'te olmadığından yok sayılır — yeni kayıtta puanları gözden geçirin.')
                    ->action(function () {
                        abort_if($this->hekimMi(), 403);
                        $yeni = RiskYontemDonusturucu::fineKinneydenMatrise($this->record);

                        Notification::make()
                            ->title('Matris (5x5) kopyası oluşturuldu')
                            ->body('Puanlar tahminidir, gözden geçirip düzeltin.')
                            ->success()
                            ->send();

                        $this->redirect(RiskDegerlendirmesiResource::getUrl('edit', ['record' => $yeni]));
                    }),
            ])
                ->label('Çıktı & Dönüştürme')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('primary')
                ->button(),
            DeleteAction::make()->visible(fn () => ! $this->hekimMi() && ! $this->record->kilitliMi()),
        ];
    }

    public function getSubheading(): ?string
    {
        $parcalar = [];

        if ($this->record->kilitliMi()) {
            $parcalar[] = '🔒 Bu sürüm '.$this->record->kilitli_at->format('d.m.Y H:i').' tarihinde imzalanıp kilitlenmiştir — doğrudan düzenlenemez. Değişiklik için yukarıdan "Yeni Versiyon Aç" kullanın.';
        } else {
            $eksikler = $this->record->md6EkipEksikleri();
            if ($eksikler) {
                $parcalar[] = '⚠️ Yönetmelik Md. 6 eksik ekip rolleri: '.implode(', ', $eksikler);
            }
        }

        $ozet = $this->record->riskOzeti();
        if (($ozet['toplam'] ?? 0) > 0) {
            $parcalar[] = '📊 '.($ozet['toplam']).' madde · '.($ozet['yuksek_kritik']).' yüksek/kritik · Risk azaltma hedefi: %'.($ozet['risk_azaltma_yuzde']).' · SHA-256: '.strtoupper(substr($this->record->belgeHash(), 0, 12));
        }

        if (\App\Support\KullaniciAyarlari::islakImzaZorunluMu()) {
            $canliImzaVar = \App\Models\CanliImza::query()
                ->where('firma_id', $this->record->firma_id)
                ->where('belge_turu', 'risk_degerlendirmesi')
                ->whereNotNull('imzalandi_at')
                ->where(fn ($q) => $q->where('belge_id', $this->record->id)->orWhereNull('belge_id'))
                ->exists();

            if (! $canliImzaVar) {
                $parcalar[] = '✍️ OSGB Politikası: Islak / canlı imza taraması zorunludur — imzalanmış nüshayı Arşiv\'e yükleyin veya Canlı İmza alın.';
            }
        }

        return $parcalar !== [] ? implode(' · ', $parcalar) : null;
    }

    protected function beforeSave(): void
    {
        abort_if($this->hekimMi(), 403);

        if ($this->record->kilitliMi()) {
            Notification::make()
                ->title('Kilitli sürüm değiştirilemez')
                ->body('İmzalanmış risk değerlendirmesinde değişiklik yapmak için yukarıdan "Yeni Versiyon Aç" butonunu kullanın.')
                ->danger()
                ->send();

            $this->halt();
        }
    }
}
