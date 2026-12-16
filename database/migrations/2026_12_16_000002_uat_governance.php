<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('test_cases', function (Blueprint $table) {
            $table->boolean('regression_flag')->default(false)->after('type');
            $table->string('risk_level', 20)->default('medium')->after('regression_flag');
        });

        Schema::table('requirements', function (Blueprint $table) {
            $table->json('acceptance_criteria')->nullable()->after('description');
        });

        Schema::table('test_projects', function (Blueprint $table) {
            $table->unsignedInteger('backup_retention_days')->nullable()->after('environment');
        });

        Schema::table('uat_cycles', function (Blueprint $table) {
            $table->string('build_version')->nullable()->after('description');
            $table->string('environment')->nullable()->after('build_version');
            $table->text('scope')->nullable()->after('environment');
            $table->text('exit_criteria')->nullable()->after('scope');
            $table->string('signoff_decision', 20)->nullable()->after('gate_notes');
            $table->text('signoff_notes')->nullable()->after('signoff_decision');
            $table->json('signoff_snapshot')->nullable()->after('signoff_notes');
            $table->foreignId('signed_off_by')->nullable()->after('signoff_snapshot')->constrained('users')->nullOnDelete();
            $table->timestamp('signed_off_at')->nullable()->after('signed_off_by');
            $table->boolean('locked')->default(false)->after('signed_off_at');
        });

        Schema::table('uat_findings', function (Blueprint $table) {
            $table->string('retest_build')->nullable()->after('retest_date');
            $table->string('retest_outcome', 20)->nullable()->after('retest_build');
        });

        Schema::table('test_case_automation_runs', function (Blueprint $table) {
            $table->string('build_version')->nullable()->after('steps_total');
            $table->string('environment')->nullable()->after('build_version');
        });

        Schema::create('project_environments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('test_project_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('base_url', 2048)->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestamps();

            $table->unique(['test_project_id', 'name']);
        });

        Schema::create('webhook_logs', function (Blueprint $table) {
            $table->id();
            $table->string('event')->nullable();
            $table->string('url', 2048);
            $table->string('subject_type', 100)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->unsignedSmallInteger('status_code')->nullable();
            $table->boolean('success')->default(false);
            $table->text('error')->nullable();
            $table->timestamps();

            $table->index(['success', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_logs');
        Schema::dropIfExists('project_environments');

        Schema::table('test_case_automation_runs', function (Blueprint $table) {
            $table->dropColumn(['build_version', 'environment']);
        });
        Schema::table('uat_findings', function (Blueprint $table) {
            $table->dropColumn(['retest_build', 'retest_outcome']);
        });
        Schema::table('uat_cycles', function (Blueprint $table) {
            $table->dropConstrainedForeignId('signed_off_by');
            $table->dropColumn([
                'build_version', 'environment', 'scope', 'exit_criteria', 'signoff_decision',
                'signoff_notes', 'signoff_snapshot', 'signed_off_at', 'locked',
            ]);
        });
        Schema::table('test_projects', function (Blueprint $table) {
            $table->dropColumn('backup_retention_days');
        });
        Schema::table('requirements', function (Blueprint $table) {
            $table->dropColumn('acceptance_criteria');
        });
        Schema::table('test_cases', function (Blueprint $table) {
            $table->dropColumn(['regression_flag', 'risk_level']);
        });
    }
};
