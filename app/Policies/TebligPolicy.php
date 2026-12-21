<?php

namespace App\Policies;

use App\Models\IsyeriHesabi;
use App\Models\Teblig;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * İşveren Tebliğ Modülü — Merkezi Çok Kiracılı (Multi-Tenant) & IDOR Yetkilendirme Politikası.
 *
 * Kural:
 *  - İşveren (IsyeriHesabi): yalnızca kendi firmasına (firma_id == company_id) ait
 *    ve gönderilmiş (status != 'DRAFT') tebliğleri görebilir / tebellüğ edebilir.
 *  - İSG Uzmanı / Hekim (User): aktif olmalı ve tebliğin firması ya kendisine ait
 *    (firmalar.user_id) ya da kendisine atanmış (kullanici_firmalar) olmalıdır.
 */
class TebligPolicy
{
    public function view(User|IsyeriHesabi $aktor, Teblig $teblig): bool
    {
        if ($aktor instanceof IsyeriHesabi) {
            return (int) $aktor->firma_id === (int) $teblig->company_id
                && ! $teblig->taslakMi();
        }

        if ($aktor->hekimMi() && ! in_array($teblig->category, Teblig::HEKIM_KATEGORILERI, true)) {
            return false;
        }

        return $this->uzmanFirmaYetkiliMi($aktor, (int) $teblig->company_id);
    }

    public function send(User|IsyeriHesabi $aktor, Teblig $teblig): bool
    {
        if (! $aktor instanceof User) {
            return false;
        }

        if ($aktor->hekimMi() && ! in_array($teblig->category, Teblig::HEKIM_KATEGORILERI, true)) {
            return false;
        }

        return $this->uzmanFirmaYetkiliMi($aktor, (int) $teblig->company_id);
    }

    public function acknowledge(User|IsyeriHesabi $aktor, Teblig $teblig): bool
    {
        if (! $aktor instanceof IsyeriHesabi) {
            return false;
        }

        return (int) $aktor->firma_id === (int) $teblig->company_id
            && ! $teblig->taslakMi();
    }

    public function dispute(User|IsyeriHesabi $aktor, Teblig $teblig): bool
    {
        return $this->acknowledge($aktor, $teblig)
            && $teblig->status !== 'ACKNOWLEDGED';
    }

    public function downloadPdf(User|IsyeriHesabi $aktor, Teblig $teblig): bool
    {
        return $this->view($aktor, $teblig);
    }

    public function downloadAttachment(User|IsyeriHesabi $aktor, Teblig $teblig): bool
    {
        return $this->view($aktor, $teblig);
    }

    public function uzmanFirmaYetkiliMi(User $uzman, int $firmaId): bool
    {
        if (! $uzman->aktif) {
            return false;
        }

        if ($uzman->sahipMi()) {
            return true;
        }

        if ($uzman->hekimMi()) {
            return $uzman->erisilebilirFirmaIdleri()->contains($firmaId);
        }

        return DB::table('firmalar')
            ->where('id', $firmaId)
            ->where('user_id', $uzman->id)
            ->exists()
            || DB::table('kullanici_firmalar')
                ->where('user_id', $uzman->id)
                ->where('firma_id', $firmaId)
                ->exists();
    }
}
