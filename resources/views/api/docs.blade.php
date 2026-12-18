@extends('layouts.guest')

@section('title', 'Dokumentasi API')

@section('content')
    <div style="width:100%">
        <h1 style="font-size:22px">Dokumentasi API — {{ $spec['info']['title'] }}</h1>
        <p class="sub">{{ $spec['info']['description'] }}</p>
        <p class="small muted">Spesifikasi OpenAPI 3: <a href="{{ $jsonUrl }}">{{ $jsonUrl }}</a></p>

        <div class="card" style="margin-top:16px">
            <div class="card-header">
                <div>
                    <h2>Autentikasi</h2>
                    <p>Header <span class="code-inline">X-Api-Token</span>. Identitas aktor ditentukan server lewat konfigurasi <span class="code-inline">UAT_API_USER_EMAIL</span>.</p>
                </div>
            </div>
            <div class="card-body">
                <div class="small muted">Base URL: <span class="code-inline">{{ $spec['servers'][0]['url'] }}</span></div>
            </div>
        </div>

        @foreach ($spec['paths'] as $path => $methods)
            <div class="card" style="margin-top:12px">
                <div class="card-header">
                    <div>
                        <h2 style="font-family:Consolas,monospace;font-size:14px">{{ $path }}</h2>
                    </div>
                </div>
                <div class="card-body">
                    @foreach ($methods as $method => $operation)
                        <div style="padding:10px 0;border-bottom:1px solid var(--border)">
                            <div class="flex" style="gap:8px;align-items:center">
                                <span class="badge badge-type">{{ strtoupper($method) }}</span>
                                <strong>{{ $operation['summary'] ?? '' }}</strong>
                                <span class="small muted">{{ implode(', ', $operation['tags'] ?? []) }}</span>
                            </div>
                            @if (! empty($operation['description']))
                                <div class="small muted" style="margin-top:4px">{{ $operation['description'] }}</div>
                            @endif
                            @if (! empty($operation['parameters']))
                                <div class="small" style="margin-top:6px">
                                    Parameter:
                                    @foreach ($operation['parameters'] as $parameter)
                                        <span class="code-inline">{{ $parameter['name'] }} ({{ $parameter['in'] }})</span>
                                    @endforeach
                                </div>
                            @endif
                            <div class="small muted" style="margin-top:6px">
                                Respons:
                                @foreach (($operation['responses'] ?? []) as $code => $response)
                                    <span class="code-inline">{{ $code }}</span> {{ $response['description'] ?? '' }}
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endforeach
    </div>
@endsection
