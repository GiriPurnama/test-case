<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('automation_suites', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('kind', 20)->default('custom');
            $table->text('description')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('kind');
        });

        Schema::create('automation_suite_recording', function (Blueprint $table) {
            $table->id();
            $table->foreignId('automation_suite_id')->constrained('automation_suites')->cascadeOnDelete();
            $table->foreignId('recording_id')->constrained('test_case_recordings')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['automation_suite_id', 'recording_id'], 'automation_suite_recording_unique');
        });

        Schema::table('test_case_automation_batches', function (Blueprint $table) {
            $table->foreignId('suite_id')->nullable()->after('id')->constrained('automation_suites')->nullOnDelete();
            $table->unsignedTinyInteger('concurrency')->default(1)->after('total');
            $table->string('trigger', 20)->default('manual')->after('concurrency');
            $table->string('trigger_ref')->nullable()->after('trigger');
            $table->timestamp('summary_sent_at')->nullable()->after('trigger_ref');
        });

        Schema::table('test_case_automation_schedules', function (Blueprint $table) {
            $table->foreignId('suite_id')->nullable()->after('test_project_id')->constrained('automation_suites')->nullOnDelete();
        });

        Schema::table('test_case_recordings', function (Blueprint $table) {
            $table->json('datasets')->nullable()->after('test_data');
            $table->unsignedTinyInteger('max_retries')->nullable()->after('checks');
            $table->boolean('quarantined')->default(false)->after('max_retries');
            $table->boolean('visual_enabled')->default(false)->after('quarantined');
            $table->decimal('visual_threshold', 5, 2)->default(1.00)->after('visual_enabled');
            $table->string('baseline_path')->nullable()->after('visual_threshold');
            $table->string('baseline_hash', 64)->nullable()->after('baseline_path');
            $table->timestamp('baseline_at')->nullable()->after('baseline_hash');
            $table->boolean('accessibility_enabled')->default(false)->after('baseline_at');
        });

        Schema::table('test_case_automation_runs', function (Blueprint $table) {
            $table->string('run_group', 64)->nullable()->after('batch_id');
            $table->unsignedInteger('dataset_index')->nullable()->after('run_group');
            $table->string('dataset_label')->nullable()->after('dataset_index');
            $table->unsignedSmallInteger('attempts')->default(1)->after('steps_total');
            $table->boolean('is_flaky')->default(false)->after('attempts');
            $table->string('screenshot_path')->nullable()->after('is_flaky');
            $table->string('diff_path')->nullable()->after('screenshot_path');
            $table->decimal('diff_percentage', 6, 2)->nullable()->after('diff_path');
            $table->string('visual_status', 30)->nullable()->after('diff_percentage');
            $table->json('accessibility')->nullable()->after('visual_status');
        });
    }

    public function down(): void
    {
        Schema::table('test_case_automation_runs', function (Blueprint $table) {
            $table->dropColumn([
                'run_group', 'dataset_index', 'dataset_label', 'attempts', 'is_flaky',
                'screenshot_path', 'diff_path', 'diff_percentage', 'visual_status', 'accessibility',
            ]);
        });

        Schema::table('test_case_recordings', function (Blueprint $table) {
            $table->dropColumn([
                'datasets', 'max_retries', 'quarantined', 'visual_enabled', 'visual_threshold',
                'baseline_path', 'baseline_hash', 'baseline_at', 'accessibility_enabled',
            ]);
        });

        Schema::table('test_case_automation_schedules', function (Blueprint $table) {
            $table->dropConstrainedForeignId('suite_id');
        });

        Schema::table('test_case_automation_batches', function (Blueprint $table) {
            $table->dropConstrainedForeignId('suite_id');
            $table->dropColumn(['concurrency', 'trigger', 'trigger_ref', 'summary_sent_at']);
        });

        Schema::dropIfExists('automation_suite_recording');
        Schema::dropIfExists('automation_suites');
    }
};
