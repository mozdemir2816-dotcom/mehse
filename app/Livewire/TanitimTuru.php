<?php

namespace App\Livewire;

use App\Support\KullaniciAyarlari;
use Filament\Facades\Filament;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Tanıtım turu — site denetimi 22.11 madde 18 (11.12.2026). Panelin her sayfasında (BODY_END); turu hiç görmemiş
 * kullanıcıda ilk açılışta kendiliğinden başlar. "Geç" ya da "Bitir" users.ayarlar['tanitim_turu_at']'ı yazar, tur bir
 * daha kendiliğinden açılmaz. Kullanıcı menüsündeki "Tanıtım turu" (?tanitim=1) ya da 'tanitim-turu-baslat' olayı
 * turu yeniden başlatır. Adımların hedefi sayfada yoksa / görünmüyorsa (telefon, hekim menüsü) açıklama ortada çıkar.
 */
class TanitimTuru extends Component
{
    public bool $acik = false;

    public function mount(): void
    {
        $user = Filament::auth()->user();
        if (! $user) {
            return;
        }

        $goruldu = filled(((array) ($user->ayarlar ?? []))['tanitim_turu_at'] ?? null);
        $this->acik = request()->boolean('tanitim') || ! $goruldu;
    }

    #[On('tanitim-turu-baslat')]
    public function baslat(): void
    {
        $this->acik = true;
    }

    public function tamamla(): void
    {
        if ($user = Filament::auth()->user()) {
            KullaniciAyarlari::kaydet($user, ['tanitim_turu_at' => now()->toDateTimeString()]);
        }
        $this->acik = false;
    }

    /** @return array<int, array{hedef: ?string, baslik: string, metin: string}> */
    public static function adimlar(): array
    {
        return [
            ['hedef' => null, 'baslik' => 'mehse İSG\'ye hoş geldiniz', 'metin' => 'Bir dakikada panelin ana parçalarını gösterelim. İstediğiniz an "Geç" ile kapatabilir, sonra kullanıcı menüsünden yeniden başlatabilirsiniz.'],
            ['hedef' => '.fi-sidebar-nav', 'baslik' => 'Sol menü: 6331 akışı', 'metin' => 'Menü, işyerinin yasal akışına göre beş grupta: firma ve yasal kimlik, zorunlu plan ve dokümanlar, saha denetimi ve DÖF, eğitim ve sağlık, tebliğ ve raporlama.'],
            ['hedef' => '.mehse-menu-arama', 'baslik' => 'Menüde ara', 'metin' => 'Aradığınız sayfanın adını yazın. "msds", "kkd", "tatbikat" gibi kısaltmalar da çalışır; sık kullandıklarınızı yıldızla favorilere ekleyin.'],
            ['hedef' => '.fi-global-search', 'baslik' => 'Üst arama (Ctrl+K)', 'metin' => 'Firma, çalışan ve risk değerlendirmesi kayıtlarının yanında sayfa adlarını da bulur.'],
            ['hedef' => '.mehse-firma-gecis', 'baslik' => 'Firma geçişi (Alt+F)', 'metin' => 'Çalıştığınız firmayı buradan değiştirin. Seçtiğiniz firma diğer sayfalarda da seçili açılır.'],
            ['hedef' => '.mehse-zil', 'baslik' => 'Bildirimler', 'metin' => 'Süresi yaklaşan belgeler, periyodik kontroller, eğitimler ve DÖF terminleri burada toplanır.'],
            ['hedef' => '.fi-user-menu', 'baslik' => 'Hesap ve ayarlar', 'metin' => 'Tema, uyarı eşikleri ve hesap ayarları buradan açılır. Bu turu tekrar görmek için de bu menüdeki "Tanıtım turu"nu kullanın.'],
        ];
    }

    public function render()
    {
        return view('livewire.tanitim-turu', ['adimlar' => static::adimlar()]);
    }
}
