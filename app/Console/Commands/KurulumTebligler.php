<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Canlı sunucuda (SSH olmadan deploy/onbellek.mjs --komut "kurulum:tebligler")
 * tebligler, teblig_loglari ve teblig_ekleri tablolarını güvenli/tekrarlanabilir şekilde kurar.
 */
class KurulumTebligler extends Command
{
    protected $signature = 'kurulum:tebligler';

    protected $description = 'İşveren Tebliğ & Tebellüğ (Hukuki İspat) tablolarını oluşturur (tekrar çalıştırılabilir).';

    public function handle(): int
    {
        if (! Schema::hasTable('tebligler')) {
            Schema::create('tebligler', function (Blueprint $table) {
                $table->id();
                $table->string('teblig_no', 32)->unique();
                $table->foreignId('company_id')->constrained('firmalar')->cascadeOnDelete();
                $table->foreignId('sender_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->unsignedBigInteger('receiver_user_id')->nullable();
                $table->string('receiver_name', 190)->nullable();
                $table->string('receiver_email', 190)->nullable();
                $table->string('receiver_phone', 40)->nullable();
                $table->string('category', 32)->default('GENEL');
                $table->string('title', 255);
                $table->longText('content');
                $table->char('content_hash', 64)->nullable();
                $table->date('due_date')->nullable();
                $table->string('status', 24)->default('DRAFT');
                $table->unsignedBigInteger('parent_teblig_id')->nullable();
                $table->timestamp('sent_at')->nullable();
                $table->timestamp('acknowledged_at')->nullable();
                $table->string('acknowledged_by_name', 190)->nullable();
                $table->text('dispute_reason')->nullable();
                $table->string('otp_code_hash', 255)->nullable();
                $table->timestamp('otp_expires_at')->nullable();
                $table->timestamp('reminder_sent_at')->nullable();
                $table->timestamps();

                $table->index(['company_id', 'status']);
                $table->index(['status', 'sent_at']);
                $table->index('parent_teblig_id');
            });
            $this->info('tebligler tablosu oluşturuldu.');
        } else {
            $this->line('tebligler tablosu zaten mevcut.');
        }

        if (! Schema::hasTable('teblig_loglari')) {
            Schema::create('teblig_loglari', function (Blueprint $table) {
                $table->id();
                $table->foreignId('teblig_id')->constrained('tebligler')->cascadeOnDelete();
                $table->unsignedBigInteger('actor_user_id')->nullable();
                $table->string('actor_type', 24)->default('uzman');
                $table->string('actor_name', 190)->nullable();
                $table->string('event_type', 32);
                $table->string('ip_address', 45)->nullable();
                $table->text('user_agent')->nullable();
                $table->json('metadata')->nullable();
                $table->timestamp('created_at')->useCurrent();

                $table->index(['teblig_id', 'created_at']);
                $table->index('event_type');
            });
            $this->info('teblig_loglari tablosu oluşturuldu.');
        } else {
            $this->line('teblig_loglari tablosu zaten mevcut.');
        }

        if (! Schema::hasTable('teblig_ekleri')) {
            Schema::create('teblig_ekleri', function (Blueprint $table) {
                $table->id();
                $table->foreignId('teblig_id')->constrained('tebligler')->cascadeOnDelete();
                $table->string('file_name', 255);
                $table->string('file_path', 500);
                $table->char('file_hash', 64);
                $table->string('mime_type', 120)->nullable();
                $table->unsignedBigInteger('file_size')->default(0);
                $table->timestamp('created_at')->useCurrent();

                $table->index('teblig_id');
            });
            $this->info('teblig_ekleri tablosu oluşturuldu.');
        } else {
            $this->line('teblig_ekleri tablosu zaten mevcut.');
        }

        return self::SUCCESS;
    }
}
