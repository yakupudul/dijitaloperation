<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Soru yerleşimi (yakup 2026-11-28): no question leaves the map, only its place changes. A variant of another question
 * or a small question rides on a topic of its own (carrier_id) and is answered as a section of that page.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('content_topics') && ! Schema::hasColumn('content_topics', 'carrier_id')) {
            Schema::table('content_topics', function (Blueprint $table): void {
                $table->unsignedBigInteger('carrier_id')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('content_topics') && Schema::hasColumn('content_topics', 'carrier_id')) {
            Schema::table('content_topics', function (Blueprint $table): void {
                $table->dropIndex(['carrier_id']);
                $table->dropColumn('carrier_id');
            });
        }
    }
};
