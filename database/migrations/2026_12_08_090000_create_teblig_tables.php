<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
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
                $table->string('category', 32)->default('GENEL'); // HAYATI_TEHLIKE, DOF_EKSIKLIK, EGITIM_UYARI, GENEL
                $table->string('title', 255);
                $table->longText('content');
                $table->char('content_hash', 64)->nullable();
                $table->date('due_date')->nullable();
                $table->string('status', 24)->default('DRAFT'); // DRAFT, SENT, VIEWED, ACKNOWLEDGED, DISPUTED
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
        }

        if (! Schema::hasTable('teblig_loglari')) {
            Schema::create('teblig_loglari', function (Blueprint $table) {
                $table->id();
                $table->foreignId('teblig_id')->constrained('tebligler')->cascadeOnDelete();
                $table->unsignedBigInteger('actor_user_id')->nullable();
                $table->string('actor_type', 24)->default('uzman'); // uzman, isyeri, sistem
                $table->string('actor_name', 190)->nullable();
                $table->string('event_type', 32); // CREATED, SENT, EMAIL_DELIVERED, SMS_SENT, VIEWED, OTP_SENT, ACKNOWLEDGED, DISPUTED, REMINDER_SENT, PDF_DOWNLOADED, CANCELLED
                $table->string('ip_address', 45)->nullable();
                $table->text('user_agent')->nullable();
                $table->json('metadata')->nullable();
                $table->timestamp('created_at')->useCurrent();

                $table->index(['teblig_id', 'created_at']);
                $table->index('event_type');
            });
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
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('teblig_ekleri');
        Schema::dropIfExists('teblig_loglari');
        Schema::dropIfExists('tebligler');
    }
};
