<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_phases', function (Blueprint $table) {
            $table->foreignId('owner_id')->nullable()->after('test_project_id')
                ->constrained('users')->nullOnDelete();
            $table->foreignId('depends_on_id')->nullable()->after('owner_id')
                ->constrained('project_phases')->nullOnDelete();
            $table->date('actual_start_date')->nullable()->after('baseline_end_date');
            $table->date('actual_end_date')->nullable()->after('actual_start_date');
            $table->decimal('actual_mandays', 6, 1)->nullable()->after('actual_end_date');

            $table->index('owner_id');
            $table->index('depends_on_id');
        });

        Schema::table('uat_findings', function (Blueprint $table) {
            $table->foreignId('project_phase_id')->nullable()->after('test_project_id')
                ->constrained('project_phases')->nullOnDelete();

            $table->index('project_phase_id');
        });
    }

    public function down(): void
    {
        Schema::table('uat_findings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('project_phase_id');
        });

        Schema::table('project_phases', function (Blueprint $table) {
            $table->dropIndex(['owner_id']);
            $table->dropIndex(['depends_on_id']);
            $table->dropConstrainedForeignId('owner_id');
            $table->dropConstrainedForeignId('depends_on_id');
            $table->dropColumn(['actual_start_date', 'actual_end_date', 'actual_mandays']);
        });
    }
};
