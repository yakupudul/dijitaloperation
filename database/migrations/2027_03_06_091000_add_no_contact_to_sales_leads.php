<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The moment a person asked not to be written to again. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sales_leads') && ! Schema::hasColumn('sales_leads', 'no_contact_at')) {
            Schema::table('sales_leads', function (Blueprint $table): void {
                $table->timestamp('no_contact_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('sales_leads', 'no_contact_at')) {
            Schema::table('sales_leads', function (Blueprint $table): void {
                $table->dropColumn('no_contact_at');
            });
        }
    }
};
