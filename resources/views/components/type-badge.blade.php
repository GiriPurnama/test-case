@props(['type'])

<span {{ $attributes->merge(['class' => 'badge badge-type '.($type === 'Negatif' ? 'negatif' : '')]) }}>{{ $type ?: '-' }}</span>
