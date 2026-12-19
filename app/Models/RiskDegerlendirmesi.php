<?php

namespace App\Models;

use App\Support\RiskDegerlendirmesiUretici;
use App\Support\RiskSkorlama;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Firma risk değerlendirmesi (rapor). Firma künyesi kayıt anında snapshot'lanır;
 * geçerlilik tarihi tehlike sınıfına göre otomatik hesaplanır.
 */
class RiskDegerlendirmesi extends Model
{
    use HasFactory;

    protected $table = 'risk_degerlendirmeleri';

    protected $guarded = ['id'];

    protected $casts = [
        'rapor_tarihi' => 'date',
        'gecerlilik_tarihi' => 'date',
        'ekip' => 'array',
        'sablon_verisi' => 'array',
        'haric_tehlikeler' => 'array',
        'kilitli_at' => 'datetime',
        'pdf_talep_edildi_at' => 'datetime',
        'pdf_hazir_at' => 'datetime',
    ];

    /**
     * Bu sayıdan çok maddeli raporlarda PDF, tıklama anında (senkron) değil
     * arka planda (cron ile) üretilir — paylaşımlı hosting'in istek süresi
     * sınırı büyük raporlarda indirmeyi "boş sayfa" ile kesiyordu.
     * Bkz. RiskDegerlendirmesiUretici, App\Console\Commands\RiskPdfUret.
     */
    public const PDF_ARKA_PLAN_ESIGI = 200;

    protected static function booted(): void
    {
        static::saving(function (RiskDegerlendirmesi $rd): void {
            $firma = $rd->firma;

            if ($firma) {
                $rd->firma_unvan ??= $firma->unvan;
                $rd->firma_sgk_sicil_no ??= $firma->sgk_sicil_no;
                $rd->firma_nace ??= trim($firma->nace_kodu.' '.$firma->nace_aciklama);
                $rd->tehlike_sinifi ??= $firma->tehlike_sinifi;
                $rd->firma_adres ??= $firma->adres;
                // Bu değerlendirmeye özel İGU seçilmediyse firmanın atanmış İGU'su esas alınır.
                $rd->igu_id ??= $firma->igu_id;

                // [H4] 6331 otomatik vade: ilk kayıtta veya rapor_tarihi / tehlike_sinifi değiştiğinde (elle değiştirilmediyse) yeniden hesapla.
                $vadeYenile = ! $rd->gecerlilik_tarihi
                    || (($rd->isDirty('rapor_tarihi') || $rd->isDirty('tehlike_sinifi')) && ! $rd->isDirty('gecerlilik_tarihi'));

                if ($rd->rapor_tarihi && $vadeYenile) {
                    $sinif = $rd->tehlike_sinifi ?: $firma->tehlike_sinifi;
                    $yil = (int) config('isg.risk_gecerlilik_yili.'.$sinif, 4);
                    $rd->gecerlilik_tarihi = Carbon::parse($rd->rapor_tarihi)->addYears($yil);
                }
            }

            // Hastane formu seçili firmada (Fine-Kinney) yeni değerlendirme hastane şablonunda açılır.
            if (! $rd->exists && blank($rd->cikti_sablonu) && $rd->yontem === 'fine_kinney' && $firma?->risk_cikti_sablonu === 'hastane') {
                $rd->cikti_sablonu = 'hastane';
            }

            $rd->belge_no ??= static::belgeNoUret();

            // İçerik değiştiyse (pdf_* alanları hariç) önbellekteki PDF artık
            // güncel değil — RiskPdfUret komutu yeniden üretsin diye temizle.
            if ($rd->exists && $rd->isDirty() && ! $rd->isDirty(['pdf_talep_edildi_at', 'pdf_hazir_at', 'pdf_yolu'])) {
                $rd->pdfOnbellegiTemizle();
            }
        });

        static::created(function (RiskDegerlendirmesi $rd): void {
            \App\Support\DenetimKaydedici::kaydet('Risk Değerlendirmesi', 'olusturdu', ($rd->belge_no ?: 'RD').' (v'.($rd->revizyon_no ?? 0).') oluşturuldu', $rd->firma_id, static::class, $rd->id);
        });

        static::updated(function (RiskDegerlendirmesi $rd): void {
            if ($rd->wasChanged('kilitli_at') && $rd->kilitli_at !== null) {
                \App\Support\DenetimKaydedici::kaydet('Risk Değerlendirmesi', 'kilitledi', ($rd->belge_no ?: 'RD').' imzalandı ve kilitlendi', $rd->firma_id, static::class, $rd->id);
            } elseif ($rd->wasChanged(['durum', 'revizyon_no', 'rapor_tarihi'])) {
                \App\Support\DenetimKaydedici::kaydet('Risk Değerlendirmesi', 'guncelledi', ($rd->belge_no ?: 'RD').' güncellendi', $rd->firma_id, static::class, $rd->id);
            }
        });
    }

