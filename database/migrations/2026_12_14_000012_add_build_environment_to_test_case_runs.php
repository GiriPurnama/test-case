<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('test_case_runs', function (Blueprint $table) {
            $table->string('build_version')->nullable()->after('tester_id');
            $table->string('environment')->nullable()->after('build_version');
            $table->index(['environment', 'build_version']);
        });
    }

    public function down(): void
    {
        Schema::table('test_case_runs', function (Blueprint $table) {
            $table->dropIndex(['environment', 'build_version']);
            $table->dropColumn(['build_version', 'environment']);
        });
    }
};
