<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('test_case_automation_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('test_case_id')->constrained()->cascadeOnDelete();
            $table->string('status')->default('running');
            $table->text('message')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->json('log')->nullable();
            $table->unsignedInteger('steps_total')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['test_case_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('test_case_automation_runs');
    }
};
