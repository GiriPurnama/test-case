@extends('layouts.app')

@section('title', $finding->exists ? 'Edit Temuan' : 'Catat Temuan')
@section('subtitle', 'Kelola temuan hasil pengujian UAT')

@section('content')
    <div class="page-head">
        <div>
            <h2>{{ $finding->exists ? 'Edit Temuan' : 'Catat Temuan' }}</h2>
            <p>Isi detail temuan, PIC, dan target penyelesaian.</p>
        </div>
        <div class="page-actions">
            <a href="{{ route('findings.index') }}" class="btn btn-secondary">Kembali</a>
        </div>
    </div>

    <form method="POST" action="{{ $finding->exists ? route('findings.update', $finding) : route('findings.store') }}" enctype="multipart/form-data">
        @csrf
        @if ($finding->exists)
            @method('PUT')
        @endif

        <div class="card">
            <div class="card-body">
                <div class="form-grid">
                    <div class="field col-12">
                        <label for="title">Judul Temuan <span class="required">*</span></label>
                        <input id="title" type="text" name="title" value="{{ old('title', $finding->title) }}" class="input @error('title') is-invalid @enderror" required maxlength="200" placeholder="Contoh: Halaman login gagal saat password salah">
                        @error('title')<div class="error-text">{{ $message }}</div>@enderror
                    </div>

                    <div class="field col-12">
                        <label for="description">Deskripsi</label>
                        <textarea id="description" name="description" rows="4" class="textarea @error('description') is-invalid @enderror" placeholder="Ringkasan masalah yang dilaporkan">{{ old('description', $finding->description) }}</textarea>
                        @error('description')<div class="error-text">{{ $message }}</div>@enderror
                    </div>

                    <div class="field col-12">
                        <button type="button" id="aiSimilarBtn" class="btn btn-secondary btn-sm">Cari Temuan Mirip</button>
                        <span class="small muted" id="aiSimilarStatus" role="status" aria-live="polite" style="margin-left:8px"></span>
                        <div id="aiSimilarResults" class="mt-2"></div>
                    </div>

                    <div class="field col-6">
                        <label for="reproduction_steps">Langkah Reproduksi</label>
                        <textarea id="reproduction_steps" name="reproduction_steps" rows="4" class="textarea @error('reproduction_steps') is-invalid @enderror" placeholder="1. Buka halaman&#10;2. Klik&#10;3. Hasil">{{ old('reproduction_steps', $finding->reproduction_steps) }}</textarea>
                        @error('reproduction_steps')<div class="error-text">{{ $message }}</div>@enderror
                    </div>

                    <div class="field col-6">
                        <label for="expected_result">Hasil Diharapkan</label>
                        <textarea id="expected_result" name="expected_result" rows="4" class="textarea @error('expected_result') is-invalid @enderror" placeholder="Perilaku yang seharusnya terjadi">{{ old('expected_result', $finding->expected_result) }}</textarea>
                        @error('expected_result')<div class="error-text">{{ $message }}</div>@enderror
                    </div>

                    <div class="field col-6">
                        <label for="actual_result">Hasil Aktual</label>
                        <textarea id="actual_result" name="actual_result" rows="4" class="textarea @error('actual_result') is-invalid @enderror" placeholder="Perilaku yang terjadi sebenarnya">{{ old('actual_result', $finding->actual_result) }}</textarea>
                        @error('actual_result')<div class="error-text">{{ $message }}</div>@enderror
                    </div>

                    <div class="field col-3">
                        <label for="build_version">Build Version</label>
                        <input id="build_version" type="text" name="build_version" value="{{ old('build_version', $finding->build_version) }}" class="input @error('build_version') is-invalid @enderror" placeholder="v1.16.1">
                        @error('build_version')<div class="error-text">{{ $message }}</div>@enderror
                    </div>

                    <div class="field col-3">
                        <label for="environment">Environment</label>
                        <input id="environment" type="text" name="environment" value="{{ old('environment', $finding->environment) }}" class="input @error('environment') is-invalid @enderror" placeholder="QA / Staging">
                        @error('environment')<div class="error-text">{{ $message }}</div>@enderror
                    </div>

                    <div class="field col-6">
                        <label for="root_cause">Root Cause</label>
                        <textarea id="root_cause" name="root_cause" rows="2" class="textarea @error('root_cause') is-invalid @enderror" placeholder="Akar penyebab setelah perbaikan">{{ old('root_cause', $finding->root_cause) }}</textarea>
                        @error('root_cause')<div class="error-text">{{ $message }}</div>@enderror
                    </div>

                    <div class="field col-6">
                        <label for="resolution_code">Kode Penyelesaian</label>
                        <select id="resolution_code" name="resolution_code" class="select @error('resolution_code') is-invalid @enderror">
                            <option value="">Belum ditentukan</option>
                            @foreach (\App\Models\UatFinding::RESOLUTION_CODES as $value => $label)
                                <option value="{{ $value }}" @selected(old('resolution_code', $finding->resolution_code) === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('resolution_code')<div class="error-text">{{ $message }}</div>@enderror
                    </div>


                    <div class="field col-6">
                        <label for="test_case_id">Test Case</label>
                        <select id="test_case_id" name="test_case_id" class="select @error('test_case_id') is-invalid @enderror">
                            <option value="">Tidak terkait</option>
                            @foreach ($testCases as $testCase)
                                <option value="{{ $testCase->id }}" @selected((int) old('test_case_id', $testCaseId) === $testCase->id)>
                                    {{ $testCase->no ? 'No '.$testCase->no.' · ' : '' }}{{ $testCase->test_id ?: 'TC-'.$testCase->id }}
                                </option>
                            @endforeach
                        </select>
                        @error('test_case_id')<div class="error-text">{{ $message }}</div>@enderror
                    </div>

                    <div class="field col-6">
                        <label for="test_project_id">Dokumen / Proyek UAT</label>
                        <select id="test_project_id" name="test_project_id" class="select @error('test_project_id') is-invalid @enderror">
                            <option value="">Semua proyek</option>
                            @foreach ($projects as $project)
                                <option value="{{ $project->id }}" @selected((int) old('test_project_id', $finding->test_project_id) === $project->id)>{{ $project->name }}</option>
                            @endforeach
                        </select>
                        @error('test_project_id')<div class="error-text">{{ $message }}</div>@enderror
                    </div>

                    <div class="field col-4">
                        <label for="severity">Severity <span class="required">*</span></label>
                        <select id="severity" name="severity" class="select @error('severity') is-invalid @enderror" required>
                            @foreach (\App\Models\UatFinding::SEVERITIES as $value => $label)
                                <option value="{{ $value }}" @selected(old('severity', $finding->severity) === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('severity')<div class="error-text">{{ $message }}</div>@enderror
                    </div>

                    <div class="field col-4">
                        <label for="priority">Prioritas <span class="required">*</span></label>
                        <select id="priority" name="priority" class="select @error('priority') is-invalid @enderror" required>
                            @foreach (\App\Models\UatFinding::PRIORITIES as $value => $label)
                                <option value="{{ $value }}" @selected(old('priority', $finding->priority ?? 'medium') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <div class="hint">Menentukan urutan pengerjaan issue: Bloker, High, Medium, lalu Low.</div>
                        @error('priority')<div class="error-text">{{ $message }}</div>@enderror
                    </div>

                    <div class="field col-4">
                        <label for="status">Status <span class="required">*</span></label>
                        <select id="status" name="status" class="select @error('status') is-invalid @enderror" required>
                            @foreach ($allowedStatuses ?? \App\Models\UatFinding::STATUSES as $value => $label)
                                <option value="{{ $value }}" @selected(old('status', $finding->status) === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @if (! empty($allowedStatuses))
                            <div class="hint">Hanya status yang sesuai alur peran Anda yang dapat dipilih.</div>
                        @endif
                        @error('status')<div class="error-text">{{ $message }}</div>@enderror
                    </div>

                    <div class="field col-4">
                        <label for="assignee_id">PIC / Penanggung Jawab</label>
                        <select id="assignee_id" name="assignee_id" class="select @error('assignee_id') is-invalid @enderror">
                            <option value="">Belum ditentukan</option>
                            @foreach ($users as $user)
                                <option value="{{ $user->id }}" @selected((int) old('assignee_id', $finding->assignee_id) === $user->id)>
                                    {{ $user->name }}@if ($user->isDeveloper()) (Developer)@endif
                                </option>
                            @endforeach
                        </select>
                        <div class="hint">Developer yang dipilih otomatis ditambahkan sebagai anggota proyek.</div>
                        @error('assignee_id')<div class="error-text">{{ $message }}</div>@enderror
                    </div>

                    @if (! empty($fieldDefinitions))
                        @foreach ($fieldDefinitions as $field)
                            <div class="field col-4">
                                <label for="custom_{{ $field['key'] }}">{{ $field['label'] }}</label>
                                <input id="custom_{{ $field['key'] }}" type="text" name="custom_fields[{{ $field['key'] }}]" value="{{ old('custom_fields.'.$field['key'], $finding->custom_fields[$field['key']] ?? '') }}" class="input" maxlength="500">
                            </div>
                        @endforeach
                    @endif

                    <div class="field col-4">
                        <label for="due_date">Batas Timeline (Target)</label>
                        <input id="due_date" type="date" name="due_date" value="{{ old('due_date', $finding->due_date?->format('Y-m-d')) }}" class="input @error('due_date') is-invalid @enderror">
                        <div class="hint">Kosongkan untuk hitung otomatis: dari estimasi mandays (1 manday = 1 hari kerja), lalu SLA prioritas — Bloker {{ config('uat.priority_sla_days.blocker') }} hari, High {{ config('uat.priority_sla_days.high') }} hari, Medium {{ config('uat.priority_sla_days.medium') }} hari, Low {{ config('uat.priority_sla_days.low') }} hari.</div>
                        @error('due_date')<div class="error-text">{{ $message }}</div>@enderror
                    </div>

                    <div class="field col-4">
                        <label for="estimated_mandays">Estimasi Waktu Pengerjaan (Man Days)</label>
                        <input id="estimated_mandays" type="number" step="0.5" min="0" name="estimated_mandays" value="{{ old('estimated_mandays', $finding->estimated_mandays) }}" class="input @error('estimated_mandays') is-invalid @enderror" placeholder="Contoh: 2.5">
                        <div class="hint">Dipakai untuk mengurutkan issue dan perhitungan mandays pada Gantt chart.</div>
                        @error('estimated_mandays')<div class="error-text">{{ $message }}</div>@enderror
                    </div>

                    <div class="field col-4">
                        <label for="actual_mandays">Mandays Aktual</label>
                        <input id="actual_mandays" type="number" step="0.5" min="0" name="actual_mandays" value="{{ old('actual_mandays', $finding->actual_mandays) }}" class="input @error('actual_mandays') is-invalid @enderror" placeholder="Contoh: 3">
                        <div class="hint">Realisasi pengerjaan untuk membandingkan dengan rencana.</div>
                        @error('actual_mandays')<div class="error-text">{{ $message }}</div>@enderror
                    </div>

                    <div class="field col-4">
                        <label for="uat_cycle_id">Ronde UAT</label>
                        <select id="uat_cycle_id" name="uat_cycle_id" class="select @error('uat_cycle_id') is-invalid @enderror">
                            <option value="">Tanpa ronde</option>
                            @foreach ($cycles as $cycle)
                                <option value="{{ $cycle->id }}" @selected((int) old('uat_cycle_id', $finding->uat_cycle_id) === $cycle->id)>{{ $cycle->name }}</option>
                            @endforeach
                        </select>
                        @error('uat_cycle_id')<div class="error-text">{{ $message }}</div>@enderror
                    </div>

                    <div class="field col-4">
                        <label for="requirement_id">Requirement</label>
                        <select id="requirement_id" name="requirement_id" class="select @error('requirement_id') is-invalid @enderror">
                            <option value="">Tanpa requirement</option>
                            @foreach ($requirements as $requirement)
                                <option value="{{ $requirement->id }}" @selected((int) old('requirement_id', $finding->requirement_id) === $requirement->id)>{{ $requirement->code }} · {{ $requirement->title }}</option>
                            @endforeach
                        </select>
                        @error('requirement_id')<div class="error-text">{{ $message }}</div>@enderror
                    </div>

                    <div class="field col-4">
                        <label for="project_phase_id">Fase Proyek</label>
                        <select id="project_phase_id" name="project_phase_id" class="select @error('project_phase_id') is-invalid @enderror">
                            <option value="">Tanpa fase</option>
                            @foreach ($phases as $phase)
                                <option value="{{ $phase->id }}" @selected((int) old('project_phase_id', $finding->project_phase_id) === $phase->id)>{{ $phase->name }}</option>
                            @endforeach
                        </select>
                        @error('project_phase_id')<div class="error-text">{{ $message }}</div>@enderror
                    </div>

                    <div class="field col-4">
                        <label for="tag_ids">Tag</label>
                        <select id="tag_ids" name="tag_ids[]" multiple size="4" class="select @error('tag_ids') is-invalid @enderror">
                            @foreach ($tags as $tag)
                                <option value="{{ $tag->id }}" @selected(in_array($tag->id, old('tag_ids', $finding->tags->pluck('id')->all())))>{{ $tag->name }}</option>
                            @endforeach
                        </select>
                        <div class="hint">Tahan Ctrl/Cmd untuk memilih beberapa tag.</div>
                        @error('tag_ids')<div class="error-text">{{ $message }}</div>@enderror
                    </div>

                    <div class="field col-4">
                        <label for="watcher_ids">Pengamat (CC)</label>
                        <select id="watcher_ids" name="watcher_ids[]" multiple size="4" class="select @error('watcher_ids') is-invalid @enderror">
                            @foreach ($users as $user)
                                <option value="{{ $user->id }}" @selected(in_array($user->id, old('watcher_ids', $finding->watchers->pluck('id')->all())))>{{ $user->name }}</option>
                            @endforeach
                        </select>
                        <div class="hint">Penerima notifikasi tambahan saat status berubah.</div>
                        @error('watcher_ids')<div class="error-text">{{ $message }}</div>@enderror
                    </div>
                </div>
            </div>

            <div class="form-actions">
                <a href="{{ route('findings.index') }}" class="btn btn-secondary">Batal</a>
                <button type="submit" class="btn btn-primary">{{ $finding->exists ? 'Simpan Perubahan' : 'Simpan Temuan' }}</button>
            </div>
        </div>

        <div class="card mt-3">
            <div class="card-header">
                <div>
                    <h2>Bukti Cepat (Screenshot / Rekam Layar)</h2>
                    <p>Ambil bukti langsung dari layar. File ikut tersimpan saat temuan disimpan.</p>
                </div>
                <div class="flex" style="gap:8px;flex-wrap:wrap">
                    <button type="button" class="btn btn-primary btn-sm" id="captureScreenshotBtn">Screenshot Layar</button>
                    <button type="button" class="btn btn-secondary btn-sm" id="captureRecordBtn">
                        <span id="captureRecordLabel">Rekam Layar</span>
                    </button>
                    <button type="button" class="btn btn-secondary btn-sm" id="capturePasteBtn">Tempel (Ctrl+V)</button>
                </div>
            </div>
            <div class="card-body">
                <p class="small muted" id="captureStatus" role="status" aria-live="polite"></p>
                <p class="hint">Nama file mengikuti judul temuan. Bukti baru terunggah setelah tombol Simpan Temuan diklik.</p>

                <input type="file" id="findingAttachments" name="attachments[]" multiple hidden accept=".png,.jpg,.jpeg,.webp,.gif,.webm,.mp4">
                <div class="capture-file-list" id="findingAttachmentList"></div>
            </div>
        </div>
    </form>

    @include('partials.screen-capture-editor')
@endsection

@push('scripts')
    <script src="{{ asset('js/screen-capture.js') }}"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            var input = document.getElementById('findingAttachments');
            var list = document.getElementById('findingAttachmentList');
            var titleInput = document.getElementById('title');
            var files = [];

            if (! window.ScreenCapture || ! input) {
                return;
            }

            function formatSize(bytes) {
                if (! bytes) {
                    return '—';
                }

                return bytes >= 1048576
                    ? (bytes / 1048576).toFixed(1).replace('.', ',') + ' MB'
                    : Math.max(1, Math.round(bytes / 1024)) + ' KB';
            }

            function render() {
                if (! list) {
                    return;
                }

                list.innerHTML = '';

                if (! files.length) {
                    list.textContent = 'Belum ada bukti cepat. Screenshot atau rekam layar akan tampil di sini.';
                    list.className = 'capture-file-list small muted';
                    return;
                }

                list.className = 'capture-file-list';

                files.forEach(function (file, index) {
                    var item = document.createElement('div');
                    item.className = 'capture-file-item';

                    var name = document.createElement('span');
                    name.className = 'cell-title';
                    name.textContent = file.name;

                    var meta = document.createElement('span');
                    meta.className = 'small muted';
                    meta.textContent = formatSize(file.size);

                    var remove = document.createElement('button');
                    remove.type = 'button';
                    remove.className = 'btn btn-secondary btn-sm';
                    remove.textContent = 'Hapus';
                    remove.addEventListener('click', function () {
                        files.splice(index, 1);
                        sync();
                    });

                    item.appendChild(name);
                    item.appendChild(meta);
                    item.appendChild(remove);
                    list.appendChild(item);
                });
            }

            function sync() {
                if (typeof DataTransfer === 'undefined') {
                    render();
                    return;
                }

                var transfer = new DataTransfer();

                files.forEach(function (file) { transfer.items.add(file); });
                input.files = transfer.files;
                render();
            }

            function slugify(text) {
                return (text || '').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 60) || 'finding';
            }

            ScreenCapture.init({
                nameBase: function () {
                    var base = slugify(titleInput ? titleInput.value : '');

                    return base === 'finding' ? 'finding-{{ $finding->exists ? $finding->id : 'baru' }}' : base;
                },
                statusId: 'captureStatus',
                screenshotButtonId: 'captureScreenshotBtn',
                recordButtonId: 'captureRecordBtn',
                recordLabelId: 'captureRecordLabel',
                pasteButtonId: 'capturePasteBtn',
                onFile: function (file) {
                    files.push(file);
                    sync();
                }
            });

            render();
        });
    </script>

    <script>
        (function () {
            var btn = document.getElementById('aiSimilarBtn');
            var status = document.getElementById('aiSimilarStatus');
            var results = document.getElementById('aiSimilarResults');
            if (!btn) return;

            btn.addEventListener('click', function () {
                var title = document.getElementById('title').value.trim();
                var description = document.getElementById('description').value.trim();
                if (!title) {
                    status.textContent = 'Isi Judul Temuan terlebih dahulu.';
                    return;
                }
                btn.disabled = true;
                status.textContent = 'Mencari temuan mirip…';
                results.innerHTML = '';
                var token = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
                fetch(@json(route('ai.similar-findings')), {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token },
                    body: JSON.stringify({
                        title: title,
                        description: description,
                        exclude_id: @json($finding->exists ? $finding->id : null)
                    })
                }).then(function (res) { return res.json().then(function (data) { return { ok: res.ok, data: data }; }); })
                .then(function (result) {
                    if (!result.ok) { throw new Error(result.data.message || 'Gagal mencari temuan mirip.'); }
                    var matches = result.data.matches || [];
                    if (!matches.length) {
                        status.textContent = 'Tidak ada temuan mirip yang ditemukan.';
                        return;
                    }
                    status.textContent = matches.length + ' temuan mirip ditemukan (' + (result.data.source === 'ai' ? 'AI' : 'kata kunci') + ').';
                    var html = '<div class="table-wrap"><table class="data"><thead><tr><th>Kemiripan</th><th>Temuan</th><th>Status</th><th>Alasan</th></tr></thead><tbody>';
                    matches.forEach(function (m) {
                        html += '<tr><td><span class="badge badge-blocked">' + m.score + '%</span></td>'
                            + '<td><a href="' + m.url + '" target="_blank" rel="noopener">' + m.title.replace(/</g, '&lt;') + '</a></td>'
                            + '<td>' + m.status_label + ' · ' + m.severity + '</td>'
                            + '<td class="small">' + (m.reason || '').replace(/</g, '&lt;') + '</td></tr>';
                    });
                    html += '</tbody></table></div>';
                    results.innerHTML = html;
                }).catch(function (error) {
                    status.textContent = error.message;
                }).finally(function () { btn.disabled = false; });
            });
        })();
    </script>
@endpush
