<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * [O4 · 10.12.2026] Hukuki ispat kayıtlarına veritabanı düzeyinde değişmezlik.
 *
 * Model olayları (Teblig / TebligLogu) yalnız Eloquent üzerinden korur; DB::table() veya
 * phpMyAdmin ile yapılan UPDATE/DELETE'i engellemez. Bu tetikleyiciler:
 *  - teblig_loglari: her UPDATE reddedilir; DELETE yalnız kalıcı firma silmesinde
 *    (@mehse_kalici_silme = 1, App\Support\FirmaTemizleyici) geçer.
 *  - tebligler: gönderilmiş (status != DRAFT) kaydın içerik/kimlik alanları değiştirilemez,
 *    kayıt silinemez (aynı kalıcı silme istisnası). Durum (status) ve tebellüğ alanları serbest.
 *
 * Yalnız MySQL/MariaDB'de çalışır (testlerdeki SQLite atlanır). Canlı için:
 * deploy/canli-teblig-degismezlik-tetikleyicileri-10-12-2026.sql
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql' || ! Schema::hasTable('teblig_loglari') || ! Schema::hasTable('tebligler')) {
            return;
        }

        $this->down();

        foreach (self::tetikleyiciler() as $sql) {
            DB::unprepared($sql);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        foreach (['trg_teblig_loglari_guncelleme', 'trg_teblig_loglari_silme', 'trg_tebligler_guncelleme', 'trg_tebligler_silme'] as $ad) {
            DB::unprepared("DROP TRIGGER IF EXISTS {$ad}");
        }
    }

    /** @return array<int, string> */
    public static function tetikleyiciler(): array
    {
        $alanlar = ['teblig_no', 'company_id', 'sender_user_id', 'category', 'title', 'content', 'content_hash', 'due_date', 'sent_at', 'parent_teblig_id', 'source_dof_id'];
        $mevcut = array_values(array_filter($alanlar, fn (string $a) => Schema::hasColumn('tebligler', $a)));
        $degisti = implode(' OR ', array_map(fn (string $a) => "NOT (NEW.`{$a}` <=> OLD.`{$a}`)", $mevcut));

        return [
            <<<'SQL'
            CREATE TRIGGER trg_teblig_loglari_guncelleme BEFORE UPDATE ON teblig_loglari FOR EACH ROW
            BEGIN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'teblig_loglari kayitlari degistirilemez (append-only ispat gunlugu).';
            END
            SQL,
            <<<'SQL'
            CREATE TRIGGER trg_teblig_loglari_silme BEFORE DELETE ON teblig_loglari FOR EACH ROW
            BEGIN
                IF COALESCE(@mehse_kalici_silme, 0) <> 1 THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'teblig_loglari kayitlari silinemez (append-only ispat gunlugu).';
                END IF;
            END
            SQL,
            "CREATE TRIGGER trg_tebligler_guncelleme BEFORE UPDATE ON tebligler FOR EACH ROW
            BEGIN
                IF OLD.status <> 'DRAFT' AND ({$degisti}) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Gonderilmis tebligin icerigi degistirilemez; Iptal / Duzeltme Tebligi yayinlayin.';
                END IF;
            END",
            <<<'SQL'
            CREATE TRIGGER trg_tebligler_silme BEFORE DELETE ON tebligler FOR EACH ROW
            BEGIN
                IF OLD.status <> 'DRAFT' AND COALESCE(@mehse_kalici_silme, 0) <> 1 THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Gonderilmis teblig silinemez; hukuki ispat kaydi korunmalidir.';
                END IF;
            END
            SQL,
        ];
    }
};
