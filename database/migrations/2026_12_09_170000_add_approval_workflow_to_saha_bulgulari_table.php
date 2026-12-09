<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('saha_bulgulari')) {
            return;
        }

        Schema::table('saha_bulgulari', function (Blueprint $table) {
            if (! Schema::hasColumn('saha_bulgulari', 'employer_proof_photo_path')) {
                $table->string('employer_proof_photo_path', 500)->nullable()->after('isveren_kapanis_dosya');
            }
            if (! Schema::hasColumn('saha_bulgulari', 'employer_note')) {
                $table->text('employer_note')->nullable()->after('employer_proof_photo_path');
            }
            if (! Schema::hasColumn('saha_bulgulari', 'submitted_for_approval_at')) {
                $table->timestamp('submitted_for_approval_at')->nullable()->after('employer_note');
            }
            if (! Schema::hasColumn('saha_bulgulari', 'rejection_reason')) {
                $table->text('rejection_reason')->nullable()->after('submitted_for_approval_at');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('saha_bulgulari')) {
            return;
        }

        Schema::table('saha_bulgulari', function (Blueprint $table) {
            foreach (['rejection_reason', 'submitted_for_approval_at', 'employer_note', 'employer_proof_photo_path'] as $kolon) {
                if (Schema::hasColumn('saha_bulgulari', $kolon)) {
                    $table->dropColumn($kolon);
                }
            }
        });
    }
};
