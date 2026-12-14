<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_phases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('test_project_id')->constrained('test_projects')->cascadeOnDelete();
            $table->string('name');
            $table->date('start_date');
            $table->date('end_date');
            $table->decimal('mandays', 6, 1)->default(0);
            $table->string('status', 20)->default('belum_mulai');
            $table->unsignedInteger('sort_order')->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['test_project_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_phases');
    }
};
