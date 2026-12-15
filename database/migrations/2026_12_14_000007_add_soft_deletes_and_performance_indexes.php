<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Soft delete: temuan & test case tidak boleh menghapus riwayat audit/komentar/lampiran.
        Schema::table('uat_findings', function (Blueprint $table) {
            $table->softDeletes();
        });

        Schema::table('test_cases', function (Blueprint $table) {
            $table->softDeletes();
        });

        // Relasi anak diubah menjadi nullOnDelete agar jejak audit tetap tersimpan.
        $this->repoint('uat_finding_audits', 'uat_finding_id', 'uat_findings');
        $this->repoint('uat_finding_comments', 'uat_finding_id', 'uat_findings');
        $this->repoint('uat_finding_attachments', 'uat_finding_id', 'uat_findings');
        $this->repoint('test_case_audits', 'test_case_id', 'test_cases');
        $this->repoint('test_case_steps', 'test_case_id', 'test_cases');
        $this->repoint('test_case_runs', 'test_case_id', 'test_cases');
        $this->repoint('test_case_evidence', 'test_case_id', 'test_cases');

        // Index untuk kolom yang sering disaring/diurutkan.
        Schema::table('uat_findings', function (Blueprint $table) {
            $table->index('assignee_id');
            $table->index('test_project_id');
            $table->index('test_case_id');
            $table->index('created_at');
            $table->index(['status', 'assignee_id']);
            $table->index(['status', 'test_project_id']);
        });

        Schema::table('test_cases', function (Blueprint $table) {
            $table->index('test_project_id');
            $table->index('result');
            $table->index('created_at');
            $table->index(['test_project_id', 'no']);
        });

        Schema::table('test_project_user', function (Blueprint $table) {
            $table->index('user_id');
        });

        Schema::table('test_case_evidence', function (Blueprint $table) {
            $table->index('test_case_id');
        });

        Schema::table('uat_finding_attachments', function (Blueprint $table) {
            $table->index('uat_finding_id');
        });

        Schema::table('uat_finding_comments', function (Blueprint $table) {
            $table->index('uat_finding_id');
            $table->index('user_id');
        });

        Schema::table('uat_finding_audits', function (Blueprint $table) {
            $table->index('uat_finding_id');
            $table->index('user_id');
        });

        Schema::table('uat_finding_audits', function (Blueprint $table) {
            $table->index('action');
        });

        Schema::table('test_case_runs', function (Blueprint $table) {
            $table->index('tester_id');
        });

        Schema::table('login_histories', function (Blueprint $table) {
            $table->index('user_id');
            $table->index('email');
            $table->index('created_at');
        });

        Schema::table('app_notifications', function (Blueprint $table) {
            $table->index(['type', 'url']);
            $table->index('created_at');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->index('role');
            $table->index('is_active');
        });

        Schema::table('uat_cycles', function (Blueprint $table) {
            $table->index('created_by');
        });

        Schema::table('manual_guide_exports', function (Blueprint $table) {
            $table->index('user_id');
            $table->index('approved_by');
        });
    }

    /**
     * Ubah FK menjadi nullOnDelete.
     */
    private function repoint(string $table, string $column, string $parent): void
    {
        Schema::table($table, function (Blueprint $blueprint) use ($column, $parent) {
            $blueprint->dropForeign([$column]);
        });

        Schema::table($table, function (Blueprint $blueprint) use ($column, $parent) {
            $blueprint->foreign($column)->references('id')->on($parent)->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('uat_findings', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });

        Schema::table('test_cases', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });

        $this->repoint('uat_finding_audits', 'uat_finding_id', 'uat_findings');
        $this->repoint('uat_finding_comments', 'uat_finding_id', 'uat_findings');
        $this->repoint('uat_finding_attachments', 'uat_finding_id', 'uat_findings');
        $this->repoint('test_case_audits', 'test_case_id', 'test_cases');
        $this->repoint('test_case_steps', 'test_case_id', 'test_cases');
        $this->repoint('test_case_runs', 'test_case_id', 'test_cases');
        $this->repoint('test_case_evidence', 'test_case_id', 'test_cases');
    }
};
