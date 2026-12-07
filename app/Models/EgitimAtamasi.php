<?php

namespace App\Models;

use App\Support\EgitimTakibi;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Bir çalışana atanmış uzaktan eğitim. İlerleme (izlenen dersler) + sınav
 * sonuçları buna bağlı; `durum` bunlardan türetilir.
 */
class EgitimAtamasi extends Model
{
    use HasFactory;

    protected $table = 'egitim_atamalari';

    protected $guarded = ['id'];

    protected $casts = [
        'atandi_at' => 'datetime',
        'son_tarih' => 'date',
        'tamamlandi_at' => 'datetime',
        'on_test_at' => 'datetime',
        'on_test_cevaplar' => 'array',
        'igu_onay_at' => 'datetime',
        'ih_onay_at' => 'datetime',
        'on_test_puani' => 'integer',
        'yeniden_baslatma' => 'integer',
        'yeniden_baslatildi_at' => 'datetime',
    ];

    public function paket(): BelongsTo
    {
        return $this->belongsTo(EgitimPaketi::class, 'egitim_paketi_id');
    }

    public function calisan(): BelongsTo
    {
        return $this->belongsTo(Calisan::class);
    }

    public function atayan(): BelongsTo
    {
        return $this->belongsTo(User::class, 'atayan_user_id');
    }

    protected static function booted(): void
    {
        static::deleting(function (EgitimAtamasi $a): void {
            $a->girisler()->delete();
            $a->olaylar()->delete();
        });
    }

    /** Bu eğitimin açıldığı tarihler (giriş günlüğü). */
    public function girisler(): HasMany
    {
        return $this->hasMany(EgitimGirisi::class)->orderBy('giris_at');
    }

    /** Zaman çizelgesi olayları (en eski üstte). */
    public function olaylar(): HasMany
    {
        return $this->hasMany(EgitimOlayi::class, 'egitim_atamasi_id')->orderBy('olay_at')->orderBy('id');
    }

    public function ilerlemeler(): HasMany
    {
        return $this->hasMany(EgitimDersIlerlemesi::class);
    }

    public function sinavSonuclari(): HasMany
    {
        return $this->hasMany(EgitimSinavSonucu::class)->orderByDesc('deneme_no');
    }

    /** İzlenmiş ders sayısı / toplam ders (eager-loaded ilişki varsa N+1 sorgu atmaz). */
    public function izlenenDersSayisi(): int
    {
        if ($this->relationLoaded('ilerlemeler')) {
            return $this->ilerlemeler->where('izlendi', true)->count();
        }

        return $this->ilerlemeler()->where('izlendi', true)->count();
    }

    public function toplamDersSayisi(): int
    {
        if ($this->relationLoaded('paket') && $this->paket?->relationLoaded('dersler')) {
            return $this->paket->dersler->count();
        }

        return $this->paket->dersler()->count();
    }

    public function ilerlemeYuzdesi(): int
    {
        $toplam = $this->toplamDersSayisi();

        return $toplam > 0 ? (int) round($this->izlenenDersSayisi() / $toplam * 100) : 0;
    }

    /**
     * Konu başlığı (modül) bazında ilerleme: "Genel Konular 3/5 · Sağlık Konuları 0/2".
     * Dersi olmayan başlıklar yazılmaz.
     */
    public function modulOzeti(): string
    {
        $izlenenler = $this->ilerlemeler->where('izlendi', true)->pluck('egitim_dersi_id');

        return $this->paket->dersler->groupBy(fn (EgitimDersi $d) => $d->modul ?? 0)
            ->map(fn ($grup, $modul) => ($modul ? EgitimDersi::MODULLER[$modul] : 'Diğer').' '.$grup->whereIn('id', $izlenenler)->count().'/'.$grup->count())
            ->implode(' · ');
    }

    public function tumDerslerIzlendiMi(): bool
    {
        $toplam = $this->toplamDersSayisi();

        return $toplam > 0 && $this->izlenenDersSayisi() >= $toplam;
    }

    public function sonSinav(): ?EgitimSinavSonucu
    {
        if ($this->relationLoaded('sinavSonuclari')) {
            return $this->sinavSonuclari->sortByDesc('deneme_no')->first();
        }

        return $this->sinavSonuclari()->first();
    }

