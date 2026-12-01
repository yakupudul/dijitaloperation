<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Why a brand is leaving, as the operator heard it. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('panel_brand_settings') && ! Schema::hasColumn('panel_brand_settings', 'leaving_reason')) {
            Schema::table('panel_brand_settings', function (Blueprint $table): void {
                $table->string('leaving_reason', 40)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('panel_brand_settings') && Schema::hasColumn('panel_brand_settings', 'leaving_reason')) {
            Schema::table('panel_brand_settings', function (Blueprint $table): void {
                $table->dropColumn('leaving_reason');
            });
        }
    }
};
