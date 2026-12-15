<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('test_case_recordings', function (Blueprint $table) {
            $table->string('expected_url')->nullable()->after('expected_text');
            $table->string('expected_selector', 1000)->nullable()->after('expected_url');
            $table->string('expected_value_selector', 1000)->nullable()->after('expected_selector');
            $table->string('expected_value')->nullable()->after('expected_value_selector');
        });
    }

    public function down(): void
    {
        Schema::table('test_case_recordings', function (Blueprint $table) {
            $table->dropColumn(['expected_url', 'expected_selector', 'expected_value_selector', 'expected_value']);
        });
    }
};
