@extends('layouts.admin')

@section('content')
    @php
        $canManage = auth()->user()?->can(\App\Support\HrisPermission::PELATIHAN_MANAGE) ?? false;
        $effectiveDays = $training->effective_days ?? 0;
        $individualJpl = $training->individual_jpl ?? 0;
        $totalInvestasi = $training->total_investasi;
        $biayaPelatihan = (int) ($training->biaya_pelatihan ?? 0);
        $biayaTiket = (int) ($training->biaya_tiket_peserta ?? 0);
        $investasiSubtitle = 'Pelatihan Rp '.number_format($biayaPelatihan, 0, ',', '.').' · Tiket Rp '.number_format($biayaTiket, 0, ',', '.');
    @endphp

    <div class="space-y-6">
        <x-admin.module-header
            :title="$training->judul"
            :subtitle="$training->penyelenggara"
            :breadcrumbs="[
                'Core HR',
                ['label' => 'Pelatihan', 'url' => route('admin.trainings.index')],
                'Detail Pelatihan',
            ]">
            <x-admin.button href="{{ route('admin.trainings.surat-tugas', $training->id) }}" variant="secondary" icon="fas fa-file-word">Unduh Surat Tugas</x-admin.button>
            @if ($canManage)
                <x-admin.button href="{{ route('admin.trainings.edit', $training->id) }}" variant="secondary" icon="fas fa-pencil-alt">Ubah Pelatihan</x-admin.button>
                <x-admin.button href="{{ route('admin.trainings.participants.create', $training->id) }}" variant="primary" icon="fas fa-user-plus">Tambah Peserta</x-admin.button>
            @endif
        </x-admin.module-header>

        <x-admin.flash />

        {{-- Strip Metrik Eksekutif (4 KPI terpisah dengan komponen bersama x-admin.kpi-card) --}}
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
            <x-admin.kpi-card
                title="Total Man Hours"
                :value="(int) ($training->jumlah_man_hours ?? 0)"
                :badge="$individualJpl.' JPL/org'"
                :subtitle="$effectiveDays.' hari × '.(int) $training->jam_belajar_per_hari.' jam/hari'"
                icon="fas fa-clock"
                theme="primary"
            />
            <x-admin.kpi-card
                title="Jumlah Peserta"
                :value="$participantCount"
                subtitle="Karyawan terdaftar pada program"
                icon="fas fa-users"
                theme="teal"
            />
            <x-admin.kpi-card
                title="Kelengkapan Sertifikat"
                :value="$certifiedCount.' / '.$participantCount"
                :badge="$certificateRate.'%'"
                subtitle="Berkas sertifikat terunggah"
                icon="fas fa-award"
                :theme="$certifiedCount > 0 ? 'info' : 'neutral'"
            />
            <x-admin.kpi-card
                title="Total Investasi"
                :value="'Rp '.number_format($totalInvestasi, 0, ',', '.')"
                :subtitle="$investasiSubtitle"
                icon="fas fa-coins"
                :theme="$totalInvestasi > 0 ? 'earth' : 'neutral'"
            />
        </div>

        {{-- Rincian Program & Tata Kelola --}}
        <section class="bg-white rounded-2xl border border-surface-200/80 shadow-xs overflow-hidden divide-y divide-surface-100" aria-labelledby="program-detail-title">
            <div class="px-5 sm:px-6 py-3.5 flex flex-wrap items-center justify-between gap-3 bg-surface-50/70">
                <div class="flex flex-wrap items-center gap-2">
                    <x-admin.training-status :status="$training->status_pelaksanaan" />
                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-medium bg-white text-surface-700 border border-surface-200">
                        {{ $training->jenis }}
                    </span>
                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-medium bg-white text-surface-700 border border-surface-200">
                        {{ $training->metode }}
                    </span>
                    @if (filled($training->klasifikasi_sertifikasi))
                        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-earth-100 text-earth-800 border border-earth-200">
                            {{ $training->klasifikasi_sertifikasi }}
                        </span>
                    @endif
                    @if (filled($training->pembebanan))
                        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-info-50 text-info-800 border border-info-200">
                            {{ \App\Models\Training::PEMBEBANAN_LIST[$training->pembebanan] ?? $training->pembebanan }}
                        </span>
                    @endif
                </div>
                <div class="text-xs text-surface-500">
                    Bidang: <strong class="text-surface-900">{{ $bidangLabel }}</strong>
                </div>
            </div>

            <div class="p-5 sm:p-6">
                <h2 id="program-detail-title" class="text-sm font-bold text-surface-900 mb-4">Rincian Program &amp; Tata Kelola</h2>
                <dl class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-x-8 gap-y-5 text-sm">
                    <div>
                        <dt class="text-xs font-medium text-surface-500">Jadwal Pelaksanaan</dt>
                        <dd class="font-semibold text-surface-900 mt-1 tabular-nums">
                            {{ $training->tanggal_mulai?->copy()->locale('id')->translatedFormat('d M Y') ?? '-' }}
                            @if ($training->tanggal_akhir && ! $training->tanggal_akhir->isSameDay($training->tanggal_mulai))
                                &ndash; {{ $training->tanggal_akhir->copy()->locale('id')->translatedFormat('d M Y') }}
                            @endif
                        </dd>
                        @if (filled($training->jadwal_detail))
                            <dd class="text-xs text-surface-600 mt-1 whitespace-pre-line">{{ $training->jadwal_detail }}</dd>
                        @endif
                    </div>

                    <div>
                        <dt class="text-xs font-medium text-surface-500">Lokasi Pelatihan</dt>
                        <dd class="font-semibold text-surface-900 mt-1">{{ $training->lokasi_pelatihan ?: '-' }}</dd>
                    </div>

                    <div>
                        <dt class="text-xs font-medium text-surface-500">Model Pembelajaran (70-20-10)</dt>
                        <dd class="font-semibold text-surface-900 mt-1">{{ $training->kategori_pembelajaran ?: '-' }}</dd>
                        @if (filled($training->metode_pembelajaran_label))
                            <dd class="text-xs text-surface-500 mt-0.5">{{ $training->metode_pembelajaran_label }}</dd>
                        @endif
                    </div>

                    <div>
                        <dt class="text-xs font-medium text-surface-500">Kategori Program</dt>
                        <dd class="font-semibold text-surface-900 mt-1">{{ $training->kategori_program ?: '-' }}</dd>
                    </div>

                    <div>
                        <dt class="text-xs font-medium text-surface-500">Nomor &amp; Tanggal Surat Tugas</dt>
                        <dd class="font-semibold text-surface-900 mt-1 font-mono">{{ $training->nomor_surat ?: '-' }}</dd>
                        @if ($training->tanggal_surat)
                            <dd class="text-xs text-surface-500 mt-0.5">{{ \Carbon\Carbon::parse($training->tanggal_surat)->locale('id')->translatedFormat('d M Y') }}</dd>
                        @endif
                    </div>

                    <div>
                        <dt class="text-xs font-medium text-surface-500">Pos RKAP yang Digunakan</dt>
                        <dd class="font-medium text-surface-800 mt-1 text-xs leading-relaxed">{{ $training->rkap_sumber ?: '-' }}</dd>
                    </div>

                    @if (filled($training->keterangan))
                        <div class="sm:col-span-2 lg:col-span-3 pt-4 border-t border-surface-100">
                            <dt class="text-xs font-medium text-surface-500">Keterangan</dt>
                            <dd class="text-surface-800 mt-1 whitespace-pre-line">{{ $training->keterangan }}</dd>
                        </div>
                    @endif
                </dl>
            </div>
        </section>

        {{-- Daftar peserta: tabel data bersama dengan paginasi sendiri --}}
        @livewire('admin.training-participant-table', ['trainingId' => $training->id], key('peserta-pelatihan-' . $training->id))
    </div>
@endsection
