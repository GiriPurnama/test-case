<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Laporan cacat lengkap (IEEE 29119-3) + data klasifikasi & SLA.
        Schema::table('uat_findings', function (Blueprint $table) {
            $table->text('reproduction_steps')->nullable()->after('description');
            $table->text('expected_result')->nullable()->after('reproduction_steps');
            $table->text('actual_result')->nullable()->after('expected_result');
            $table->string('build_version', 100)->nullable()->after('actual_result');
            $table->string('environment', 100)->nullable()->after('build_version');
            $table->text('root_cause')->nullable()->after('environment');
            $table->string('resolution_code', 50)->nullable()->after('root_cause');
            $table->unsignedInteger('reopen_count')->default(0)->after('resolution_code');
            $table->decimal('actual_mandays', 5, 1)->nullable()->after('estimated_mandays');
            $table->unsignedSmallInteger('sla_days')->nullable()->after('due_date');
            $table->date('sla_due_date')->nullable()->after('sla_days');
            $table->timestamp('triaged_at')->nullable()->after('sla_due_date');
            $table->foreignId('triaged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('rejected_at')->nullable()->after('triaged_by');
            $table->text('rejection_reason')->nullable()->after('rejected_at');
            $table->timestamp('retest_scheduled_at')->nullable()->after('rejection_reason');
            $table->date('retest_date')->nullable()->after('retest_scheduled_at');
            $table->foreignId('uat_cycle_id')->nullable()->constrained('uat_cycles')->nullOnDelete();
            $table->foreignId('requirement_id')->nullable()->constrained('requirements')->nullOnDelete();
        });

        // Tag untuk temuan.
        Schema::create('uat_finding_tag', function (Blueprint $table) {
            $table->id();
            $table->foreignId('uat_finding_id')->constrained('uat_findings')->cascadeOnDelete();
            $table->foreignId('tag_id')->constrained('tags')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['uat_finding_id', 'tag_id']);
        });

        // Pengamat (CC) temuan.
        Schema::create('uat_finding_watcher', function (Blueprint $table) {
            $table->id();
            $table->foreignId('uat_finding_id')->constrained('uat_findings')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['uat_finding_id', 'user_id']);
        });

        Schema::table('uat_findings', function (Blueprint $table) {
            $table->index(['priority', 'status']);
            $table->index('uat_cycle_id');
            $table->index('requirement_id');
            $table->index('reopen_count');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('uat_finding_tag');
        Schema::dropIfExists('uat_finding_watcher');

        Schema::table('uat_findings', function (Blueprint $table) {
            $table->dropForeign(['uat_cycle_id']);
            $table->dropForeign(['requirement_id']);
            $table->dropForeign(['triaged_by']);
            $table->dropIndex(['priority', 'status']);
            $table->dropIndex('uat_cycle_id');
            $table->dropIndex('requirement_id');
            $table->dropIndex('reopen_count');
            $table->dropColumn([
                'reproduction_steps', 'expected_result', 'actual_result', 'build_version',
                'environment', 'root_cause', 'resolution_code', 'reopen_count', 'actual_mandays',
                'sla_days', 'sla_due_date', 'triaged_at', 'triaged_by', 'rejected_at',
                'rejection_reason', 'retest_scheduled_at', 'retest_date', 'uat_cycle_id',
                'requirement_id',
            ]);
        });
    }
};
