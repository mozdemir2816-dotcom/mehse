<?php

namespace App\Filament\Pages;

use App\Models\Firma;
use App\Models\Teblig;
use App\Models\User;
use App\Support\KomutaFirma;
use App\Support\TebligBelgesiUretici;
use App\Support\TebligServisi;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\WithFileUploads;
use LogicException;
use UnitEnum;

/**
 * İşveren Tebliğ & Tebellüğ (Hukuki İspat) Yönetim Ekranı — İSG Uzmanı / Hekim tarafı.
 *
 * Gönderilen tebliğler SHA-256 özetiyle kilitlenir, değiştirilemez ve silinemez;
 * hatalı tebliğler için bağlı "İptal / Düzeltme Tebliği" yayınlanır.
 */
class IsverenTebligleri extends Page
{
    use \App\Filament\Concerns\AileAnaSayfasi;
    use WithFileUploads;

    protected string $view = 'filament.pages.isveren-tebligleri';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-shield-check';

    protected static string|UnitEnum|null $navigationGroup = '5. Tebliğ ve Raporlama';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'isveren-tebligleri';

    protected static ?string $title = 'İşveren Tebliğleri (Hukuki İspat)';

    protected static ?string $navigationLabel = 'İşveren Tebliğ Kutusu';

    /** Onay bekleyen (SENT / VIEWED) resmi işveren tebliğleri için kırmızı sayı rozeti. */
    public static function getNavigationBadge(): ?string
    {
        if (! Schema::hasTable('tebligler')) {
            return null;
        }

        $firmaIdleri = Firma::query()->pluck('id');
        if ($firmaIdleri->isEmpty()) {
            return null;
        }

        $sorgu = Teblig::query()
            ->whereIn('company_id', $firmaIdleri)
            ->whereIn('status', ['SENT', 'VIEWED']);

        if (auth()->user()?->hekimMi()) {
            $sorgu->whereIn('category', Teblig::HEKIM_KATEGORILERI);
        }

        $bekleyen = $sorgu->count();

        return $bekleyen > 0 ? (string) $bekleyen : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'İşveren onayı (tebellüğ) bekleyen resmi tebliğ sayısı';
    }

    #[Url(as: 'firma')]
    public ?int $firmaId = null;

    public string $category = 'DOF_EKSIKLIK';

    public string $tebligBaslik = '';

    public string $tebligIcerik = '';

    public ?string $dueDate = null;

    public ?string $receiverName = null;

    public ?string $receiverEmail = null;

    public ?string $receiverPhone = null;

    /** @var array<int, mixed> */
    public array $yeniEkler = [];

    public ?int $seciliTebligId = null;

    public ?int $duzeltmeKaynakId = null;

    public string $duzeltmeBaslik = '';

    public string $duzeltmeIcerik = '';

    public static function canAccess(): bool
    {
        $user = auth()->user();
        if (! $user instanceof User || ! $user->aktif) {
            return false;
        }

        return $user->sahipMi()
            || $user->hekimMi()
            || $user->sayfaErisimiVarMi('isveren-tebligleri')
            || $user->sayfaErisimiVarMi('on-bilgilendirmeler')
            || $user->sayfaErisimiVarMi('tespit-oneri-defteri');
    }

    public function mount(): void
    {
        if (auth()->user()?->hekimMi()) {
            $this->category = 'SAGLIK_UYARI';
        }

        if ($firmaId = request()->integer('firma') ?: KomutaFirma::baslangic($this->firmalar)) {
            if (array_key_exists($firmaId, $this->firmalar)) {
                $this->firmaId = $firmaId;
                KomutaFirma::sec($this->firmaId);
                $this->firmaMuhatapDoldur();
            }
        }
    }

    /** @return array<string, string> */
    #[Computed]
    public function izinliKategoriler(): array
    {
        if (auth()->user()?->hekimMi()) {
            return array_intersect_key(Teblig::KATEGORILER, array_flip(Teblig::HEKIM_KATEGORILERI));
        }

        return Teblig::KATEGORILER;
    }

