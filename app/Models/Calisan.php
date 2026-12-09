<?php

namespace App\Models;

use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasName;
use Filament\Panel;
use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\Access\Authorizable;

/**
 * Çalışan (personel) — bir firmaya bağlı. Uzaktan Eğitim portalına (panel: portal)
 * e-posta + şifre ile girer, yalnız kendisine atanmış eğitimleri görür. Şifre İSG
 * uzmanı tarafından atama sırasında üretilir (`sifre` sütunu, `password` değil).
 */
class Calisan extends Model implements AuthenticatableContract, FilamentUser, HasName
{
    use Authenticatable;
    use Authorizable;
    use HasFactory;

    protected $table = 'calisanlar';

    protected $guarded = ['id'];

    protected $hidden = ['sifre', 'remember_token'];

    protected $casts = [
        'ise_giris' => 'date',
        'isten_cikis' => 'date',
        'dogum_tarihi' => 'date',
        'myk_gecerlilik' => 'date',
        'src_gecerlilik' => 'date',
        'psikoteknik_gecerlilik' => 'date',
        'operatorluk_gecerlilik' => 'date',
        'rol_etiketleri' => 'array',
        'agir_tehlikeli_iste' => 'boolean',
        'aktif' => 'boolean',
        'sifre_belirlendi_at' => 'datetime',
        'kvkk_onay_at' => 'datetime',
        'sifre' => 'hashed',
    ];

    public const CINSIYETLER = ['erkek' => 'Erkek', 'kadin' => 'Kadın'];

    /** Çalışan rol rozetleri (N3). */
    public const ROL_ETIKETLERI = [
        'ilkyardimci' => 'İlk Yardımcı',
        'kurtarma' => 'Kurtarma Ekibi',
        'sondurme' => 'Söndürme Ekibi',
        'koruma' => 'Koruma Ekibi',
        'temsilci' => 'Çalışan Temsilcisi',
        'forklift' => 'Forklift Operatörü',
        'vinc' => 'Vinç Operatörü',
        'yuksekte' => 'Yüksekte Çalışan',
        'elektrik' => 'Yetkili Elektrikçi',
        'kaynak' => 'Kaynak Operatörü',
    ];

    /** Kişisel mesleki belge geçerlilikleri ve kalan gün bilgisi (N3). */
    public function meslekiBelgeler(): array
    {
        $bugun = \Illuminate\Support\Carbon::today();
        $alanlar = [
            'MYK' => $this->myk_gecerlilik,
            'SRC' => $this->src_gecerlilik,
            'Psikoteknik' => $this->psikoteknik_gecerlilik,
            'Operatörlük' => $this->operatorluk_gecerlilik,
        ];

        $sonuc = [];
        foreach ($alanlar as $ad => $tarih) {
            if (! $tarih) {
                continue;
            }
            $kalan = (int) $bugun->diffInDays($tarih->copy()->startOfDay(), false);
            $sonuc[] = [
                'ad' => $ad,
                'tarih' => $tarih->format('d.m.Y'),
                'kalan_gun' => $kalan,
                'durum' => $kalan < 0 ? 'dolmus' : ($kalan <= 30 ? 'yaklasan' : 'gecerli'),
            ];
        }

        return $sonuc;
    }

    /** Özel durum alanı serbest metin; bunlar yalnız öneri listesi. */
    public const OZEL_DURUM_ONERILERI = ['Engelli', 'Hükümlü', 'Eski hükümlü', 'Gebe / emziren', 'Genç çalışan (18 yaş altı)', 'Kronik hastalık'];

    public function cinsiyetEtiketi(): ?string
    {
        return self::CINSIYETLER[$this->cinsiyet] ?? null;
    }

    /** KVKK: listelerde TC'nin yalnız ilk 3 ve son 2 hanesi görünür. */
    public function maskeliTc(): ?string
    {
        if (blank($this->tc)) {
            return null;
        }

        return strlen($this->tc) === 11
            ? substr($this->tc, 0, 3).'******'.substr($this->tc, -2)
            : $this->tc;
    }

    public function engelliMi(): bool
    {
        return str_contains(mb_strtolower((string) $this->ozel_durum), 'engel');
    }

    // --- Portal auth --------------------------------------------------------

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
        if ($panel->getId() !== 'portal' || ! $this->aktif || blank($this->sifre)) {
            return false;
        }

        // [DB1] Silinmiş (Çöp Kutusu) veya pasif firmaların çalışanları portala giremez.
        $firma = $this->firma()->withoutGlobalScope('gorunurluk')->first();

        return $firma !== null
            && (bool) $firma->aktif
            && $this->egitimAtamalari()->exists();
    }

    public function getFilamentName(): string
    {
        return $this->ad_soyad;
    }

    // --- İlişkiler ---------------------------------------------------------

    public function firma(): BelongsTo
    {
        return $this->belongsTo(Firma::class);
    }

    public function egitimKayitlari(): HasMany
    {
        return $this->hasMany(EgitimKaydi::class);
    }

    public function egitimAtamalari(): HasMany
    {
        return $this->hasMany(EgitimAtamasi::class);
    }

    public function kkdZimmetleri(): HasMany
    {
        return $this->hasMany(KkdZimmet::class);
    }

    public function muayeneFormlari(): HasMany
    {
        return $this->hasMany(MuayeneFormu::class);
    }
}
