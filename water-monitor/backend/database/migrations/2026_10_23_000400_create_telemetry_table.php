<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('telemetry', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->foreignId('device_id')->constrained('devices')->cascadeOnDelete();
            $table->timestamp('recorded_at', 3);
            $table->unsignedInteger('pulses')->default(0);
            $table->decimal('litres', 10, 4)->default(0);
            $table->decimal('flow_lpm', 6, 3)->default(0);
            $table->boolean('relay_state')->default(false);
            $table->smallInteger('rssi')->nullable();
            $table->string('source', 16)->default('device'); // device | simulator
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['device_id', 'recorded_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telemetry');
    }
};