    public function updatedFirmaId(): void
    {
        KomutaFirma::sec($this->firmaId);
        $this->seciliTebligId = null;
        $this->firmaMuhatapDoldur();
        unset($this->firma, $this->tebligler, $this->ozet, $this->seciliTeblig);
    }

    private function firmaMuhatapDoldur(): void
    {
        $f = $this->firma;
        if (! $f) {
            return;
        }
        $this->receiverName = $f->isveren_ad ?: $f->isveren_vekili;
        $this->receiverEmail = $f->isyeriHesabi?->eposta ?: $f->eposta;
        $this->receiverPhone = $f->telefon;
    }

    #[Computed]
    public function tabloHazirMi(): bool
    {
        return Schema::hasTable('tebligler');
    }

    #[Computed]
    public function firmalar(): array
    {
        return Firma::query()
            ->orderBy('unvan')
            ->secenekler()
            ->all();
    }

    #[Computed]
    public function firma(): ?Firma
    {
        return $this->firmaId
            ? Firma::query()->with('isyeriHesabi')->find($this->firmaId)
            : null;
    }

    /** @return Collection<int, Teblig> */
    #[Computed]
    public function tebligler(): Collection
    {
        if (! $this->tabloHazirMi || ! $this->firma) {
            return collect();
        }

        return Teblig::query()
            ->where('company_id', $this->firma->id)
            ->when(auth()->user()?->hekimMi(), fn ($q) => $q->whereIn('category', Teblig::HEKIM_KATEGORILERI))
            ->with(['gonderen', 'ekler', 'loglar'])
            ->latest('id')
            ->get();
    }

    #[Computed]
    public function ozet(): array
    {
        $liste = $this->tebligler;

        return [
            'toplam' => $liste->count(),
            'taslak' => $liste->where('status', 'DRAFT')->count(),
            'bekleyen' => $liste->whereIn('status', ['SENT', 'VIEWED'])->count(),
            'onayli' => $liste->where('status', 'ACKNOWLEDGED')->count(),
            'itirazli' => $liste->where('status', 'DISPUTED')->count(),
        ];
    }

    #[Computed]
    public function seciliTeblig(): ?Teblig
    {
        if (! $this->seciliTebligId || ! $this->firma) {
            return null;
        }

        return Teblig::query()
            ->where('company_id', $this->firma->id)
            ->when(auth()->user()?->hekimMi(), fn ($q) => $q->whereIn('category', Teblig::HEKIM_KATEGORILERI))
            ->with(['firma.igu', 'gonderen', 'ekler', 'loglar', 'ustTeblig'])
            ->find($this->seciliTebligId);
    }

    public ?int $duzenlenenTaslakId = null;

    public function taslakDuzenle(int $id): void
    {
        $teblig = $this->firmaTebligi($id);
        if (! $teblig || ! $teblig->taslakMi()) {
            Notification::make()->title('Yalnızca Taslak (DRAFT) tebliğler düzenlenebilir')->warning()->send();

            return;
        }

        $this->duzenlenenTaslakId = $teblig->id;
        $this->category = $teblig->category;
        $this->tebligBaslik = $teblig->title;
        $this->tebligIcerik = $teblig->content;
        $this->dueDate = $teblig->due_date?->toDateString();
        $this->receiverName = $teblig->receiver_name;
        $this->receiverEmail = $teblig->receiver_email;
        $this->receiverPhone = $teblig->receiver_phone;

        Notification::make()
            ->title($teblig->teblig_no.' düzenleme için forma yüklendi')
            ->body('Güncelledikten sonra Taslak Kaydet veya Gönder & Kilitle düğmesine basabilirsiniz.')
            ->info()
            ->send();
    }

