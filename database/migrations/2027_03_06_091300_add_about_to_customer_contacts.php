<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What a customer's person is talked to about: payment, access, approval, content. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('customer_contacts') && ! Schema::hasColumn('customer_contacts', 'about')) {
            Schema::table('customer_contacts', function (Blueprint $table): void {
                $table->string('about', 20)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('customer_contacts') && Schema::hasColumn('customer_contacts', 'about')) {
            Schema::table('customer_contacts', function (Blueprint $table): void {
                $table->dropColumn('about');
            });
        }
    }
};
