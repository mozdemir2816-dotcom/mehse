<?php

namespace App\Support;

use App\Models\Firma;
use App\Models\IsgProfesyoneli;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * 22.12.2026 kullanıcı kararı — firma devri: uzman değişince firma (ve tüm evrakı) yeni uzmana geçer,
 * eski uzmanın erişimi kesilir. Erişim tek kurala bağlı (Firma::calismaPortfoyu / User::erisilebilirFirmaIdleri:
 * firmalar.user_id + kullanici_firmalar), bu yüzden devir = sahipliği taşımak + eski uzmanın paylaşım satırını silmek.
 * Evrak kayıtları firma_id ile bağlı olduğundan taşınmaz; olduğu gibi yeni uzmanın portföyüne girer.
 */
class FirmaDevirServisi
{
    /**
     * @return array{eski: ?User, yeni: User, igu_temizlendi: bool}
     */
    public static function devret(Firma $firma, User $yeni, User $yapan): array
    {
        if (! $yapan->sahipMi()) {
            throw new InvalidArgumentException('Firma devrini yalnız sistem sahibi yapabilir.');
        }
        if (! $yeni->aktif || $yeni->hekimMi()) {
            throw new InvalidArgumentException('Firma yalnız aktif bir İSG uzmanına devredilebilir.');
        }
        if ((int) $firma->user_id === (int) $yeni->id) {
            throw new InvalidArgumentException('Firma zaten bu uzmanda.');
        }

        $eski = $firma->user_id ? User::query()->find($firma->user_id) : null;
        $iguTemizlendi = false;

        DB::transaction(function () use ($firma, $yeni, $eski, &$iguTemizlendi): void {
            $guncelle = ['user_id' => $yeni->id];

            // Firmanın İGU kaydı eski uzmanın kadro listesindense (çoğunlukla eski uzmanın kendisi),
            // belgelerde eski uzman İGU olarak basılmasın: yeni uzman Firma formundan kendi kaydını seçer.
            if ($eski && $firma->igu_id
                && IsgProfesyoneli::query()->whereKey($firma->igu_id)->where('user_id', $eski->id)->exists()) {
                $guncelle['igu_id'] = null;
                $iguTemizlendi = true;
            }

            Firma::query()->withoutGlobalScopes()->whereKey($firma->id)->update($guncelle);

            // Eski uzmanın (ve gereksizleşen yeni uzmanın) paylaşım satırı kalkar → eski uzman erişemez.
            $silinecek = array_filter([$eski?->id, $yeni->id]);
            DB::table('kullanici_firmalar')
                ->where('firma_id', $firma->id)
                ->whereIn('user_id', $silinecek)
                ->delete();
        });

        $firma->refresh();

        DenetimKaydedici::kaydet(
            'Firma Devri',
            'guncelledi',
            $firma->unvan.' — '.($eski?->name ?? 'sahipsiz').' → '.$yeni->name.($iguTemizlendi ? ' (eski İGU ataması kaldırıldı)' : ''),
            firmaId: $firma->id,
        );

        return ['eski' => $eski, 'yeni' => $yeni, 'igu_temizlendi' => $iguTemizlendi];
    }
}
