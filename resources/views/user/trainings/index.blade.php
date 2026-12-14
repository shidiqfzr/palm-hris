@extends('layouts.user')

@section('content')
<div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">
    <div>
        <h1 class="text-2xl font-bold text-surface-900">Riwayat Pelatihan Saya</h1>
        <p class="text-sm text-surface-600 mt-1">Daftar program pembelajaran, pelatihan teknis, dan sertifikat kelulusan Anda.</p>
    </div>

    @if ($unlinkedAccount)
        <div role="status" class="rounded-2xl border border-warning-200 bg-warning-50 p-4 text-sm text-warning-800 flex items-start gap-3">
            <i class="fas fa-circle-info mt-0.5 shrink-0" aria-hidden="true"></i>
            <div>
                <p class="font-semibold">Akun belum tertaut ke NIK karyawan</p>
                <p class="text-xs mt-1">Hubungi Bagian Sumber Daya Manusia Regional V untuk menautkan akun Anda dengan data kepegawaian agar riwayat pelatihan dapat ditampilkan.</p>
            </div>
        </div>
    @else
        <div class="grid gap-4 sm:grid-cols-1 md:grid-cols-2">
            @forelse ($trainings as $training)
                @php
                    $pivot = $training->employees->first()?->pivot;
                    $hasCert = filled($pivot?->sertifikat);
                    $days = $pivot?->jumlah_hari !== null ? (int) $pivot->jumlah_hari : $training->effective_days;
                    $hours = $pivot?->jam_belajar_per_hari !== null ? (int) $pivot->jam_belajar_per_hari : $training->jam_belajar_per_hari;
                    $jpl = ($days !== null && $hours !== null) ? max(0, (int) $days) * max(0, (int) $hours) : null;
                @endphp
                <div class="bg-white border border-surface-200 rounded-2xl p-5 shadow-xs flex flex-col justify-between gap-4">
                    <div class="space-y-2.5">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-surface-100 text-surface-700 border border-surface-200">
                                {{ $training->jenis }} &bull; {{ $training->metode }}
                            </span>
                            @if ($hasCert)
                                <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-primary-100 text-primary-800">
                                    <i class="fas fa-certificate text-[10px]" aria-hidden="true"></i> Bersertifikat
                                </span>
                            @endif
                        </div>

                        <h2 class="text-base font-bold text-surface-900 leading-snug">{{ $training->judul }}</h2>

                        <dl class="text-xs text-surface-600 space-y-1">
                            <div class="flex items-center gap-2">
                                <dt class="text-surface-500">Tanggal:</dt>
                                <dd class="font-medium text-surface-800">
                                    {{ $training->tanggal_mulai?->copy()->locale('id')->translatedFormat('d M Y') ?? '-' }}
                                    @if ($training->tanggal_akhir && ! $training->tanggal_akhir->isSameDay($training->tanggal_mulai))
                                        &ndash; {{ $training->tanggal_akhir->copy()->locale('id')->translatedFormat('d M Y') }}
                                    @endif
                                </dd>
                            </div>
                            <div class="flex items-center gap-2">
                                <dt class="text-surface-500">Penyelenggara:</dt>
                                <dd class="font-medium text-surface-800">{{ $training->penyelenggara }}</dd>
                            </div>
                            @if ($jpl !== null)
                                <div class="flex items-center gap-2">
                                    <dt class="text-surface-500">Akumulasi JPL:</dt>
                                    <dd class="font-mono font-semibold text-surface-900">{{ $jpl }} jam</dd>
                                </div>
                            @endif
                        </dl>
                    </div>

                    <div class="flex items-center justify-between gap-2 pt-3 border-t border-surface-100">
                        <a href="{{ route('user.trainings.show', $training->id) }}"
                            class="inline-flex items-center justify-center min-h-[44px] px-4 py-2 rounded-xl bg-primary-600 hover:bg-primary-700 text-white text-xs font-semibold transition focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500">
                            Lihat Detail
                        </a>
                        @if ($hasCert)
                            <a href="{{ route('user.trainings.certificate', $training->id) }}" target="_blank"
                                class="inline-flex items-center justify-center gap-1.5 min-h-[44px] px-3.5 py-2 rounded-xl border border-surface-200 bg-white hover:bg-surface-50 text-surface-700 text-xs font-semibold transition focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500">
                                <i class="fas fa-download text-primary-600" aria-hidden="true"></i>
                                <span>Sertifikat</span>
                            </a>
                        @endif
                    </div>
                </div>
            @empty
                <div class="col-span-full bg-white border border-surface-200 rounded-2xl p-8 text-center text-sm text-surface-500">
                    Anda belum memiliki riwayat pelatihan yang tercatat.
                </div>
            @endforelse
        </div>

        @if ($trainings->hasPages())
            <div>
                {{ $trainings->links() }}
            </div>
        @endif
    @endif
</div>
@endsection
