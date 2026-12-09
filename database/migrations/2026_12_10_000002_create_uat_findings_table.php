<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('uat_findings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('test_case_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('test_project_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('severity')->default('sedang');
            $table->string('status')->default('terbuka');
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('due_date')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('status');
            $table->index('severity');
            $table->index('due_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('uat_findings');
    }
};
