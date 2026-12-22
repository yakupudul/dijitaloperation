<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Site ölçümü (yakup 2026-12-22): the visits of the customers' own websites and who reached the business from them
 * (WhatsApp, phone, form), sent by the connector on each site. The address of the visitor is kept only for clicks on a
 * paid ad, for 60 days (Google looks back that far for invalid clicks); every other visit is stored without it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_meters', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('digital_asset_id')->unique()->constrained('digital_assets')->cascadeOnDelete();
            $table->string('public_key', 32)->unique();
            $table->boolean('is_enabled')->default(true);
            $table->json('rules')->nullable();
            $table->timestamp('first_visit_at')->nullable();
            $table->timestamp('last_visit_at')->nullable();
            $table->timestamps();
        });
        Schema::create('site_visits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('digital_asset_id')->constrained('digital_assets')->cascadeOnDelete();
            $table->string('visit_key', 32);
            $table->string('source', 24);
            $table->boolean('source_carried')->default(false);
            $table->string('campaign', 190)->nullable();
            $table->string('entry_path', 400);
            $table->string('entry_title', 160)->nullable();
            $table->string('device', 12)->nullable();
            $table->unsignedSmallInteger('page_count')->default(0);
            $table->unsignedInteger('seconds')->default(0);
            $table->boolean('is_human')->default(false);
            $table->boolean('is_automated')->default(false);
            $table->string('contact_kind', 12)->nullable();
            $table->string('contact_status', 12)->nullable();
            $table->string('contact_target', 32)->nullable();
            $table->timestamp('contacted_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('match_closed_at')->nullable();
            $table->string('ad_network', 12)->nullable();
            $table->string('click_id', 255)->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('device_key', 16)->nullable();
            $table->boolean('is_cellular')->default(false);
            $table->timestamp('started_at');
            $table->timestamp('last_at');
            $table->unique(['digital_asset_id', 'visit_key'], 'site_visits_once');
            $table->index(['digital_asset_id', 'started_at'], 'site_visits_by_day');
            $table->index(['digital_asset_id', 'contacted_at'], 'site_visits_contacts');
            $table->index(['ad_network', 'started_at'], 'site_visits_ads');
        });
        Schema::create('site_visit_steps', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('site_visit_id')->constrained('site_visits')->cascadeOnDelete();
            $table->string('kind', 16);
            $table->string('path', 400);
            $table->string('title', 160)->nullable();
            $table->string('target', 64)->nullable();
            $table->timestamp('happened_at')->index();
            $table->index(['site_visit_id', 'happened_at'], 'site_visit_steps_order');
        });
        Schema::create('ad_click_addresses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('brand_id')->constrained()->cascadeOnDelete();
            $table->string('ip', 45);
            $table->string('decision', 12);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['brand_id', 'ip'], 'ad_click_addresses_once');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ad_click_addresses');
        Schema::dropIfExists('site_visit_steps');
        Schema::dropIfExists('site_visits');
        Schema::dropIfExists('site_meters');
    }
};
