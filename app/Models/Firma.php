<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use App\Models\Builders\FirmaBuilder;

class Firma extends Model
{
    use HasFactory;
    use Prunable;
    // Çöp Kutusu (13.10.2026): silinen firma ve bağlı tüm kayıtları COP_SURESI_AY
    // boyunca saklanır; süre dolunca kalıcı silinir (DB cascade alt kayıtları da siler).
    use SoftDeletes;

    public const COP_SURESI_AY = 3;

    protected $table = 'firmalar';

    public function newEloquentBuilder($query): FirmaBuilder
    {
        return new FirmaBuilder($query);
    }

    /**
     * Seçim listesindeki ad: kısa ad unvanın baş kısmı değilse (ör. "FOM – Şube") öne yazılır,
     * böylece aynı unvanlı şube/şantiye kayıtları ayırt edilir.
     */
    public function secimEtiketi(): string
    {
        $unvan = self::temizUnvan((string) $this->unvan);
        $kisa = trim((string) $this->kisa_ad);
        $sade = fn (string $s) => preg_replace('/[^a-z0-9]/', '', Str::lower(Str::ascii($s)));

        return $kisa === '' || str_starts_with($sade($unvan), $sade($kisa))
            ? $unvan
            : $kisa.' · '.$unvan;
    }

    /** Çift alt çizgi (__), mükerrer A.Ş. ve fazla boşlukları temizler. */
    public static function temizUnvan(string $unvan): string
    {
        $temiz = preg_replace('/\s*_{2,}\s*/u', ' — ', trim($unvan)) ?? trim($unvan);
        $temiz = preg_replace('/(\bA\.Ş\.)(\s+A\.Ş\.)+/iu', '$1', $temiz) ?? $temiz;

        return preg_replace('/\s{2,}/u', ' ', $temiz) ?? $temiz;
    }

    protected $guarded = ['id'];

    protected $casts = [
        'sozlesme_baslangic' => 'date',
        'sozlesme_bitis' => 'date',
        'aktif' => 'boolean',
        'calisan_sayisi' => 'integer',
        'katip_aylik_dk' => 'integer',
        'is_kalemleri' => 'array',
        'igu_hizmeti_yok' => 'boolean',
        'hekim_hizmeti_yok' => 'boolean',
        'dsp_hizmeti_yok' => 'boolean',
        'tam_sureli_igu' => 'boolean',
        'tam_sureli_hekim' => 'boolean',
    ];

    protected static function booted(): void
    {
        // [DB1] Firma kalıcı silinince (forceDelete) FK'siz tüm alt tablolar ve firma klasörleri temizlensin.
        // Çöp Kutusu'ndayken kayıtlar durur ama işyeri/çalışan/QR erişimi engellenir.
        static::forceDeleting(fn (Firma $f) => \App\Support\FirmaTemizleyici::temizle($f));

        static::saving(function (Firma $f): void {
            if (blank($f->user_id) && auth()->check()) {
                $f->user_id = auth()->id();
            }

            // [ISG2] İl adını Türkçe Başlık Harfine normalize et (ör. MERSİN -> Mersin, İSTANBUL -> İstanbul).
            if (filled($f->il)) {
                $f->il = mb_convert_case(
                    mb_strtolower(str_replace(['I', 'İ'], ['ı', 'i'], trim((string) $f->il)), 'UTF-8'),
                    MB_CASE_TITLE,
                    'UTF-8',
                );
            }

            // NACE kodunu 6 haneli standart biçime (XX.XX.XX) normalize et ("02.10 01" -> "02.10.01").
            if (filled($f->nace_kodu)) {
                $f->nace_kodu = NaceKodu::normalizeKod((string) $f->nace_kodu)
                    ?? preg_replace('/\s+/', ' ', trim((string) $f->nace_kodu));
            }

            // Çalışan sayısı veya tehlike sınıfı değiştiğinde (ve katip_aylik_dk ayrıca elle değiştirilmediyse)
            // İGU aylık hizmet süresini yasal dakika × çalışan sayısından otomatik güncelle.
            if ($f->exists && $f->isDirty(['calisan_sayisi', 'tehlike_sinifi']) && ! $f->isDirty('katip_aylik_dk')) {
                $f->katip_aylik_dk = static::yasalAylikDk($f->tehlike_sinifi, (int) $f->calisan_sayisi);
            }
        });

        static::created(function (Firma $f): void {
            \App\Support\DenetimKaydedici::kaydet('Firmalar', 'olusturdu', 'Firma eklendi: '.$f->unvan, $f->id, static::class, $f->id);
        });

        static::updated(function (Firma $f): void {
            if ($f->wasChanged('tehlike_sinifi')) {
                $f->gecerlilikTarihleriniSenkronla();
            }

            if ($f->wasChanged(['unvan', 'tehlike_sinifi', 'igu_id', 'isyeri_hekimi_id', 'dsp_id', 'aktif', 'igu_hizmeti_yok', 'hekim_hizmeti_yok', 'tam_sureli_igu', 'tam_sureli_hekim'])) {
                \App\Support\DenetimKaydedici::kaydet('Firmalar', 'guncelledi', 'Firma güncellendi: '.$f->unvan, $f->id, static::class, $f->id);
            }
        });

        // Kişi bazlı yetkilendirme: sahip olmayan bir kullanıcı sadece kendi firmalarını
        // ve kendisine paylaşılan firmaları görür. Konsol/kuyruk/test bağlamında (auth yok)
        // veya sahip hesabında hiçbir filtre uygulanmaz.
        static::addGlobalScope('gorunurluk', function (\Illuminate\Database\Eloquent\Builder $query): void {
            $user = auth()->user();

            // Portal (Calisan guard) veya konsol/kuyruk bağlamında bu kısıtlama uygulanmaz.
            if (! $user instanceof User || $user->sahipMi()) {
                return;
            }

            $query->whereIn('firmalar.id', $user->erisilebilirFirmaIdleri());
        });
    }

