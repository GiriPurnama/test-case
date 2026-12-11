<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('test_projects', function (Blueprint $table) {
            $table->string('tracker_project_key', 100)->nullable()->after('guide_options');
            $table->string('tracker_issue_type', 100)->nullable()->after('tracker_project_key');
            $table->json('tracker_severity_map')->nullable()->after('tracker_issue_type');
        });
    }

    public function down(): void
    {
        Schema::table('test_projects', function (Blueprint $table) {
            $table->dropColumn(['tracker_project_key', 'tracker_issue_type', 'tracker_severity_map']);
        });
    }
};