    public function oncekiVersiyon(): BelongsTo
    {
        return $this->belongsTo(self::class, 'onceki_versiyon_id');
    }

    /** İmzalanıp kilitlenmiş değişmez sürüm mü? (F3) */
    public function kilitliMi(): bool
    {
        return $this->kilitli_at !== null;
    }

    /**
     * Risk değerlendirmesini imzalanmış olarak kilitler ve yürürlüğe alır (F3).
     * Kilitlenen sürümde değişiklik yapılamaz; değişiklik için yeniVersiyonAc() kullanılır.
     */
    public function kilitle(?int $userId = null): void
    {
        $this->yururlugeAl();
        $this->forceFill([
            'kilitli_at' => now(),
            'kilitli_by' => $userId ?? auth()->id(),
        ])->save();
    }

    /**
     * Kilitli (veya mevcut) sürümden tüm maddeleriyle yeni bir taslak revizyon açar (F3).
     * Önceki sürüm salt-okunur arşiv olarak değişmeden kalır.
     */
    public function yeniVersiyonAc(?string $neden = null): self
    {
        return \Illuminate\Support\Facades\DB::transaction(function () use ($neden): self {
            $yeni = $this->replicate([
                'belge_no', 'gecerlilik_tarihi', 'kilitli_at', 'kilitli_by', 'pdf_yolu', 'pdf_talep_edildi_at', 'pdf_hazir_at',
            ]);
            $yeni->belge_no = static::belgeNoUret();
            $yeni->durum = 'taslak';
            $yeni->revizyon_no = (int) ($this->revizyon_no ?? 0) + 1;
            $yeni->revizyon_nedeni = $neden ?: ('v'.($this->revizyon_no ?? 0).' sürümünden yeni revizyon açıldı');
            $yeni->rapor_tarihi = now()->toDateString();
            $yeni->onceki_versiyon_id = $this->id;
            $yeni->kilitli_at = null;
            $yeni->kilitli_by = null;
            $yeni->save();

            foreach ($this->maddeler()->get() as $madde) {
                $kopya = $madde->replicate();
                $kopya->risk_degerlendirmesi_id = $yeni->id;
                $kopya->save();
            }

            return $yeni;
        });
    }

