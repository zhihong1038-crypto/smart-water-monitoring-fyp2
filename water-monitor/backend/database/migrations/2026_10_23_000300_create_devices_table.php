<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sub_unit_id')->constrained('sub_units')->cascadeOnDelete();
            $table->string('serial_number', 64)->unique();
            $table->string('name');
            $table->string('token_hash', 64)->unique(); // sha256 of the device bearer token
            $table->string('firmware_version', 20)->nullable();

            $table->unsignedInteger('pulses_per_litre')->default(5880); // YF-S401
            $table->timestamp('last_seen_at')->nullable();
            $table->boolean('is_online')->default(false);

            // Relay / actuator state (Chapter 4.2.8, 5.3.16)
            $table->boolean('relay_state')->default(false);         // reported by firmware
            $table->boolean('desired_relay_state')->default(false); // commanded by server
            $table->timestamp('relay_updated_at')->nullable();

            $table->timestamps();

            $table->index(['sub_unit_id', 'is_online']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('devices');
    }
};
