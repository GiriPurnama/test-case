<?php

namespace App\Http\Controllers;

use App\Models\UatFinding;
use App\Models\UatFindingAttachment;
use App\Models\UatFindingAudit;
use App\Support\UatFindingAuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class UatFindingAttachmentController extends Controller
{
    public function store(Request $request, UatFinding $finding): RedirectResponse
    {
        $this->authorizeFinding($request, $finding);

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

        if ($quotaMb > 0) {
            $incoming = collect($request->file('files'))->sum(fn ($file) => $file->getSize());
            $current = (int) $finding->attachments()->sum('size');

            if ($current + $incoming > $quotaMb * 1024 * 1024) {
                return back()->withErrors([
                    'files' => 'Kuota lampiran temuan ini '.$quotaMb.' MB terlampaui. Hapus lampiran lama terlebih dahulu.',
                ]);
            }
        }

        $count = 0;

        foreach ($request->file('files') as $file) {
            $path = $file->store('finding-attachments/'.$finding->id, 'local');

            $attachment = $finding->attachments()->create([
                'path' => $path,
                'original_name' => $file->getClientOriginalName(),
                'mime_type' => $file->getClientMimeType(),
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

    public function download(UatFinding $finding, UatFindingAttachment $attachment)
    {
        $this->authorizeFinding(request(), $finding);
        $this->ensureBelongs($finding, $attachment);
        abort_unless(Storage::disk('local')->exists($attachment->path), 404);

        return Storage::disk('local')->download($attachment->path, $attachment->original_name);
    }

    public function preview(UatFinding $finding, UatFindingAttachment $attachment)
    {
        $this->authorizeFinding(request(), $finding);
        $this->ensureBelongs($finding, $attachment);
        abort_unless(Storage::disk('local')->exists($attachment->path), 404);

        return response()->file(Storage::disk('local')->path($attachment->path), [
            'Content-Type' => $attachment->mime_type ?: 'application/octet-stream',
        ]);
    }

    public function destroy(Request $request, UatFinding $finding, UatFindingAttachment $attachment): RedirectResponse
    {
        $this->authorizeFinding($request, $finding);
        $this->ensureBelongs($finding, $attachment);

        Storage::disk('local')->delete($attachment->path);
        $name = $attachment->original_name;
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
