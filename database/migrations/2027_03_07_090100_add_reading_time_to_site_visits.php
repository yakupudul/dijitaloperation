<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Site ölçümü › Ziyaretler (yakup 2026-12-24): how long a page was read and whether the browser had been here before. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_visit_steps', function (Blueprint $table): void {
            $table->unsignedInteger('seconds')->default(0);
        });
        Schema::table('site_visits', function (Blueprint $table): void {
            // Null: the page did not say (connector before 1.40.0, or a browser that keeps nothing).
            $table->boolean('is_returning')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('site_visit_steps', fn (Blueprint $table) => $table->dropColumn('seconds'));
        Schema::table('site_visits', fn (Blueprint $table) => $table->dropColumn('is_returning'));
    }
};
