<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('invite_token', 64)->nullable()->unique()->after('remember_token');
            $table->timestamp('invite_expires_at')->nullable()->after('invite_token');
            $table->foreignId('invited_by')->nullable()->after('invite_expires_at')
                ->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('invited_by');
            $table->dropUnique(['invite_token']);
            $table->dropColumn(['invite_token', 'invite_expires_at']);
        });
    }
};
