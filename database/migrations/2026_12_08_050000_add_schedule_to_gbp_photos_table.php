<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Profile media calendar: an uploaded branch photo or short video can wait for its day (publish_at) and goes to the
 * profile by itself when the day comes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gbp_photos', function (Blueprint $table): void {
            if (! Schema::hasColumn('gbp_photos', 'media_format')) {
                $table->string('media_format', 8)->default('PHOTO'); // PHOTO | VIDEO
            }
            if (! Schema::hasColumn('gbp_photos', 'publish_at')) {
                $table->timestamp('publish_at')->nullable();
                $table->index(['status', 'publish_at']);
            }
        });
    }

    public function down(): void
    {
        Schema::table('gbp_photos', function (Blueprint $table): void {
            if (Schema::hasColumn('gbp_photos', 'publish_at')) {
                $table->dropIndex(['status', 'publish_at']);
                $table->dropColumn('publish_at');
            }
            if (Schema::hasColumn('gbp_photos', 'media_format')) {
                $table->dropColumn('media_format');
            }
        });
    }
};
