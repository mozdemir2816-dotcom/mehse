<?php

namespace App\Support;

use App\Models\Calisan;
use App\Models\IsgProfesyoneli;
use App\Models\IsyeriHesabi;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * [G1] /storage/{yol} için Varsayılan-Reddet (Default-Deny Allowlist) Çoklu-Kiracı Erişim Denetleyicisi.
 *
 * - IsyeriHesabi (işveren) guard'ını doğru tip ve firma_id ile tanır.
 * - Calisan (çalışan portalı) guard'ının şirket arşivi, taşeron, PKD, imza ve idari evraklara erişimini engeller.
 * - Gerçek imza/kaşe sütunlarını (imza_gorseli, kase_gorseli, isveren_imza_gorseli, isveren_kase_gorseli) doğrular.
 * - Tanımlı olmayan klasörleri varsayılan olarak 403 ile reddeder.
 */
class StorageErisimDenetleyici
{
    /** Oturum açmış tüm kullanıcılara (ortak eğitim/afiş varlıkları) açık salt-okunur klasörler. */
    private const ORTAK_KLASORLER = [
        'egitim-materyal/',
        'egitim-icerik/',
        'hazir-afis/',
        'tabela/',
        'canli-egitim/',
    ];

    public static function erisebilirMi(string $temizYol, ?User $webUser, ?IsyeriHesabi $isyeriHesap, ?Calisan $calisan): bool
    {
        // KVKK m.6: Gizli tıbbi tahlil/tetkik dosyaları sistem sahibi/İSG Uzmanı/İşveren dahil
        // YALNIZCA atanmış İşyeri Hekimine açıktır (403 Forbidden).
        if (preg_match('#^saglik-tahlilleri/(\d+)/#', $temizYol, $m)) {
            return $webUser instanceof User
                && $webUser->aktif
                && $webUser->hekimMi()
                && $webUser->erisilebilirFirmaIdleri()->contains((int) $m[1]);
        }

        // Sistem sahibi (OSGB yöneticisi) tıbbi olmayan diğer dosyalara erişebilir.
        if ($webUser instanceof User && $webUser->sahipMi()) {
            return true;
        }

        // KVKK m.6: Sağlık kategorisindeki arşiv dosyaları tıbbi veri yetkisi olmayana kapalıdır.
        if (str_starts_with($temizYol, 'arsiv/')
            && \App\Models\ArsivDosya::saglikKategorisiMi(\App\Models\ArsivDosya::query()->where('dosya_yolu', $temizYol)->value('kategori'))
            && ! $webUser?->tibbiVeriGorebilirMi()) {
            return false;
        }

        // Oturumsuz erişim reddedilir (route middleware'e ek savunma derinliği).
        if (! $webUser && ! $isyeriHesap && ! $calisan) {
            return false;
        }

        foreach (self::ORTAK_KLASORLER as $onEk) {
            if (str_starts_with($temizYol, $onEk)) {
                return true;
            }
        }

        $erisimliFirmalar = self::erisimliFirmaIdleri($webUser, $isyeriHesap);

        // 1. Firma ID önekli klasörler (arsiv/sgk-bildirim/{firmaId}/ dahil)
        if (preg_match('#^arsiv/sgk-bildirim/(\d+)/#', $temizYol, $m)) {
            return $erisimliFirmalar->contains((int) $m[1]);
        }

        if (preg_match('#^(arsiv|sds|taseron|pkd|periyodik-kontrol|teblig-ekleri|onayli-defter|yetkinlik-belgeleri|toolbox-fotograflari)/(\d+)/#', $temizYol, $m)) {
            $klasor = $m[1];
            $firmaId = (int) $m[2];

            if ($klasor === 'sds') {
                if ($calisan instanceof Calisan && (int) $calisan->firma_id === $firmaId) {
                    return true;
                }

                return $erisimliFirmalar->contains($firmaId);
            }

            // arsiv, taseron, pkd, periyodik-kontrol, teblig-ekleri, onayli-defter → çalışan portalına kapalı!
            return $erisimliFirmalar->contains($firmaId);
        }

        // 2. Kullanıcı ID önekli klasörler (yalnız sahibi olan User)
        if (preg_match('#^(arsiv/gecici|toolbox-konusmalari|afis)/(\d+)/#', $temizYol, $m)) {
            return $webUser instanceof User && (int) $webUser->id === (int) $m[2];
        }

        // 3. Uzman / İSG Profesyoneli imza & kaşe görselleri (gerçek sütunlar: imza_gorseli, kase_gorseli)
        if (preg_match('#^(uzman-imza|uzman-kase|isg-profesyonel-imza|isg-profesyonel-kase)/#', $temizYol)) {
            if (! $webUser instanceof User) {
                return false;
            }

            if ($webUser->imza_gorseli === $temizYol || $webUser->kase_gorseli === $temizYol) {
                return true;
            }

            return IsgProfesyoneli::query()
                ->where('user_id', $webUser->id)
                ->where(fn ($q) => $q->where('imza_gorseli', $temizYol)->orWhere('kase_gorseli', $temizYol))
                ->exists();
        }

        // 4. Firma logosu, işveren imza/kaşe ve İSG-KATİP dosyaları
        if (preg_match('#^(firma-logo|isveren-imza|isveren-kase|isg-katip)/#', $temizYol)) {
            if ($erisimliFirmalar->isEmpty()) {
                return false;
            }

            return DB::table('firmalar')
                ->whereIn('id', $erisimliFirmalar->all())
                ->where(function ($q) use ($temizYol): void {
                    $q->where('logo', $temizYol)
                        ->orWhere('isveren_imza_gorseli', $temizYol)
                        ->orWhere('isveren_kase_gorseli', $temizYol);
                })
                ->exists();
        }

        // 5. Saha Bulguları & DÖF kanıt fotoğrafları
        if (preg_match('#^(saha-bulgu-foto|saha-bulgulari|dof-kanit|isveren-dof-kanit)/#', $temizYol)) {
            $firmalar = $erisimliFirmalar;
            if ($firmalar->isEmpty() && $calisan instanceof Calisan) {
                $firmalar = collect([(int) $calisan->firma_id]);
            }

            if ($firmalar->isEmpty()) {
                return false;
            }

            $eslesen = DB::table('saha_bulgulari')
                ->whereIn('firma_id', $firmalar->all())
                ->where(function ($q) use ($temizYol): void {
                    $q->where('kapanis_kaniti_dosya', $temizYol)
                        ->orWhere('isveren_kapanis_dosya', $temizYol)
                        ->orWhere('fotograflar', 'like', '%'.addcslashes($temizYol, '%_\\').'%');
                })
                ->exists();

            if ($eslesen) {
                return true;
            }

            // DÖF raporu içindeki kapatma_foto JSON alanını da kontrol et (yalnız User/IsyeriHesabi).
            if ($erisimliFirmalar->isNotEmpty() && Schema::hasTable('dof_raporlari')) {
                return DB::table('dof_raporlari')
                    ->whereIn('firma_id', $erisimliFirmalar->all())
                    ->where('maddeler', 'like', '%'.addcslashes($temizYol, '%_\\').'%')
                    ->exists();
            }

            return false;
        }

        // 6. DÖF, Tespit-Öneri Defteri, Saha Denetim/Analiz/Kontrol, İş İzni, Olay, Ceza Tebliğ, İş Kazası, Tatbikat, Risk Ekip İmza, Canlı İmza, Taşeron Başvuru
        if (preg_match('#^(dof-foto|onayli-defter|tespit-oneri-foto|saha-denetimi-foto|kontrol-karti-foto|saha-analiz-foto|is-izin-kapanis|olay-kaydi-foto|ceza-teblig-foto|is-kazasi-foto|risk-ekip-imza|tatbikat-foto|canli-imzalar|taseron-basvuru|saha-ziyaret-kanit)/#', $temizYol, $m)) {
            if ($erisimliFirmalar->isEmpty()) {
                return false;
            }

            return self::kiraciTabloEslesmesi($m[1], $temizYol, $erisimliFirmalar->all());
        }

        // Varsayılan-reddet: bilinmeyen klasör veya korumasız yol reddedilir.
        return false;
    }

