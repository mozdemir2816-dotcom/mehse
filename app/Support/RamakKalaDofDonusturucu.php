<?php

namespace App\Support;

use App\Models\DofRaporu;
use App\Models\RamakKalaBildirimi;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use LogicException;

/**
 * QR Ramak Kala / Tehlikeli Durum Bildirimini tek tıkla resmi DÖF kaydına dönüştüren servis.
 *
 * - Yalnızca ilgili firmanın yetkili İSG uzmanı (User) çağırabilir (işveren veya atanmamış uzman → 403).
 * - DB::transaction + lockForUpdate ile mükerrer DÖF açılmasını kesin olarak engeller.
 * - Orijinal bildirimin fotoğrafını dokunmadan korur; DÖF için dof-foto/ klasörüne bağımsız kopya çıkarır.
 * - İki kayıt arasında çift yönlü izlenebilirlik kurar:
 *   dof_raporlari.source_near_miss_id ↔ ramak_kala_bildirimleri.dof_id (status = CONVERTED_TO_DOF).
 */
class RamakKalaDofDonusturucu
{
    public static function uzmanYetkiliMi(?User $uzman, int $companyId): bool
    {
        if (! $uzman instanceof User || ! $uzman->aktif) {
            return false;
        }

        return DB::table('firmalar')
            ->where('id', $companyId)
            ->where('user_id', $uzman->id)
            ->exists()
            || DB::table('kullanici_firmalar')
                ->where('user_id', $uzman->id)
                ->where('firma_id', $companyId)
                ->exists();
    }

    /**
     * @param  array{termin: string, oncelik: string, sorumlu: string}  $veri
     */
    public static function donustur(RamakKalaBildirimi $bildirim, ?User $uzman, array $veri): DofRaporu
    {
        if (! self::uzmanYetkiliMi($uzman, (int) $bildirim->company_id)) {
            throw new AuthorizationException('Bu bildirimi resmi DÖF kaydına dönüştürme yetkiniz bulunmamaktadır.');
        }

        $oncelik = in_array($veri['oncelik'] ?? '', ['dusuk', 'orta', 'yuksek', 'kritik'], true)
            ? (string) $veri['oncelik']
            : 'yuksek';
        $sorumlu = trim((string) ($veri['sorumlu'] ?? '')) ?: DofRaporu::VARSAYILAN_SORUMLU;
        $termin = trim((string) ($veri['termin'] ?? '')) ?: now()->addDays(7)->toDateString();

        return DB::transaction(function () use ($bildirim, $uzman, $oncelik, $sorumlu, $termin): DofRaporu {
            /** @var RamakKalaBildirimi $kayit */
            $kayit = RamakKalaBildirimi::query()
                ->lockForUpdate()
                ->with('firma.igu')
                ->findOrFail($bildirim->id);

            if ($kayit->donusturulduMu() || DofRaporu::query()->where('source_near_miss_id', $kayit->id)->exists()) {
                throw new LogicException('Bu bildirim daha önce resmi DÖF kaydına dönüştürülmüştür; mükerrer kayıt açılamaz.');
            }

            // Fotoğraf Bağımsızlığı: Orijinal QR fotoğrafını koru, DÖF klasörüne bağımsız kopya çıkar.
            $dofFotoYolu = self::fotografiDofaKopyala($kayit);

            $firma = $kayit->firma;
            $alanBolge = trim($kayit->bolum.($kayit->konum ? ' — '.$kayit->konum : ''));
            $tespitBaslik = "[{$kayit->takip_no} · {$kayit->turEtiketi()}] {$kayit->aciklama}";

            $dof = DofRaporu::create([
                'firma_id' => $kayit->company_id,
                'source_near_miss_id' => $kayit->id,
                'status' => 'OPEN',
                'created_by' => $uzman->id,
                'alan_bolge' => $alanBolge ?: DofRaporu::VARSAYILAN_ALAN,
                'rapor_tarihi' => now()->toDateString(),
                'gozetim_yapan' => $uzman->name ?: $firma?->igu?->ad_soyad,
                'gozetim_yapan_sertifika_no' => $uzman->sertifika_no ?: $firma?->igu?->sertifika_no,
                'gozetim_yapan_kase' => $uzman->kase_gorseli ?: $firma?->igu?->kase_gorseli,
                'sorumlu_kisi' => $sorumlu,
                'isveren_vekili_adi' => $firma?->isveren_vekili ?: $firma?->isveren_ad,
                'maddeler' => [[
                    'tespit' => $tespitBaslik,
                    'oncelik' => $oncelik,
                    'oneri' => 'Tespit edilen uygunsuzluk / ramak kala olayı için kök neden analizi yapılarak kalıcı düzeltici ve önleyici faaliyet uygulanmalıdır.',
                    'sorumlu' => $sorumlu,
                    'termin' => $termin,
                    'durum' => 'acik',
                    'foto_yolu' => $dofFotoYolu,
                    'source_near_miss_id' => $kayit->id,
                    ...($kayit->saha_bulgusu_id ? ['bulgu_id' => $kayit->saha_bulgusu_id] : []),
                ]],
            ]);

            $kayit->forceFill([
                'status' => RamakKalaBildirimi::STATUS_CONVERTED_TO_DOF,
                'dof_id' => $dof->id,
                'converted_at' => now(),
                'converted_by' => $uzman->id,
            ])->save();

            DenetimKaydedici::kaydet(
                'QR Ramak Kala → DÖF',
                'olusturdu',
                "{$kayit->takip_no} bildirimi resmi DÖF'e dönüştürüldü ({$dof->belge_no})",
                $kayit->company_id,
                DofRaporu::class,
                $dof->id,
            );

            return $dof->fresh(['firma', 'sourceNearMiss']);
        });
    }

    /** Orijinal QR fotoğrafını dokunmadan dof-foto/ klasörüne bağımsız olarak kopyalar. */
    private static function fotografiDofaKopyala(RamakKalaBildirimi $kayit): ?string
    {
        if (blank($kayit->foto_yolu)) {
            return null;
        }

        $disk = Storage::disk('public');
        if (! $disk->exists($kayit->foto_yolu)) {
            return null;
        }

        $uzanti = strtolower(pathinfo($kayit->foto_yolu, PATHINFO_EXTENSION)) ?: 'jpg';
        if (! in_array($uzanti, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            $uzanti = 'jpg';
        }

        $hedef = 'dof-foto/rk-'.$kayit->id.'-'.Str::uuid()->toString().'.'.$uzanti;

        return $disk->copy($kayit->foto_yolu, $hedef) ? $hedef : null;
    }
}
