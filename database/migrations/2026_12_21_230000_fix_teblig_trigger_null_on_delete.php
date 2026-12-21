<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * tebligler.sender_user_id üzerindeki ON DELETE SET NULL FK ile
 * trg_tebligler_guncelleme değişmezlik tetikleyicisi çakışmasını giderir:
 * gönderen kullanıcı silindiğinde NEW.sender_user_id IS NULL geçişine izin verir,
 * gönderen kullanıcının başka bir ID ile değiştirilmesini engellemeye devam eder.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql' || ! Schema::hasTable('tebligler')) {
            return;
        }

        $sabitAlanlar = ['teblig_no', 'company_id', 'category', 'title', 'content', 'content_hash', 'due_date', 'sent_at', 'parent_teblig_id', 'source_dof_id'];
        $mevcut = array_values(array_filter($sabitAlanlar, fn (string $a) => Schema::hasColumn('tebligler', $a)));
        $kosullar = array_map(fn (string $a) => "NOT (NEW.`{$a}` <=> OLD.`{$a}`)", $mevcut);

        if (Schema::hasColumn('tebligler', 'sender_user_id')) {
            $kosullar[] = '(NEW.`sender_user_id` IS NOT NULL AND NOT (NEW.`sender_user_id` <=> OLD.`sender_user_id`))';
        }

        $degisti = implode(' OR ', $kosullar);

        DB::unprepared('DROP TRIGGER IF EXISTS trg_tebligler_guncelleme');
        DB::unprepared(
            "CREATE TRIGGER trg_tebligler_guncelleme BEFORE UPDATE ON tebligler FOR EACH ROW
            BEGIN
                IF OLD.status <> 'DRAFT' AND ({$degisti}) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Gonderilmis tebligin icerigi degistirilemez; Iptal / Duzeltme Tebligi yayinlayin.';
                END IF;
            END"
        );
    }

    public function down(): void
    {
        // Önceki tetikleyiciyi koru (güvenli geri alma gerektirmez).
    }
};
