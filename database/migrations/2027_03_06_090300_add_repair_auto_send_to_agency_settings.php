<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('agency_settings') && ! Schema::hasColumn('agency_settings', 'repair_auto_send')) {
            Schema::table('agency_settings', function (Blueprint $table): void {
                // Low-risk site repairs that passed the check go by themselves after two days (the operator can switch it off).
                $table->boolean('repair_auto_send')->default(true);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('agency_settings') && Schema::hasColumn('agency_settings', 'repair_auto_send')) {
            Schema::table('agency_settings', fn (Blueprint $table) => $table->dropColumn('repair_auto_send'));
        }
    }
};
