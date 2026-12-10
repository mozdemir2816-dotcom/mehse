<?php

namespace App\Support;

use App\Models\Firma;
use App\Models\IsyeriHesabi;
use App\Models\SahaBulgusu;
use App\Models\User;
use App\Notifications\DofKanitReddedildiBildirimi;
use App\Notifications\DofOnayaGonderildiBildirimi;
use App\Notifications\DofOnaylandiKapatildiBildirimi;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Çift Taraflı DÖF Kapatma Onay Akışı (OPEN → PENDING_APPROVAL → CLOSED / REJECTED).
 *
 * - İşveren yalnızca kendi firmasına ait OPEN (acik/devam_ediyor) veya REJECTED DÖF'lere
 *   düzeltme kanıtı (local gizli depolamada fotoğraf + açıklama) yükleyip onaya gönderebilir.
 * - İşveren DÖF'ü doğrudan kapatamaz (CLOSED yapamaz).
 * - Yalnızca ilgili firmanın yetkili İSG Uzmanı (veya Admin) kanıtı onaylayıp CLOSED yapabilir
 *   veya zorunlu gerekçeyle REJECTED durumuna çevirebilir.
 */
final class DofOnayServisi
{
    public const OZEL_DISK = 'local';

    public const OZEL_KLASOR = 'dof-kanit-ozel';

    public static function uzmanYetkiliMi(User $user, int $firmaId): bool
    {
        if (! $user->aktif || $user->hekimMi()) {
            return false;
        }

        if ($user->sahipMi()) {
            return true;
        }

        if (Firma::query()->withoutGlobalScopes()->whereKey($firmaId)->where('user_id', $user->id)->exists()) {
            return true;
        }

        return RamakKalaDofDonusturucu::uzmanYetkiliMi($user, $firmaId);
    }

    /**
     * İşveren: Düzeltme fotoğrafını gizli (local) depolamaya yükler ve kaydı PENDING_APPROVAL yapar.
     */
    public static function isverenKanitGonder(
        SahaBulgusu $bulgu,
        IsyeriHesabi $hesap,
        UploadedFile $foto,
        string $aciklama,
    ): SahaBulgusu {
        abort_unless($hesap->aktif && (int) $bulgu->firma_id === (int) $hesap->firma_id, 403, 'Bu DÖF kaydına erişim yetkiniz yok.');
        abort_if($bulgu->kapaliMi(), 403, 'Kapatılmış (CLOSED) DÖF kaydına yeni kanıt yüklenemez.');
        abort_if($bulgu->onayBekliyorMu(), 403, 'Bu DÖF zaten İSG Uzmanı onayında (Onay Bekliyor); sonuçlanmadan yeni yükleme yapılamaz.');
        abort_unless($bulgu->isverenKanitYukleyebilirMi(), 403, 'Bu durumdaki DÖF kaydına kanıt yüklenemez.');

        abort_if(mb_strlen(trim($aciklama)) < 5, 422, 'Yapılan düzeltme açıklaması en az 5 karakter olmalıdır.');

        $klasor = self::OZEL_KLASOR.'/'.$bulgu->firma_id.'/'.$bulgu->id;
        $yeniYol = Storage::disk(self::OZEL_DISK)->putFile($klasor, $foto);
        abort_if(! $yeniYol, 500, 'Düzeltme kanıt fotoğrafı kaydedilemedi.');

        return self::isverenKanitKaydet($bulgu, $hesap, $yeniYol, $aciklama);
    }

