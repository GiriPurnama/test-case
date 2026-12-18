@extends('layouts.app')

@section('title', 'Pengaturan Integrasi')
@section('subtitle', 'API, webhook, dan kunci layanan eksternal')

@section('content')
    <div class="page-head">
        <div>
            <h2>Pengaturan Integrasi</h2>
            <p>Nilai di halaman ini menimpa nilai <span class="mono">.env</span>. Kolom rahasia yang dikosongkan tidak diubah.</p>
        </div>
    </div>

    @if ($errors->any())
        <div class="alert alert-error">
            <div>{{ $errors->first() }}</div>
        </div>
    @endif

    <div class="card">
        <div class="card-header">
            <div>
                <h2>Status Saat Ini</h2>
                <p>Diperiksa dari nilai yang sedang dipakai aplikasi.</p>
            </div>
        </div>
        <div class="card-body">
            <div class="table-wrap">
                <table class="data">
                    <thead>
                        <tr>
                            <th scope="col">Integrasi</th>
                            <th scope="col">Status</th>
                            <th scope="col">Nilai Aktif</th>
                            <th scope="col"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td class="cell-title">API token</td>
                            <td>
                                <span class="badge {{ $effective['api_token'] ? 'badge-passed' : 'badge-neutral' }}">
                                    {{ $effective['api_token'] ? 'Aktif' : 'Belum diisi' }}
                                </span>
                            </td>
                            <td class="cell-muted">{{ $effective['api_token'] ? '••••••••' : '—' }}</td>
                            <td></td>
                        </tr>
                        <tr>
                            <td class="cell-title">Webhook test case</td>
                            <td>
                                <span class="badge {{ $effective['webhook_url'] ? 'badge-passed' : 'badge-neutral' }}">
                                    {{ $effective['webhook_url'] ? 'Aktif' : 'Belum diisi' }}
                                </span>
                            </td>
                            <td class="cell-muted" style="word-break:break-all">{{ $effective['webhook_url'] ?: '—' }}</td>
                            <td>
                                @if ($effective['webhook_url'])
                                    <form method="POST" action="{{ route('settings.integrations.test') }}">
                                        @csrf
                                        <input type="hidden" name="target" value="webhook_url">
                                        <button type="submit" class="btn btn-secondary btn-sm">Tes</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                        <tr>
                            <td class="cell-title">Webhook temuan</td>
                            <td>
                                <span class="badge {{ $effective['finding_webhook_url'] ? 'badge-passed' : 'badge-neutral' }}">
                                    {{ $effective['finding_webhook_url'] ? 'Aktif' : 'Belum diisi' }}
                                </span>
                            </td>
                            <td class="cell-muted" style="word-break:break-all">{{ $effective['finding_webhook_url'] ?: '—' }}</td>
                            <td>
                                @if ($effective['finding_webhook_url'])
                                    <form method="POST" action="{{ route('settings.integrations.test') }}">
                                        @csrf
                                        <input type="hidden" name="target" value="finding_webhook_url">
                                        <button type="submit" class="btn btn-secondary btn-sm">Tes</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                        <tr>
                            <td class="cell-title">AI (generik)</td>
                            <td>
                                <span class="badge {{ $effective['ai_api_key'] ? 'badge-passed' : 'badge-neutral' }}">
                                    {{ $effective['ai_api_key'] ? 'Siap' : 'Belum diisi' }}
                                </span>
                            </td>
                            <td class="cell-muted" style="word-break:break-all">{{ $effective['ai_api_key'] ? ($effective['ai_model'] ?: '—').' · '.($effective['ai_base_url'] ?: '—') : '—' }}</td>
                            <td></td>
                        </tr>
                        <tr>
                            <td class="cell-title">Kunci MiniMax</td>
                            <td>
                                <span class="badge {{ $effective['minimax_api_key'] ? 'badge-passed' : 'badge-neutral' }}">
                                    {{ $effective['minimax_api_key'] ? 'Siap' : 'Belum diisi' }}
                                </span>
                            </td>
                            <td class="cell-muted">{{ $effective['minimax_api_key'] ? '••••••••' : '—' }}</td>
                            <td></td>
                        </tr>
                        <tr>
                            <td class="cell-title">Issue tracker</td>
                            <td>
                                <span class="badge {{ $effective['issue_tracker_url'] ? 'badge-passed' : 'badge-neutral' }}">
                                    {{ $effective['issue_tracker_url'] ? 'Aktif' : 'Belum diisi' }}
                                </span>
                            </td>
                            <td class="cell-muted" style="word-break:break-all">{{ $effective['issue_tracker_url'] ?: '—' }}</td>
                            <td></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="card mt-3">
        <div class="card-header">
            <div>
                <h2>Ubah Nilai</h2>
                <p>Isi hanya kolom yang ingin diganti. Kunci rahasia yang dikosongkan tetap memakai nilai lama.</p>
            </div>
        </div>
        <div class="card-body">
            <form method="POST" action="{{ route('settings.integrations.update') }}">
                @csrf
                @method('PUT')

                <div class="grid-2-even">
                    <div class="field">
                        <label for="webhook_url">Webhook test case</label>
                        <input id="webhook_url" type="url" name="webhook_url" class="input @error('webhook_url') is-invalid @enderror" placeholder="https://contoh.test/hooks/uat">
                        @error('webhook_url')<div class="error-text">{{ $message }}</div>@enderror
                    </div>

                    <div class="field">
                        <label for="finding_webhook_url">Webhook temuan</label>
                        <input id="finding_webhook_url" type="url" name="finding_webhook_url" class="input @error('finding_webhook_url') is-invalid @enderror" placeholder="https://contoh.test/hooks/temuan">
                        @error('finding_webhook_url')<div class="error-text">{{ $message }}</div>@enderror
                    </div>

                    <div class="field">
                        <label for="api_token">Token API</label>
                        <input id="api_token" type="password" name="api_token" class="input @error('api_token') is-invalid @enderror" placeholder="Biarkan kosong untuk tidak mengubah" autocomplete="new-password">
                        <div class="hint">Dipakai header <span class="mono">X-Api-Token</span> pada endpoint /api.</div>
                        @error('api_token')<div class="error-text">{{ $message }}</div>@enderror
                    </div>

                    <div class="field">
                        <label for="ai_api_key">Kunci API AI (generik)</label>
                        <input id="ai_api_key" type="password" name="ai_api_key" class="input @error('ai_api_key') is-invalid @enderror" placeholder="Biarkan kosong untuk tidak mengubah" autocomplete="new-password">
                        <div class="hint">Dipakai untuk generate test case dan pencarian temuan mirip. Bisa memakai OpenAI, OpenRouter, Groq, DeepSeek, Ollama, dan endpoint lain yang kompatibel.</div>
                        @error('ai_api_key')<div class="error-text">{{ $message }}</div>@enderror
                    </div>

                    <div class="field">
                        <label for="ai_base_url">URL Dasar AI</label>
                        <input id="ai_base_url" type="url" name="ai_base_url" class="input @error('ai_base_url') is-invalid @enderror" placeholder="https://api.openai.com/v1">
                        @error('ai_base_url')<div class="error-text">{{ $message }}</div>@enderror
                    </div>

                    <div class="field">
                        <label for="ai_model">Model AI</label>
                        <input id="ai_model" type="text" name="ai_model" class="input @error('ai_model') is-invalid @enderror" placeholder="gpt-4o-mini">
                        @error('ai_model')<div class="error-text">{{ $message }}</div>@enderror
                    </div>

                    <div class="field">
                        <label for="minimax_api_key">Kunci MiniMax</label>
                        <input id="minimax_api_key" type="password" name="minimax_api_key" class="input @error('minimax_api_key') is-invalid @enderror" placeholder="Biarkan kosong untuk tidak mengubah" autocomplete="new-password">
                        @error('minimax_api_key')<div class="error-text">{{ $message }}</div>@enderror
                    </div>

                    <div class="field">
                        <label for="issue_tracker_url">URL issue tracker</label>
                        <input id="issue_tracker_url" type="url" name="issue_tracker_url" class="input @error('issue_tracker_url') is-invalid @enderror" placeholder="https://contoh.test/api/issues">
                        @error('issue_tracker_url')<div class="error-text">{{ $message }}</div>@enderror
                    </div>

                    <div class="field">
                        <label for="issue_tracker_token">Token issue tracker</label>
                        <input id="issue_tracker_token" type="password" name="issue_tracker_token" class="input @error('issue_tracker_token') is-invalid @enderror" placeholder="Biarkan kosong untuk tidak mengubah" autocomplete="new-password">
                        @error('issue_tracker_token')<div class="error-text">{{ $message }}</div>@enderror
                    </div>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">Simpan Pengaturan</button>
                </div>
            </form>
        </div>
    </div>
@endsection