    /**
     * İSG Risk Değerlendirmesi Yönetmeliği md.6 zorunlu ekip rollerini denetler (F3).
     *
     * @return array<int, string> Eksik zorunlu rol adları
     */
    public function md6EkipEksikleri(): array
    {
        $firma = $this->firma;
        $ekip = collect($this->ekip ?? []);
        $eksikler = [];

        $ekipteVar = function (string $anahtar) use ($ekip): bool {
            return $ekip->contains(function ($u) use ($anahtar): bool {
                $metin = mb_strtolower(trim((string) (($u['gorev'] ?? '').' '.($u['unvan'] ?? '').' '.($u['ekip_gorevi'] ?? ''))), 'UTF-8');

                return filled($u['ad_soyad'] ?? $u['ad'] ?? null) && str_contains($metin, $anahtar);
            });
        };

        $oto = $firma ? \App\Support\RiskEkibiOtomatik::uyeler($firma) : [];
        $imza = $firma ? collect(\App\Support\RiskEkibiOtomatik::imzaSahipleri($firma)) : collect();

        if (! ($firma?->isveren_ad || $firma?->isveren_vekili || $ekipteVar('işveren'))) {
            $eksikler[] = 'İşveren veya İşveren Vekili (Zorunlu)';
        }
        if (! ($firma?->igu_hizmeti_yok) && ! ($this->igu_id || $firma?->igu_id || $ekipteVar('uzman'))) {
            $eksikler[] = 'İş Güvenliği Uzmanı (Zorunlu)';
        }
        if (! ($firma?->hekim_hizmeti_yok) && ! ($firma?->isyeri_hekimi_id || $ekipteVar('hekim'))) {
            $eksikler[] = 'İşyeri Hekimi (Zorunlu)';
        }
        if (empty($oto['Çalışan Temsilcisi']) && ! $ekipteVar('temsilci')) {
            $eksikler[] = 'Çalışan Temsilcisi (Zorunlu)';
        }
        $destekVar = $imza->contains(fn ($u) => str_contains(mb_strtolower((string) ($u['unvan'] ?? ''), 'UTF-8'), 'destek'))
            || $ekipteVar('destek')
            || ($firma && $firma->atamaYazilari()->whereIn('rol_anahtari', ['sondurme_ekibi', 'kurtarma_ekibi', 'koruma_ekibi', 'ilkyardim_ekibi'])->exists());
        if (! $destekVar) {
            $eksikler[] = 'Destek Elemanı (Yön. md.6 — Zorunlu)';
        }
        $bilgiSahibiVar = $ekipteVar('birim') || $ekipteVar('sorumlu') || $ekipteVar('bilgi') || $ekipteVar('müdür') || $ekipteVar('mudur') || $ekipteVar('şef') || $ekipteVar('sef') || $ekipteVar('usta');
        if (! $bilgiSahibiVar && $imza->count() < 5) {
            $eksikler[] = 'İşyerindeki Bütün Birimleri Temsil Eden Bilgi Sahibi Çalışan (Yön. md.6/1-ç)';
        }

        return $eksikler;
    }

    /** Bursa Şehir Hastanesi formu: çıktı (Excel/PDF) hastanenin kendi şablonunda üretilir. */
    public function hastaneMi(): bool
    {
        return $this->cikti_sablonu === 'hastane';
    }

    public static function belgeNoUret(): string
    {
        return \App\Support\BelgeNumarasi::sonraki(static::class, 'belge_no', 'RD-'.now()->year.'-');
    }

    public function firma(): BelongsTo
    {
        return $this->belongsTo(Firma::class);
    }

    /** Bu değerlendirmeyi hazırlayan İGU — firmanın atanmış İGU'sundan farklı olabilir. */
    public function igu(): BelongsTo
    {
        return $this->belongsTo(IsgProfesyoneli::class);
    }

    public function maddeler(): HasMany
    {
        return $this->hasMany(RiskMaddesi::class)->orderBy('sira');
    }

    public function yontemEtiketi(): string
    {
        return config('isg.risk_yontemleri.'.$this->yontem, $this->yontem);
    }

    public function fineKinneyMi(): bool
    {
        return $this->yontem === 'fine_kinney';
    }

    /** Üç eksenli (Olasılık × Frekans/Saptanabilirlik × Şiddet) yöntem mi — bkz. RiskSkorlama::ucEksenliMi(). */
    public function ucEksenliMi(): bool
    {
        return RiskSkorlama::ucEksenliMi($this->yontem);
    }

    public function gecerlilikGecti(): bool
    {
        return $this->gecerlilik_tarihi && $this->gecerlilik_tarihi->isPast();
    }

    /** Durumlar (13.11.2026): firma/birim başına tek "Yürürlükte"; eskiler "Arşiv". */
    public const DURUMLAR = ['taslak' => 'Taslak', 'yayinlandi' => 'Yürürlükte', 'arsiv' => 'Arşiv'];

    public const DURUM_RENKLERI = ['taslak' => 'gray', 'yayinlandi' => 'success', 'arsiv' => 'warning'];

