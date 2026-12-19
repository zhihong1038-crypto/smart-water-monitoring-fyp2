<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_rollups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_id')->constrained('devices')->cascadeOnDelete();
            $table->date('date');
            $table->decimal('total_litres', 12, 3)->default(0);
            $table->decimal('peak_lpm', 6, 3)->default(0);
            $table->unsignedSmallInteger('active_minutes')->default(0);
            $table->decimal('leak_litres', 12, 3)->default(0);
            $table->unsignedInteger('samples')->default(0);
            $table->timestamps();

            $table->unique(['device_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_rollups');
    }
};