    /**
     * Gizli (local) diske önceden yüklenmiş kanıt dosyasıyla kaydı PENDING_APPROVAL yapar.
     * [O1 · 10.12.2026] İşveren Evrakları sayfasındaki form da artık bu tek akışı kullanır.
     */
    public static function isverenKanitKaydet(
        SahaBulgusu $bulgu,
        IsyeriHesabi|\App\Models\Calisan $hesap,
        string $yeniYol,
        string $aciklama,
        ?string $gonderenAdi = null,
    ): SahaBulgusu {
        abort_unless(($hesap->aktif ?? true) && (int) $bulgu->firma_id === (int) $hesap->firma_id, 403, 'Bu DÖF kaydına erişim yetkiniz yok.');
        abort_if($bulgu->kapaliMi(), 403, 'Kapatılmış (CLOSED) DÖF kaydına yeni kanıt yüklenemez.');
        abort_if($bulgu->onayBekliyorMu(), 403, 'Bu DÖF zaten İSG Uzmanı onayında (Onay Bekliyor); sonuçlanmadan yeni yükleme yapılamaz.');
        abort_unless($bulgu->isverenKanitYukleyebilirMi(), 403, 'Bu durumdaki DÖF kaydına kanıt yüklenemez.');
        abort_unless(str_starts_with($yeniYol, self::OZEL_KLASOR.'/'.$bulgu->firma_id.'/'), 403, 'Geçersiz kanıt dosyası konumu.');

        $not = trim($aciklama);
        abort_if(mb_strlen($not) < 5, 422, 'Yapılan düzeltme açıklaması en az 5 karakter olmalıdır.');

        $eskiYol = $bulgu->employer_proof_photo_path;
        $gonderen = trim((string) $gonderenAdi) ?: ($hesap->ad_soyad ?: ($hesap->eposta ?? 'Firma yetkilisi'));

        $guncel = DB::transaction(function () use ($bulgu, $gonderen, $yeniYol, $not): SahaBulgusu {
            $kilitli = SahaBulgusu::query()->lockForUpdate()->findOrFail($bulgu->id);
            abort_unless($kilitli->isverenKanitYukleyebilirMi(), 403, 'DÖF durumu kanıt yüklemeye uygun değil.');

            $simdi = now();
            $kilitli->update([
                'durum' => SahaBulgusu::STATUS_PENDING_APPROVAL,
                'employer_proof_photo_path' => $yeniYol,
                'employer_note' => $not,
                'submitted_for_approval_at' => $simdi,
                'rejection_reason' => null,
                'isveren_kapanis_talebi_at' => $simdi,
                'isveren_kapanis_gonderen' => $gonderen,
                'isveren_kapanis_notu' => $not,
            ]);

            return $kilitli->fresh();
        });

        if (filled($eskiYol) && $eskiYol !== $yeniYol && str_starts_with($eskiYol, self::OZEL_KLASOR.'/')) {
            Storage::disk(self::OZEL_DISK)->delete($eskiYol);
        }

        // Atanan İSG Uzmanlarına kuyruklu (ShouldQueue + afterCommit) bildirim gönder.
        $uzmanlar = self::atananUzmanlar((int) $guncel->firma_id);
        if ($uzmanlar->isNotEmpty()) {
            Notification::send($uzmanlar, new DofOnayaGonderildiBildirimi($guncel));
        }

        return $guncel;
    }

    /**
     * İSG Uzmanı: İşveren düzeltme kanıtını onaylayıp DÖF'ü CLOSED (kapandi) olarak kalıcı arşive kilitler.
     *
     * @param  array<string, mixed>  $ekVeri
     */
    public static function uzmanOnaylaVeKapat(
        SahaBulgusu $bulgu,
        User $uzman,
        array $ekVeri = [],
    ): SahaBulgusu {
        abort_unless(self::uzmanYetkiliMi($uzman, (int) $bulgu->firma_id), 403, 'Bu DÖF kaydını kapatma yetkiniz yok.');
        abort_if($bulgu->kapaliMi(), 403, 'Kapatılmış (CLOSED) kayıt tekrar kapatılamaz veya düzenlenemez.');

        $kanitYolu = $ekVeri['kapanis_kaniti_dosya']
            ?? ($bulgu->employer_proof_photo_path ?: ($bulgu->kapanis_kaniti_dosya ?: $bulgu->isveren_kapanis_dosya));

        abort_if(blank($kanitYolu), 422, 'Kayıt kapatılırken düzeltme / kapanış fotoğrafı zorunludur.');

        $guncel = DB::transaction(function () use ($bulgu, $uzman, $ekVeri, $kanitYolu): SahaBulgusu {
            $kilitli = SahaBulgusu::query()->lockForUpdate()->findOrFail($bulgu->id);
            abort_if($kilitli->kapaliMi(), 403, 'Kapatılmış (CLOSED) kayıt tekrar kapatılamaz.');

            $simdi = now();
            $not = trim((string) ($ekVeri['kapanis_notu'] ?? ''));
            if ($not === '') {
                $not = trim((string) ($kilitli->employer_note ?: $kilitli->isveren_kapanis_notu ?: 'İşveren düzeltme kanıtı İSG uzmanı tarafından onaylandı.'));
            }

            $alanlar = [
                'durum' => 'kapandi',
                'closed_at' => $simdi,
                'closed_by' => $uzman->id,
                'closed_by_name' => $uzman->name,
                'kapanis_tarihi' => $ekVeri['kapanis_tarihi'] ?? $simdi->toDateString(),
                'kapanis_kaniti_dosya' => $kanitYolu,
                'kapanis_notu' => $not,
                'rejection_reason' => null,
            ];

            foreach (['kontrol_hiyerarsisi', 'hedef_olasilik', 'hedef_siddet', 'etkinlik_puani'] as $opsiyonel) {
                if (array_key_exists($opsiyonel, $ekVeri) && filled($ekVeri[$opsiyonel])) {
                    $alanlar[$opsiyonel] = $ekVeri[$opsiyonel];
                }
            }

            $kilitli->update($alanlar);

            return $kilitli->fresh();
        });

        $isverenler = self::aktifIsverenHesaplari((int) $guncel->firma_id);
        if ($isverenler->isNotEmpty()) {
            Notification::send($isverenler, new DofOnaylandiKapatildiBildirimi($guncel));
        }

        return $guncel;
    }

