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
                        <textarea id="description" name="description" rows="5" class="textarea @error('description') is-invalid @enderror" placeholder="Jelaskan kronologi, langkah reproduksi, dan hasil aktual">{{ old('description', $finding->description) }}</textarea>
                        @error('description')<div class="error-text">{{ $message }}</div>@enderror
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
@endpush
