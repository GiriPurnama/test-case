<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('test_case_recordings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('test_case_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('token', 64)->unique();
            $table->string('start_url', 2048);
            $table->string('expected_text')->nullable();
            $table->json('steps')->nullable();
            $table->string('status')->default('recording');
            $table->text('error')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('recorded_at')->nullable();
            $table->timestamps();

            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('test_case_recordings');
    }
};
