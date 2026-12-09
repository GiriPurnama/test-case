<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('test_case_evidence', function (Blueprint $table) {
            $table->unsignedInteger('guide_order')->default(0)->after('size');
            $table->string('guide_caption')->nullable()->after('guide_order');
        });

        // Beri urutan awal per test case sesuai urutan unggah.
        DB::table('test_case_evidence')
            ->orderBy('test_case_id')
            ->orderBy('id')
            ->get()
            ->groupBy('test_case_id')
            ->each(function ($rows) {
                $order = 1;

                foreach ($rows as $row) {
                    DB::table('test_case_evidence')->where('id', $row->id)->update(['guide_order' => $order++]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('test_case_evidence', function (Blueprint $table) {
            $table->dropColumn(['guide_order', 'guide_caption']);
        });
    }
};
