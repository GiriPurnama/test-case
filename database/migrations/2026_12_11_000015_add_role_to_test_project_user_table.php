<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('test_project_user', function (Blueprint $table) {
            $table->string('role', 20)->default('tester')->after('user_id');
        });
    }

    public function down(): void
    {
        Schema::table('test_project_user', function (Blueprint $table) {
            $table->dropColumn('role');
        });
    }
};
