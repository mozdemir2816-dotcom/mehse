<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'sertifika_gecerlilik' => 'date',
            'abonelik_baslangic' => 'date',
            'abonelik_bitis' => 'date',
            'aktif' => 'boolean',
            'ayarlar' => 'array',
            'app_authentication_secret' => 'encrypted',
            'app_authentication_recovery_codes' => 'encrypted:array',
            'yasal_onaylar' => 'array',
        ];
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->aktif;
    }

    public function routeNotificationForWhatsApp(): ?string
    {
        return $this->telefon;
    }

    public function firmalar(): HasMany
    {
        return $this->hasMany(Firma::class);
    }

    /** Sahip olmadığı ama ek/paylaşımlı erişim verilmiş firmalar. */
    public function paylasilanFirmalar(): BelongsToMany
    {
        return $this->belongsToMany(Firma::class, 'kullanici_firmalar');
    }

    public function sayfaYetkileri(): HasMany
    {
        return $this->hasMany(SayfaYetkisi::class);
    }

    public const ROL_ISYERI_HEKIMI = 'isyeri_hekimi';

    /**
     * İşyeri Hekimi (isyeri_hekimi) rolünün erişebileceği kesin beyaz liste.
     * 1. Firma ve Yasal Kimlik grubu salt-okunur (Kurul tutanağı imzalama istisnasıyla) açıktır;
     * DÖF, Saha Gözlem, Ekipman, QR Ramak Kala, Risk/ADEP ve Sistem yönetim ekranları
     * bu listede yer almadığı için hem yan menüde gizlenir hem doğrudan URL'de 403 döner.
     */
    public const HEKIM_IZINLI_SAYFALAR = [
        'ana-sayfa',
        'firma-resource',
        'firma-anasayfasi',
        'calisan',
        'calisan-resource',
        'kurul-toplantisi',
        'isg-katip-sozlesmeleri',
        'isg-profesyoneli-resource',
        'taseron-yonetimi',
        'risk-sihirbazi',
        'risk-degerlendirmesi-resource',
        'acil-durum-plani',
        'acil-durum-ekipleri',
        'yillik-planlar',
        'saglik-gozetimi',
        'muayene-formu',
        'ise-donus-belgesi',
        'meslek-hastaligi-bildirimi',
        'olay-kayitlari',
        'is-kazasi-raporu',
        'isveren-tebligleri',
        'uzaktan-egitim-takip',
        'profilim',
    ];

    /**
     * Sahip tarafından doğrudan yetkilendirilmiş HAP yöneticileri (e-posta).
     * Kullanıcı Yönetimi'nden açıkça kapatılmadığı (hap_tam_yetki === false) sürece
     * sahip ile aynı HAP tam yetkisine erişir; diğer MEHSE modüllerindeki yetkileri değişmez.
     *
     * @var array<int, string>
     */
    public const HAP_YETKILI_EPOSTALAR = [
        'btlcpr@hotmail.com',
    ];

    public function sahipMi(): bool
    {
        return $this->rol === 'sahip';
    }

    /**
     * HAP (Hastane Afet Planı) tam erişimi: sahip hesap VEYA sahip tarafından
     * yetkilendirilmiş (HAP_YETKILI_EPOSTALAR ya da Kullanıcı Yönetimi hap_tam_yetki) aktif kullanıcı.
     */
    public function hapErisimiVarMi(): bool
    {
        if (! $this->aktif) {
            return false;
        }

        if ($this->sahipMi()) {
            return true;
        }

        $ayarlar = is_array($this->ayarlar) ? $this->ayarlar : [];
        if (array_key_exists('hap_tam_yetki', $ayarlar)) {
            return $ayarlar['hap_tam_yetki'] === true;
        }

        return in_array(mb_strtolower(trim((string) $this->email)), self::HAP_YETKILI_EPOSTALAR, true);
    }

    /**
     * Muayene Formu (EK-2) ve İşe Dönüş Belgesi erişimi: İşyeri Hekimi + sahip hesabı.
     * 10.12.2026 kullanıcı kararı: sahip (İGU) de bu sayfalara girebilmeli; diğer uzmanlar giremez.
     * Gizli tahlil dosyaları (SaglikTahlilController) yalnız hekimde kalır.
     */
    public function saglikFormuErisimiVarMi(): bool
    {
        return $this->aktif && ($this->hekimMi() || $this->sahipMi());
    }

    public function hekimMi(): bool
    {
        return $this->rol === self::ROL_ISYERI_HEKIMI
            || (! $this->sahipMi() && $this->unvan === 'isyeri_hekimi');
    }

    /**
     * Bu kullanıcının görebileceği tüm firma id'leri (kendi + paylaşılan; hekim için yalnız atanan firmalar).
     * Firma modelinin görünürlük global scope'una bu metod BESLEME kaynağı olduğu için
     * kasıtlı olarak ham DB sorguları kullanır — Firma::query() üzerinden gidip sonsuz
     * döngüye (scope -> bu metod -> scope -> ...) girmemek için.
     */
    public function erisilebilirFirmaIdleri(): \Illuminate\Support\Collection
    {
        if ($this->sahipMi()) {
            return \Illuminate\Support\Facades\DB::table('firmalar')->pluck('id');
        }

        if ($this->hekimMi()) {
            return \Illuminate\Support\Facades\DB::table('kullanici_firmalar')
                ->where('user_id', $this->id)
                ->pluck('firma_id')
                ->unique()
                ->values();
        }

        $sahipOlunan = \Illuminate\Support\Facades\DB::table('firmalar')->where('user_id', $this->id)->pluck('id');
        $paylasilan = \Illuminate\Support\Facades\DB::table('kullanici_firmalar')->where('user_id', $this->id)->pluck('firma_id');

        return $sahipOlunan->merge($paylasilan)->unique()->values();
    }

    /**
     * [O6 · 10.12.2026] Kullanıcının bizzat çalıştığı firmalar: sahibi olduğu + kendisine atananlar.
     * erisilebilirFirmaIdleri()'nden farkı: sistem sahibi için TÜM firmalara genişlemez
     * (panel özetleri yalnız kişinin kendi portföyünü sayar).
     *
     * @return array<int, int>
     */
    public function calismaFirmaIdleri(): array
    {
        $sahip = \Illuminate\Support\Facades\DB::table('firmalar')->where('user_id', $this->id)->pluck('id');
        $atanan = \Illuminate\Support\Facades\DB::table('kullanici_firmalar')->where('user_id', $this->id)->pluck('firma_id');

        return $sahip->merge($atanan)->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    public function sayfaErisimiVarMi(string $anahtar): bool
    {
        if ($this->hekimMi()) {
            return in_array($anahtar, self::HEKIM_IZINLI_SAYFALAR, true);
        }

        if ($this->sahipMi()) {
            return true;
        }

        return $this->sayfaYetkileri()->where('sayfa_anahtari', $anahtar)->exists();
    }

    /**
     * 6331 m.15/5 & KVKK m.6: tıbbi tanı, EK-2 detayları, hekim notları, revir/aşı kayıtları — İşyeri Hekimi + sahip hesabı.
     * 10.12.2026 kullanıcı kararı: sahip (sistem sahibi İGU) de görür/kaydeder; diğer uzmanlar göremez.
     * Gizli laboratuvar tahlil DOSYALARI bu kurala bağlı DEĞİL — yalnız hekim (SaglikTahlilController, StorageErisimDenetleyici).
     */
    public function tibbiVeriGorebilirMi(): bool
    {
        return $this->hekimMi() || $this->sahipMi();
    }

    public function unvanEtiketi(): string
    {
        return config('isg.uzman_unvanlari.'.$this->unvan, $this->unvan ?: '—');
    }

    /** Kullanıcı Yetkileri ekranındaki abonelik planı seçenekleri (users.abonelik_plani). */
    public const ABONELIK_PLANLARI = [
        'deneme' => 'Deneme',
        'uzman' => 'Bireysel Uzman',
        'osgb' => 'Profesyonel OSGB',
        'kurumsal' => 'Kurumsal & Sanayi',
    ];

    /** Fatura & Profil sayfası (users.fatura_tipi). */
    public const FATURA_TIPLERI = [
        'bireysel' => 'Bireysel (şahıs)',
        'kurumsal' => 'Kurumsal (şirket)',
    ];

    /** Fatura bilgileri eksiksiz girilmiş mi (ad/ünvan, vergi/TC no, adres, il, ilçe). */
    public function faturaBilgisiTamMi(): bool
    {
        return filled($this->fatura_tipi) && filled($this->fatura_unvan) && filled($this->vergi_no)
            && filled($this->fatura_adresi) && filled($this->fatura_il) && filled($this->fatura_ilce)
            && ($this->fatura_tipi !== 'kurumsal' || filled($this->vergi_dairesi));
    }

    /**
     * Panel erişimi açık mı (App\Http\Middleware\CheckTrialPeriod). Sahip hesap ve
     * bitiş tarihi olmayan hesaplar muaf; bitiş günü dahil erişim sürer.
     */
    public function hasActiveTrial(): bool
    {
        if ($this->sahipMi() || ! $this->abonelik_bitis) {
            return true;
        }

        return $this->abonelikKalanGun() >= 0;
    }

    public function trialDaysRemaining(): ?int
    {
        return $this->abonelikKalanGun();
    }

    /** Panel üstündeki sarı uyarı bandı: bitişe 7 gün veya daha az kaldıysa. */
    public function shouldShowTrialWarning(): bool
    {
        $kalan = $this->abonelikKalanGun();

        return ! $this->sahipMi() && $kalan !== null && $kalan >= 0 && $kalan <= 7;
    }

    /** Aboneliğin bitişine kalan gün (negatifse süresi geçmiş). */
    public function abonelikKalanGun(): ?int
    {
        return $this->abonelik_bitis
            ? (int) now()->startOfDay()->diffInDays($this->abonelik_bitis, false)
            : null;
    }

    protected $hidden = [
        'password',
        'remember_token',
        'app_authentication_secret',
        'app_authentication_recovery_codes',
    ];

    // --- İki adımlı doğrulama (Filament uygulama tabanlı TOTP) -----------------

    public function getAppAuthenticationSecret(): ?string
    {
        return $this->app_authentication_secret;
    }

    public function saveAppAuthenticationSecret(#[\SensitiveParameter] ?string $secret): void
    {
        $this->app_authentication_secret = $secret;
        $this->save();
    }

    public function getAppAuthenticationHolderName(): string
    {
        return $this->email;
    }

    /** @return array<string>|null */
    public function getAppAuthenticationRecoveryCodes(): ?array
    {
        return $this->app_authentication_recovery_codes;
    }

    /** @param  array<string>|null  $codes */
    public function saveAppAuthenticationRecoveryCodes(#[\SensitiveParameter] ?array $codes): void
    {
        $this->app_authentication_recovery_codes = $codes;
        $this->save();
    }

    public function mfaAcikMi(): bool
    {
        return filled($this->app_authentication_secret);
    }
}
