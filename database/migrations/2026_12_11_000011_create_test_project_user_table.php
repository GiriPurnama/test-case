<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('test_project_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('test_project_id')->constrained('test_projects')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['test_project_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('test_project_user');
    }
};
