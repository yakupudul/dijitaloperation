<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;

/**
 * Yazım (yakup 2026-11-28): every article carries its last update date and, where the brand has one, its editor's
 * contact (brands.content_editor, Web sitesi › Ayarlar); the writer adopts site-write-article-v17 (the agency's books,
 * the page's language, riding questions).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('brands') && ! Schema::hasColumn('brands', 'content_editor')) {
            Schema::table('brands', function (Blueprint $table): void {
                $table->string('content_editor', 160)->nullable();
            });
        }
        if (Schema::hasTable('prompt_versions') && Schema::hasTable('users')) {
            try {
                Artisan::call('moxdop:prompts:adopt-default', ['operations' => ['site.write_article']]);
            } catch (Throwable) {
                // A fresh database: the code default is used from the first call anyway.
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('brands') && Schema::hasColumn('brands', 'content_editor')) {
            Schema::table('brands', function (Blueprint $table): void {
                $table->dropColumn('content_editor');
            });
        }
    }
};
