<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_id')->constrained('devices')->cascadeOnDelete();
            $table->foreignId('sub_unit_id')->nullable()->constrained('sub_units')->cascadeOnDelete();
            $table->string('type', 40); // budget_warning | budget_exceeded | high_flow | continuous_leak | sensor_fault | device_offline
            $table->string('severity', 16)->default('warning'); // info | warning | critical
            $table->timestamp('detected_at');
            $table->decimal('peak_lpm', 6, 3)->nullable();
            $table->decimal('estimated_litres', 12, 3)->nullable();
            $table->decimal('estimated_cost', 10, 2)->nullable();
            $table->string('status', 20)->default('active'); // active | acknowledged | resolved | auto_dismissed
            $table->foreignId('acknowledged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('acknowledged_at')->nullable();
            $table->text('message');
            $table->text('ai_explanation')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['device_id', 'status']);
            $table->index(['sub_unit_id', 'detected_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alerts');
    }
};
