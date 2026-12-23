<?php

use App\Services\Site\BrandlessSites;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * hospika.com (yakup, 2026-12-23): the site gets its brand for Search Console, GA4, Clarity and alarms, and is looked
 * after by hand. It is an English clinic directory with thousands of list pages, so the content engine and the nightly
 * repair must not write there: seo_off goes on before the brand is given.
 */
return new class extends Migration
{
    private const string DOMAIN = 'hospika.com';

    public function up(): void
    {
        $this->set(true);
    }

    public function down(): void
    {
        $this->set(false);
    }

    private function set(bool $off): void
    {
        if (! Schema::hasTable('digital_assets') || ! Schema::hasColumn('digital_assets', 'seo_off')) {
            return;
        }
        DB::table('digital_assets')->where('type', 'website')->whereNull('deleted_at')
            ->where(fn ($q) => $q->whereIn('domain', [self::DOMAIN, 'www.'.self::DOMAIN])
                ->orWhereIn('primary_url', ['https://'.self::DOMAIN, 'https://'.self::DOMAIN.'/', 'https://www.'.self::DOMAIN, 'https://www.'.self::DOMAIN.'/']))
            ->update(['seo_off' => $off]);
        if (! app()->runningUnitTests()) {
            BrandlessSites::forgetSeoOff();
        }
    }
};
