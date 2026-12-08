<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tebligler') && ! Schema::hasColumn('tebligler', 'source_dof_id')) {
            Schema::table('tebligler', function (Blueprint $table): void {
                $table->foreignId('source_dof_id')
                    ->nullable()
                    ->after('parent_teblig_id')
                    ->constrained('dof_raporlari')
                    ->nullOnDelete();
                $table->unique('source_dof_id', 'tebligler_source_dof_unique');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('tebligler') && Schema::hasColumn('tebligler', 'source_dof_id')) {
            Schema::table('tebligler', function (Blueprint $table): void {
                $table->dropUnique('tebligler_source_dof_unique');
                $table->dropConstrainedForeignId('source_dof_id');
            });
        }
    }
};
