<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What a remark is worth in a month, in lira, so the most valuable one is read first. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('claude_notes') && ! Schema::hasColumn('claude_notes', 'monthly_value')) {
            Schema::table('claude_notes', function (Blueprint $table): void {
                $table->unsignedInteger('monthly_value')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('claude_notes') && Schema::hasColumn('claude_notes', 'monthly_value')) {
            Schema::table('claude_notes', function (Blueprint $table): void {
                $table->dropColumn('monthly_value');
            });
        }
    }
};
