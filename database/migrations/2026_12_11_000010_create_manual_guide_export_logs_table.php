<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('manual_guide_export_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('manual_guide_export_id')->constrained('manual_guide_exports')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 40);
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();

            $table->index(['manual_guide_export_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('manual_guide_export_logs');
    }
};
