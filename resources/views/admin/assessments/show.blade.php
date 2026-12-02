@extends('layouts.admin')

@section('content')
    @php
        $validityBadge = $assessment->validityBadge();
        $hasKategori = filled($assessment->kategori_hasil);
        $kategoriClass = \App\Models\EmployeeAssessment::kategoriBadgeClass($assessment->kategori_hasil);
    @endphp

    <div class="space-y-6 max-w-5xl mx-auto">
        <x-admin.page-header
            title="Detail Riwayat Asesmen"
            subtitle="Rincian hasil asesmen kompetensi dan status masa berlaku"
            icon="fas fa-certificate"
            :breadcrumbs="[
                ['label' => 'Core HR'],
                ['label' => 'Penilaian', 'url' => route('admin.evaluations.index', ['tab' => 'asesmen'])],
                ['label' => 'Detail Asesmen']
            ]"
            back-url="{{ route('admin.evaluations.index', ['tab' => 'asesmen']) }}"
            back-label="Kembali ke Daftar Asesmen"
        >
            @can(\App\Support\HrisPermission::PENILAIAN_MANAGE)
                <x-admin.button href="{{ route('admin.assessments.edit', $assessment->id) }}" variant="primary" icon="fas fa-pencil-alt">
                    Ubah Asesmen
                </x-admin.button>
            @endcan
        </x-admin.page-header>

        <div class="bg-white rounded-2xl border border-surface-200/80 shadow-xs overflow-hidden divide-y divide-surface-100">
            <x-admin.evaluation-employee-strip :employee="$employee" :nik="$assessment->employee_nik" />

            {{-- Strip Metrik Eksekutif --}}
            <div class="grid grid-cols-2 lg:grid-cols-4 divide-y lg:divide-y-0 lg:divide-x divide-surface-100">
                <div class="p-5 sm:p-6">
                    <span class="text-xs font-medium text-surface-500 block">Skor Asesmen</span>
                    <p class="text-2xl font-bold font-mono tabular-nums text-surface-900 mt-1">
                        {{ is_null($assessment->skor) ? '–' : number_format($assessment->skor, 2, ',', '.') }}
                    </p>
                    <span class="text-[11px] text-surface-500 mt-1 block">Skala 0–{{ \App\Models\EmployeeAssessment::SKOR_MAX }}</span>
                </div>

                <div class="p-5 sm:p-6">
                    <span class="text-xs font-medium text-surface-500 block">Kategori Hasil</span>
                    <div class="mt-2">
                        @if ($hasKategori)
                            <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold border {{ $kategoriClass }}">
                                {{ $assessment->kategori_hasil }}
                            </span>
                        @else
                            <span class="text-base font-bold text-surface-500">–</span>
                        @endif
                    </div>
                </div>

                <div class="p-5 sm:p-6">
                    <span class="text-xs font-medium text-surface-500 block">Status Masa Berlaku</span>
                    <div class="mt-2">
                        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold border {{ $validityBadge['class'] }}">
                            {{ $validityBadge['label'] }}
                        </span>
                    </div>
                </div>

                <div class="p-5 sm:p-6">
                    <span class="text-xs font-medium text-surface-500 block">Tanggal Kedaluwarsa</span>
                    <p class="text-base sm:text-lg font-bold text-surface-900 mt-1.5">
                        {{ $assessment->expired_at?->format('d M Y') ?? '-' }}
                    </p>
                    <span class="text-[11px] text-surface-500 mt-1 block">Masa berlaku {{ \App\Models\EmployeeAssessment::DEFAULT_VALIDITY_YEARS }} tahun</span>
                </div>
            </div>

            {{-- Rincian Terstruktur --}}
            <div class="p-6">
                <h2 class="text-sm font-bold text-surface-900 mb-4">Rincian Asesmen</h2>
                <dl class="grid grid-cols-1 sm:grid-cols-3 gap-x-8 gap-y-5 text-sm">
                    <div>
                        <dt class="text-xs font-medium text-surface-500">Tanggal Pelaksanaan</dt>
                        <dd class="font-semibold text-surface-900 mt-1">{{ $assessment->tanggal_pelaksanaan?->format('d M Y') ?? '-' }}</dd>
                    </div>

                    <div>
                        <dt class="text-xs font-medium text-surface-500">Tanggal Kedaluwarsa</dt>
                        <dd class="font-semibold text-surface-900 mt-1">{{ $assessment->expired_at?->format('d M Y') ?? '-' }}</dd>
                    </div>

                    <div>
                        <dt class="text-xs font-medium text-surface-500">Lembaga Asesmen</dt>
                        <dd class="font-semibold text-surface-900 mt-1">{{ $assessment->lembaga_asesmen ?: '-' }}</dd>
                    </div>

                    <div>
                        <dt class="text-xs font-medium text-surface-500">Jabatan (Saat Asesmen)</dt>
                        <dd class="font-semibold text-surface-900 mt-1">
                            {{ $assessment->jabatan ?: 'Belum tercatat di Riwayat Karir' }}
                        </dd>
                    </div>

                    <div>
                        <dt class="text-xs font-medium text-surface-500">Unit Kerja (Saat Asesmen)</dt>
                        <dd class="font-semibold text-surface-900 mt-1">
                            {{ $assessment->unit_kerja ?: 'Belum tercatat di Riwayat Karir' }}
                        </dd>
                    </div>

                    <div>
                        <dt class="text-xs font-medium text-surface-500">RM Band (Saat Asesmen)</dt>
                        <dd class="mt-1">
                            @if (filled($assessment->rm_level))
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold border {{ \App\Models\Position::rmTheme($assessment->rm_level) }}">
                                    {{ $assessment->rm_level }}
                                </span>
                            @else
                                <span class="font-semibold text-surface-500">-</span>
                            @endif
                        </dd>
                    </div>

                    <div class="sm:col-span-3 pt-4 border-t border-surface-100">
                        <dt class="text-xs font-medium text-surface-500">Keterangan Kompetensi</dt>
                        <dd class="text-sm font-medium text-surface-800 mt-1">{{ $assessment->keterangan_kompetensi ?: '-' }}</dd>
                    </div>

                    <div class="sm:col-span-3 pt-4 border-t border-surface-100">
                        <dt class="text-xs font-medium text-surface-500">Catatan Tambahan</dt>
                        <dd class="text-sm mt-1 whitespace-pre-line {{ $assessment->keterangan ? 'text-surface-800' : 'text-surface-500' }}">
                            {{ $assessment->keterangan ?: 'Tidak ada catatan tambahan.' }}
                        </dd>
                    </div>
                </dl>
            </div>

            {{-- Footer Tata Kelola & Kerahasiaan --}}
            <div class="px-6 py-3.5 bg-surface-50/60 flex flex-wrap items-center justify-between gap-2 text-xs text-surface-500">
                <span class="inline-flex items-center gap-1.5">
                    <i class="fas fa-shield-halved text-primary-600" aria-hidden="true"></i>
                    Data hasil asesmen kompetensi bersifat rahasia (tata kelola perlindungan data kepegawaian).
                </span>
                <span>
                    Diperbarui {{ ($assessment->updated_at ?? $assessment->created_at)?->format('d M Y, H:i') ?? '-' }}
                </span>
            </div>
        </div>
    </div>
@endsection
