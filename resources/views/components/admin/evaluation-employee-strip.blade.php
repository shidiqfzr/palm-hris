@props([
    'employee' => null,
    'nik' => '',
])

@php
    $displayName = $employee?->nama ?? 'Karyawan Tidak Ditemukan';
    $initials = collect(preg_split('/\s+/', trim((string) ($employee?->nama ?? ''))) ?: [])
        ->filter()
        ->take(2)
        ->map(fn (string $part) => mb_strtoupper(mb_substr($part, 0, 1)))
        ->implode('');
    if ($initials === '') {
        $initials = 'KY';
    }
@endphp

<div class="px-6 py-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
    <div class="flex items-start sm:items-center gap-4 min-w-0">
        <div class="w-10 h-10 rounded-lg bg-primary-50 text-primary-700 border border-primary-100 flex items-center justify-center text-sm font-bold shrink-0" aria-hidden="true">
            {{ $initials }}
        </div>
        <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2">
                @if ($employee)
                    <a href="{{ route('admin.employees.show', $employee->nik) }}"
                       class="text-base font-bold text-surface-900 hover:text-primary-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 rounded">
                        {{ $displayName }}
                    </a>
                @else
                    <span class="text-base font-bold text-surface-900">{{ $displayName }}</span>
                @endif
                <span class="text-xs font-mono text-surface-500">{{ $nik }}</span>
                @if (filled($employee?->rm_level))
                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold border {{ \App\Models\Position::rmTheme($employee->rm_level) }}">
                        {{ $employee->rm_level }}
                    </span>
                @endif
            </div>
            <p class="text-xs text-surface-500 mt-0.5 truncate">
                @if ($employee)
                    <span class="font-medium text-surface-600">Jabatan saat ini:</span> {{ $employee->jabatan ?: '-' }} &middot; {{ $employee->unit_kerja ?: '-' }}
                @else
                    Data induk karyawan tidak tersedia di direktori aktif.
                @endif
            </p>
        </div>
    </div>

    @if ($employee)
        <x-admin.button size="sm" variant="secondary" icon="fas fa-user" :href="route('admin.employees.show', $employee->nik)" class="shrink-0 self-start sm:self-center">
            Lihat Profil
        </x-admin.button>
    @endif
</div>
