<?php

use App\Services\Site\ContentPlanner;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;

/**
 * Two rules that produced wrong work: a person who declined stayed "Devam eden" with a follow-up planned (the sales
 * reply writer now also says when the person declined, so it adopts its new code prompt), and a site written in
 * another language kept getting Turkish titles (such open ideas are closed; the planner refuses new ones).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('suggestions') && Schema::hasTable('digital_assets')) {
            ContentPlanner::retireOtherLanguageIdeas();
        }
        if (Schema::hasTable('prompt_versions') && Schema::hasTable('users')) {
            try {
                Artisan::call('moxdop:prompts:adopt-default', ['operations' => ['sales.reply']]);
            } catch (Throwable) {
                // No admin / roles yet (a fresh database): the code default is used from the first call anyway.
            }
        }
    }

    public function down(): void
    {
        // Closed ideas stay closed; earlier prompt versions stay in the history ("Bu sürüme dön").
    }
};
