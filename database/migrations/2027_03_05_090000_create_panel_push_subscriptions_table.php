<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Müşteri paneli: the phones and browsers of a panel user that accepted notifications (Web Push). */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('panel_push_subscriptions')) {
            return;
        }
        Schema::create('panel_push_subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('panel_user_id')->constrained('panel_users')->cascadeOnDelete();
            $table->string('endpoint_hash', 64)->unique();
            $table->text('endpoint');
            $table->string('public_key', 200)->nullable();
            $table->string('auth_token', 100)->nullable();
            $table->string('device', 160)->nullable();
            $table->unsignedSmallInteger('failures')->default(0);
            $table->timestampTz('last_sent_at')->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('panel_push_subscriptions');
    }
};
