<?php

namespace App\Support;

use App\Models\EgitimAtamasi;
use App\Models\EgitimIsverenHatirlatmasi;
use App\Models\Firma;
use App\Models\UzaktanEgitimFirmaAyari;
use App\Notifications\OnlineEgitimIsverenHatirlatmaBildirimi;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

/**
 * Online eğitim işveren hatırlatması (14.12.2026): firmada uzaktan eğitimini bitirmeyen aktif
 * personelin listesi işverene e-postayla gider; WhatsApp için hazır metin üretilir.
 * Uzman Takip ekranından elle gönderir; ayrıca `egitim:isveren-hatirlat` her gün çalışır ve
 * atamadan en az ARALIK_GUN gün geçmiş, son hatırlatmadan beri ARALIK_GUN gün dolmuş firmalara
 * kendiliğinden gönderir (firma ayarında kapatılabilir).
 */
class OnlineEgitimIsverenHatirlatma
{
    public const ARALIK_GUN = 3;

    /** Eğitimi süren (bitirmemiş) atama durumları; onay bekleyenler personelin işini bitirmiştir. */
    public const BEKLEYEN_DURUMLAR = ['atandi', 'devam', 'sinav', 'basarisiz'];

    /** @return Collection<int, EgitimAtamasi> */
    public static function bekleyenler(Firma $firma): Collection
    {
        return EgitimAtamasi::query()
            ->whereIn('durum', self::BEKLEYEN_DURUMLAR)
            ->whereHas('calisan', fn ($q) => $q->where('firma_id', $firma->id)->where('aktif', true))
            ->with(['calisan', 'paket', 'ilerlemeler'])
            ->get()
            ->sortBy(fn (EgitimAtamasi $a) => mb_strtolower((string) $a->calisan?->ad_soyad))
            ->values();
    }

    /** Kişinin durumu tek cümle: "Hiç başlamadı", "%40 tamamlandı", "Sınavdan geçemedi" (+ gecikme). */
    public static function durumMetni(EgitimAtamasi $a): string
    {
        $izlenen = $a->izlenenDersSayisi();
        $metin = match (true) {
            $a->durum === 'basarisiz' => 'Sınavdan geçemedi',
            $izlenen === 0 && $a->durum === 'atandi' => 'Hiç başlamadı',
            $a->tumDerslerIzlendiMi() => 'Dersler bitti, sınav bekleniyor',
            default => '%'.$a->ilerlemeYuzdesi().' tamamlandı',
        };

        if ($a->gecikti()) {
            $metin .= ' — son tarih geçti ('.$a->son_tarih->format('d.m.Y').')';
        } elseif ($a->son_tarih) {
            $metin .= ' — son tarih '.$a->son_tarih->format('d.m.Y');
        }

        return $metin;
    }

    /** @return array{eposta: ?string, telefon: ?string, ad: string} */
    public static function alici(Firma $firma): array
    {
        $hesap = $firma->isyeriHesaplari()->where('aktif', true)->first();

        return [
            'eposta' => $hesap?->eposta ?: ($firma->eposta ?: null),
            'telefon' => $firma->telefon ?: ($hesap?->telefon ?: null),
            'ad' => trim((string) ($firma->isveren_ad ?: $firma->isveren_vekili)) ?: 'İşveren / İşveren Vekili',
        ];
    }

    /** İşveren panelinde online eğitim sayfası (yalnız aktif işyeri hesabı varsa). */
    public static function panelLinki(Firma $firma): ?string
    {
        return $firma->isyeriHesaplari()->where('aktif', true)->exists() ? url('/isyeri/online-egitim') : null;
    }

    /** WhatsApp / düz metin mesaj. */
    public static function mesajMetni(Firma $firma, Collection $bekleyenler): string
    {
        $alici = self::alici($firma);
        $satirlar = $bekleyenler->values()->map(fn (EgitimAtamasi $a, int $i) => ($i + 1).'. '.$a->calisan?->ad_soyad.' — '.self::durumMetni($a));

        $metin = "Sayın {$alici['ad']},\n"
            ."{$firma->unvan} bünyesinde yasal İSG online eğitimini henüz tamamlamayan {$bekleyenler->count()} çalışan var:\n"
            .$satirlar->implode("\n")."\n\n"
            .'Eğitimi tamamlamayan çalışanlar 6331 sayılı Kanun md.17 ve Çalışanların İSG Eğitimleri Yönetmeliği gereği eğitimsiz sayılır. '
            .'Çalışanlarınızın eğitimi en kısa sürede tamamlamasını rica ederiz.';

        if ($link = self::panelLinki($firma)) {
            $metin .= "\nGüncel durum: {$link}";
        }

        return $metin;
    }

