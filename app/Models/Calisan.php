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
use Illuminate\Database\Eloquent\SoftDeletes;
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
    use SoftDeletes;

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

    protected static function booted(): void
    {
        static::created(function (Calisan $c): void {
            if ($c->aktif) {
                static::firmaCalisanSayisiniSenkronla($c->firma_id, -1);
            }
        });

        static::updated(function (Calisan $c): void {
            if ($c->wasChanged('aktif')) {
                static::firmaCalisanSayisiniSenkronla($c->firma_id, $c->aktif ? -1 : 1);
            }
        });

        static::deleted(function (Calisan $c): void {
            if ($c->aktif) {
                static::firmaCalisanSayisiniSenkronla($c->firma_id, 1);
            }
        });

        static::restored(function (Calisan $c): void {
            if ($c->aktif) {
                static::firmaCalisanSayisiniSenkronla($c->firma_id, -1);
            }
        });
    }

    /**
     * Çalışan eklendiğinde / pasife alındığında firma.calisan_sayisi elle farklı bir KATİP sayısına
     * sabitlenmemişse (0 veya değişim öncesi aktif liste sayısına eşitse) otomatik senkronlar.
     */
    public static function firmaCalisanSayisiniSenkronla(?int $firmaId, int $oncekiFark): void
    {
        if (! $firmaId) {
            return;
        }

        $firma = Firma::withoutGlobalScope('gorunurluk')->find($firmaId);
        if (! $firma) {
            return;
        }

        $guncelAktif = static::query()->where('firma_id', $firmaId)->where('aktif', true)->count();
        $oncekiAktif = max(0, $guncelAktif + $oncekiFark);
        $mevcutBildirilen = (int) $firma->calisan_sayisi;

        if ($mevcutBildirilen === 0 || $mevcutBildirilen === $oncekiAktif) {
            $firma->calisan_sayisi = $guncelAktif;
            if ((int) $firma->katip_aylik_dk === 0 || (int) $firma->katip_aylik_dk === Firma::yasalAylikDk($firma->tehlike_sinifi, $oncekiAktif)) {
                $firma->katip_aylik_dk = Firma::yasalAylikDk($firma->tehlike_sinifi, $guncelAktif);
            }
            $firma->saveQuietly();
        }
    }

    /** Aktif KKD zimmeti, acil durum ekip üyeliği ve İSG kurulu üyeliği sayıları. */
    public function aktifGorevVeZimmetSayilari(): array
    {
        return [
            'zimmet' => $this->kkdZimmetleri()->where('durum', 'teslim_edildi')->count(),
            'acil_ekip' => $this->acilEkipUyelikleri()->count(),
            'kurul' => $this->kurulUyelikleri()->where('aktif', true)->count(),
        ];
    }

    /** Pasife alma onayı için aktif zimmet/ekip/kurul uyarısı üretir. */
    public function pasifeAlmaUyarisi(): string
    {
        $s = $this->aktifGorevVeZimmetSayilari();
        $parcalar = [];
        if ($s['zimmet'] > 0) {
            $parcalar[] = "{$s['zimmet']} adet aktif KKD zimmeti";
        }
        if ($s['acil_ekip'] > 0) {
            $parcalar[] = "{$s['acil_ekip']} adet aktif acil durum ekip görevi";
        }
        if ($s['kurul'] > 0) {
            $parcalar[] = "{$s['kurul']} adet aktif İSG kurulu üyeliği";
        }

        $temel = 'Personel listeden düşer ama kaydı ve geçmiş evrakları (eğitim, KKD, muayene) korunur. Çıkış tarihi boşsa bugün yazılır.';

        if ($parcalar === []) {
            return $temel;
        }

        return '⚠ Bu çalışanın '.implode(', ', $parcalar).' bulunuyor; yine de pasife alınsın mı? '.$temel;
    }

    /** Arşivleme (SoftDelete) onayı için bağlı eğitim/uzaktan eğitim/tahlil uyarı metni üretir. */
    public function arsivlemeUyarisi(): string
    {
        $egitim = $this->egitimKayitlari()->count();
        $uzaktan = $this->egitimAtamalari()->count();
        $muayene = $this->muayeneFormlari()->count();
        $tahlil = $this->saglikTahlilDosyalari()->count();
        $gorev = $this->aktifGorevVeZimmetSayilari();

        $kalemler = [];
        if ($egitim > 0) {
            $kalemler[] = "{$egitim} eğitim kaydı";
        }
        if ($uzaktan > 0) {
            $kalemler[] = "{$uzaktan} uzaktan eğitim ataması";
        }
        if ($muayene > 0) {
            $kalemler[] = "{$muayene} EK-2 sağlık muayenesi";
        }
        if ($tahlil > 0) {
            $kalemler[] = "{$tahlil} sağlık tahlil dosyası";
        }
        if ($gorev['zimmet'] > 0) {
            $kalemler[] = "{$gorev['zimmet']} aktif KKD zimmeti";
        }
        if ($gorev['acil_ekip'] > 0) {
            $kalemler[] = "{$gorev['acil_ekip']} acil ekip görevi";
        }
        if ($gorev['kurul'] > 0) {
            $kalemler[] = "{$gorev['kurul']} kurul üyeliği";
        }

        if ($kalemler === []) {
            return 'Çalışan arşivlenecek (SoftDelete); gerektiğinde "Arşivlenenler" filtresinden geri alınabilir.';
        }

        return '⚠ Bu çalışana bağlı '.implode(', ', $kalemler).' bulunuyor. Çalışan arşivlenecek (kalıcı silinmez); bağlı eğitim, uzaktan eğitim ve sağlık tahlil kayıtları korunur. Devam edilsin mi?';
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

    public function saglikTahlilDosyalari(): HasMany
    {
        return $this->hasMany(SaglikTahlilDosyasi::class);
    }

    public function acilEkipUyelikleri(): HasMany
    {
        return $this->hasMany(AcilEkipUyesi::class);
    }

    public function kurulUyelikleri(): HasMany
    {
        return $this->hasMany(KurulUyesi::class);
    }

    public function yetkinlikler(): HasMany
    {
        return $this->hasMany(CalisanYetkinlik::class);
    }

    public function toolboxKatilimlari(): HasMany
    {
        return $this->hasMany(ToolboxKatilimci::class);
    }
}
