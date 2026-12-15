<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('test_case_automation_batches', function (Blueprint $table) {
            $table->id();
            $table->string('token', 64)->unique();
            $table->string('status')->default('running');
            $table->unsignedInteger('total')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('status');
        });

        Schema::table('test_case_automation_runs', function (Blueprint $table) {
            $table->foreignId('batch_id')->nullable()->after('test_case_id')->constrained('test_case_automation_batches')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('test_case_automation_runs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('batch_id');
        });

        Schema::dropIfExists('test_case_automation_batches');
    }
};
