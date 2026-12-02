@extends('layouts.admin')

@section('content')
    @php
        $sistemLabel = $evaluation->sistem_kinerja === 'APMS' ? 'APMS' : 'SMK-BK';
        $hasKategori = filled($evaluation->kategori_9box);
        $boxClass = \App\Models\Evaluation::boxBadgeClass($evaluation->kategori_9box);
        $boxMeaning = \App\Models\Evaluation::boxMeaning($evaluation->kategori_9box);
        $isGoodBox = $hasKategori && \Illuminate\Support\Str::contains((string) $evaluation->kategori_9box, \App\Services\Mutasi\MutasiPolicy::GOOD_EVALUATION_BOXES);
    @endphp

    <div class="space-y-6 max-w-5xl mx-auto">
        <x-admin.page-header
            title="Detail Evaluasi Tahunan"
            subtitle="Rincian capaian kinerja, potensi CLI, dan pemetaan 9-Box karyawan"
            icon="fas fa-chart-line"
            :breadcrumbs="[
                ['label' => 'Core HR'],
                ['label' => 'Penilaian', 'url' => route('admin.evaluations.index')],
                ['label' => 'Detail Evaluasi']
            ]"
            back-url="{{ route('admin.evaluations.index') }}"
            back-label="Kembali ke Daftar Penilaian"
        >
            @can(\App\Support\HrisPermission::PENILAIAN_MANAGE)
                <x-admin.button href="{{ route('admin.evaluations.edit', $evaluation->id) }}" variant="primary" icon="fas fa-pencil-alt">
                    Ubah Evaluasi
                </x-admin.button>
            @endcan
        </x-admin.page-header>

        <div class="bg-white rounded-2xl border border-surface-200/80 shadow-xs overflow-hidden divide-y divide-surface-100">
            <x-admin.evaluation-employee-strip :employee="$employee" :nik="$evaluation->employee_nik" />

            {{-- Strip Metrik Eksekutif --}}
            <div class="grid grid-cols-2 lg:grid-cols-4 divide-y lg:divide-y-0 lg:divide-x divide-surface-100">
                <div class="p-5 sm:p-6">
                    <span class="text-xs font-medium text-surface-500 block">Skor Kinerja</span>
                    <p class="text-2xl font-bold font-mono tabular-nums text-surface-900 mt-1">
                        {{ is_null($evaluation->skor_smkbk_9box) ? '–' : number_format($evaluation->skor_smkbk_9box, 2, ',', '.') }}
                    </p>
                    <span class="text-[11px] text-surface-500 mt-1 block">Skala 0–{{ \App\Models\Evaluation::SKOR_KINERJA_MAX }}</span>
                </div>

                <div class="p-5 sm:p-6">
                    <span class="text-xs font-medium text-surface-500 block">Performance Rating</span>
                    <p class="text-base sm:text-lg font-bold text-surface-900 mt-1.5">
                        {{ $evaluation->performance_rating ?? '–' }}
                    </p>
                    <span class="text-[11px] text-surface-500 mt-1 block">Sistem {{ $sistemLabel }}</span>
                </div>

                <div class="p-5 sm:p-6">
                    <span class="text-xs font-medium text-surface-500 block">Skor CLI (Potensi)</span>
                    <p class="text-2xl font-bold font-mono tabular-nums text-surface-900 mt-1">
                        {{ is_null($evaluation->skor_cli_9box) ? '–' : number_format($evaluation->skor_cli_9box, 2, ',', '.') }}
                    </p>
                    <span class="text-[11px] text-surface-500 mt-1 block">Skala 0–{{ \App\Models\Evaluation::SKOR_CLI_MAX }}</span>
                </div>

                <div class="p-5 sm:p-6">
                    <span class="text-xs font-medium text-surface-500 block">Kategori 9-Box</span>
                    <div class="mt-2">
                        @if ($hasKategori)
                            <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold border {{ $boxClass }}">
                                {{ $evaluation->kategori_9box }}
                            </span>
                        @else
                            <span class="text-base font-bold text-surface-500">–</span>
                        @endif
                    </div>
                    @if ($boxMeaning)
                        <span class="text-[11px] text-surface-500 mt-1.5 block">{{ $boxMeaning }}</span>
                    @endif
                </div>
            </div>

            {{-- Rincian Terstruktur --}}
            <div class="p-6">
                <h2 class="text-sm font-bold text-surface-900 mb-4">Rincian Evaluasi</h2>
                <dl class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-x-8 gap-y-5 text-sm">
                    <div>
                        <dt class="text-xs font-medium text-surface-500">Tahun Evaluasi</dt>
                        <dd class="font-semibold text-surface-900 mt-1 tabular-nums">{{ $evaluation->tahun }}</dd>
                    </div>

                    <div>
                        <dt class="text-xs font-medium text-surface-500">Sistem Kinerja</dt>
                        <dd class="font-semibold text-surface-900 mt-1">{{ $sistemLabel }}</dd>
                    </div>

                    <div>
                        <dt class="text-xs font-medium text-surface-500">Bidang Tugas</dt>
                        <dd class="font-semibold text-surface-900 mt-1">{{ $evaluation->bidang_tugas ?: '-' }}</dd>
                        <dd class="text-[11px] text-surface-500 mt-0.5">Snapshot Riwayat Karir periode evaluasi</dd>
                    </div>

                    <div>
                        <dt class="text-xs font-medium text-surface-500">Jabatan (Periode {{ $evaluation->tahun }})</dt>
                        <dd class="font-semibold text-surface-900 mt-1">
                            {{ $evaluation->jabatan ?: 'Belum tercatat di Riwayat Karir' }}
                        </dd>
                    </div>

                    <div>
                        <dt class="text-xs font-medium text-surface-500">Unit Kerja (Periode {{ $evaluation->tahun }})</dt>
                        <dd class="font-semibold text-surface-900 mt-1">
                            {{ $evaluation->unit_kerja ?: 'Belum tercatat di Riwayat Karir' }}
                        </dd>
                    </div>

                    <div>
                        <dt class="text-xs font-medium text-surface-500">RM Band (Periode {{ $evaluation->tahun }})</dt>
                        <dd class="mt-1">
                            @if (filled($evaluation->rm_level))
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold border {{ \App\Models\Position::rmTheme($evaluation->rm_level) }}">
                                    {{ $evaluation->rm_level }}
                                </span>
                            @else
                                <span class="font-semibold text-surface-500">-</span>
                            @endif
                        </dd>
                    </div>

                    <div>
                        <dt class="text-xs font-medium text-surface-500">Kesiapan Promosi / Mutasi</dt>
                        <dd class="mt-1">
                            @if (! $hasKategori)
                                <span class="inline-flex items-center gap-1.5 text-xs font-medium text-surface-500">
                                    <i class="fas fa-minus-circle" aria-hidden="true"></i>
                                    Belum dikategorikan
                                </span>
                            @elseif ($isGoodBox)
                                <span class="inline-flex items-center gap-1.5 text-xs font-semibold text-primary-700">
                                    <i class="fas fa-circle-check" aria-hidden="true"></i>
                                    Memenuhi standar talenta
                                </span>
                            @else
                                <span class="inline-flex items-center gap-1.5 text-xs font-semibold text-warning-700">
                                    <i class="fas fa-triangle-exclamation" aria-hidden="true"></i>
                                    Perlu pembinaan / pertimbangan
                                </span>
                            @endif
                        </dd>
                    </div>

                    <div class="sm:col-span-2 lg:col-span-4 pt-4 border-t border-surface-100">
                        <dt class="text-xs font-medium text-surface-500">Catatan Penilaian</dt>
                        <dd class="text-sm mt-1 whitespace-pre-line {{ $evaluation->keterangan ? 'text-surface-800' : 'text-surface-500' }}">
                            {{ $evaluation->keterangan ?: 'Tidak ada catatan tambahan.' }}
                        </dd>
                    </div>
                </dl>
            </div>

            {{-- Footer Tata Kelola & Kerahasiaan --}}
            <div class="px-6 py-3.5 bg-surface-50/60 flex flex-wrap items-center justify-between gap-2 text-xs text-surface-500">
                <span class="inline-flex items-center gap-1.5">
                    <i class="fas fa-shield-halved text-primary-600" aria-hidden="true"></i>
                    Data evaluasi &amp; matriks talenta bersifat rahasia (tata kelola perlindungan data kepegawaian).
                </span>
                <span>
                    Diperbarui {{ ($evaluation->updated_at ?? $evaluation->created_at)?->format('d M Y, H:i') ?? '-' }}
                </span>
            </div>
        </div>
    </div>
@endsection
