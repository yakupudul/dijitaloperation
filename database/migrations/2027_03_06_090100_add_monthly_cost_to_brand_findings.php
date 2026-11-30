<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('brand_findings') && ! Schema::hasColumn('brand_findings', 'monthly_cost')) {
            Schema::table('brand_findings', function (Blueprint $table): void {
                // What the finding costs the customer a month while it stays open (whole TL); null = no money effect known.
                $table->unsignedInteger('monthly_cost')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('brand_findings') && Schema::hasColumn('brand_findings', 'monthly_cost')) {
            Schema::table('brand_findings', fn (Blueprint $table) => $table->dropColumn('monthly_cost'));
        }
    }
};
