<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_test_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('test_case_id')->constrained()->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('method', 10)->default('GET');
            $table->string('url', 2048);
            $table->json('headers')->nullable();
            $table->text('body')->nullable();
            $table->unsignedSmallInteger('expected_status')->nullable();
            $table->text('expected_body_contains')->nullable();
            $table->unsignedInteger('max_duration_ms')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('test_case_id');
        });

        Schema::create('api_test_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('api_test_request_id')->constrained('api_test_requests')->cascadeOnDelete();
            $table->foreignId('test_case_id')->constrained()->cascadeOnDelete();
            $table->string('status', 20)->default('running');
            $table->unsignedSmallInteger('status_code')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->longText('response_body')->nullable();
            $table->text('error')->nullable();
            $table->json('log')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['test_case_id', 'status']);
        });

        Schema::create('visual_baseline_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('recording_id')->constrained('test_case_recordings')->cascadeOnDelete();
            $table->foreignId('run_id')->nullable()->constrained('test_case_automation_runs')->nullOnDelete();
            $table->string('baseline_path');
            $table->string('baseline_hash', 64);
            $table->string('previous_path')->nullable();
            $table->text('reason')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('recording_id');
        });

        Schema::table('test_case_recordings', function (Blueprint $table) {
            $table->boolean('video_enabled')->default(false)->after('accessibility_enabled');
            $table->json('browsers')->nullable()->after('video_enabled');
            $table->json('viewports')->nullable()->after('browsers');
            $table->json('network_mocks')->nullable()->after('viewports');
            $table->boolean('performance_enabled')->default(false)->after('network_mocks');
            $table->unsignedInteger('step_duration_threshold_ms')->default(2000)->after('performance_enabled');
            $table->unsignedInteger('run_duration_threshold_ms')->nullable()->after('step_duration_threshold_ms');
            $table->boolean('self_healing')->default(false)->after('run_duration_threshold_ms');
            $table->boolean('security_enabled')->default(false)->after('self_healing');
        });

        Schema::table('test_case_automation_runs', function (Blueprint $table) {
            $table->string('browser', 30)->nullable()->after('dataset_label');
            $table->string('viewport', 30)->nullable()->after('browser');
            $table->string('video_path')->nullable()->after('screenshot_path');
            $table->json('healed_steps')->nullable()->after('accessibility');
            $table->json('performance')->nullable()->after('healed_steps');
            $table->json('security')->nullable()->after('performance');
        });

        Schema::table('test_case_automation_batches', function (Blueprint $table) {
            $table->json('changed_modules')->nullable()->after('trigger_ref');
        });

        Schema::table('uat_findings', function (Blueprint $table) {
            $table->string('source', 20)->default('manual')->after('status');
            $table->string('error_signature', 64)->nullable()->after('source');
            $table->unsignedInteger('automation_occurrences')->default(0)->after('error_signature');
            $table->timestamp('last_seen_at')->nullable()->after('automation_occurrences');

            $table->index(['test_case_id', 'error_signature']);
        });
    }

    public function down(): void
    {
        Schema::table('uat_findings', function (Blueprint $table) {
            $table->dropIndex(['test_case_id', 'error_signature']);
            $table->dropColumn(['source', 'error_signature', 'automation_occurrences', 'last_seen_at']);
        });

        Schema::table('test_case_automation_batches', function (Blueprint $table) {
            $table->dropColumn('changed_modules');
        });

        Schema::table('test_case_automation_runs', function (Blueprint $table) {
            $table->dropColumn(['browser', 'viewport', 'video_path', 'healed_steps', 'performance', 'security']);
        });

        Schema::table('test_case_recordings', function (Blueprint $table) {
            $table->dropColumn([
                'video_enabled', 'browsers', 'viewports', 'network_mocks',
                'performance_enabled', 'step_duration_threshold_ms', 'run_duration_threshold_ms',
                'self_healing', 'security_enabled',
            ]);
        });

        Schema::dropIfExists('visual_baseline_histories');
        Schema::dropIfExists('api_test_runs');
        Schema::dropIfExists('api_test_requests');
    }
};
