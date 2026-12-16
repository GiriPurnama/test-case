<?php

namespace App\Http\Controllers;

use App\Models\UatFinding;
use App\Models\UatFindingAttachment;
use App\Models\UatFindingAudit;
use App\Support\FileAccessLogger;
use App\Support\StorageQuota;
use App\Support\UatFindingAuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class UatFindingAttachmentController extends Controller
{
    public function store(Request $request, UatFinding $finding): RedirectResponse
    {
        $this->authorize('update', $finding);

        $request->validate([
            'files' => ['required', 'array', 'max:10'],
            'files.*' => [
                'file',
                'max:35840',
                'mimes:jpg,jpeg,png,webp,gif,webm,mp4,pdf,doc,docx,xls,xlsx,txt,zip,log',
                function ($attribute, $value, $fail) {
                    $isVideo = in_array(strtolower($value->getClientOriginalExtension()), ['webm', 'mp4'], true);
                    $limit = ($isVideo ? 35840 : 5120) * 1024;

                    if ($value->getSize() > $limit) {
                        $fail($isVideo
                            ? 'Ukuran file rekaman layar maksimal 35 MB.'
                            : 'Ukuran setiap file bukti maksimal 5 MB.');
                    }
                },
            ],
        ], [
            'files.required' => 'Pilih minimal satu file bukti.',
            'files.*.mimes' => 'File bukti harus berupa gambar, rekaman layar (WebM/MP4), PDF, Word, Excel, teks, ZIP, atau log.',
        ]);

        $quotaMb = (int) config('uat.attachment_quota_mb', 0);
        $incomingBytes = collect($request->file('files'))->sum(fn ($file) => $file->getSize());

        if ($quotaMb > 0) {
            $current = (int) $finding->attachments()->sum('size');

            if ($current + $incomingBytes > $quotaMb * 1024 * 1024) {
                return back()->withErrors([
                    'files' => 'Kuota lampiran temuan ini '.$quotaMb.' MB terlampaui. Hapus lampiran lama terlebih dahulu.',
                ]);
            }
        }

        if (StorageQuota::exceedsProjectQuota($finding->effectiveProject(), $incomingBytes)) {
            return back()->withErrors([
                'files' => 'Kuota penyimpanan proyek ('.StorageQuota::projectQuotaMb().' MB) terlampaui. Hapus berkas lama terlebih dahulu.',
            ]);
        }

        $count = 0;

        foreach ($request->file('files') as $file) {
            $path = $file->store('finding-attachments/'.$finding->id, 'local');

            $attachment = $finding->attachments()->create([
                'path' => $path,
                'original_name' => $file->getClientOriginalName(),
                'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
                'size' => $file->getSize(),
                'uploaded_by' => $request->user()->id,
            ]);

            UatFindingAuditLogger::log($finding, UatFindingAudit::ACTION_ATTACHMENT_ADDED, [
                'Lampiran' => ['old' => '—', 'new' => $attachment->original_name],
            ], $request->user());

            $count++;
        }

        return redirect()->route('findings.show', $finding)
            ->with('status', $count.' lampiran bukti berhasil diunggah.');
    }

    public function update(Request $request, UatFinding $finding, UatFindingAttachment $attachment): RedirectResponse|JsonResponse
    {
        $this->authorize('update', $finding);
        $this->ensureBelongs($finding, $attachment);

        $request->validate([
            'file' => [
                'required',
                'file',
                'max:5120',
                'mimes:jpg,jpeg,png,webp,gif',
                function ($attribute, $value, $fail) {
                    if ($value->getSize() > 5120 * 1024) {
                        $fail('Ukuran gambar bukti maksimal 5 MB.');
                    }
                },
            ],
        ], [
            'file.required' => 'File hasil edit tidak ditemukan.',
            'file.mimes' => 'Hasil edit harus berupa gambar (JPG, PNG, WEBP, atau GIF).',
        ]);

        $file = $request->file('file');
        $oldPath = $attachment->path;
        $oldName = $attachment->original_name;
        $path = $file->store('finding-attachments/'.$finding->id, 'local');

        $attachment->update([
            'path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
            'size' => $file->getSize(),
        ]);

        Storage::disk('local')->delete($oldPath);

        UatFindingAuditLogger::log($finding, UatFindingAudit::ACTION_ATTACHMENT_ADDED, [
            'Lampiran' => ['old' => $oldName, 'new' => $file->getClientOriginalName()],
        ], $request->user());

        if ($request->wantsJson()) {
            return response()->json(['ok' => true]);
        }

        return redirect()->route('findings.show', $finding)
            ->with('status', 'Lampiran bukti berhasil diganti.');
    }

    public function download(UatFinding $finding, UatFindingAttachment $attachment)
    {
        $this->authorize('view', $finding);
        $this->ensureBelongs($finding, $attachment);
        abort_unless(Storage::disk('local')->exists($attachment->path), 404);

        FileAccessLogger::log($attachment, \App\Models\FileAccessLog::ACTION_DOWNLOAD, $attachment->original_name);

        return Storage::disk('local')->download($attachment->path, $attachment->original_name);
    }

    public function preview(UatFinding $finding, UatFindingAttachment $attachment)
    {
        $this->authorize('view', $finding);
        $this->ensureBelongs($finding, $attachment);
        abort_unless(Storage::disk('local')->exists($attachment->path), 404);
        abort_unless($attachment->isPreviewable(), 404);

        FileAccessLogger::log($attachment, \App\Models\FileAccessLog::ACTION_PREVIEW, $attachment->original_name);

        $mime = match ($attachment->extension()) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
            'pdf' => 'application/pdf',
            'webm' => 'video/webm',
            'mp4' => 'video/mp4',
            default => 'application/octet-stream',
        };

        return response()->file(Storage::disk('local')->path($attachment->path), [
            'Content-Type' => $mime,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => 'sandbox',
        ]);
    }

    public function destroy(Request $request, UatFinding $finding, UatFindingAttachment $attachment): RedirectResponse
    {
        $this->authorize('update', $finding);
        $this->ensureBelongs($finding, $attachment);

        Storage::disk('local')->delete($attachment->path);
        $name = $attachment->original_name;
        FileAccessLogger::log($attachment, \App\Models\FileAccessLog::ACTION_DELETE, $name);
        $attachment->delete();

        UatFindingAuditLogger::log($finding, UatFindingAudit::ACTION_ATTACHMENT_REMOVED, [
            'Lampiran' => ['old' => $name, 'new' => '—'],
        ], $request->user());

        return redirect()->route('findings.show', $finding)
            ->with('status', 'Lampiran dihapus.');
    }

    private function ensureBelongs(UatFinding $finding, UatFindingAttachment $attachment): void
    {
        abort_unless((int) $attachment->uat_finding_id === (int) $finding->id, 404);
    }

    private function authorizeFinding(Request $request, UatFinding $finding): void
    {
        $project = $finding->project ?: $finding->testCase?->project;

        abort_if($project && ! $project->isVisibleTo($request->user()), 403);
    }
}
