<?php

namespace App\Support;

use App\Models\Firma;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * [DB1] Kalıcı firma silme (forceDelete) sırasında FK'siz tüm alt tablolardaki
 * yetim kayıtları ve diske kaydedilmiş firma klasörlerini güvenli biçimde temizler.
 */
class FirmaTemizleyici
{
    /** Doğrudan `firma_id` sütununa sahip (FK'siz olabilen) alt tablolar. */
    private const FIRMA_ID_TABLOLARI = [
        'isyeri_hesaplari',
        'kullanici_firmalar',
        'saha_bulgulari',
        'taseron_basvurulari',
        'taseronlar',
        'ziyaretciler',
        'pkd_kayitlari',
        'acil_ekipleri',
        'on_bilgilendirmeler',
        'revir_kayitlari',
        'asi_kayitlari',
        'yoklama_kayitlari',
        'qr_bildirim_noktalari',
        'teftis_paylasimlari',
        'canli_imzalar',
        'bildirimler',
        'erisim_kayitlari',
        'arsiv_dosyalari',
        'dof_raporlari',
        'tespit_oneri_defterleri',
        'olay_kayitlari',
        'is_izin_formlari',
        'egitim_katilimlari',
        'saglik_gozetimleri',
        'saglik_tahlil_dosyalari',
        'muayene_formlari',
        'firma_ekipmanlari',
        'firma_kimyasallari',
        'hatirlatma_loglari',
    ];

    /** Doğrudan `company_id` sütununa sahip tablolar. */
    private const COMPANY_ID_TABLOLARI = [
        'ramak_kala_bildirimleri',
        'tebligler',
    ];

    public static function temizle(Firma $firma): void
    {
        // [O4 · 10.12.2026] teblig_loglari / gönderilmiş tebliğler MySQL tetikleyicisiyle silinemez;
        // yalnız bu kalıcı firma silme işlemi oturum değişkeniyle izinli geçer.
        $mysql = DB::getDriverName() === 'mysql';
        if ($mysql) {
            DB::statement('SET @mehse_kalici_silme = 1');
        }

        try {
            self::temizleIc($firma);
        } finally {
            if ($mysql) {
                DB::statement('SET @mehse_kalici_silme = NULL');
            }
        }
    }

    private static function temizleIc(Firma $firma): void
    {
        $firmaId = (int) $firma->id;

        // 1. Önce üst kayda bağlı ikincil çocuk tabloları temizle (yetim kalmasın)
        if (Schema::hasTable('acil_ekipleri') && Schema::hasTable('acil_ekip_uyeleri')) {
            $ekipIdleri = DB::table('acil_ekipleri')->where('firma_id', $firmaId)->pluck('id');
            if ($ekipIdleri->isNotEmpty()) {
                DB::table('acil_ekip_uyeleri')->whereIn('acil_ekip_id', $ekipIdleri)->delete();
            }
        }

        if (Schema::hasTable('taseronlar')) {
            $taseronIdleri = DB::table('taseronlar')->where('firma_id', $firmaId)->pluck('id');
            if ($taseronIdleri->isNotEmpty()) {
                foreach (['taseron_belgeleri', 'taseron_calisanlari', 'taseron_is_izinleri'] as $taseronAlt) {
                    if (Schema::hasTable($taseronAlt) && Schema::hasColumn($taseronAlt, 'taseron_id')) {
                        DB::table($taseronAlt)->whereIn('taseron_id', $taseronIdleri)->delete();
                    }
                }
            }
        }

        if (Schema::hasTable('tebligler')) {
            $tebligIdleri = DB::table('tebligler')->where('company_id', $firmaId)->pluck('id');
            if ($tebligIdleri->isNotEmpty()) {
                if (Schema::hasTable('teblig_loglari')) {
                    DB::table('teblig_loglari')->whereIn('teblig_id', $tebligIdleri)->delete();
                }
                if (Schema::hasTable('teblig_ekleri')) {
                    DB::table('teblig_ekleri')->whereIn('teblig_id', $tebligIdleri)->delete();
                }
            }
        }

        // 2. firma_id tabloları
        foreach (self::FIRMA_ID_TABLOLARI as $tablo) {
            if (Schema::hasTable($tablo) && Schema::hasColumn($tablo, 'firma_id')) {
                DB::table($tablo)->where('firma_id', $firmaId)->delete();
            }
        }

        // 3. company_id tabloları
        foreach (self::COMPANY_ID_TABLOLARI as $tablo) {
            if (Schema::hasTable($tablo) && Schema::hasColumn($tablo, 'company_id')) {
                DB::table($tablo)->where('company_id', $firmaId)->delete();
            }
        }

        // 4. Disk üzerindeki firma klasörlerini güvenli biçimde temizle
        foreach ([
            ['public', 'arsiv/'.$firmaId],
            ['local', 'arsiv/'.$firmaId],
            ['local', 'teblig-ekleri/'.$firmaId],
            ['local', 'teblig-arsiv/'.$firmaId],
            ['local', 'saglik-tahlilleri/'.$firmaId],
            ['local', 'dof-kanit-ozel/'.$firmaId],
            ['local', 'ortam-olcum-rapor/'.$firmaId],
        ] as [$disk, $dizin]) {
            try {
                if (Storage::disk($disk)->exists($dizin)) {
                    Storage::disk($disk)->deleteDirectory($dizin);
                }
            } catch (Throwable) {
                // Disk temizliği DB silmesini bozmaz
            }
        }
    }
}
