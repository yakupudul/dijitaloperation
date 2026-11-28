<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;

/**
 * Hedef koruması (yakup 2026-11-28): waiting update ideas pointed at pages of another subject (a filler idea was to
 * rewrite a hair transplant page). They become new articles once here; the daily command keeps it so.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! app()->runningUnitTests() && Schema::hasTable('suggestions') && Schema::hasTable('pages')) {
            try {
                Artisan::call('moxdop:content:fix-targets');
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    public function down(): void
    {
        // The ideas stay new articles.
    }
};