    public function basariliMi(): bool
    {
        if ($this->relationLoaded('sinavSonuclari')) {
            return $this->sinavSonuclari->contains(fn (EgitimSinavSonucu $s) => (bool) $s->gecti);
        }

        return $this->sinavSonuclari()->where('gecti', true)->exists();
    }

    /**
     * Sınav geçildi ama 4. modül yüz yüze (tehlikeli / çok tehlikeli) ve İGU henüz onaylamadı.
     * Onay alanı eklenmeden önce tamamlanmış atamalar onaylı sayılır.
     */
    /**
     * Çift onay (08.11.2026): sınavı geçen çalışanın eğitimi önce İGU (teknik konular;
     * tehlikeli / çok tehlikelide ayrıca 4. konunun yüz yüze pratiği), sonra işyeri hekimi
     * (sağlık konuları) onaylayınca tamamlanır. Daha önce tamamlanmış kayıtlar etkilenmez.
     */
    public static function ciftOnayAcikMi(): bool
    {
        return (bool) config('isg.uzaktan_egitim.cift_onay', true);
    }

    public function iguOnayiBekliyorMu(): bool
    {
        return $this->basariliMi()
            && (static::ciftOnayAcikMi() || $this->yuzYuzeTamamlamaGerekirMi())
            && $this->igu_onay_at === null
            && $this->durum !== 'tamamlandi';
    }

    /** İGU onayından sonra: işyeri hekimi onayı bekleniyor mu. */
    public function ihOnayiBekliyorMu(): bool
    {
        return static::ciftOnayAcikMi()
            && $this->basariliMi()
            && ! $this->iguOnayiBekliyorMu()
            && $this->ih_onay_at === null
            && $this->durum !== 'tamamlandi';
    }

    /** Herhangi bir onay bekleniyor mu (İGU / pratik ya da İH). */
    public function onayBekliyorMu(): bool
    {
        return $this->iguOnayiBekliyorMu() || $this->ihOnayiBekliyorMu();
    }

    /** Belge yalnız sınav geçilmiş ve gereken onaylar verilmişse açılır. */
    public function belgeAcikMi(): bool
    {
        return $this->basariliMi() && ! $this->onayBekliyorMu();
    }

    /** İGU onayı: teknik konular (+ tehlikeli / çok tehlikelide 4. konunun yüz yüze pratiği) onaylanır. */
    public function iguOnayla(?int $kullaniciId): void
    {
        if (! $this->iguOnayiBekliyorMu()) {
            return;
        }

        $this->forceFill(['igu_onay_at' => now(), 'igu_onaylayan_id' => $kullaniciId])->save();
        $this->durumuTazele();
    }

    /**
     * İşyeri hekimi onayı (sağlık konuları): İGU, firmanın kayıtlı hekimi adına işaretler;
     * hekimin adı ve sertifika / diploma no onay anında saklanır.
     */
    public function ihOnayla(?int $kullaniciId): void
    {
        if (! $this->ihOnayiBekliyorMu()) {
            return;
        }

        // Yönetmelik m.13 & 6331 m.15: sağlık konuları onayı ve hekim kaşesi yetkisiz kullanıcılarca verilemez.
        if ($kullaniciId !== null) {
            $onaylayan = User::find($kullaniciId);
            if ($onaylayan && ! $onaylayan->tibbiVeriGorebilirMi()) {
                return;
            }
        }

        $hekim = $this->calisan?->firma?->isyeriHekimi;

        $this->forceFill([
            'ih_onay_at' => now(),
            'ih_onaylayan_id' => $kullaniciId,
            'ih_ad_soyad' => $hekim?->ad_soyad,
            'ih_belge_no' => $hekim?->sertifika_no,
        ])->save();
        $this->durumuTazele();
    }

    /** Belgedeki QR'ın doğrulama kodu (tahmin edilemez; belge no UE-{id} sıralıdır, doğrulamada kullanılmaz). */
    public function dogrulamaKodu(): string
    {
        if (blank($this->dogrulama_kodu)) {
            $this->forceFill(['dogrulama_kodu' => Str::upper(Str::random(16))])->save();
        }

        return $this->dogrulama_kodu;
    }

