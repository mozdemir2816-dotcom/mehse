<?php

namespace App\Models;

use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasName;
use Filament\Panel;
use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * İşyeri (işveren / işveren vekili) hesabı — aynı firmaya birden fazla yetkili
 * (İşveren, Fabrika Müdürü, İK Müdürü, İşveren Vekili vb.) tanımlanabilir.
 *
 * Hukuki İspat (6331 Tebellüğ):
 *  - Uzman yeni yetkili oluşturduğunda veya şifre sıfırladığında `sifre_degistirmeli = true` olur.
 *  - İşveren ilk girişinde veya 48 saatlik tek kullanımlık davet linkiyle kendi şifresini belirlediğinde
 *    `sifre_acik` KALICI OLARAK silinir (`null`), `sifre_degistirildi_at` ve `sifre_degistirme_ip` kaydedilir.
 */
class IsyeriHesabi extends Model implements AuthenticatableContract, FilamentUser, HasName
{
    use Authenticatable, Notifiable;

    protected $table = 'isyeri_hesaplari';

    protected $guarded = ['id'];

    protected $hidden = ['sifre', 'sifre_acik', 'davet_token_hash', 'remember_token'];

    protected $casts = [
        'sifre' => 'hashed',
        'sifre_acik' => 'encrypted',
        'aktif' => 'boolean',
        'ana_hesap' => 'boolean',
        'sifre_degistirmeli' => 'boolean',
        'son_giris_at' => 'datetime',
        'sifre_degistirildi_at' => 'datetime',
        'davet_son_gecerlilik_at' => 'datetime',
        'davet_gonderildi_at' => 'datetime',
    ];

    public const GOREVLER = [
        'İşveren' => 'İşveren',
        'İşveren Vekili' => 'İşveren Vekili',
        'Fabrika / İşletme Müdürü' => 'Fabrika / İşletme Müdürü',
        'İnsan Kaynakları Müdürü' => 'İnsan Kaynakları Müdürü',
        'Şantiye Şefi' => 'Şantiye Şefi',
        'İdari İşler Yetkilisi' => 'İdari İşler Yetkilisi',
    ];

    public function firma(): BelongsTo
    {
        return $this->belongsTo(Firma::class);
    }

    public function routeNotificationForMail(): ?string
    {
        if (filled($this->eposta) && ! str_ends_with(mb_strtolower((string) $this->eposta), '@giris.mehse.com') && filter_var($this->eposta, FILTER_VALIDATE_EMAIL)) {
            return (string) $this->eposta;
        }

        return $this->firma?->eposta ?: $this->eposta;
    }

    public function routeNotificationForWhatsApp(): ?string
    {
        return filled($this->telefon) ? (string) $this->telefon : $this->firma?->telefon;
    }

    /** Firmanın ana hesabını getirir, yoksa varsayılan kimlikle oluşturur (geriye dönük tam uyumlu). */
    public static function firmaIcin(Firma $firma): self
    {
        $mevcut = static::query()
            ->where('firma_id', $firma->id)
            ->when(Schema::hasColumn('isyeri_hesaplari', 'ana_hesap'), fn ($q) => $q->orderByDesc('ana_hesap'))
            ->orderBy('id')
            ->first();

        if ($mevcut) {
            return $mevcut;
        }

        return static::create([
            'firma_id' => $firma->id,
            ...static::yeniKimlik($firma),
        ]);
    }

    /**
     * Firma için yeni bir İşveren veya İşveren Vekili hesabı oluşturur.
     *
     * @param  array{ad_soyad: string, gorev?: ?string, eposta: string, telefon?: ?string, sifre?: ?string, ana_hesap?: bool, sifre_degistirmeli?: bool}  $veri
     */
    public static function yetkiliOlustur(Firma $firma, array $veri): self
    {
        $geciciSifre = filled($veri['sifre'] ?? null) ? trim((string) $veri['sifre']) : static::sifreUret();
        $anaHesap = (bool) ($veri['ana_hesap'] ?? ! static::query()->where('firma_id', $firma->id)->exists());

        if ($anaHesap && Schema::hasColumn('isyeri_hesaplari', 'ana_hesap')) {
            static::query()->where('firma_id', $firma->id)->update(['ana_hesap' => false]);
        }

        return static::create([
            'firma_id' => $firma->id,
            'ad_soyad' => trim((string) $veri['ad_soyad']),
            'gorev' => trim((string) ($veri['gorev'] ?? '')) ?: 'İşveren Vekili',
            'eposta' => mb_strtolower(trim((string) $veri['eposta'])),
            'telefon' => trim((string) ($veri['telefon'] ?? '')) ?: null,
            'sifre' => $geciciSifre,
            'sifre_acik' => $geciciSifre,
            'aktif' => true,
            'ana_hesap' => $anaHesap,
            'sifre_degistirmeli' => (bool) ($veri['sifre_degistirmeli'] ?? true),
        ]);
    }