    public function taslakKaydet(bool $hemenGonder = false): void
    {
        if (! $this->firma) {
            Notification::make()->title('Önce bir firma seçin')->warning()->send();

            return;
        }

        $this->validate([
            'category' => ['required', 'in:'.implode(',', array_keys($this->izinliKategoriler))],
            'tebligBaslik' => ['required', 'string', 'min:5', 'max:255'],
            'tebligIcerik' => ['required', 'string', 'min:15'],
            'dueDate' => ['nullable', 'date'],
            'receiverEmail' => ['nullable', 'email', 'max:190'],
            'yeniEkler.*' => ['file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,webp,docx,xlsx'],
        ], [
            'tebligBaslik.required' => 'Tebliğ başlığı zorunludur.',
            'tebligIcerik.required' => 'Tebliğ metni zorunludur.',
            'yeniEkler.*.mimes' => 'Yalnızca PDF, JPG, PNG, WEBP, DOCX veya XLSX dosyaları eklenebilir.',
            'yeniEkler.*.max' => 'Her ek dosya en fazla 10 MB olabilir.',
        ]);

        /** @var User $uzman */
        $uzman = Filament::auth()->user();

        try {
            $duzenlenen = $this->duzenlenenTaslakId ? $this->firmaTebligi($this->duzenlenenTaslakId) : null;

            if ($duzenlenen && $duzenlenen->taslakMi()) {
                $duzenlenen->update([
                    'category' => $this->category,
                    'title' => trim((string) $this->tebligBaslik),
                    'content' => trim((string) $this->tebligIcerik),
                    'due_date' => $this->dueDate ?: null,
                    'receiver_name' => $this->receiverName ?: null,
                    'receiver_email' => $this->receiverEmail ?: null,
                    'receiver_phone' => $this->receiverPhone ?: null,
                ]);
                $teblig = $duzenlenen->fresh();
            } else {
                $teblig = TebligServisi::taslakOlustur($this->firma, $uzman, [
                    'category' => $this->category,
                    'title' => $this->tebligBaslik,
                    'content' => $this->tebligIcerik,
                    'due_date' => $this->dueDate,
                    'receiver_name' => $this->receiverName,
                    'receiver_email' => $this->receiverEmail,
                    'receiver_phone' => $this->receiverPhone,
                ]);
            }

            foreach ($this->yeniEkler as $dosya) {
                if ($dosya) {
                    TebligServisi::ekEkle($teblig, $dosya);
                }
            }

            if ($hemenGonder) {
                $teblig = TebligServisi::gonder($teblig, $uzman);
                Notification::make()
                    ->title($teblig->teblig_no.' gönderildi ve SHA-256 ile kilitlendi')
                    ->body('İçerik değiştirilemez ve silinemez; işverene eşzamanlı bildirim iletildi.')
                    ->success()
                    ->send();
            } else {
                Notification::make()
                    ->title($teblig->teblig_no.' taslak olarak kaydedildi')
                    ->body('Gönderilene kadar düzenleyebilir veya silebilirsiniz.')
                    ->success()
                    ->send();
            }

            $this->reset(['duzenlenenTaslakId', 'tebligBaslik', 'tebligIcerik', 'dueDate', 'yeniEkler']);
            $this->seciliTebligId = $teblig->id;
            unset($this->tebligler, $this->ozet, $this->seciliTeblig);
        } catch (LogicException $e) {
            Notification::make()->title('İşlem reddedildi')->body($e->getMessage())->danger()->send();
        }
    }

