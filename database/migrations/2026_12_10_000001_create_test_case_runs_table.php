<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('test_case_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('test_case_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('attempt')->default(1);
            $table->string('result')->default('Belum Diuji');
            $table->date('test_date')->nullable();
            $table->string('tester_name')->nullable();
            $table->foreignId('tester_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('actual_result')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['test_case_id', 'attempt']);
            $table->index('result');
            $table->index('test_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('test_case_runs');
    }
};
