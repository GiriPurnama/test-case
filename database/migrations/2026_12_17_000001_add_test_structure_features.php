<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('test_suites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('test_project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('test_suites')->nullOnDelete();
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['test_project_id', 'sort_order']);
        });

        Schema::table('test_cases', function (Blueprint $table) {
            $table->foreignId('test_suite_id')->nullable()->after('test_project_id')
                ->constrained('test_suites')->nullOnDelete();
            $table->json('datasets')->nullable()->after('procedure_test');
        });

        Schema::table('test_case_comments', function (Blueprint $table) {
            $table->json('mentions')->nullable()->after('body');
        });
    }

    public function down(): void
    {
        Schema::table('test_case_comments', function (Blueprint $table) {
            $table->dropColumn('mentions');
        });

        Schema::table('test_cases', function (Blueprint $table) {
            $table->dropConstrainedForeignId('test_suite_id');
            $table->dropColumn('datasets');
        });

        Schema::dropIfExists('test_suites');
    }
};