    public function gonderVeKilitle(int $id): void
    {
        $teblig = $this->firmaTebligi($id);
        if (! $teblig) {
            return;
        }

        /** @var User $uzman */
        $uzman = Filament::auth()->user();

        try {
            $teblig = TebligServisi::gonder($teblig, $uzman);
            $this->seciliTebligId = $teblig->id;
            unset($this->tebligler, $this->ozet, $this->seciliTeblig);

            Notification::make()
                ->title($teblig->teblig_no.' gönderildi ve kilitlendi')
                ->body('SHA-256 özeti: '.substr((string) $teblig->content_hash, 0, 16).'…')
                ->success()
                ->send();
        } catch (LogicException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    public function taslakSil(int $id): void
    {
        $teblig = $this->firmaTebligi($id);
        if (! $teblig) {
            return;
        }

        if (! $teblig->taslakMi()) {
            Notification::make()
                ->title('Silme yasağı')
                ->body('Gönderilmiş veya tebellüğ edilmiş resmi tebliğler silinemez.')
                ->danger()
                ->send();

            return;
        }

        try {
            $ekYollari = $teblig->ekler->pluck('file_path')->filter()->all();
            $teblig->delete();
            foreach ($ekYollari as $yol) {
                Storage::disk('local')->delete($yol);
            }
            if ($this->seciliTebligId === $id) {
                $this->seciliTebligId = null;
            }
            unset($this->tebligler, $this->ozet, $this->seciliTeblig);
            Notification::make()->title('Taslak tebliğ silindi')->success()->send();
        } catch (LogicException $e) {
            Notification::make()->title('Silme yasağı')->body($e->getMessage())->danger()->send();
        }
    }

    public function detayAc(int $id): void
    {
        $this->seciliTebligId = ($this->seciliTebligId === $id) ? null : $id;
        unset($this->seciliTeblig);
    }

    public function duzeltmeBaslat(int $id): void
    {
        $teblig = $this->firmaTebligi($id);
        if (! $teblig || $teblig->taslakMi()) {
            return;
        }

        $this->duzeltmeKaynakId = $teblig->id;
        $this->duzeltmeBaslik = 'Düzeltme / İptal: '.$teblig->title;
        $this->duzeltmeIcerik = '';
    }

    public function duzeltmeYayinla(): void
    {
        $orijinal = $this->duzeltmeKaynakId ? $this->firmaTebligi($this->duzeltmeKaynakId) : null;
        if (! $orijinal) {
            return;
        }

        $this->validate([
            'duzeltmeBaslik' => ['required', 'string', 'min:5', 'max:255'],
            'duzeltmeIcerik' => ['required', 'string', 'min:15'],
        ]);

        /** @var User $uzman */
        $uzman = Filament::auth()->user();

        try {
            $yeni = TebligServisi::iptalDuzeltmeYayinla($orijinal, $uzman, $this->duzeltmeBaslik, $this->duzeltmeIcerik);
            $this->reset(['duzeltmeKaynakId', 'duzeltmeBaslik', 'duzeltmeIcerik']);
            $this->seciliTebligId = $yeni->id;
            unset($this->tebligler, $this->ozet, $this->seciliTeblig);

            Notification::make()
                ->title($yeni->teblig_no.' İptal / Düzeltme Tebliği yayınlandı')
                ->body($orijinal->teblig_no.' kaydı hukuki ispat için korundu ve CANCELLED olayı işlendi.')
                ->success()
                ->send();
        } catch (LogicException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    public function ispatPdfIndir(int $id)
    {
        $teblig = $this->firmaTebligi($id);
        if (! $teblig) {
            return null;
        }

        /** @var User $uzman */
        $uzman = Filament::auth()->user();

        return TebligBelgesiUretici::pdf($teblig, $uzman);
    }

    /** 6331 m.8/2: Hayati tehlike tebliği için ÇSGB / İŞKUR Bildirim Dilekçesi & İmtina Tutanağı PDF'i. */
    public function csgbDilekcesiIndir(int $id)
    {
        $teblig = $this->firmaTebligi($id);
        if (! $teblig || $teblig->taslakMi() || $teblig->category !== 'HAYATI_TEHLIKE') {
            Notification::make()->title('ÇSGB dilekçesi yalnızca gönderilmiş Hayati Tehlike tebliğleri için üretilebilir')->warning()->send();

            return null;
        }

        /** @var User $uzman */
        $uzman = Filament::auth()->user();

        unset($this->tebligler, $this->seciliTeblig);

        return TebligBelgesiUretici::csgbDilekcePdf($teblig, $uzman, request());
    }

    private function firmaTebligi(int $id): ?Teblig
    {
        if (! $this->firma) {
            return null;
        }

        $user = Filament::auth()->user();
        $teblig = Teblig::query()
            ->where('company_id', $this->firma->id)
            ->when($user instanceof User && $user->hekimMi(), fn ($q) => $q->whereIn('category', self::HEKIM_KATEGORILERI))
            ->with('ekler')
            ->find($id);

        if ($teblig && $user instanceof User && ! app(\App\Policies\TebligPolicy::class)->view($user, $teblig)) {
            return null;
        }

        return $teblig;
    }
}