    /**
     * Bu değerlendirmeyi yürürlüğe alır; aynı firma + aynı birim/proje için yürürlükteki
     * diğer değerlendirmeler arşive alınır (hastane gibi birim birim değerlendirmeler birbirini etkilemez).
     */
    public function yururlugeAl(): void
    {
        \Illuminate\Support\Facades\DB::transaction(function (): void {
            static::query()->where('firma_id', $this->firma_id)->whereKeyNot($this->getKey())
                ->where('durum', 'yayinlandi')
                ->where(fn ($q) => filled($this->proje_adi) ? $q->where('proje_adi', $this->proje_adi) : $q->whereNull('proje_adi')->orWhere('proje_adi', ''))
                ->update(['durum' => 'arsiv']);
            $this->update(['durum' => 'yayinlandi']);
        });
    }

    /**
     * Firmanın geçerli (esas alınan) değerlendirmesi: yürürlükte işaretli olan; yoksa arşiv
     * dışındaki en son rapor tarihli olan.
     */
    public static function gecerliOlan(int $firmaId): ?self
    {
        return static::query()->where('firma_id', $firmaId)->where('durum', 'yayinlandi')->latest('rapor_tarihi')->latest('id')->first()
            ?? static::query()->where('firma_id', $firmaId)->where('durum', '!=', 'arsiv')->latest('rapor_tarihi')->latest('id')->first();
    }

    /**
     * Risk Değerlendirmesi Yönetmeliği md.12 — rapor tarihinden sonra yenilemeyi gerektiren olaylar:
     * iş kazası / ramak kala / meslek hastalığı, işyerine yeni iş ekipmanı girmesi.
     *
     * @return array<int, string>
     */
    public function revizyonGerekceleri(): array
    {
        $tarih = $this->rapor_tarihi;
        $firma = $this->firma;
        if (! $tarih || ! $firma) {
            return [];
        }

        $gerekce = [];
        $kaza = $firma->isKazasiRaporlari()->whereDate('kaza_tarihi', '>', $tarih)->count()
            + $firma->olayKayitlari()->where('olay_tipi', 'is_kazasi')->whereDate('olay_tarihi', '>', $tarih)->count();
        $ramak = $firma->olayKayitlari()->where('olay_tipi', 'ramak_kala')->whereDate('olay_tarihi', '>', $tarih)->count();
        $mh = $firma->meslekHastaligiBildirimleri()->whereDate(\Illuminate\Support\Facades\DB::raw('COALESCE(tani_tarihi, ogrenme_tarihi, created_at)'), '>', $tarih)->count();
        $ekipman = $firma->isEkipmanlari()->where('aktif', true)->whereDate('created_at', '>', $tarih)->count();
        $qrRamak = \Illuminate\Support\Facades\Schema::hasTable('ramak_kala_bildirimleri')
            ? RamakKalaBildirimi::query()->where('company_id', $firma->id)->whereDate('created_at', '>', $tarih)->count()
            : 0;
        $ramak += $qrRamak;
        $kimyasal = \Illuminate\Support\Facades\Schema::hasTable('kimyasal_urunler')
            ? KimyasalUrun::query()->where('firma_id', $firma->id)->where('aktif', true)->whereDate('created_at', '>', $tarih)->count()
            : 0;
        $olcumAsim = \Illuminate\Support\Facades\Schema::hasTable('ortam_olcumleri')
            ? OrtamOlcumu::query()->where('firma_id', $firma->id)->get()->sum(function (OrtamOlcumu $o) use ($tarih): int {
                return collect($o->olcumler ?? [])->filter(function ($m) use ($tarih): bool {
                    return ($m['sonuc'] ?? null) === 'asim'
                        && filled($m['olcum_tarihi'] ?? null)
                        && \Illuminate\Support\Carbon::parse($m['olcum_tarihi'])->gt($tarih);
                })->count();
            })
            : 0;

        if ($kaza) {
            $gerekce[] = $kaza.' iş kazası';
        }
        if ($ramak) {
            $gerekce[] = $ramak.' ramak kala olay';
        }
        if ($mh) {
            $gerekce[] = $mh.' meslek hastalığı bildirimi';
        }
        if ($ekipman) {
            $gerekce[] = $ekipman.' yeni iş ekipmanı';
        }
        if ($kimyasal) {
            $gerekce[] = $kimyasal.' yeni tehlikeli kimyasal';
        }
        if ($olcumAsim) {
            $gerekce[] = $olcumAsim.' ortam ölçümü sınır değer aşımı';
        }

        return $gerekce;
    }

