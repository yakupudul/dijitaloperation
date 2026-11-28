<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;

/**
 * İçerik kontrolü (yakup 2026-11-28): the check held 51 of 53 articles because it did not know the brand's services
 * and places, called verified links unverifiable and said "unsure" for any general sentence without a source. It
 * adopts content-review-v5: only a blocking problem holds a text; what rules already verified is not judged again.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('prompt_versions') && Schema::hasTable('users')) {
            try {
                Artisan::call('moxdop:prompts:adopt-default', ['operations' => ['content.review']]);
            } catch (Throwable) {
                // No admin / roles yet (a fresh database): the code default is used from the first call anyway.
            }
        }
    }

    public function down(): void
    {
        // Earlier prompt versions stay in the history ("Bu sürüme dön").
    }
};
