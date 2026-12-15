<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('requirements', function (Blueprint $table) {
            $table->foreignId('parent_id')->nullable()->after('test_project_id')
                ->constrained('requirements')->nullOnDelete();
            $table->unsignedInteger('version')->default(1)->after('source');

            $table->index('parent_id');
        });

        Schema::table('uat_cycles', function (Blueprint $table) {
            $table->timestamp('closed_at')->nullable()->after('status');
            $table->text('gate_notes')->nullable()->after('closed_at');
        });
    }

    public function down(): void
    {
        Schema::table('uat_cycles', function (Blueprint $table) {
            $table->dropColumn(['closed_at', 'gate_notes']);
        });

        Schema::table('requirements', function (Blueprint $table) {
            $table->dropIndex(['parent_id']);
            $table->dropConstrainedForeignId('parent_id');
            $table->dropColumn('version');
        });
    }
};