    /**
     * Arka planda üretilmiş PDF hâlâ güncel mi — talep edildikten sonra
     * içerik değişmemiş VE dosya diskte gerçekten var mı.
     */
    public function pdfHazirMi(bool $imzali = true): bool
    {
        return $this->pdf_yolu
            && $this->pdf_hazir_at
            && (! $this->pdf_talep_edildi_at || $this->pdf_hazir_at->gte($this->pdf_talep_edildi_at))
            && Storage::disk('local')->exists($this->pdfDosyasi($imzali));
    }

    /** Önbellekteki PDF'in seçilen nüshası (imzalı = pdf_yolu, imzasız yanında ayrı dosya). */
    public function pdfDosyasi(bool $imzali = true): string
    {
        return $imzali ? (string) $this->pdf_yolu : RiskDegerlendirmesiUretici::onbellekYolu($this, false);
    }

    /**
     * İçerik değiştiğinde (madde eklendi/silindi/puan değişti vb.) önbellekteki
     * PDF artık güncel değildir — dosyayı sil, alanları sıfırla. Kaydetmez;
     * çağıran taraf (kendi saving hook'u ya da açıkça saveQuietly) kaydeder.
     */
    public function pdfOnbellegiTemizle(): void
    {
        if ($this->pdf_yolu) {
            Storage::disk('local')->delete([$this->pdf_yolu, $this->pdfDosyasi(false)]);
        }

        $this->pdf_yolu = null;
        $this->pdf_hazir_at = null;
        $this->pdf_talep_edildi_at = null;
    }

    /**
     * ISO 45001 Kontrol Hiyerarşisi etiketi (Eliminasyon > İkame > Mühendislik > İdari > KKD).
     * Önce açık etiketlere ([Eliminasyon], [Mühendislik] vb.), yoksa metindeki anahtar kelimelere bakar.
     */
    public static function kontrolHiyerarsisiTahmin(?string $metin): string
    {
        $ham = trim((string) $metin);
        if ($ham === '') {
            return 'idari';
        }

        $k = mb_strtolower(str_replace(['İ', 'I'], ['i', 'ı'], $ham), 'UTF-8');

        if (str_contains($k, '[eliminasyon]') || preg_match('/\b(ortadan kald|iptal et|yasakla|bertaraf|kaldırıl|eliminasyon)/u', $k)) {
            return 'eliminasyon';
        }
        if (str_contains($k, '[ikame]') || preg_match('/\b(ikame|daha az tehlikeli|su bazlı|alternatif madde|yerine kullan)/u', $k)) {
            return 'ikame';
        }
        if (str_contains($k, '[mühendislik]') || str_contains($k, '[muhendislik]') || preg_match('/\b(koruyucu|korkuluk|havalandırma|topraklama|kaçak akım|sensör|kilit|kilitleme|bariyer|izolasyon|ekran|susturucu|yangın algılama|acil stop|emniyet valf|paratoner|mühendislik|periyodik kontrol)/u', $k)) {
            return 'muhendislik';
        }
        if (str_contains($k, '[kkd]') || preg_match('/\b(kkd|baret|eldiven|gözlük|maske|emniyet kemeri|kulaklık|iş ayakkabısı|çelik burun|siperlik|yelek|tulum|kişisel koruyucu)/u', $k)) {
            return 'kkd';
        }

        return 'idari';
    }

    /**
     * Belge bütünlük özeti (SHA-256) — denetimde rapor içeriğinin değişmediğini doğrulamak için
     * kapakta ve belge kaydında gösterilir.
     */
    public function belgeHash(): string
    {
        $maddeler = $this->relationLoaded('maddeler')
            ? $this->maddeler
            : $this->maddeler()->orderBy('sira')->get(['id', 'tehlike', 'puan', 'oneri', 'son_puan', 'durum']);

        $govde = implode('|', [
            'MEHSE-RD-V1',
            (string) $this->id,
            (string) $this->firma_id,
            (string) $this->belge_no,
            (string) ($this->revizyon_no ?? '00'),
            (string) $this->yontem,
            (string) $this->rapor_tarihi?->toDateString(),
            (string) $this->kilitli_at?->toIso8601String(),
            $maddeler->map(fn (RiskMaddesi $m) => implode(':', [
                trim((string) $m->tehlike),
                (string) $m->puan,
                trim((string) $m->oneri),
                (string) $m->son_puan,
            ]))->implode(';'),
        ]);

        return hash('sha256', $govde);
    }

