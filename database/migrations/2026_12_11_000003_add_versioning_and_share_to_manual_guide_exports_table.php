<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('manual_guide_exports', function (Blueprint $table) {
            $table->string('version', 30)->nullable()->after('title');
            $table->string('status', 20)->default('draft')->after('version');
            $table->text('change_note')->nullable()->after('status');
            $table->string('share_token', 64)->nullable()->unique()->after('change_note');
            $table->timestamp('share_expires_at')->nullable()->after('share_token');
        });
    }

    public function down(): void
    {
        Schema::table('manual_guide_exports', function (Blueprint $table) {
            $table->dropColumn(['version', 'status', 'change_note', 'share_token', 'share_expires_at']);
        });
    }
};
