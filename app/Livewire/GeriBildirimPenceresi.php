<?php

namespace App\Livewire;

use App\Models\GeriBildirim;
use App\Support\YoneticiBildirimi;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Concerns\RestrictsFileUploadsToSchemaComponents;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Support\Enums\Width;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Component;

/**
 * "Görüş / Hata bildir" penceresi (11.12.2026) — panelin her sayfasında (BODY_END).
 * Üst çubuktaki düğme 'mehse-geri-bildirim-ac' olayıyla, kullanıcı menüsü ?geri_bildirim=1 ile açar.
 * Sayfa adresi ve tarayıcı bilgisi kendiliğinden eklenir; kayıt GeriBildirimResource'ta (yalnız sahip) listelenir.
 */
class GeriBildirimPenceresi extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;
    use RestrictsFileUploadsToSchemaComponents;

    /** Pencerenin açıldığı sayfa (Livewire isteklerinde request() /livewire/update olduğundan baştan saklanır). */
    public ?string $sayfaAdresi = null;

    public bool $hemenAc = false;

    public function mount(): void
    {
        $this->sayfaAdresi = static::temizAdres(request()->fullUrlWithoutQuery(['geri_bildirim']));
        $this->hemenAc = request()->boolean('geri_bildirim');
    }

    public function bildirAction(): Action
    {
        return Action::make('bildir')
            ->modalHeading('Görüş / Hata bildir')
            ->modalDescription('Yazdıklarınızı doğrudan geliştiriciye iletiriz. Hangi sayfada olduğunuz kendiliğinden eklenir.')
            ->modalIcon('heroicon-o-chat-bubble-left-ellipsis')
            ->modalWidth(Width::Large)
            ->modalSubmitActionLabel('Gönder')
            ->modalCancelActionLabel('Vazgeç')
            ->schema([
                ToggleButtons::make('tur')
                    ->label('Ne bildirmek istiyorsunuz?')
                    ->options(GeriBildirim::TURLER)
                    ->icons([
                        'hata' => 'heroicon-o-bug-ant',
                        'oneri' => 'heroicon-o-light-bulb',
                        'soru' => 'heroicon-o-question-mark-circle',
                    ])
                    ->colors(['hata' => 'danger', 'oneri' => 'success', 'soru' => 'info'])
                    ->default('hata')
                    ->inline()
                    ->required(),
                Textarea::make('mesaj')
                    ->label('Mesajınız')
                    ->placeholder('Örn. Risk değerlendirmesi PDF\'inde imza alanı ikinci sayfaya kayıyor.')
                    ->helperText('Hata ise ne yaptığınızı ve ne beklediğinizi kısaca yazın.')
                    ->rows(5)
                    ->required()
                    ->minLength(5)
                    ->maxLength(3000),
                FileUpload::make('ekran_goruntusu')
                    ->label('Ekran görüntüsü (isteğe bağlı)')
                    ->image()
                    ->maxSize(5120)
                    ->disk(GeriBildirim::DISK)
                    ->directory(GeriBildirim::KLASOR)
                    ->visibility('private')
                    ->helperText('En fazla 5 MB. Kişisel veri (T.C. no, sağlık bilgisi) görünüyorsa lütfen kapatın.'),
            ])
            ->action(function (array $data, array $arguments): void {
                $user = auth()->user();
                $anahtar = 'geri-bildirim:'.$user?->getAuthIdentifier();

                if (RateLimiter::tooManyAttempts($anahtar, GeriBildirim::SAATLIK_SINIR)) {
                    Notification::make()->title('Çok fazla bildirim gönderildi')
                        ->body('Lütfen biraz sonra tekrar deneyin.')->warning()->send();

                    return;
                }
                RateLimiter::hit($anahtar, 3600);

                $kayit = GeriBildirim::create([
                    'user_id' => $user?->getAuthIdentifier(),
                    'tur' => array_key_exists($data['tur'] ?? '', GeriBildirim::TURLER) ? $data['tur'] : 'oneri',
                    'mesaj' => trim((string) $data['mesaj']),
                    'sayfa_adresi' => static::temizAdres($arguments['adres'] ?? null) ?? $this->sayfaAdresi,
                    'tarayici' => Str::limit((string) request()->userAgent(), 250, ''),
                    'ekran_goruntusu' => $data['ekran_goruntusu'] ?? null,
                ]);

                app(YoneticiBildirimi::class)->yeniGeriBildirim($kayit);

                Notification::make()->title('Teşekkürler, bildiriminiz alındı')
                    ->body('İnceleyip en kısa sürede dönüş yapacağız.')->success()->send();
            });
    }

    /** Yalnız bu sitenin adresi kabul edilir; uzunluk sınırlanır. */
    public static function temizAdres(?string $adres): ?string
    {
        if (blank($adres) || ! Str::startsWith($adres, url('/'))) {
            return null;
        }

        return Str::limit($adres, 500, '');
    }

    public function render()
    {
        return view('livewire.geri-bildirim-penceresi');
    }
}
