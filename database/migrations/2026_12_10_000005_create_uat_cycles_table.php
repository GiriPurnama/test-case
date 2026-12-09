<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('uat_cycles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('description')->nullable();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->string('status')->default('aktif');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('status');
        });

        Schema::create('cycle_test_case', function (Blueprint $table) {
            $table->id();
            $table->foreignId('uat_cycle_id')->constrained()->cascadeOnDelete();
            $table->foreignId('test_case_id')->constrained()->cascadeOnDelete();

            $table->unique(['uat_cycle_id', 'test_case_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cycle_test_case');
        Schema::dropIfExists('uat_cycles');
    }
};
