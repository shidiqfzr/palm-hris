@extends('layouts.user')

@section('content')
@php
    $pivot = $participant?->pivot;
    $days = $pivot?->jumlah_hari !== null ? (int) $pivot->jumlah_hari : ($training->effective_days ?? 0);
    $hours = $pivot?->jam_belajar_per_hari !== null ? (int) $pivot->jam_belajar_per_hari : (int) ($training->jam_belajar_per_hari ?? 0);
    $jpl = max(0, $days) * max(0, $hours);
@endphp

<div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <a href="{{ route('user.trainings.index') }}" class="inline-flex items-center gap-1.5 text-xs font-semibold text-primary-700 hover:text-primary-800 mb-2">
                <i class="fas fa-arrow-left" aria-hidden="true"></i>
                <span>Kembali ke Riwayat Pelatihan</span>
            </a>
            <h1 class="text-2xl font-bold text-surface-900">{{ $training->judul }}</h1>
            <p class="text-sm text-surface-600 mt-1">{{ $training->penyelenggara }}</p>
        </div>

        @if (filled($pivot?->sertifikat))
            <a href="{{ route('user.trainings.certificate', $training->id) }}" target="_blank"
                class="inline-flex items-center justify-center gap-2 min-h-[44px] px-4 py-2.5 rounded-xl bg-primary-600 hover:bg-primary-700 text-white text-xs font-semibold transition focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500">
                <i class="fas fa-download" aria-hidden="true"></i>
                <span>Unduh Sertifikat Saya</span>
            </a>
        @endif
    </div>

    <div class="bg-white border border-surface-200 rounded-2xl p-6 shadow-xs">
        <h2 class="text-base font-bold text-surface-900 mb-4">Informasi Pelaksanaan</h2>
        <dl class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-4 text-sm">
            <div>
                <dt class="text-xs font-medium text-surface-500">Tanggal Pelaksanaan</dt>
                <dd class="font-semibold text-surface-900 mt-1">
                    {{ $training->tanggal_mulai?->copy()->locale('id')->translatedFormat('d M Y') ?? '-' }}
                    @if ($training->tanggal_akhir && ! $training->tanggal_akhir->isSameDay($training->tanggal_mulai))
                        &ndash; {{ $training->tanggal_akhir->copy()->locale('id')->translatedFormat('d M Y') }}
                    @endif
                </dd>
            </div>
            <div>
                <dt class="text-xs font-medium text-surface-500">Jenis &amp; Metode</dt>
                <dd class="font-semibold text-surface-900 mt-1">{{ $training->jenis }} &bull; {{ $training->metode }}</dd>
            </div>
            <div>
                <dt class="text-xs font-medium text-surface-500">Lokasi Pelatihan</dt>
                <dd class="font-semibold text-surface-900 mt-1">{{ $training->lokasi_pelatihan ?: '-' }}</dd>
            </div>
            <div>
                <dt class="text-xs font-medium text-surface-500">Bidang Pelatihan</dt>
                <dd class="font-semibold text-surface-900 mt-1">{{ \App\Models\Position::BIDANG_LIST[$training->bidang_pelatihan] ?? $training->bidang_pelatihan }}</dd>
            </div>
            <div>
                <dt class="text-xs font-medium text-surface-500">Durasi &amp; Akumulasi JPL</dt>
                <dd class="font-semibold text-surface-900 mt-1 font-mono tabular-nums">{{ $days }} hari ({{ $jpl }} JPL)</dd>
            </div>
            <div>
                <dt class="text-xs font-medium text-surface-500">Nomor Surat Tugas</dt>
                <dd class="font-semibold text-surface-900 mt-1 font-mono">{{ $training->nomor_surat ?: '-' }}</dd>
            </div>
            @if (filled($pivot?->nomor_sertifikat))
                <div>
                    <dt class="text-xs font-medium text-surface-500">Nomor Sertifikat Anda</dt>
                    <dd class="font-semibold text-surface-900 mt-1 font-mono">{{ $pivot->nomor_sertifikat }}</dd>
                </div>
            @endif
            @if (filled($training->keterangan))
                <div class="sm:col-span-2">
                    <dt class="text-xs font-medium text-surface-500">Keterangan</dt>
                    <dd class="text-surface-800 mt-1 whitespace-pre-line">{{ $training->keterangan }}</dd>
                </div>
            @endif
        </dl>
    </div>
</div>
@endsection
