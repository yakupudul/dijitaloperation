<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * No content or SEO work is done for the booking page and the account page (the operator's standing rule), yet their
 * stopped data pull raised an alarm on Bugün. They are marked "only watched": the one alarm left is "site is down".
 */
return new class extends Migration
{
    private const array DOMAINS = ['hesap.moximu.com', 'randevu.drserapkorkmaz.com'];

    public function up(): void
    {
        if (! Schema::hasTable('digital_assets') || ! Schema::hasColumn('digital_assets', 'intent')) {
            return;
        }
        DB::table('digital_assets')->where('type', 'website')->whereIn('domain', self::DOMAINS)->whereNull('intent')->whereNull('deleted_at')
            ->update(['intent' => 'watch', 'intent_note' => 'İçerik ve SEO yapılmıyor; yalnız açık mı diye bakılır.', 'intent_at' => now()]);
        Cache::forget('assets.intent-ids');
    }

    public function down(): void
    {
        if (Schema::hasTable('digital_assets') && Schema::hasColumn('digital_assets', 'intent')) {
            DB::table('digital_assets')->where('type', 'website')->whereIn('domain', self::DOMAINS)->where('intent', 'watch')->update(['intent' => null, 'intent_note' => null, 'intent_at' => null]);
        }
    }
};
