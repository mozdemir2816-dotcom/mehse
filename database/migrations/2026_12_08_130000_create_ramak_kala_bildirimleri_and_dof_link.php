<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ramak_kala_bildirimleri')) {
            Schema::create('ramak_kala_bildirimleri', function (Blueprint $table): void {
                $table->id();
                $table->string('takip_no', 32)->unique();
                $table->foreignId('company_id')->constrained('firmalar')->cascadeOnDelete();
                $table->unsignedBigInteger('qr_noktasi_id')->nullable()->index();
                $table->string('bolum', 140);
                $table->string('konum', 255)->nullable();
                $table->string('bildirim_turu', 32)->default('ramak_kala'); // ramak_kala | tehlikeli_durum
                $table->string('aciliyet', 20)->default('orta');
                $table->text('aciklama');
                $table->string('foto_yolu', 500)->nullable();
                $table->boolean('anonim')->default(true);
                $table->string('bildiren_ad', 120)->nullable();
                $table->string('bildiren_telefon', 40)->nullable();
                $table->string('ip_adresi', 45)->nullable();
                $table->string('status', 32)->default('NEW'); // NEW | IN_REVIEW | CONVERTED_TO_DOF | CLOSED
                $table->unsignedBigInteger('dof_id')->nullable()->index();
                $table->unsignedBigInteger('saha_bulgusu_id')->nullable()->index();
                $table->timestamp('converted_at')->nullable();
                $table->unsignedBigInteger('converted_by')->nullable();
                $table->timestamps();

                $table->index(['company_id', 'status']);
            });
        }

        if (Schema::hasTable('dof_raporlari')) {
            Schema::table('dof_raporlari', function (Blueprint $table): void {
                if (! Schema::hasColumn('dof_raporlari', 'source_near_miss_id')) {
                    $table->foreignId('source_near_miss_id')
                        ->nullable()
                        ->unique()
                        ->constrained('ramak_kala_bildirimleri')
                        ->nullOnDelete();
                }
                if (! Schema::hasColumn('dof_raporlari', 'status')) {
                    $table->string('status', 24)->default('OPEN');
                }
                if (! Schema::hasColumn('dof_raporlari', 'created_by')) {
                    $table->unsignedBigInteger('created_by')->nullable()->index();
                }
            });
        }

        if (Schema::hasTable('saha_bulgulari')) {
            Schema::table('saha_bulgulari', function (Blueprint $table): void {
                if (! Schema::hasColumn('saha_bulgulari', 'source_near_miss_id')) {
                    $table->unsignedBigInteger('source_near_miss_id')->nullable()->index();
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('dof_raporlari')) {
            Schema::table('dof_raporlari', function (Blueprint $table): void {
                if (Schema::hasColumn('dof_raporlari', 'source_near_miss_id')) {
                    $table->dropConstrainedForeignId('source_near_miss_id');
                }
                $cols = array_values(array_filter(
                    ['status', 'created_by'],
                    fn (string $c) => Schema::hasColumn('dof_raporlari', $c),
                ));
                if ($cols !== []) {
                    $table->dropColumn($cols);
                }
            });
        }

        if (Schema::hasTable('saha_bulgulari') && Schema::hasColumn('saha_bulgulari', 'source_near_miss_id')) {
            Schema::table('saha_bulgulari', function (Blueprint $table): void {
                $table->dropColumn('source_near_miss_id');
            });
        }

        Schema::dropIfExists('ramak_kala_bildirimleri');
    }
};
