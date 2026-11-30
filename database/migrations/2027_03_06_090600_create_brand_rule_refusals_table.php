<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Marka kuralları kapısı: what a brand's rules turned away before it reached the operator, and why. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('brand_rule_refusals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('brand_id')->constrained()->cascadeOnDelete();
            $table->string('place', 40);
            $table->string('subject', 255);
            $table->string('reason', 255);
            $table->timestamps();
            $table->index(['brand_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('brand_rule_refusals');
    }
};