    /**
     * İSG Uzmanı: Kanıtı zorunlu gerekçeyle reddeder (REJECTED) ve işverene bildirim gönderir.
     */
    public static function uzmanReddet(
        SahaBulgusu $bulgu,
        User $uzman,
        string $gerekce,
    ): SahaBulgusu {
        abort_unless(self::uzmanYetkiliMi($uzman, (int) $bulgu->firma_id), 403, 'Bu DÖF kaydını reddetme yetkiniz yok.');
        abort_if($bulgu->kapaliMi(), 403, 'Kapatılmış (CLOSED) kayıt değiştirilemez.');

        $neden = trim($gerekce);
        abort_if(mb_strlen($neden) < 3, 422, 'Ret gerekçesi zorunludur (en az 3 karakter).');

        $guncel = DB::transaction(function () use ($bulgu, $uzman, $neden): SahaBulgusu {
            $kilitli = SahaBulgusu::query()->lockForUpdate()->findOrFail($bulgu->id);
            abort_if($kilitli->kapaliMi(), 403, 'Kapatılmış (CLOSED) kayıt değiştirilemez.');

            $gecmis = (array) ($kilitli->isveren_ret_gecmisi ?? []);
            $gecmis[] = [
                'tarih' => now()->timezone('Europe/Istanbul')->format('d.m.Y H:i'),
                'neden' => $neden,
                'reddeden' => $uzman->name ?: 'İSG Uzmanı',
            ];

            $kilitli->update([
                'durum' => SahaBulgusu::STATUS_REJECTED,
                'rejection_reason' => $neden,
                'isveren_kapanis_talebi_at' => null,
                'isveren_ret_gecmisi' => $gecmis,
            ]);

            return $kilitli->fresh();
        });

        $isverenler = self::aktifIsverenHesaplari((int) $guncel->firma_id);
        if ($isverenler->isNotEmpty()) {
            Notification::send($isverenler, new DofKanitReddedildiBildirimi($guncel, $neden, $uzman->name ?: 'İSG Uzmanı'));
        }

        return $guncel;
    }

    /** @return Collection<int, User> */
    private static function atananUzmanlar(int $firmaId): Collection
    {
        $firma = Firma::query()->withoutGlobalScopes()->find($firmaId);
        if (! $firma) {
            return collect();
        }

        $idler = collect([$firma->user_id])->filter();

        if (Schema::hasTable('kullanici_firmalar')) {
            $atanan = DB::table('kullanici_firmalar')
                ->where('firma_id', $firmaId)
                ->pluck('user_id');
            $idler = $idler->merge($atanan);
        }

        return User::query()
            ->whereIn('id', $idler->unique()->values()->all())
            ->where('aktif', true)
            ->get()
            ->reject(fn (User $u) => $u->hekimMi())
            ->values();
    }

    /** @return Collection<int, IsyeriHesabi> */
    private static function aktifIsverenHesaplari(int $firmaId): Collection
    {
        return IsyeriHesabi::query()
            ->where('firma_id', $firmaId)
            ->where('aktif', true)
            ->get();
    }
}
