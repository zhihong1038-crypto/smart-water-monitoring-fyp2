<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role')->default('houseowner')->after('email'); // houseowner | resident
            $table->string('phone', 30)->nullable()->after('role');
            $table->foreignId('houseowner_id')->nullable()->after('phone')
                ->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('houseowner_id');
            $table->dropColumn(['role', 'phone']);
        });
    }
};
