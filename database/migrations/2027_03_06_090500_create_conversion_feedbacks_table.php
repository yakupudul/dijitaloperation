<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reklama geri bildirim: when a person who came from an ad gets an appointment or comes, the click that brought them
 * is told so. One row per click and step; no name or phone is kept here, only the click id and the time.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversion_feedbacks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('brand_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('person_id')->nullable();
            $table->string('network', 16);
            $table->string('click_id', 255);
            $table->string('event', 16);
            $table->timestamp('happened_at');
            $table->string('status', 16)->default('waiting');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('detail', 500)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->unique(['brand_id', 'network', 'click_id', 'event'], 'conversion_feedbacks_once');
            $table->index(['status', 'network']);
        });
        Schema::table('panel_brand_settings', function (Blueprint $table): void {
            $table->boolean('ad_feedback')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('panel_brand_settings', function (Blueprint $table): void {
            $table->dropColumn('ad_feedback');
        });
        Schema::dropIfExists('conversion_feedbacks');
    }
};