    public function dogrulamaUrl(): string
    {
        return url('/belge-dogrula/'.$this->dogrulamaKodu());
    }

    public function sonrakiDeneme(): int
    {
        return (int) $this->sinavSonuclari()->max('deneme_no') + 1;
    }

    /** Yönetmelik alt sınırı (60) altına inilemeyen geçme puanı. */
    public function gecmePuani(): int
    {
        return max((int) $this->paket?->gecme_puani, (int) config('isg.uzaktan_egitim.gecme_puani_alt_sinir', 60));
    }

    /** Eğitim son kez (yeniden) başlatıldıktan sonra girilen sınavlar. */
    public function donemSinavlari(): HasMany
    {
        return $this->sinavSonuclari()
            ->when($this->yeniden_baslatildi_at, fn ($q) => $q->where('tamamlandi_at', '>', $this->yeniden_baslatildi_at));
    }

    /** Md.16/3: ilk sınav + en fazla iki tekrar. */
    public function kalanSinavHakki(): int
    {
        return max(0, (int) config('isg.uzaktan_egitim.sinav_hakki', 3) - $this->donemSinavlari()->count());
    }

    /**
     * Üç sınavda da başarısız olan temel eğitime yeniden katılır: ders
     * ilerlemesi silinir, sınav hakkı yenilenir. Eski sınavlar kayıtta kalır.
     */
    public function yenidenBaslat(): void
    {
        $this->ilerlemeler()->delete();
        $this->forceFill([
            'yeniden_baslatma' => $this->yeniden_baslatma + 1,
            'yeniden_baslatildi_at' => now(),
            'durum' => 'atandi',
        ])->save();
    }

    /** Ön test (seviye tespiti) gerekiyor mu — Md.16/1. */
    public function onTestBekliyorMu(): bool
    {
        return $this->on_test_at === null && ! $this->basariliMi() && $this->paket?->sorular()->exists();
    }

    /** Ön test seviyesi: <50 Başlangıç, 50-79 Orta, ≥80 İyi. */
    public static function seviyeEtiketi(int $puan): string
    {
        return $puan >= 80 ? 'İyi' : ($puan >= 50 ? 'Orta' : 'Başlangıç');
    }

    /**
     * Ön testte yanlış/boş cevaplanan sorulardan "dikkat edilecek konular" (modül
     * adı, soru sayısıyla). Soru id'leri havuzdan modülle eşlenir.
     *
     * @return array<int, array{konu: string, adet: int}>
     */
    public function onTestZayifKonulari(): array
    {
        $yanlislar = collect($this->on_test_cevaplar ?? [])
            ->filter(fn ($c) => (int) ($c['verilen_index'] ?? -1) !== (int) ($c['dogru_index'] ?? -2))
            ->pluck('id');

        if ($yanlislar->isEmpty()) {
            return [];
        }

        return EgitimPaketiSorusu::query()->whereIn('id', $yanlislar)->get()
            ->groupBy(fn ($s) => $s->modul ?: 0)
            ->map(fn ($g, $modul) => ['konu' => $modul ? (EgitimDersi::MODULLER[$modul] ?? 'Diğer') : 'Genel', 'adet' => $g->count()])
            ->sortByDesc('adet')->values()->all();
    }

    /** Fiilen izlenen toplam süre (saniye). */
    public function izlenenSure(): int
    {
        return (int) $this->ilerlemeler()->sum('izlenen_sn');
    }

    /** Md.12/3: tehlikeli / çok tehlikeli işyerinde 4. konu başlığı yüz yüze verilir. */
    public function dorduncuKonuYuzYuzeMi(): bool
    {
        return in_array($this->calisan?->firma?->tehlike_sinifi, config('isg.uzaktan_egitim.yuz_yuze_dorduncu_konu', []), true);
    }

    public function turEtiketi(): string
    {
        return config('isg.uzaktan_egitim.egitim_turleri.'.$this->egitim_turu)
            ?? config('isg.uzaktan_egitim.eski_egitim_turleri.'.$this->egitim_turu, (string) $this->egitim_turu);
    }