    /** Uzman geçici şifre sıfırlaması — ilk girişte değiştirme zorunluluğu opsiyonel (varsayılan: true). */
    public function sifreyiSifirla(?string $ozelSifre = null, bool $ilkGiristeDegistir = false): string
    {
        $sifre = filled($ozelSifre) ? trim((string) $ozelSifre) : static::sifreUret();

        $guncelle = [
            'sifre' => $sifre,
            'sifre_acik' => $sifre,
            'remember_token' => null,
        ];

        if (Schema::hasColumn('isyeri_hesaplari', 'sifre_degistirmeli')) {
            $guncelle['sifre_degistirmeli'] = $ilkGiristeDegistir;
        }

        $this->update($guncelle);

        return $sifre;
    }

    /**
     * İşverenin kendi şifresini belirlemesi (ilk giriş, davet linki veya şifremi unuttum).
     * Hukuki ispat gereği `sifre_acik` KALICI olarak temizlenir (uzman artık göremez).
     */
    public function kendiSifresiniBelirle(string $yeniSifre, ?string $ip = null): void
    {
        $guncelle = [
            'sifre' => $yeniSifre,
            'sifre_acik' => null,
            'remember_token' => null,
        ];

        if (Schema::hasColumn('isyeri_hesaplari', 'sifre_degistirmeli')) {
            $guncelle['sifre_degistirmeli'] = false;
            $guncelle['sifre_degistirildi_at'] = now();
            $guncelle['sifre_degistirme_ip'] = $ip;
            $guncelle['davet_token_hash'] = null;
            $guncelle['davet_son_gecerlilik_at'] = null;
        }

        $this->forceFill($guncelle)->save();
    }

    /** Tek kullanımlık (varsayılan 48 saat geçerli) aktivasyon / şifre belirleme token'ı üretir. */
    public function davetTokeniUret(int $gecerlilikSaat = 48): string
    {
        $hamToken = Str::random(48);

        $this->forceFill([
            'davet_token_hash' => hash('sha256', $hamToken),
            'davet_son_gecerlilik_at' => now()->addHours($gecerlilikSaat),
            'davet_gonderildi_at' => now(),
        ])->save();

        return $hamToken;
    }

    public static function gecerliDavetTokeniBul(string $hamToken): ?self
    {
        if (strlen($hamToken) < 20 || ! Schema::hasColumn('isyeri_hesaplari', 'davet_token_hash')) {
            return null;
        }

        return static::query()
            ->with('firma')
            ->where('davet_token_hash', hash('sha256', $hamToken))
            ->where('aktif', true)
            ->whereNotNull('davet_son_gecerlilik_at')
            ->where('davet_son_gecerlilik_at', '>', now())
            ->first();
    }

    /** Uzman paneli için okunaklı hesap durumu özeti. */
    public function durumOzeti(): array
    {
        if (! $this->aktif) {
            return ['etiket' => 'Kapalı', 'renk' => 'danger'];
        }
        if ($this->sifre_degistirildi_at) {
            return ['etiket' => 'Kendi Şifresi Aktif', 'renk' => 'success'];
        }
        if ($this->davet_gonderildi_at) {
            return ['etiket' => 'Davet Gönderildi', 'renk' => 'warning'];
        }
        if ($this->sifre_degistirmeli) {
            return ['etiket' => 'İlk Giriş Bekliyor', 'renk' => 'warning'];
        }

        return ['etiket' => 'Aktif (Geçici Şifre)', 'renk' => 'info'];
    }

    /** @return array<string, mixed> */
    private static function yeniKimlik(Firma $firma): array
    {
        $sifre = static::sifreUret();

        $temel = [
            'eposta' => 'isyeri.'.$firma->id.'@giris.mehse.com',
            'sifre' => $sifre,
            'sifre_acik' => $sifre,
            'aktif' => true,
        ];

        if (Schema::hasColumn('isyeri_hesaplari', 'ad_soyad')) {
            $temel['ad_soyad'] = $firma->isveren_ad ?: ($firma->isveren_vekili ?: null);
            $temel['gorev'] = 'İşveren';
            $temel['telefon'] = $firma->telefon ?: null;
            $temel['ana_hesap'] = true;
            $temel['sifre_degistirmeli'] = false;
        }

        return $temel;
    }

    /** Okunması kolay 12 karakter — karışan harfler (0/O, 1/l/I) yok. */
    public static function sifreUret(): string
    {
        $harfler = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';

        return collect(range(1, 12))
            ->map(fn () => $harfler[random_int(0, strlen($harfler) - 1)])
            ->implode('');
    }

    // --- Auth -----------------------------------------------------------------

    public function getAuthPasswordName(): string
    {
        return 'sifre';
    }

    public function getAuthPassword(): ?string
    {
        return $this->sifre;
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $panel->getId() === 'isyeri'
            && $this->aktif
            && (bool) $this->firma?->aktif;
    }

    public function getFilamentName(): string
    {
        if (filled($this->ad_soyad)) {
            return (string) $this->ad_soyad;
        }

        return $this->firma?->kisa_ad ?: ($this->firma?->unvan ?? 'İşyeri');
    }
}
