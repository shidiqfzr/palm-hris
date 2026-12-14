{{--
    Banner pemberitahuan / status semantik bersama di seluruh panel SDM (DESIGN.md §6.1).

    <x-admin.callout tone="warning" icon="fa-circle-info" title="Judul singkat">
        Penjelasan status atau aturan bisnis.
        <x-slot:action>
            <x-admin.button href="..." variant="secondary" size="sm">Tindak Lanjut</x-admin.button>
        </x-slot:action>
    </x-admin.callout>

    tone      : neutral (bawaan) | info | warning | danger | primary
    icon      : kelas Font Awesome (mis. fa-circle-info); bila kosong mengikuti bawaan tone
    iconClass : penimpa warna ikon opsional (mis. text-primary-600)
    title     : judul tebal opsional di atas isi; bila kosong, isi dirender langsung (mendukung paragraf inline)
    action    : slot opsional untuk tombol/tautan tindak lanjut di sisi kanan
--}}
@props([
    'tone' => 'neutral',
    'icon' => null,
    'iconClass' => null,
    'title' => null,
    'size' => 'xs',
    'role' => 'status',
])

@php
    $palette = match ($tone) {
        'info' => [
            'container' => 'border-info-200 bg-info-50 text-info-900',
            'icon' => 'text-info-700',
            'body' => 'text-info-800',
            'defaultIcon' => 'fa-circle-info',
        ],
        'warning' => [
            'container' => 'border-warning-200 bg-warning-50 text-warning-900',
            'icon' => 'text-warning-700',
            'body' => 'text-warning-800',
            'defaultIcon' => 'fa-triangle-exclamation',
        ],
        'danger' => [
            'container' => 'border-danger-200 bg-danger-50 text-danger-900',
            'icon' => 'text-danger-700',
            'body' => 'text-danger-800',
            'defaultIcon' => 'fa-circle-exclamation',
        ],
        'primary' => [
            'container' => 'border-primary-200 bg-primary-50 text-primary-900',
            'icon' => 'text-primary-700',
            'body' => 'text-primary-800',
            'defaultIcon' => 'fa-circle-check',
        ],
        default => [
            'container' => 'border-surface-200 bg-surface-50 text-surface-700',
            'icon' => 'text-surface-500',
            'body' => 'text-surface-700',
            'defaultIcon' => 'fa-circle-info',
        ],
    };

    $resolvedIcon = $icon ?: $palette['defaultIcon'];
    $resolvedIconClass = $iconClass ?: $palette['icon'];
    $textSizeClass = $size === 'sm' ? 'text-sm' : 'text-xs';
    $hasAction = isset($action) && trim((string) $action) !== '';
@endphp

<div {{ $attributes->merge(['class' => 'rounded-xl border px-4 py-3 leading-relaxed flex flex-col sm:flex-row sm:items-center justify-between gap-3 '.$textSizeClass.' '.$palette['container'], 'role' => $role]) }}>
    <div class="flex items-baseline gap-2.5">
        <i class="fas {{ $resolvedIcon }} {{ $resolvedIconClass }} shrink-0" aria-hidden="true"></i>
        <div class="space-y-0.5">
            @if (filled($title))
                <p class="font-bold">{{ $title }}</p>
            @endif
            <div class="{{ filled($title) ? $palette['body'] : '' }}">
                {{ $slot }}
            </div>
        </div>
    </div>

    @if ($hasAction)
        <div class="shrink-0">
            {{ $action }}
        </div>
    @endif
</div>