    /** İlerleme/sınav durumuna göre `durum` alanını günceller. */
    public function durumuTazele(): void
    {
        $yeni = match (true) {
            $this->iguOnayiBekliyorMu() => 'onay_bekliyor',
            $this->ihOnayiBekliyorMu() => 'ih_onay_bekliyor',
            $this->basariliMi() => 'tamamlandi',
            $this->donemSinavlari()->exists() => 'basarisiz',
            $this->izlenenDersSayisi() > 0 => 'devam',
            default => 'atandi',
        };

        if ($yeni === 'tamamlandi' && ! $this->tamamlandi_at) {
            $this->tamamlandi_at = now();
        }

        $yeniTamamlandi = $yeni === 'tamamlandi' && $this->durum !== 'tamamlandi';

        if ($this->durum !== $yeni || $this->isDirty('tamamlandi_at')) {
            $this->durum = $yeni;
            $this->save();
        }

        if ($yeniTamamlandi) {
            $this->egitimKaydinaIsle();
        }
    }

    /**
     * Temel İSG eğitimi (ilk defa / yenileme) tamamlanınca çalışanın Eğitim
     * Kayıtları'na tamamlanma tarihiyle işlenir — personel dosyası, eğitim
     * matrisi ve Yenileme Takibi bunu görür. Daha yeni bir kayıt varsa
     * dokunulmaz. İşbaşı eğitimi bu listede ayrı tür olmadığından işlenmez.
     * Tehlikeli / çok tehlikeli işyerinde 4. konu yüz yüze verilmeden temel
     * eğitim tamamlanmış sayılmaz (Md.12/3) — yüz yüze katılım formu girilince
     * Yenileme Takibi onu esas alır.
     */
    public function egitimKaydinaIsle(): ?EgitimKaydi
    {
        if (! $this->tamamlandi_at || ! $this->egitimKaydinaIslenirMi()) {
            return null;
        }

        $kayit = EgitimKaydi::firstOrNew(['calisan_id' => $this->calisan_id, 'tur' => EgitimTakibi::TEMEL_TUR]);

        if ($kayit->exists && $kayit->tarih && $kayit->tarih->gte($this->tamamlandi_at->copy()->startOfDay())) {
            return $kayit;
        }

        $kayit->fill([
            'tarih' => $this->tamamlandi_at->toDateString(),
            'notlar' => 'Uzaktan eğitim: '.($this->paket?->ad ?? '').' (otomatik)',
        ])->save();

        return $kayit;
    }

    public function egitimKaydinaIslenirMi(): bool
    {
        return in_array($this->egitim_turu, ['ilk_defa', 'yenileme'], true)
            && (! $this->yuzYuzeTamamlamaGerekirMi() || $this->igu_onay_at !== null);
    }

    /**
     * Online kısımdan sonra yüz yüze tamamlama gerekiyor mu: tehlikeli / çok tehlikelide 4. konu
     * (Md.12/3) ya da 4 saatlik Temel İSG Yenileme paketi (toplam 8 saatin kalan 4 saati, her sınıfta —
     * 23.11.2026 kararı). Gerekiyorsa eğitim kaydına İGU onayından sonra işlenir.
     */
    public function yuzYuzeTamamlamaGerekirMi(): bool
    {
        return $this->dorduncuKonuYuzYuzeMi() || $this->paket?->egitim_turu === 'yenileme';
    }

    public function durumEtiketi(): string
    {
        // Tehlikeli / çok tehlikelide ve 4 saatlik yenilemede İGU onayı = yüz yüze kısmın pratiği.
        if ($this->durum === 'onay_bekliyor' && $this->yuzYuzeTamamlamaGerekirMi()) {
            return config('isg.uzaktan_egitim.durumlar.pratik_bekliyor');
        }

        return config('isg.uzaktan_egitim.durumlar.'.$this->durum, $this->durum);
    }

    public function gecikti(): bool
    {
        return $this->son_tarih && $this->son_tarih->isPast() && ! $this->basariliMi();
    }
}
