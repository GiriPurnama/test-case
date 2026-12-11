<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('manual_guide_exports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->string('format', 10);
            $table->string('narration', 20)->default('standard');
            $table->unsignedInteger('case_count')->default(0);
            $table->unsignedInteger('step_count')->default(0);
            $table->string('file_path');
            $table->string('file_name');
            $table->json('filters')->nullable();
            $table->timestamps();

            $table->index('format');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('manual_guide_exports');
    }
};
