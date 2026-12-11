<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('uat_finding_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('uat_finding_id')->constrained('uat_findings')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 30);
            $table->json('changes')->nullable();
            $table->timestamps();

            $table->index(['uat_finding_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('uat_finding_audits');
    }
};
