<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Canlı sunucuda (SSH olmadan) saha_bulgulari tablosuna closed_at, closed_by, closed_by_name
 * sütunlarını idempotent biçimde ekler.
 */
class KurulumSahaKapanisKilidi extends Command
{
    protected $signature = 'kurulum:saha-kapanis-kilidi';

    protected $description = 'Saha Gözlem & DÖF kapanış kilidi (closed_at, closed_by, closed_by_name) sütunlarını oluşturur.';

    public function handle(): int
    {
        if (! Schema::hasTable('saha_bulgulari')) {
            $this->error('saha_bulgulari tablosu bulunamadı.');

            return self::FAILURE;
        }

        $eklenen = [];

        Schema::table('saha_bulgulari', function (Blueprint $table) use (&$eklenen): void {
            if (! Schema::hasColumn('saha_bulgulari', 'closed_at')) {
                $table->timestamp('closed_at')->nullable()->after('kapanis_tarihi');
                $eklenen[] = 'closed_at';
            }
            if (! Schema::hasColumn('saha_bulgulari', 'closed_by')) {
                $table->unsignedBigInteger('closed_by')->nullable()->after('closed_at');
                $table->index('closed_by');
                $eklenen[] = 'closed_by';
            }
            if (! Schema::hasColumn('saha_bulgulari', 'closed_by_name')) {
                $table->string('closed_by_name', 190)->nullable()->after('closed_by');
                $eklenen[] = 'closed_by_name';
            }
        });

        $guncellenen = DB::table('saha_bulgulari')
            ->where('durum', 'kapandi')
            ->whereNull('closed_at')
            ->update([
                'closed_at' => DB::raw('COALESCE(kapanis_tarihi, updated_at, created_at)'),
            ]);

        $this->info($eklenen ? 'Eklenen sütunlar: '.implode(', ', $eklenen) : 'Tüm kapanış kilidi sütunları zaten mevcut.');
        $this->info("Geriye dönük closed_at doldurulan kayıt: {$guncellenen}");

        return self::SUCCESS;
    }
}
