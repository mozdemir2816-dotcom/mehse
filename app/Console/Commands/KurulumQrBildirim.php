<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Canlı sunucuda (SSH olmadan) qr_bildirim_noktalari ve notifications tablolarını idempotent kurar.
 */
class KurulumQrBildirim extends Command
{
    protected $signature = 'kurulum:qr-bildirim';

    protected $description = 'QR Ramak Kala / Tehlikeli Durum Bildirim (qr_bildirim_noktalari) ve notifications tablolarını kurar.';

    public function handle(): int
    {
        if (! Schema::hasTable('qr_bildirim_noktalari')) {
            Schema::create('qr_bildirim_noktalari', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('firma_id')->index();
                $table->string('bolum', 140);
                $table->string('aciklama', 255)->nullable();
                $table->string('token', 40)->unique();
                $table->boolean('aktif')->default(true);
                $table->unsignedInteger('bildirim_sayisi')->default(0);
                $table->timestamp('son_bildirim_at')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();

                $table->index(['firma_id', 'aktif']);
            });
            $this->info('qr_bildirim_noktalari tablosu oluşturuldu.');
        } else {
            $this->info('qr_bildirim_noktalari tablosu zaten mevcut.');
        }

        if (! Schema::hasTable('notifications')) {
            Schema::create('notifications', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->string('type');
                $table->morphs('notifiable');
                $table->text('data');
                $table->timestamp('read_at')->nullable();
                $table->timestamps();
            });
            $this->info('notifications tablosu oluşturuldu.');
        } else {
            $this->info('notifications tablosu zaten mevcut.');
        }

        return self::SUCCESS;
    }
}
