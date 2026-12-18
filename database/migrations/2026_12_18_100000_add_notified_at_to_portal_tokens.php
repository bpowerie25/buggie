<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * When the reporter was told about this link. Null means still waiting to be mailed,
 * so several reports accepted close together go out as one email, not one each.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('portal_tokens', function (Blueprint $table) {
            $table->timestamp('notified_at')->nullable();
        });

        // Links that already exist were mailed when they were made.
        DB::table('portal_tokens')->update(['notified_at' => DB::raw('created_at')]);
    }

    public function down(): void
    {
        Schema::table('portal_tokens', function (Blueprint $table) {
            $table->dropColumn('notified_at');
        });
    }
};
