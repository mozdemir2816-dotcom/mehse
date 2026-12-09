<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Canlı MySQL veritabanına çift taraflı DÖF onay akışı sütunlarını idempotent ekler.
 */
class KurulumDofOnayAkisi extends Command
{
    protected $signature = 'kurulum:dof-onay-akisi';

    protected $description = 'saha_bulgulari tablosuna cift tarafli DOF onay akisi sutunlarini idempotent ekler.';

    public function handle(): int
    {
        if (! Schema::hasTable('saha_bulgulari')) {
            $this->error('saha_bulgulari tablosu bulunamadi.');

            return self::FAILURE;
        }

        $eklenen = [];

        Schema::table('saha_bulgulari', function (Blueprint $table) use (&$eklenen) {
            if (! Schema::hasColumn('saha_bulgulari', 'employer_proof_photo_path')) {
                $table->string('employer_proof_photo_path', 500)->nullable();
                $eklenen[] = 'employer_proof_photo_path';
            }
            if (! Schema::hasColumn('saha_bulgulari', 'employer_note')) {
                $table->text('employer_note')->nullable();
                $eklenen[] = 'employer_note';
            }
            if (! Schema::hasColumn('saha_bulgulari', 'submitted_for_approval_at')) {
                $table->timestamp('submitted_for_approval_at')->nullable();
                $eklenen[] = 'submitted_for_approval_at';
            }
            if (! Schema::hasColumn('saha_bulgulari', 'rejection_reason')) {
                $table->text('rejection_reason')->nullable();
                $eklenen[] = 'rejection_reason';
            }
        });

        $this->info($eklenen === []
            ? 'Tum DOF onay akisi sutunlari zaten mevcut.'
            : 'Eklenen sutunlar: '.implode(', ', $eklenen));

        return self::SUCCESS;
    }
}
