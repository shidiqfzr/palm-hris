{{--
    Section navigation within Manajemen Karyawan (DESIGN.md §8.4):
    keeps one sidebar entry ("Karyawan") while separating Daftar Karyawan from Rekap Bulanan (Bezetting).
--}}
@php
    $sections = [
        [
            'label' => 'Daftar Karyawan',
            'route' => 'admin.employees.index',
            'match' => ['admin.employees.index'],
            'icon' => 'fa-users',
        ],
        [
            'label' => 'Rekap Bulanan (Bezetting)',
            'route' => 'admin.employees.bezetting-recap.index',
            'match' => ['admin.employees.bezetting-recap.*'],
            'icon' => 'fa-calendar-check',
        ],
    ];
@endphp

<nav aria-label="Bagian Manajemen Karyawan" class="border-b border-surface-200">
    <ul class="-mb-px flex gap-4 sm:gap-8 overflow-x-auto">
        @foreach ($sections as $section)
            @php($active = request()->routeIs(...$section['match']))
            <li>
                <a wire:navigate href="{{ route($section['route']) }}" @if ($active) aria-current="page" @endif
                    class="group inline-flex items-center gap-1.5 sm:gap-2 py-3 px-0.5 sm:px-1 border-b-2 text-xs sm:text-sm transition whitespace-nowrap
                        {{ $active
                            ? 'border-primary-600 text-primary-900 font-bold'
                            : 'border-transparent text-surface-500 hover:text-surface-800 hover:border-surface-300 font-medium' }}">
                    <i class="fas {{ $section['icon'] }} text-xs {{ $active ? 'text-primary-600' : 'text-surface-400 group-hover:text-surface-600' }}" aria-hidden="true"></i>
                    <span>{{ $section['label'] }}</span>
                </a>
            </li>
        @endforeach
    </ul>
</nav>
