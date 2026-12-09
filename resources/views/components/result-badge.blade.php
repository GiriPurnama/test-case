@props(['result'])

@php
    $classes = match ($result) {
        'Passed' => 'badge-passed',
        'Failed' => 'badge-failed',
        'Blocked' => 'badge-blocked',
        default => 'badge-notrun',
    };
@endphp

<span {{ $attributes->merge(['class' => 'badge '.$classes]) }}>{{ $result ?: 'Belum Diuji' }}</span>
