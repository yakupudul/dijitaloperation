<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The offer as a page of its own: what was seen, what is offered, and how often the person opened it. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('offer_pages')) {
            return;
        }
        Schema::create('offer_pages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('sales_lead_id')->unique()->constrained('sales_leads')->cascadeOnDelete();
            $table->string('token', 48)->unique();
            $table->string('name', 160);
            $table->string('service', 80)->nullable();
            $table->unsignedInteger('amount');
            $table->json('findings');
            $table->unsignedInteger('opens')->default(0);
            $table->timestamp('first_opened_at')->nullable();
            $table->timestamp('last_opened_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('offer_pages');
    }
};
