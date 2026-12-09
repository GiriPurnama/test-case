<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('test_cases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('test_project_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('no')->nullable();
            $table->string('module')->nullable();
            $table->string('feature_code')->nullable();
            $table->string('function_name')->nullable();
            $table->string('test_id')->nullable();
            $table->string('reference')->nullable();
            $table->string('type')->default('Positif');
            $table->text('script_test')->nullable();
            $table->text('procedure_test')->nullable();
            $table->text('expected_result')->nullable();
            $table->string('result')->default('Belum Diuji');
            $table->text('actual_result')->nullable();
            $table->string('tester_name')->nullable();
            $table->date('test_date')->nullable();
            $table->text('evidence')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['test_date', 'result']);
            $table->index('type');
            $table->index('module');
            $table->index('test_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('test_cases');
    }
};
