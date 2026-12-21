<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 21.12.2026 denetim canlı kurulumu (tekrar çalıştırılabilir):
 * 1) MySQL trg_tebligler_guncelleme tetikleyicisini ON DELETE SET NULL ile uyumlu günceller.
 * 2) Şişmiş storage/logs/cron.log (> 2 MB) dosyasını son 200 KB kalacak şekilde kırpar.
 */
class KurulumDenetim21Aralik extends Command
{
    protected $signature = 'kurulum:denetim-21-aralik';

    protected $description = '21.12.2026 denetim kurulumu (teblig trigger hizalama + cron.log rotasyonu)';

    public function handle(): int
    {
        if (DB::getDriverName() === 'mysql' && Schema::hasTable('tebligler')) {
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
            $this->info('trg_tebligler_guncelleme tetikleyicisi güncellendi.');
        }

        $cronYol = storage_path('logs/cron.log');
        if (is_file($cronYol)) {
            $boyut = @filesize($cronYol);
            if ($boyut !== false && $boyut > 2 * 1024 * 1024) {
                $tut = 200 * 1024;
                $fh = @fopen($cronYol, 'rb');
                if ($fh) {
                    fseek($fh, max(0, $boyut - $tut));
                    $kuyruk = (string) stream_get_contents($fh);
                    fclose($fh);
                    @file_put_contents($cronYol, '[cron.log kırpıldı: '.now('Europe/Istanbul')->format('d.m.Y H:i')."]\n".$kuyruk, LOCK_EX);
                    $this->info('cron.log '.number_format($boyut / 1024 / 1024, 2).' MB -> ~200 KB kırpıldı.');
                }
            } else {
                $this->info('cron.log boyutu normal.');
            }
        }

        return self::SUCCESS;
    }
}
