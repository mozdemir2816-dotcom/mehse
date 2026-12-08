<?php

namespace App\Providers;

use App\Models\Calisan;
use App\Models\EgitimAtamasi;
use App\Models\EgitimGirisi;
use App\Models\EgitimOlayi;
use App\Models\Firma;
use App\Models\IsgProfesyoneli;
use App\Support\BagliKayitGuncelleyici;
use App\Support\GercekIp;
use App\Support\MobilGorunum;
use App\Support\OfficeMimeTahmincisi;
use App\Support\OzelEkipmanTipleri;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Pages\BasePage;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use PhpOffice\PhpWord\Settings;
use Symfony\Component\Mime\MimeTypes;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Schema::defaultStringLength(191);

        // Public QR Ramak Kala / Tehlikeli Durum bildirimi spam koruması (Cloudflare gerçek IP bazlı).
        RateLimiter::for('qr-bildirim', function (Request $request): array {
            $ip = GercekIp::al($request) ?: (string) $request->ip();
            $token = (string) $request->route('token', '');

            return [
                Limit::perMinute(5)->by($ip.'|'.$token)->response(function () {
                    return back()->withErrors([
                        'aciklama' => 'Çok fazla bildirim denemesi yapıldı. Lütfen 1 dakika sonra tekrar deneyin.',
                    ])->setStatusCode(429);
                }),
                Limit::perHour(20)->by($ip),
            ];
        });

        // PDF'lerde yazı tipleri yalnız kullanılan karakterlerle (alt küme) gömülür: dosya ~15 kat küçülür, üretim ve indirme hızlanır
        // (boş eğitim formu 860 KB → çok daha küçük; 16 formluk Evrakları İndir ZIP'inin zaman aşımı riski azalır).
        config(['dompdf.options.enable_font_subsetting' => true]);

        // Yeni şifreler (kayıt, profil, Güvenlik sayfası) en az 10 karakter — mevcut
        // şifreler etkilenmez, yalnız değiştirilirken uygulanır.
        Password::defaults(fn () => Password::min(10));

        // 21.11.2026: Toplu Makine Paketi ile kurulan makine tipleri config'teki listelere eklenir
        // (seçim listesi, günlük form, katalog, afiş). Tablo yoksa sessizce atlanır.
        OzelEkipmanTipleri::configeEkle();

        // Paylaşımlı hosting'de public/ kökü bootstrap/app.php'de usePublicPath() ile
        // taşındı (bkz. o dosyadaki yorum); dompdf paketi bunu kullanmıyor, kendi
        // config'inde ayrıca base_path('public') deniyor — orada public/ olmadığı için
        // "Cannot resolve public path" atıyordu. Gerçek public_path()'i besliyoruz.
        config(['dompdf.public_path' => public_path()]);

        // PhpWord varsayılanda metni XML-kaçışsız yazar: firma adında / metinde
        // "&" ya da "<" olunca .docx bozuk çıkar, Word açamaz. Hiçbir üretici ham
        // XML basmadığı için kaçış genel olarak açık (Kurul/JSA/Talimat Word).
        Settings::setOutputEscapingEnabled(true);

        // Bazı .docx/.xlsx dosyalarını fileinfo "application/octet-stream" sanıyor;
        // acceptedFileTypes (mimetypes:) gerçek Word dosyasını reddediyordu
        // (07.10.2026 — Saha Gözlem Raporu yüklenemedi). ZIP içeriğinden tanıyan
        // tahminci ilk sıraya kaydedilir; Office değilse fileinfo'ya düşer.
        // MimeTypes::getDefault() süreç boyunca tekildir — her boot'ta yeniden
        // eklenirse (testler, kuyruk işçisi) tahminci listesi sürekli büyür.
        static $officeTahmincisiKayitli = false;
        if (! $officeTahmincisiKayitli) {
            MimeTypes::getDefault()->registerGuesser(new OfficeMimeTahmincisi);
            $officeTahmincisiKayitli = true;
        }

        // Tüm açılır pencerelerde (modal) başlık ve Kaydet/İptal şeridi sabit:
        // uzun formda kaydırınca da Kaydet ekranda kalır (kullanıcı isteği
        // 06.10.2026 — Çalışan Ekle, Kurul vb. "Kaydet aşağıda kalıyor").
        // Formlu sayfalarda da (Firma/Çalışan düzenle...) alt düğmeler yapışkan.
        Action::configureUsing(fn (Action $aksiyon) => $aksiyon->stickyModalHeader()->stickyModalFooter());
        BasePage::stickyFormActions();

        // Excel şablon / Excel–KATİP yükleme düğmeleri telefonda gizli (mobil.css).
        MobilGorunum::kaydet();

        // Personel / firma / İGU-hekim bilgisi düzeltilince, bilginin kopyalandığı
        // evraklar (tutanak, atama yazısı, iş izni...) da güncellenir (06.10.2026).
        Calisan::updated(fn ($c) => BagliKayitGuncelleyici::calisanGuncellendi($c));
        Firma::updated(fn ($f) => BagliKayitGuncelleyici::firmaGuncellendi($f));
        IsgProfesyoneli::updated(fn ($p) => BagliKayitGuncelleyici::profesyonelGuncellendi($p));
        // Tablo içi "Düzenle" pencerelerinde kaydetme sonrası "X evrak güncellendi"
        // (düzenleme sayfaları için bkz. KaydetUstte::afterSave).
        EditAction::configureUsing(fn ($a) => $a->after(fn () => BagliKayitGuncelleyici::bildir()));

        // Portalda yanlış şifre denemesi: çalışanın açık eğitimlerinin zaman çizelgesine "Hatalı giriş denemesi" düşer.
        Event::listen(Failed::class, function (Failed $e): void {
            if ($e->guard !== 'calisan' || blank($e->credentials['eposta'] ?? null)) {
                return;
            }
            $calisan = Calisan::query()->where('eposta', $e->credentials['eposta'])->first();
            if (! $calisan) {
                return;
            }
            EgitimAtamasi::query()->where('calisan_id', $calisan->id)->where('durum', '!=', 'tamamlandi')->get()
                ->each(function (EgitimAtamasi $a): void {
                    $sayi = $a->olaylar()->where('tur', 'hatali_giris')->count() + 1;
                    EgitimOlayi::yaz($a->id, 'hatali_giris', 'Hatalı giriş denemesi', 'Şifre yanlış girildi (toplam '.$sayi.'. hatalı deneme).', $a->calisan_id);
                });
        });

        // Uzaktan eğitim portalına (kullanıcı kodu / e-posta) her giriş günlüğe düşer.
        Event::listen(Login::class, function (Login $e): void {
            if ($e->guard === 'calisan') {
                EgitimGirisi::kaydet((int) $e->user->getAuthIdentifier());
            }
        });
    }
}
