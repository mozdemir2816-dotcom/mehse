<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('toolbox_konusmalari') || Schema::hasColumn('toolbox_konusmalari', 'firma_id')) {
            return;
        }

        Schema::table('toolbox_konusmalari', function (Blueprint $table) {
            $table->unsignedBigInteger('firma_id')->nullable()->after('user_id')->index();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('toolbox_konusmalari') || ! Schema::hasColumn('toolbox_konusmalari', 'firma_id')) {
            return;
        }

        Schema::table('toolbox_konusmalari', function (Blueprint $table) {
            $table->dropIndex(['firma_id']);
            $table->dropColumn('firma_id');
        });
    }
};
