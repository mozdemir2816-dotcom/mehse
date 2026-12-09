<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('hatirlatma_loglari')) {
            return;
        }

        Schema::create('hatirlatma_loglari', function (Blueprint $table) {
            $table->id();
            $table->foreignId('firma_id')->constrained('firmalar')->cascadeOnDelete();
            $table->string('remindable_type', 160);
            $table->unsignedBigInteger('remindable_id');
            $table->unsignedSmallInteger('milestone_days'); // 30, 15, 7, 0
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
    }

    public function down(): void
    {
        Schema::dropIfExists('hatirlatma_loglari');
    }
};
