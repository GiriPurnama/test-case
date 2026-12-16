<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('webhook_logs', function (Blueprint $table) {
            $table->json('payload')->nullable()->after('event');
        });

        Schema::table('test_case_automation_schedules', function (Blueprint $table) {
            $table->foreignId('test_project_id')->nullable()->after('id')->constrained('test_projects')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('test_case_automation_schedules', function (Blueprint $table) {
            $table->dropConstrainedForeignId('test_project_id');
        });

        Schema::table('webhook_logs', function (Blueprint $table) {
            $table->dropColumn('payload');
        });
    }
};
