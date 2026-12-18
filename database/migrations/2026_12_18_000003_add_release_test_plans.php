<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('release_test_plans')) {
            Schema::create('release_test_plans', function (Blueprint $table) {
                $table->id();
                $table->foreignId('release_id')->unique()->constrained('releases')->cascadeOnDelete();
                $table->string('status', 20)->default('draft');
                $table->text('notes')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('activated_at')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('release_test_plan_items')) {
            Schema::create('release_test_plan_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('release_test_plan_id')->constrained('release_test_plans')->cascadeOnDelete();
                $table->foreignId('test_case_id')->constrained('test_cases')->cascadeOnDelete();
                $table->timestamps();
                $table->unique(['release_test_plan_id', 'test_case_id'], 'release_plan_case_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('release_test_plan_items');
        Schema::dropIfExists('release_test_plans');
    }
};