    public static function whatsappLinki(Firma $firma, Collection $bekleyenler): string
    {
        $no = preg_replace('/\D/', '', (string) self::alici($firma)['telefon']);
        $no = match (true) {
            strlen($no) === 11 && str_starts_with($no, '0') => '9'.$no,
            strlen($no) === 10 => '90'.$no,
            default => $no,
        };

        return 'https://wa.me/'.$no.'?text='.rawurlencode(self::mesajMetni($firma, $bekleyenler));
    }

    public static function sonHatirlatma(Firma $firma): ?EgitimIsverenHatirlatmasi
    {
        return EgitimIsverenHatirlatmasi::query()->where('firma_id', $firma->id)->latest('id')->first();
    }

    public static function otomatikAcikMi(Firma $firma): bool
    {
        return UzaktanEgitimFirmaAyari::firmaIcin($firma->id)?->isveren_hatirlatma ?? true;
    }

    /**
     * İşverene e-posta gönderir ve kaydeder.
     *
     * @return array{gonderildi: bool, kisi: int, eposta: ?string, neden: ?string}
     */
    public static function gonder(Firma $firma, ?int $userId = null, bool $otomatik = false): array
    {
        $bekleyenler = self::bekleyenler($firma);
        $eposta = self::alici($firma)['eposta'];

        if ($bekleyenler->isEmpty()) {
            return ['gonderildi' => false, 'kisi' => 0, 'eposta' => $eposta, 'neden' => 'Eğitimi bitirmeyen personel yok.'];
        }

        if (blank($eposta)) {
            return ['gonderildi' => false, 'kisi' => $bekleyenler->count(), 'eposta' => null, 'neden' => 'Firmanın e-posta adresi kayıtlı değil (firma kaydı ya da işyeri hesabı).'];
        }

        Notification::route('mail', $eposta)->notify(new OnlineEgitimIsverenHatirlatmaBildirimi(
            firma: $firma,
            aliciAd: self::alici($firma)['ad'],
            satirlar: $bekleyenler->map(fn (EgitimAtamasi $a) => ['ad' => (string) $a->calisan?->ad_soyad, 'durum' => self::durumMetni($a)])->all(),
            panelLinki: self::panelLinki($firma),
            uzmanAd: $firma->user?->name,
        ));

        EgitimIsverenHatirlatmasi::query()->create([
            'firma_id' => $firma->id,
            'user_id' => $userId,
            'otomatik' => $otomatik,
            'kisi_sayisi' => $bekleyenler->count(),
            'eposta' => $eposta,
        ]);

        return ['gonderildi' => true, 'kisi' => $bekleyenler->count(), 'eposta' => $eposta, 'neden' => null];
    }

    /** Günlük otomatik gönderim; gönderilen firma sayısını döndürür. */
    public static function otomatikCalistir(?Carbon $simdi = null): int
    {
        $simdi ??= now();
        $esik = $simdi->copy()->subDays(self::ARALIK_GUN);
        $adet = 0;

        $firmalar = Firma::query()
            ->where('aktif', true)
            ->whereHas('calisanlar', fn ($q) => $q->where('aktif', true)->whereHas('egitimAtamalari', fn ($a) => $a
                ->whereIn('durum', self::BEKLEYEN_DURUMLAR)
                ->where('atandi_at', '<=', $esik)))
            ->get();

        foreach ($firmalar as $firma) {
            if (! self::otomatikAcikMi($firma)) {
                continue;
            }

            $son = self::sonHatirlatma($firma);
            if ($son && $son->created_at->greaterThan($esik)) {
                continue;
            }

            if (self::gonder($firma, null, true)['gonderildi']) {
                $adet++;
            }
        }

        return $adet;
    }
}
