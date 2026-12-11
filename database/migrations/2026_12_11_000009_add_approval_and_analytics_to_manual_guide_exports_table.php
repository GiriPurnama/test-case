<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('manual_guide_exports', function (Blueprint $table) {
            $table->string('approved_name')->nullable()->after('change_note');
            $table->foreignId('approved_by')->nullable()->after('approved_name')->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable()->after('approved_by');
            $table->unsignedInteger('share_views')->default(0)->after('share_expires_at');
            $table->timestamp('share_expiry_notified_at')->nullable()->after('share_views');
        });
    }

    public function down(): void
    {
        Schema::table('manual_guide_exports', function (Blueprint $table) {
            $table->dropConstrainedForeignId('approved_by');
            $table->dropColumn(['approved_name', 'approved_at', 'share_views', 'share_expiry_notified_at']);
        });
    }
};
