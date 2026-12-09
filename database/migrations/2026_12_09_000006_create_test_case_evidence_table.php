<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('test_case_evidence', function (Blueprint $table) {
            $table->id();
            $table->foreignId('test_case_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->string('original_name');
            $table->string('mime_type')->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Pindahkan file evidence tunggal (kolom lama) ke tabel baru.
        DB::table('test_cases')
            ->whereNotNull('evidence_path')
            ->orderBy('id')
            ->get()
            ->each(function ($testCase) {
                DB::table('test_case_evidence')->insert([
                    'test_case_id' => $testCase->id,
                    'path' => $testCase->evidence_path,
                    'original_name' => $testCase->evidence_original_name ?: basename($testCase->evidence_path),
                    'uploaded_by' => $testCase->updated_by ?: $testCase->created_by,
                    'created_at' => $testCase->updated_at ?? now(),
                    'updated_at' => $testCase->updated_at ?? now(),
                ]);
            });

        DB::table('test_cases')->whereNotNull('evidence_path')->update([
            'evidence_path' => null,
            'evidence_original_name' => null,
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('test_case_evidence');
    }
};
