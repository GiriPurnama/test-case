<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('test_case_recordings', function (Blueprint $table) {
            $table->json('test_data')->nullable()->after('steps');
            $table->json('checks')->nullable()->after('test_data');
        });

        Schema::create('test_case_recording_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('recording_id')->constrained('test_case_recordings')->cascadeOnDelete();
            $table->json('steps')->nullable();
            $table->json('checks')->nullable();
            $table->json('test_data')->nullable();
            $table->string('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['recording_id', 'created_at']);
        });

        Schema::create('automation_step_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->json('steps');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('test_case_automation_schedules', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('interval_minutes')->default(60);
            $table->boolean('enabled')->default(true);
            $table->timestamp('last_run_at')->nullable();
            $table->timestamp('next_run_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('test_case_automation_schedules');
        Schema::dropIfExists('automation_step_templates');
        Schema::dropIfExists('test_case_recording_versions');

        Schema::table('test_case_recordings', function (Blueprint $table) {
            $table->dropColumn(['test_data', 'checks']);
        });
    }
};
