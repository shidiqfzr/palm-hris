{{--
    Lencana status pelaksanaan program pelatihan. Warna tidak menjadi satu-satunya penanda karena
    setiap status memiliki ikon dan label (DESIGN.md §5.1).

    <x-admin.training-status :status="$training->status_pelaksanaan" />
--}}
@props(['status'])

@php
    [$label, $classes, $icon] = match ($status) {
        'akan_datang' => ['Akan Datang', 'bg-info-50 text-info-800 border-info-200', 'fa-calendar-plus'],
        'berlangsung' => ['Sedang Berlangsung', 'bg-warning-50 text-warning-800 border-warning-200', 'fa-person-chalkboard'],
        default => ['Selesai', 'bg-primary-100 text-primary-800 border-transparent', 'fa-circle-check'],
    };
@endphp
<span {{ $attributes->merge(['class' => "inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full border text-xs font-semibold whitespace-nowrap {$classes}"]) }}>
    <i class="fas {{ $icon }} text-[10px]" aria-hidden="true"></i>{{ $label }}
</span>
