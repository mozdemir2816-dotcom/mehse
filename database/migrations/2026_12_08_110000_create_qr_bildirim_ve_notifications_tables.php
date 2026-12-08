<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('qr_bildirim_noktalari')) {
            Schema::create('qr_bildirim_noktalari', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('firma_id')->constrained('firmalar')->cascadeOnDelete();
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
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('qr_bildirim_noktalari');
        Schema::dropIfExists('notifications');
    }
};
