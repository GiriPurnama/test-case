<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('test_cases', function (Blueprint $table) {
            $table->string('build_version')->nullable()->after('reference');
            $table->string('environment')->nullable()->after('build_version');
            $table->unsignedInteger('version')->default(1)->after('environment');

            $table->index('build_version');
            $table->index('environment');
        });

        Schema::create('test_case_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('test_case_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            $table->timestamps();

            $table->index(['test_case_id', 'created_at']);
        });

        Schema::create('test_case_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('test_case_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->json('snapshot');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['test_case_id', 'version']);
        });

        Schema::create('step_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('test_project_id')->nullable()->constrained()->nullOnDelete();
            $table->string('module')->nullable();
            $table->text('action');
            $table->text('expected_result')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('module');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('step_templates');
        Schema::dropIfExists('test_case_versions');
        Schema::dropIfExists('test_case_comments');

        Schema::table('test_cases', function (Blueprint $table) {
            $table->dropIndex(['build_version']);
            $table->dropIndex(['environment']);
            $table->dropColumn(['build_version', 'environment', 'version']);
        });
    }
};