    /**
     * Yönetici özeti, kontrol hiyerarşisi dağılımı ve açık/yüksek riskler için DÖF takip listesi.
     *
     * @return array<string, mixed>
     */
    public function riskOzeti(): array
    {
        $maddeler = $this->relationLoaded('maddeler')
            ? $this->maddeler
            : $this->maddeler()->orderBy('sira')->get();

        $toplam = $maddeler->count();
        $yuksekKritik = 0;
        $orta = 0;
        $dusuk = 0;
        $acik = 0;
        $kapali = 0;
        $ilkToplam = 0.0;
        $sonToplam = 0.0;
        $puanliSayi = 0;
        $hiyerarsi = [
            'eliminasyon' => 0,
            'ikame' => 0,
            'muhendislik' => 0,
            'idari' => 0,
            'kkd' => 0,
        ];
        $dofListesi = [];

        foreach ($maddeler as $m) {
            $kisa = $m->duzeyKisa();
            if (in_array($kisa, ['ÇY', 'YK', 'KR'], true)) {
                $yuksekKritik++;
            } elseif (in_array($kisa, ['ÖN', 'OD'], true)) {
                $orta++;
            } elseif ($kisa) {
                $dusuk++;
            }

            if ($m->durum === 'kapali') {
                $kapali++;
            } else {
                $acik++;
            }

            if ($m->puan !== null && (float) $m->puan > 0) {
                $ilkToplam += (float) $m->puan;
                $sonToplam += (float) ($m->son_puan ?? $m->puan);
                $puanliSayi++;
            }

            $h = self::kontrolHiyerarsisiTahmin($m->oneri);
            $hiyerarsi[$h] = ($hiyerarsi[$h] ?? 0) + 1;

            if ($m->durum !== 'kapali' && (in_array($kisa, ['ÇY', 'YK', 'KR', 'ÖN', 'OD'], true) || ! RiskMaddesi::otomatikTerminMi($m->termin))) {
                $dofListesi[] = [
                    'id' => $m->id,
                    'bolum' => $m->bolum ?: 'Genel',
                    'tehlike' => $m->tehlike,
                    'puan' => $m->puan,
                    'duzey_kisa' => $kisa ?: '—',
                    'renk' => $m->rengi(),
                    'hiyerarsi' => $h,
                    'hiyerarsi_etiket' => SahaBulgusu::KONTROL_HIYERARSISI_KISA[$h] ?? 'İdari',
                    'oneri' => $m->oneri ?: '—',
                    'sorumlu' => $m->sorumluMetni(),
                    'termin' => $m->terminMetni($this->yontem),
                    'son_puan' => $m->son_puan,
                    'son_duzey_kisa' => $m->sonDuzeyKisa() ?: '—',
                    'durum' => config('isg.risk_madde_durumlari.'.$m->durum, $m->durum ?: 'Açık'),
                ];
            }
        }

        usort($dofListesi, fn (array $a, array $b) => ((float) ($b['puan'] ?? 0) <=> (float) ($a['puan'] ?? 0)));

        $ortIlk = $puanliSayi > 0 ? round($ilkToplam / $puanliSayi, 1) : 0.0;
        $ortSon = $puanliSayi > 0 ? round($sonToplam / $puanliSayi, 1) : 0.0;
        $azaltma = $ilkToplam > 0 ? max(0, min(100, (int) round((($ilkToplam - $sonToplam) / $ilkToplam) * 100))) : 0;

        return [
            'toplam' => $toplam,
            'yuksek_kritik' => $yuksekKritik,
            'orta' => $orta,
            'dusuk' => $dusuk,
            'acik_aksiyon' => $acik,
            'kapali_aksiyon' => $kapali,
            'ortalama_ilk_puan' => $ortIlk,
            'ortalama_son_puan' => $ortSon,
            'risk_azaltma_yuzde' => $azaltma,
            'hiyerarsi' => $hiyerarsi,
            'dof_listesi' => $dofListesi,
        ];
    }
}
