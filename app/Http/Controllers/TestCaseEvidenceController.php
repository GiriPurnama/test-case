<?php

namespace App\Http\Controllers;

use App\Models\TestCase;
use App\Models\TestCaseAudit;
use App\Models\TestCaseEvidence;
use App\Support\FileAccessLogger;
use App\Support\StorageQuota;
use App\Support\TestCaseAuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use ZipArchive;

class TestCaseEvidenceController extends Controller
{
    public function store(Request $request, TestCase $testCase): RedirectResponse
    {
        $this->authorize('update', $testCase);

        $data = $request->validate([
            'files' => ['required', 'array', 'min:1', 'max:10'],
            'files.*' => [
                'file',
                'max:35840',
                'mimes:jpg,jpeg,png,webp,gif,pdf,doc,docx,xls,xlsx,webm,mp4',
                function ($attribute, $value, $fail) {
                    $isVideo = in_array(strtolower($value->getClientOriginalExtension()), ['webm', 'mp4'], true);
                    $limit = ($isVideo ? 35840 : 5120) * 1024;

                    if ($value->getSize() > $limit) {
                        $fail($isVideo
                            ? 'Ukuran file rekaman layar maksimal 35 MB.'
                            : 'Ukuran setiap file evidence maksimal 5 MB.');
                    }
                },
            ],
        ], [
            'files.required' => 'Pilih minimal satu file evidence.',
            'files.max' => 'Maksimal 10 file dalam sekali unggah.',
            'files.*.mimes' => 'File evidence harus berupa gambar, rekaman layar (WebM/MP4), PDF, Word, atau Excel.',
        ]);

        $quotaMb = (int) config('uat.evidence_quota_mb', 0);
        $incomingBytes = collect($request->file('files'))->sum(fn ($file) => $file->getSize());

        if ($quotaMb > 0) {
            $current = (int) $testCase->evidences()->sum('size');

            if ($current + $incomingBytes > $quotaMb * 1024 * 1024) {
                return back()->withErrors([
                    'files' => 'Kuota evidence test case ini '.$quotaMb.' MB terlampaui. Hapus file lama terlebih dahulu.',
                ]);
            }
        }

        if (StorageQuota::exceedsProjectQuota($testCase->project, $incomingBytes)) {
            return back()->withErrors([
                'files' => 'Kuota penyimpanan proyek ('.StorageQuota::projectQuotaMb().' MB) terlampaui. Hapus berkas lama terlebih dahulu.',
            ]);
        }

        $uploaded = [];
        $nextOrder = (int) $testCase->evidences()->max('guide_order');

        foreach ($data['files'] as $file) {
            $path = $file->store('evidence/'.$testCase->id, 'local');
            $nextOrder++;

            $testCase->evidences()->create([
                'path' => $path,
                'original_name' => $file->getClientOriginalName(),
                'mime_type' => $file->getMimeType(),
                'size' => $file->getSize(),
                'guide_order' => $nextOrder,
                'uploaded_by' => $request->user()->id,
            ]);

            $uploaded[] = $file->getClientOriginalName();
        }

        TestCaseAuditLogger::log($testCase, TestCaseAudit::ACTION_UPDATED, [
            'evidence_files' => ['old' => null, 'new' => implode(', ', $uploaded)],
        ]);

        return back()->with('status', count($uploaded).' file evidence berhasil diunggah.');
    }

    public function update(Request $request, TestCase $testCase, TestCaseEvidence $evidence)
    {
        $this->authorize('update', $testCase);

        $this->ensureBelongsTo($testCase, $evidence);

        $request->validate([
            'file' => [
                'required',
                'file',
                'max:5120',
                'mimes:jpg,jpeg,png,webp,gif',
                function ($attribute, $value, $fail) {
                    if ($value->getSize() > 5120 * 1024) {
                        $fail('Ukuran gambar evidence maksimal 5 MB.');
                    }
                },
            ],
        ], [
            'file.required' => 'File hasil edit tidak ditemukan.',
            'file.mimes' => 'Hasil edit harus berupa gambar (JPG, PNG, WEBP, atau GIF).',
        ]);

        $file = $request->file('file');
        $oldPath = $evidence->path;
        $oldName = $evidence->original_name;
        $path = $file->store('evidence/'.$testCase->id, 'local');

        $evidence->update([
            'path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getMimeType(),
            'size' => $file->getSize(),
        ]);

        Storage::disk('local')->delete($oldPath);

        TestCaseAuditLogger::log($testCase, TestCaseAudit::ACTION_UPDATED, [
            'evidence_files' => ['old' => $oldName, 'new' => $file->getClientOriginalName()],
        ]);

        if ($request->wantsJson()) {
            return response()->json(['ok' => true]);
        }

        return back()->with('status', 'File evidence berhasil diganti.');
    }

