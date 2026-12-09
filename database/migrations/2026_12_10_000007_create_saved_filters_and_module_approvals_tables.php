<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('saved_filters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->json('payload');
            $table->timestamps();

            $table->unique(['user_id', 'name']);
        });

        Schema::create('module_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('test_project_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('module');
            $table->string('approver_name')->nullable();
            $table->string('approver_position')->nullable();
            $table->string('status')->default('menunggu');
            $table->text('note')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['test_project_id', 'module']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('module_approvals');
        Schema::dropIfExists('saved_filters');
    }
};
