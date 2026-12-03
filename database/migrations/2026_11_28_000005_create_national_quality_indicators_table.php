<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('national_quality_indicators', function (Blueprint $table) {
            $table->id();
            $table->date('period');
            $table->string('code', 50);
            $table->string('name', 255);
            $table->unsignedBigInteger('numerator');
            $table->unsignedBigInteger('denominator');
            $table->decimal('target', 8, 2);
            $table->string('target_direction', 10)->default('minimum');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['period', 'code']);
            $table->index(['period', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('national_quality_indicators');
    }
};