    public function destroy(TestCase $testCase, TestCaseEvidence $evidence): RedirectResponse
    {
        $this->authorize('update', $testCase);

        $this->ensureBelongsTo($testCase, $evidence);

        Storage::disk('local')->delete($evidence->path);

        $name = $evidence->original_name;
        FileAccessLogger::log($evidence, \App\Models\FileAccessLog::ACTION_DELETE, $name);
        $evidence->delete();

        TestCaseAuditLogger::log($testCase, TestCaseAudit::ACTION_UPDATED, [
            'evidence_files' => ['old' => $name, 'new' => null],
        ]);

        return back()->with('status', "File evidence {$name} berhasil dihapus.");
    }

    public function download(TestCase $testCase, TestCaseEvidence $evidence)
    {
        $this->authorize('view', $testCase);

        $this->ensureBelongsTo($testCase, $evidence);

        $disk = Storage::disk('local');

        abort_unless($disk->exists($evidence->path), 404);

        FileAccessLogger::log($evidence, \App\Models\FileAccessLog::ACTION_DOWNLOAD, $evidence->original_name);

        return $disk->download($evidence->path, $evidence->original_name);
    }

    public function preview(TestCase $testCase, TestCaseEvidence $evidence)
    {
        $this->authorize('view', $testCase);

        $this->ensureBelongsTo($testCase, $evidence);

        abort_unless($evidence->isPreviewable(), 404);

        $disk = Storage::disk('local');

        abort_unless($disk->exists($evidence->path), 404);

        FileAccessLogger::log($evidence, \App\Models\FileAccessLog::ACTION_PREVIEW, $evidence->original_name);

        $mime = match ($evidence->extension()) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
            'pdf' => 'application/pdf',
            'webm' => 'video/webm',
            'mp4' => 'video/mp4',
            default => 'application/octet-stream',
        };

        return $disk->response($evidence->path, $evidence->original_name, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'inline; filename="'.addslashes($evidence->original_name).'"',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => 'sandbox',
        ]);
    }

    public function steps(TestCase $testCase): View
    {
        $this->authorize('view', $testCase);

        $testCase->load('evidences');

        return view('test-cases.guide-steps', ['testCase' => $testCase]);
    }

    public function updateSteps(Request $request, TestCase $testCase): RedirectResponse
    {
        $this->authorize('update', $testCase);

        $data = $request->validate([
            'steps' => ['required', 'array'],
            'steps.*.caption' => ['nullable', 'string', 'max:200'],
            'steps.*.order' => ['nullable', 'integer', 'min:1', 'max:999'],
        ]);

        $owned = $testCase->evidences()->pluck('id')->all();
        $submitted = [];

        foreach ($data['steps'] as $id => $values) {
            if (! in_array((int) $id, $owned, true)) {
                continue;
            }

            $order = (int) ($values['order'] ?? 0);

            TestCaseEvidence::whereKey($id)->update([
                'guide_caption' => $values['caption'] ?? null,
                'guide_order' => $order > 0 ? $order : null,
            ]);

            if ($order > 0) {
                $submitted[] = $order;
            }
        }

        // Evidence yang tidak ada di daftar submissions tetap mengikuti urutan lama.
        $next = max($submitted ?: [0]) + 1;

        foreach ($testCase->evidences()->get() as $evidence) {
            if ($evidence->guide_order === null) {
                $evidence->update(['guide_order' => $next++]);
            }
        }

        return back()->with('status', 'Urutan dan caption langkah manual guide berhasil disimpan.');
    }

    public function downloadAll(TestCase $testCase)
    {
        $this->authorize('view', $testCase);

        $testCase->load('evidences');

        abort_if($testCase->evidences->isEmpty(), 404);

        $path = tempnam(sys_get_temp_dir(), 'evidence-').'.zip';
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            abort(500, 'Gagal membuat arsip ZIP.');
        }

        $used = [];

        foreach ($testCase->evidences as $index => $evidence) {
            $absolute = Storage::disk('local')->path($evidence->path);

            if (! is_file($absolute)) {
                continue;
            }

            $name = $evidence->original_name ?: basename($evidence->path);

            if (isset($used[$name])) {
                $name = ($index + 1).'-'.$name;
            }

            $used[$name] = true;

            FileAccessLogger::log($evidence, \App\Models\FileAccessLog::ACTION_DOWNLOAD, $name);
            $zip->addFile($absolute, $name);
        }

        $zip->close();

        $filename = 'evidence-'.(Str::slug($testCase->test_id ?: 'test-case-'.$testCase->id)).'.zip';

        return response()->download($path, $filename, [
            'Content-Type' => 'application/zip',
        ])->deleteFileAfterSend(true);
    }

    private function ensureBelongsTo(TestCase $testCase, TestCaseEvidence $evidence): void
    {
        abort_unless($evidence->test_case_id === $testCase->id, 404);
    }
}