    /** @return Collection<int, int> */
    private static function erisimliFirmaIdleri(?User $webUser, ?IsyeriHesabi $isyeriHesap): Collection
    {
        $idler = collect();

        if ($webUser instanceof User) {
            $idler = $idler->merge($webUser->erisilebilirFirmaIdleri());
        }

        if ($isyeriHesap instanceof IsyeriHesabi && $isyeriHesap->firma_id) {
            $idler->push((int) $isyeriHesap->firma_id);
        }

        return $idler->map(static fn ($id) => (int) $id)->unique()->values();
    }

    /** @param array<int, int> $firmaIdler */
    private static function kiraciTabloEslesmesi(string $klasor, string $yol, array $firmaIdler): bool
    {
        $like = '%'.addcslashes($yol, '%_\\').'%';

        return match ($klasor) {
            'dof-foto' => Schema::hasTable('dof_raporlari') && DB::table('dof_raporlari')
                ->whereIn('firma_id', $firmaIdler)
                ->where('maddeler', 'like', $like)
                ->exists(),
            'onayli-defter' => (Schema::hasTable('onayli_defter_nushalari') && DB::table('onayli_defter_nushalari')
                ->whereIn('firma_id', $firmaIdler)
                ->where('dosya_yolu', $yol)
                ->exists())
                || (Schema::hasTable('tespit_oneri_defterleri') && DB::table('tespit_oneri_defterleri')
                    ->whereIn('firma_id', $firmaIdler)
                    ->where('maddeler', 'like', $like)
                    ->exists()),
            'tespit-oneri-foto' => Schema::hasTable('tespit_oneri_defterleri') && DB::table('tespit_oneri_defterleri')
                ->whereIn('firma_id', $firmaIdler)
                ->where('maddeler', 'like', $like)
                ->exists(),
            'saha-denetimi-foto' => Schema::hasTable('saha_denetimleri') && DB::table('saha_denetimleri')
                ->whereIn('firma_id', $firmaIdler)
                ->where('cevaplar', 'like', $like)
                ->exists(),
            'kontrol-karti-foto' => Schema::hasTable('kontrol_kartlari') && DB::table('kontrol_kartlari')
                ->whereIn('firma_id', $firmaIdler)
                ->where('foto_yolu', $yol)
                ->exists(),
            'saha-analiz-foto' => Schema::hasTable('saha_analizleri') && DB::table('saha_analizleri')
                ->whereIn('firma_id', $firmaIdler)
                ->where(fn ($q) => $q->where('bulgular', 'like', $like)->orWhere('fotograflar', 'like', $like))
                ->exists(),
            'is-izin-kapanis' => Schema::hasTable('is_izin_formlari') && DB::table('is_izin_formlari')
                ->whereIn('firma_id', $firmaIdler)
                ->where('kapanis_fotografi', $yol)
                ->exists(),
            'olay-kaydi-foto' => Schema::hasTable('olay_kayitlari') && DB::table('olay_kayitlari')
                ->whereIn('firma_id', $firmaIdler)
                ->where('fotograflar', 'like', $like)
                ->exists(),
            'ceza-teblig-foto' => Schema::hasTable('ceza_teblig_tutanaklari') && DB::table('ceza_teblig_tutanaklari')
                ->whereIn('firma_id', $firmaIdler)
                ->where('fotograflar', 'like', $like)
                ->exists(),
            'tatbikat-foto' => Schema::hasTable('tatbikat_tutanaklari') && DB::table('tatbikat_tutanaklari')
                ->whereIn('firma_id', $firmaIdler)
                ->where('fotograflar', 'like', $like)
                ->exists(),
            'is-kazasi-foto' => (Schema::hasTable('is_kazasi_raporlari') && DB::table('is_kazasi_raporlari')
                ->whereIn('firma_id', $firmaIdler)
                ->where('fotograflar', 'like', $like)
                ->exists())
                || (Schema::hasTable('olay_kayitlari') && DB::table('olay_kayitlari')
                    ->whereIn('firma_id', $firmaIdler)
                    ->where('fotograflar', 'like', $like)
                    ->exists()),
            'risk-ekip-imza' => Schema::hasTable('risk_degerlendirmeleri') && DB::table('risk_degerlendirmeleri')
                ->whereIn('firma_id', $firmaIdler)
                ->where('ekip', 'like', $like)
                ->exists(),
            'canli-imzalar' => Schema::hasTable('canli_imzalar') && DB::table('canli_imzalar')
                ->whereIn('firma_id', $firmaIdler)
                ->where('imza_gorseli', $yol)
                ->exists(),
            'taseron-basvuru' => Schema::hasTable('taseron_basvurulari') && DB::table('taseron_basvurulari')
                ->whereIn('firma_id', $firmaIdler)
                ->where('yuklenen_belgeler', 'like', $like)
                ->exists(),
            'saha-ziyaret-kanit' => Schema::hasTable('saha_ziyaret_kanitlari') && DB::table('saha_ziyaret_kanitlari')
                ->whereIn('firma_id', $firmaIdler)
                ->where('defter_dosyasi', $yol)
                ->exists(),
            default => false,
        };
    }
}
