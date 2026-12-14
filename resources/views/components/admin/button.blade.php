{{--
    Tombol standar aplikasi (DESIGN.md §6.1). Render <a> bila diberi href, selain itu <button>.

    <x-admin.button variant="primary" type="submit" icon="fas fa-check">Simpan</x-admin.button>
    <x-admin.button href="{{ route('admin.employees.index') }}" variant="secondary" icon="fas fa-arrow-left">Kembali</x-admin.button>

    Perlindungan klik ganda (wajib untuk aksi yang mengubah data):
    - Aksi Livewire : target="save" -> tombol disabled + spinner selama action `save` berjalan.
                      <x-admin.button wire:click="save" target="save">Simpan</x-admin.button>
    - Form biasa    : once -> tombol disabled setelah form benar-benar dikirim (lolos validasi browser).
                      <x-admin.button type="submit" once>Simpan</x-admin.button>
    Varian danger wajib didahului modal konfirmasi.
--}}
@props([
    'variant' => 'primary', // primary, secondary, soft, soft-warning, soft-danger, ghost, danger
    'size' => 'md', // sm, md, lg
    'type' => 'button', // button, submit, reset
    'icon' => null,
    'target' => null, // nama action Livewire yang dipantau (wire:target)
    'once' => false, // nonaktifkan setelah submit form biasa
])

@php
    $baseClasses = 'inline-flex items-center justify-center font-semibold transition focus:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 disabled:cursor-not-allowed';

    $sizeClasses = [
        'sm' => 'gap-1.5 px-3 py-1.5 text-xs rounded-lg',
        'md' => 'gap-2 px-5 py-2.5 text-sm rounded-xl',
        'lg' => 'gap-2 px-6 py-3 text-base rounded-xl',
    ][$size] ?? 'gap-2 px-5 py-2.5 text-sm rounded-xl';

    $variantClasses = [
        // Primary nonaktif memakai abu netral (bukan hijau pudar) agar label tetap terbaca dan jelas tidak bisa diklik
        'primary' => 'bg-primary-600 hover:bg-primary-700 active:bg-primary-800 text-white shadow-xs focus-visible:ring-primary-500 border border-transparent disabled:bg-surface-200 disabled:hover:bg-surface-200 disabled:text-surface-600 disabled:shadow-none',
        'secondary' => 'bg-white hover:bg-surface-50 active:bg-surface-100 text-surface-700 border border-surface-300 shadow-xs focus-visible:ring-primary-500 disabled:opacity-60',
        // Aksi sekunder-positif di dalam kartu/panel (mis. "Tambah Penugasan", "Reset Pencarian"): tint primary tanpa border
        'soft' => 'bg-primary-50 hover:bg-primary-100 active:bg-primary-200 text-primary-700 border border-transparent focus-visible:ring-primary-500 disabled:opacity-60',
        'ghost' => 'hover:bg-surface-100 active:bg-surface-200 text-surface-600 border border-transparent focus-visible:ring-primary-500 disabled:opacity-60',
        'danger' => 'bg-danger hover:bg-danger-700 active:bg-danger-800 text-white shadow-xs focus-visible:ring-danger border border-transparent disabled:opacity-60',
        // Aksi tindak lanjut serasi di dalam callout semantik (warning/danger) dengan kontras AA
        'soft-warning' => 'bg-warning-100 hover:bg-warning-200 active:bg-warning-200 text-warning-800 border border-warning-200 focus-visible:ring-warning-700 disabled:opacity-60',
        'soft-danger' => 'bg-danger-100 hover:bg-danger-200 active:bg-danger-200 text-danger-800 border border-danger-200 focus-visible:ring-danger disabled:opacity-60',
    ][$variant] ?? 'bg-primary-600 hover:bg-primary-700 text-white';

    $iconSize = $size === 'sm' ? 'text-[11px] leading-none shrink-0 translate-y-px' : 'text-xs leading-none shrink-0 translate-y-px';
@endphp

@if(isset($attributes['href']))
<a
    {{ $attributes->merge(['class' => "$baseClasses $sizeClasses $variantClasses"]) }}
>
    @if($icon)
        <i class="{{ $icon }} {{ $iconSize }}" aria-hidden="true"></i>
    @endif
    <span>{{ $slot }}</span>
</a>
@else
<button
    type="{{ $type }}"
    @if($target) wire:loading.attr="disabled" wire:target="{{ $target }}" @endif
    @if($once) x-data x-init="$el.form?.addEventListener('submit', () => setTimeout(() => $el.disabled = true, 0))" @endif
    {{ $attributes->merge(['class' => "$baseClasses $sizeClasses $variantClasses"]) }}
>
    @if($icon)
        <i class="{{ $icon }} {{ $iconSize }}" aria-hidden="true" @if($target) wire:loading.remove wire:target="{{ $target }}" @endif></i>
    @endif
    @if($target)
        <i class="fas fa-spinner fa-spin {{ $iconSize }}" aria-hidden="true" wire:loading wire:target="{{ $target }}"></i>
    @endif
    <span>{{ $slot }}</span>
</button>
@endif
