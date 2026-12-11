<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('test_projects', function (Blueprint $table) {
            $table->string('guide_title')->nullable()->after('logo_path');
            $table->string('guide_subtitle')->nullable()->after('guide_title');
            $table->json('guide_options')->nullable()->after('guide_subtitle');
        });
    }

    public function down(): void
    {
        Schema::table('test_projects', function (Blueprint $table) {
            $table->dropColumn(['guide_title', 'guide_subtitle', 'guide_options']);
        });
    }
};
