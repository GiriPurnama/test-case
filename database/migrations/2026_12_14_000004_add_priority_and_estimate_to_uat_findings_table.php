<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('uat_findings', function (Blueprint $table) {
            $table->string('priority', 20)->default('medium')->after('severity');
            $table->decimal('estimated_mandays', 5, 1)->nullable()->after('due_date');
            $table->timestamp('ready_at')->nullable()->after('closed_at');
        });

        Schema::table('uat_findings', function (Blueprint $table) {
            $table->index('priority');
        });
    }

    public function down(): void
    {
        Schema::table('uat_findings', function (Blueprint $table) {
            $table->dropIndex(['priority']);
            $table->dropColumn(['priority', 'estimated_mandays', 'ready_at']);
        });
    }
};
