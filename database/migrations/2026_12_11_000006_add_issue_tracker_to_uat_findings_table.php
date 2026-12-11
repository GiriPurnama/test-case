<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('uat_findings', function (Blueprint $table) {
            $table->string('issue_key', 100)->nullable()->after('closed_at');
            $table->string('issue_url')->nullable()->after('issue_key');
            $table->timestamp('issue_pushed_at')->nullable()->after('issue_url');
        });
    }

    public function down(): void
    {
        Schema::table('uat_findings', function (Blueprint $table) {
            $table->dropColumn(['issue_key', 'issue_url', 'issue_pushed_at']);
        });
    }
};