    /** Çöp Kutusu'nda COP_SURESI_AY'ı dolduran firmalar — model:prune ve copuTemizle() kalıcı siler. */
    public function prunable(): Builder
    {
        return static::onlyTrashed()->where('deleted_at', '<=', now()->subMonths(self::COP_SURESI_AY));
    }

    /**
     * Süresi dolanları kalıcı siler. Sunucuda zamanlayıcı (cron) olmayabileceği için
     * Firmalar listesi açılırken de çağrılır.
     */
    public static function copuTemizle(): int
    {
        return (new static)->pruneAll();
    }

    /** Çöp Kutusu'ndaki firma kalıcı silinmeden önce kalan gün. */
    public function copteKalanGun(): ?int
    {
        if ($this->deleted_at === null) {
            return null;
        }

        return max(0, (int) ceil(now()->diffInDays($this->deleted_at->copy()->addMonths(self::COP_SURESI_AY), false)));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Kullanıcının kendi firmaları + OSGB içinde kendisine atanan (kullanici_firmalar) firmaları. */
    public function scopeCalismaPortfoyu(Builder $query, User|int|null $user = null): Builder
    {
        $aktif = match (true) {
            $user instanceof User => $user,
            is_int($user) => User::query()->find($user),
            default => (\Filament\Facades\Filament::auth()->user() instanceof User ? \Filament\Facades\Filament::auth()->user() : null)
                ?? (auth()->user() instanceof User ? auth()->user() : null),
        };

        if (! $aktif instanceof User) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereIn('firmalar.id', $aktif->calismaFirmaIdleri());
    }

    public function igu(): BelongsTo
    {
        return $this->belongsTo(IsgProfesyoneli::class, 'igu_id');
    }

    public function isyeriHekimi(): BelongsTo
    {
        return $this->belongsTo(IsgProfesyoneli::class, 'isyeri_hekimi_id');
    }

    public function dsp(): BelongsTo
    {
        return $this->belongsTo(IsgProfesyoneli::class, 'dsp_id');
    }

    public function isyeriHesabi(): HasOne
    {
        return $this->hasOne(IsyeriHesabi::class)->orderByDesc('ana_hesap')->orderBy('id');
    }

    public function isyeriHesaplari(): HasMany
    {
        return $this->hasMany(IsyeriHesabi::class)->orderByDesc('ana_hesap')->orderBy('id');
    }

    public function calisanlar(): HasMany
    {
        return $this->hasMany(Calisan::class);
    }

    public function riskDegerlendirmeleri(): HasMany
    {
        return $this->hasMany(RiskDegerlendirmesi::class);
    }

    public function egitimKatilimlari(): HasMany
    {
        return $this->hasMany(EgitimKatilim::class);
    }

    public function atamaYazilari(): HasMany
    {
        return $this->hasMany(AtamaYazisi::class);
    }

    public function calisanTemsilcisiSecimi(): HasOne
    {
        return $this->hasOne(CalisanTemsilcisiSecimi::class);
    }

    public function checklistVadeleri(): HasMany
    {
        return $this->hasMany(FirmaChecklistVadesi::class);
    }

    public function kurulToplantilari(): HasMany
    {
        return $this->hasMany(KurulToplantisi::class);
    }

    public function kurulUyeleri(): HasMany
    {
        return $this->hasMany(KurulUyesi::class);
    }

    public function egitimSinavlari(): HasMany
    {
        return $this->hasMany(EgitimSinavi::class);
    }

    public function tespitOneriDefteri(): HasOne
    {
        return $this->hasOne(TespitOneriDefteri::class);
    }

    public function onayliDefterNushalari(): HasMany
    {
        return $this->hasMany(OnayliDefterNushasi::class);
    }

    public function periyodikKontrol(): HasOne
    {
        return $this->hasOne(PeriyodikKontrol::class);
    }

    public function isEkipmanlari(): HasMany
    {
        return $this->hasMany(IsEkipmani::class);
    }

    public function ortamOlcumu(): HasOne
    {
        return $this->hasOne(OrtamOlcumu::class);
    }

    public function kkdMatrisi(): HasOne
    {
        return $this->hasOne(KkdMatrisi::class);
    }

    public function saglikGozetimi(): HasOne
    {
        return $this->hasOne(SaglikGozetimi::class);
    }

    public function kimyasalRiskDegerlendirmesi(): HasOne
    {
        return $this->hasOne(KimyasalRiskDegerlendirmesi::class);
    }

    public function kazaIstatistikleri(): HasMany
    {
        return $this->hasMany(KazaIstatistigi::class);
    }

    public function iseDonusBelgeleri(): HasMany
    {
        return $this->hasMany(IseDonusBelgesi::class);
    }

    public function kontrolKartlari(): HasMany
    {
        return $this->hasMany(KontrolKarti::class);
    }

    public function yanginGuvenligi(): HasOne
    {
        return $this->hasOne(YanginGuvenligiDegerlendirmesi::class);
    }

    public function kimyasalUrunler(): HasMany
    {
        return $this->hasMany(KimyasalUrun::class);
    }

    public function afisler(): HasMany
    {
        return $this->hasMany(IsgAfis::class);
    }

    public function kkdZimmetFormlari(): HasMany
    {
        return $this->hasMany(KkdZimmetFormu::class);
    }

    public function isIzinFormlari(): HasMany
    {
        return $this->hasMany(IsIzinFormu::class);
    }

    public function cezaTebligTutanaklari(): HasMany
    {
        return $this->hasMany(CezaTebligTutanagi::class);
    }

    public function talimatlar(): HasMany
    {
        return $this->hasMany(Talimat::class);
    }

    public function yillikPlanlar(): HasMany
    {
        return $this->hasMany(YillikPlan::class);
    }

    public function isbasiEgitimTutanaklari(): HasMany
    {
        return $this->hasMany(IsbasiEgitimTutanagi::class);
    }

    public function tatbikatTutanaklari(): HasMany
    {
        return $this->hasMany(TatbikatTutanagi::class);
    }

    public function sertifikalar(): HasMany
    {
        return $this->hasMany(Sertifika::class);
    }

    public function dofRaporlari(): HasMany
    {
        return $this->hasMany(DofRaporu::class);
    }

    public function sahaAnalizleri(): HasMany
    {
        return $this->hasMany(SahaAnalizi::class);
    }

    public function sahaDenetimleri(): HasMany
    {
        return $this->hasMany(SahaDenetimi::class);
    }

    public function isKazasiRaporlari(): HasMany
    {
        return $this->hasMany(IsKazasiRaporu::class);
    }

    public function sahaBulgulari(): HasMany
    {
        return $this->hasMany(SahaBulgusu::class);
    }

    public function pkdKayitlari(): HasMany
    {
        return $this->hasMany(PkdKaydi::class);
    }

    public function ziyaretciler(): HasMany
    {
        return $this->hasMany(Ziyaretci::class);
    }

    public function taseronlar(): HasMany
    {
        return $this->hasMany(Taseron::class);
    }

    public function kkdZimmetleri(): HasMany
    {
        return $this->hasMany(KkdZimmet::class);
    }

    public function kkdStokKartlari(): HasMany
    {
        return $this->hasMany(KkdStokKarti::class);
    }

    public function olayKayitlari(): HasMany
    {
        return $this->hasMany(OlayKaydi::class);
    }

    public function ipcTebligleri(): HasMany
    {
        return $this->hasMany(IpcTebligi::class);
    }

    public function muayeneFormlari(): HasMany
    {
        return $this->hasMany(MuayeneFormu::class);
    }

    public function meslekHastaligiBildirimleri(): HasMany
    {
        return $this->hasMany(MeslekHastaligiBildirimi::class);
    }

    public function ziyaretProgramlari(): HasMany
    {
        return $this->hasMany(ZiyaretProgrami::class);
    }

    public function arsivDosyalari(): HasMany
    {
        return $this->hasMany(ArsivDosya::class);
    }

    public function acilDurumPlani(): HasOne
    {
        return $this->hasOne(AcilDurumPlani::class);
    }

    public function acilEkipler(): HasMany
    {
        return $this->hasMany(AcilEkip::class);
    }

    public function acilDurumKrokisi(): HasOne
    {
        return $this->hasOne(AcilDurumKrokisi::class);
    }

    public function tabelaTasarimlari(): HasMany
    {
        return $this->hasMany(TabelaTasarimi::class);
    }

    /**
     * 6331 Yönetmeliklerine göre çalışan sayısı × tehlike sınıfı aylık İGU hizmet süresi (dk).
     */
    public static function yasalAylikDk(?string $tehlikeSinifi, ?int $calisanSayisi): int
    {
        $kisi = max(0, (int) $calisanSayisi);
        if ($kisi === 0 || blank($tehlikeSinifi)) {
            return 0;
        }

        return $kisi * (int) config('isg.igu_aylik_dk.'.$tehlikeSinifi, 10);
    }

    /**
     * 6331 Yönetmeliklerine göre aylık İGU, İşyeri Hekimi ve DSP hizmet süreleri (dk).
     *
     * @return array{igu: int, hekim: int, dsp: int}
     */
    public static function yasalHizmetSureleri(?string $tehlikeSinifi, ?int $calisanSayisi): array
    {
        $kisi = max(0, (int) $calisanSayisi);
        if ($kisi === 0 || blank($tehlikeSinifi)) {
            return ['igu' => 0, 'hekim' => 0, 'dsp' => 0];
        }

        $igu = $kisi * (int) config('isg.igu_aylik_dk.'.$tehlikeSinifi, 10);
        $hekim = $kisi * (int) config('isg.hekim_aylik_dk.'.$tehlikeSinifi, 5);
        $dsp = 0;
        if ($tehlikeSinifi === 'cok_tehlikeli' && $kisi >= 10) {
            $dspKisiDk = match (true) {
                $kisi >= 250 => 20,
                $kisi >= 50 => 15,
                default => 10,
            };
            $dsp = $kisi * $dspKisiDk;
        }

        return ['igu' => $igu, 'hekim' => $hekim, 'dsp' => $dsp];
    }

    /**
     * Etkin çalışan sayısı: aktif çalışan listesi doluysa o sayı, liste boşsa firma kartındaki
     * (KATİP / elle girilen) `calisan_sayisi` esas alınır.
     */
    public function etkinCalisanSayisi(): int
    {
        if (array_key_exists('aktif_calisan_sayisi', $this->attributes)) {
            $aktif = (int) $this->attributes['aktif_calisan_sayisi'];
        } else {
            $aktif = $this->exists
                ? $this->calisanlar()->where('aktif', true)->count()
                : 0;
        }

        return $aktif > 0 ? $aktif : (int) $this->calisan_sayisi;
    }

    /**
     * İGU'nun bu firmada ayda çalışması gereken süre (dk). İSG-KATİP sözleşmesindeki süre
     * (en son yüklenen KATİP Excel'i — güncel çalışan sayısı ve tehlike sınıfına göre KATİP
     * hesaplar) varsa o; yoksa etkin çalışan sayısı × tehlike sınıfına göre yönetmelik dakikası.
     */
    public function iguAylikDk(?int $calisan = null): int
    {
        if ((int) $this->katip_aylik_dk > 0) {
            return (int) $this->katip_aylik_dk;
        }

        return static::yasalAylikDk($this->tehlike_sinifi, $calisan ?? $this->etkinCalisanSayisi());
    }

    /**
     * Firma tehlike sınıfı değiştiğinde bağlı Risk Değerlendirmesi ve Acil Durum Planı
     * geçerlilik tarihlerini yeni tehlike sınıfının 6331 periyoduna (2/4/6 yıl) göre
     * senkronize eder — kayıt ekranı ile uyarı ekranlarının aynı tarihi göstermesini sağlar.
     */
    public function gecerlilikTarihleriniSenkronla(): void
    {
        if (blank($this->tehlike_sinifi)) {
            return;
        }

        $rdYil = (int) config('isg.risk_gecerlilik_yili.'.$this->tehlike_sinifi, 4);
        RiskDegerlendirmesi::query()
            ->where('firma_id', $this->id)
            ->where('durum', '!=', 'arsiv')
            ->whereNotNull('rapor_tarihi')
            ->get()
            ->each(function (RiskDegerlendirmesi $rd) use ($rdYil): void {
                $rd->tehlike_sinifi = $this->tehlike_sinifi;
                $rd->gecerlilik_tarihi = \Illuminate\Support\Carbon::parse($rd->rapor_tarihi)->addYears($rdYil);
                $rd->saveQuietly();
            });

        $adepYil = (int) config('isg.acil_durum.gecerlilik_yili.'.$this->tehlike_sinifi, 6);
        AcilDurumPlani::query()
            ->where('firma_id', $this->id)
            ->whereNotNull('rapor_tarihi')
            ->get()
            ->each(function (AcilDurumPlani $adep) use ($adepYil): void {
                $adep->gecerlilik_tarihi = \Illuminate\Support\Carbon::parse($adep->rapor_tarihi)->addYears($adepYil);
                $adep->saveQuietly();
            });
    }

    public function tehlikeSinifiEtiketi(): string
    {
        return config('isg.tehlike_siniflari.'.$this->tehlike_sinifi, $this->tehlike_sinifi);
    }

    /**
     * Seçili iş kalemlerinin (bkz. isg.kkd_matris.is_kalemleri) önerilen eğitim
     * konu metinleri. Yeni bir eğitim kaydı OLUŞTURMAZ; EgitimKatilim/İşbaşı
     * Eğitimi sayfalarının "işyerine özgü konular" listesini önerilerle
     * doldurmak için kullanılır.
     *
     * @return array<int, string>
     */
    public function isKalemiEgitimKonulari(): array
    {
        if (blank($this->is_kalemleri)) {
            return [];
        }

        $tumMaddeler = collect(config('isg.kkd_matris.is_kalemleri', []))->flatten(1);

        return $tumMaddeler
            ->whereIn('anahtar', $this->is_kalemleri)
            ->pluck('egitim_konusu')
            ->filter()
            ->values()
            ->all();
    }

    /** Risk değerlendirmesi geçerlilik süresi (yıl) — tehlike sınıfına göre. */
    public function riskGecerlilikYili(): int
    {
        return config('isg.risk_gecerlilik_yili.'.$this->tehlike_sinifi, 4);
    }

    public function sozlesmeAktifMi(): bool
    {
        return $this->aktif
            && (! $this->sozlesme_bitis || $this->sozlesme_bitis->isFuture());
    }

    /**
     * Yıllık planda, atanmış uzman (firma sözleşme başlangıcı) öncesindeki
     * aylar seçilemez. Verilen yıl için seçilebilir İLK ay indeksini (0=Ocak …
     * 11=Aralık) döndürür: 0 → kısıt yok, 12 → o yılın tamamı kilitli
     * (sözleşme sonraki yıl başlıyor).
     */
    public function sivilSavunmaPlanlari(): HasMany
    {
        return $this->hasMany(SivilSavunmaPlani::class);
    }

    public function madenSgDokumanlari(): HasMany
    {
        return $this->hasMany(MadenSgDokumani::class);
    }

    public function planKilitAyIndeksi(int $yil): int
    {
        $baslangic = $this->sozlesme_baslangic;

        if (! $baslangic || $baslangic->year < $yil) {
            return 0;
        }

        if ($baslangic->year > $yil) {
            return 12;
        }

        return $baslangic->month - 1;
    }
}
