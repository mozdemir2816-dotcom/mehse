<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Canlı MySQL veritabanına mükerrer hatırlatma koruması tablosunu (hatirlatma_loglari)
 * idempotent olarak kurar.
 */
class KurulumHatirlatmaLoglari extends Command
{
    protected $signature = 'kurulum:hatirlatma-loglari';

    protected $description = 'Periyodik hatirlatma mukerrer koruma tablosunu (hatirlatma_loglari) idempotent kurar.';

    public function handle(): int
    {
        if (! Schema::hasTable('hatirlatma_loglari')) {
            Schema::create('hatirlatma_loglari', function (Blueprint $table) {
                $table->id();
                $table->foreignId('firma_id')->constrained('firmalar')->cascadeOnDelete();
                $table->string('remindable_type', 160);
                $table->unsignedBigInteger('remindable_id');
                $table->unsignedSmallInteger('milestone_days');
                $table->date('expiry_date');
                $table->json('channels')->nullable();
                $table->unsignedInteger('recipient_count')->default(0);
                $table->timestamp('sent_at');
                $table->timestamps();

                $table->unique(
                    ['remindable_type', 'remindable_id', 'milestone_days', 'expiry_date'],
                    'hatirlatma_loglari_tekil_esik'
                );
                $table->index(['firma_id', 'sent_at']);
            });
            $this->info('hatirlatma_loglari tablosu olusturuldu.');
        } else {
            $this->info('hatirlatma_loglari tablosu zaten mevcut.');
        }

        return self::SUCCESS;
    }
}
