<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Müşteri paneli: the kinds of bell lines a user does not want as a device notification. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('panel_users', 'push_muted')) {
            Schema::table('panel_users', fn (Blueprint $table) => $table->json('push_muted')->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('panel_users', 'push_muted')) {
            Schema::table('panel_users', fn (Blueprint $table) => $table->dropColumn('push_muted'));
        }
    }
};
