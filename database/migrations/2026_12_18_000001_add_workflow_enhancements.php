<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('test_cases', function (Blueprint $table) {
            $table->string('approval_status', 20)->default('approved');
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_notes')->nullable();
            $table->index('approval_status');
        });

        Schema::table('releases', function (Blueprint $table) {
            $table->timestamp('baseline_frozen_at')->nullable();
            $table->foreignId('baseline_frozen_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('berita_acara_number', 100)->nullable();
            $table->timestamp('berita_acara_generated_at')->nullable();
            $table->json('berita_acara_signatories')->nullable();
        });

        Schema::create('release_baselines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('release_id')->constrained()->cascadeOnDelete();
            $table->foreignId('test_case_id')->nullable()->constrained('test_cases')->nullOnDelete();
            $table->string('test_id', 100)->nullable();
            $table->string('module', 255)->nullable();
            $table->string('function_name', 255)->nullable();
            $table->string('result', 50)->nullable();
            $table->integer('version')->default(1);
            $table->string('approval_status', 20)->default('approved');
            $table->json('snapshot')->nullable();
            $table->timestamps();

            $table->unique(['release_id', 'test_case_id']);
        });

        Schema::create('finding_retests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('uat_finding_id')->constrained('uat_findings')->cascadeOnDelete();
            $table->foreignId('test_case_id')->nullable()->constrained('test_cases')->nullOnDelete();
            $table->string('result', 50);
            $table->text('notes')->nullable();
            $table->string('retest_build', 100)->nullable();
            $table->date('test_date')->nullable();
            $table->foreignId('tester_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('uat_findings', function (Blueprint $table) {
            $table->foreignId('retest_assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('retest_task_status', 20)->nullable();
            $table->timestamp('sla_reminded_at')->nullable();
            $table->timestamp('sla_escalated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('uat_findings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('retest_assignee_id');
            $table->dropColumn(['retest_task_status', 'sla_reminded_at', 'sla_escalated_at']);
        });

        Schema::dropIfExists('finding_retests');
        Schema::dropIfExists('release_baselines');

        Schema::table('releases', function (Blueprint $table) {
            $table->dropConstrainedForeignId('baseline_frozen_by');
            $table->dropColumn(['baseline_frozen_at', 'berita_acara_number', 'berita_acara_generated_at', 'berita_acara_signatories']);
        });

        Schema::table('test_cases', function (Blueprint $table) {
            $table->dropConstrainedForeignId('submitted_by');
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropColumn(['approval_status', 'submitted_at', 'reviewed_at', 'review_notes']);
        });
    }
};
