<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A session the system prepared by rules on the first days of the month, until it is rewritten or approved. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('brand_sessions') && ! Schema::hasColumn('brand_sessions', 'auto')) {
            Schema::table('brand_sessions', function (Blueprint $table): void {
                $table->boolean('auto')->default(false);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('brand_sessions', 'auto')) {
            Schema::table('brand_sessions', function (Blueprint $table): void {
                $table->dropColumn('auto');
            });
        }
    }
};
