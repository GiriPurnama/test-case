<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->json('notification_preferences')->nullable()->after('two_factor_confirmed_at');
        });

        Schema::table('test_projects', function (Blueprint $table) {
            $table->json('finding_fields')->nullable()->after('tracker_severity_map');
        });

        Schema::table('uat_findings', function (Blueprint $table) {
            $table->json('custom_fields')->nullable()->after('description');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('notification_preferences');
        });

        Schema::table('test_projects', function (Blueprint $table) {
            $table->dropColumn('finding_fields');
        });

        Schema::table('uat_findings', function (Blueprint $table) {
            $table->dropColumn('custom_fields');
        });
    }
};
