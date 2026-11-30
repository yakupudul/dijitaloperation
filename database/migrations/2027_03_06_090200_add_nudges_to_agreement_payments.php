<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('agreement_payments') && ! Schema::hasColumn('agreement_payments', 'nudges')) {
            Schema::table('agreement_payments', function (Blueprint $table): void {
                // Reminders the operator said he sent for this row, and when the last one went.
                $table->unsignedTinyInteger('nudges')->default(0);
                $table->timestamp('nudged_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('agreement_payments') && Schema::hasColumn('agreement_payments', 'nudges')) {
            Schema::table('agreement_payments', fn (Blueprint $table) => $table->dropColumn(['nudges', 'nudged_at']));
        }
    }
};
