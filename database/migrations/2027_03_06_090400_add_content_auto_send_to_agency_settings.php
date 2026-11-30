<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('agency_settings') && ! Schema::hasColumn('agency_settings', 'content_auto_send')) {
            Schema::table('agency_settings', function (Blueprint $table): void {
                // Checked articles of a site that already carries our articles go by themselves after two days.
                $table->boolean('content_auto_send')->default(true);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('agency_settings') && Schema::hasColumn('agency_settings', 'content_auto_send')) {
            Schema::table('agency_settings', fn (Blueprint $table) => $table->dropColumn('content_auto_send'));
        }
    }
};
