<?php

namespace App\Http\Controllers;

use App\Models\TestCase;
use App\Models\TestCaseAudit;
use App\Models\TestCaseEvidence;
use App\Support\TestCaseAuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class TestCaseEvidenceController extends Controller
{
    public function store(Request $request, TestCase $testCase): RedirectResponse
    {
        $data = $request->validate([
            'files' => ['required', 'array', 'min:1', 'max:10'],
            'files.*' => ['file', 'mimes:jpg,jpeg,png,webp,gif,pdf,doc,docx,xls,xlsx', 'max:5120'],
        ], [
            'files.required' => 'Pilih minimal satu file evidence.',
            'files.max' => 'Maksimal 10 file dalam sekali unggah.',
            'files.*.mimes' => 'File evidence harus berupa gambar, PDF, Word, atau Excel.',
            'files.*.max' => 'Ukuran setiap file evidence maksimal 5 MB.',
        ]);

        $uploaded = [];

        foreach ($data['files'] as $file) {
            $path = $file->store('evidence/'.$testCase->id, 'local');

            $testCase->evidences()->create([
                'path' => $path,
                'original_name' => $file->getClientOriginalName(),
                'mime_type' => $file->getMimeType(),
                'size' => $file->getSize(),
                'uploaded_by' => $request->user()->id,
            ]);

            $uploaded[] = $file->getClientOriginalName();
        }

        TestCaseAuditLogger::log($testCase, TestCaseAudit::ACTION_UPDATED, [
            'evidence_files' => ['old' => null, 'new' => implode(', ', $uploaded)],
        ]);

        return back()->with('status', count($uploaded).' file evidence berhasil diunggah.');
    }

    public function destroy(TestCase $testCase, TestCaseEvidence $evidence): RedirectResponse
    {
        $this->ensureBelongsTo($testCase, $evidence);

        Storage::disk('local')->delete($evidence->path);

        $name = $evidence->original_name;
        $evidence->delete();

        TestCaseAuditLogger::log($testCase, TestCaseAudit::ACTION_UPDATED, [
            'evidence_files' => ['old' => $name, 'new' => null],
        ]);

        return back()->with('status', "File evidence {$name} berhasil dihapus.");
    }

    public function download(TestCase $testCase, TestCaseEvidence $evidence)
    {
        $this->ensureBelongsTo($testCase, $evidence);

        $disk = Storage::disk('local');

        abort_unless($disk->exists($evidence->path), 404);

        return $disk->download($evidence->path, $evidence->original_name);
    }

    public function preview(TestCase $testCase, TestCaseEvidence $evidence)
    {
        $this->ensureBelongsTo($testCase, $evidence);

        abort_unless($evidence->isPreviewable(), 404);

        $disk = Storage::disk('local');

        abort_unless($disk->exists($evidence->path), 404);

        return $disk->response($evidence->path, $evidence->original_name, [
            'Content-Type' => $evidence->mime_type ?: $disk->mimeType($evidence->path) ?: 'application/octet-stream',
            'Content-Disposition' => 'inline; filename="'.addslashes($evidence->original_name).'"',
        ]);
    }

    private function ensureBelongsTo(TestCase $testCase, TestCaseEvidence $evidence): void
    {
        abort_unless($evidence->test_case_id === $testCase->id, 404);
    }
}
