<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('test_case_duplicate_ignores')) {
            Schema::create('test_case_duplicate_ignores', function (Blueprint $table) {
                $table->id();
                $table->foreignId('test_case_a_id')->constrained('test_cases')->cascadeOnDelete();
                $table->foreignId('test_case_b_id')->constrained('test_cases')->cascadeOnDelete();
                $table->foreignId('ignored_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->unique(['test_case_a_id', 'test_case_b_id'], 'tc_duplicate_ignore_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('test_case_duplicate_ignores');
    }
};
