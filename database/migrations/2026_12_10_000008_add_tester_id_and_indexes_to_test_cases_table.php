<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('test_cases', function (Blueprint $table) {
            $table->foreignId('tester_id')->nullable()->after('tester_name')->constrained('users')->nullOnDelete();
            $table->timestamp('assigned_at')->nullable()->after('tester_id');
        });

        Schema::table('test_cases', function (Blueprint $table) {
            $table->index(['module', 'result']);
            $table->index('tester_id');
        });
    }

    public function down(): void
    {
        Schema::table('test_cases', function (Blueprint $table) {
            $table->dropIndex(['module', 'result']);
            $table->dropIndex(['tester_id']);
            $table->dropColumn(['tester_id', 'assigned_at']);
        });
    }
};
