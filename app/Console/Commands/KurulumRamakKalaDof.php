<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Canlı sunucuda (SSH olmadan) ramak_kala_bildirimleri tablosunu ve dof_raporlari.source_near_miss_id
 * bağlantısını idempotent biçimde kurar.
 */
class KurulumRamakKalaDof extends Command
{
    protected $signature = 'kurulum:ramak-kala-dof';

    protected $description = 'QR Ramak Kala bildirimleri tablosunu ve DÖF dönüşüm ilişki sütunlarını kurar.';

    public function handle(): int
    {
        if (! Schema::hasTable('ramak_kala_bildirimleri')) {
            Schema::create('ramak_kala_bildirimleri', function (Blueprint $table): void {
                $table->id();
                $table->string('takip_no', 32)->unique();
                $table->unsignedBigInteger('company_id')->index();
                $table->unsignedBigInteger('qr_noktasi_id')->nullable()->index();
                $table->string('bolum', 140);
                $table->string('konum', 255)->nullable();
                $table->string('bildirim_turu', 32)->default('ramak_kala');
                $table->string('aciliyet', 20)->default('orta');
                $table->text('aciklama');
                $table->string('foto_yolu', 500)->nullable();
                $table->boolean('anonim')->default(true);
                $table->string('bildiren_ad', 120)->nullable();
                $table->string('bildiren_telefon', 40)->nullable();
                $table->string('ip_adresi', 45)->nullable();
                $table->string('status', 32)->default('NEW');
                $table->unsignedBigInteger('dof_id')->nullable()->index();
                $table->unsignedBigInteger('saha_bulgusu_id')->nullable()->index();
                $table->timestamp('converted_at')->nullable();
                $table->unsignedBigInteger('converted_by')->nullable();
                $table->timestamps();

                $table->index(['company_id', 'status']);
            });
            $this->info('ramak_kala_bildirimleri tablosu oluşturuldu.');
        } else {
            $this->info('ramak_kala_bildirimleri tablosu zaten mevcut.');
        }

        if (Schema::hasTable('dof_raporlari')) {
            Schema::table('dof_raporlari', function (Blueprint $table): void {
                if (! Schema::hasColumn('dof_raporlari', 'source_near_miss_id')) {
                    $table->unsignedBigInteger('source_near_miss_id')->nullable()->unique();
                }
                if (! Schema::hasColumn('dof_raporlari', 'status')) {
                    $table->string('status', 24)->default('OPEN');
                }
                if (! Schema::hasColumn('dof_raporlari', 'created_by')) {
                    $table->unsignedBigInteger('created_by')->nullable()->index();
                }
            });
            $this->info('dof_raporlari ilişkisel sütunları güncellendi.');
        }

        if (Schema::hasTable('saha_bulgulari') && ! Schema::hasColumn('saha_bulgulari', 'source_near_miss_id')) {
            Schema::table('saha_bulgulari', function (Blueprint $table): void {
                $table->unsignedBigInteger('source_near_miss_id')->nullable()->index();
            });
            $this->info('saha_bulgulari.source_near_miss_id eklendi.');
        }

        if (Schema::hasTable('tebligler') && ! Schema::hasColumn('tebligler', 'source_dof_id')) {
            Schema::table('tebligler', function (Blueprint $table): void {
                $table->unsignedBigInteger('source_dof_id')->nullable()->unique('tebligler_source_dof_unique');
            });
            $this->info('tebligler.source_dof_id eklendi.');
        }

        return self::SUCCESS;
    }
}
