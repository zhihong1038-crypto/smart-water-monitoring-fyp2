<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sub_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('houseowner_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('resident_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name');
            $table->string('code', 40)->nullable();
            $table->string('location')->nullable();

            // Budget & alerting configuration (Chapter 4.2.4 / 5.3.14)
            $table->decimal('monthly_limit_litres', 12, 2)->default(15000);
            $table->unsignedTinyInteger('warning_percent')->default(75);
            $table->boolean('ai_enabled')->default(true);
            $table->boolean('auto_shutoff_enabled')->default(false);

            // Leak detection parameters
            $table->decimal('leak_threshold_lpm', 6, 3)->default(0.300);
            $table->unsignedSmallInteger('continuous_flow_minutes')->default(15);
            $table->time('night_start')->default('00:00:00');
            $table->time('night_end')->default('05:00:00');

            $table->timestamps();

            $table->index(['houseowner_id', 'resident_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sub_units');
    }
};
