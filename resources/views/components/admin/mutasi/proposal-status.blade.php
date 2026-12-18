{{-- Kartu status usulan mutasi tunggal & berantai (draf, persetujuan empat mata, dan linimasa keputusan). --}}
@props([
    'proposal' => null,
    'reviewMode' => 'view',
    'locked' => false,
    'notice' => '',
    'showFlash' => false,
])

@if ($showFlash && session('mutasi_success'))
    <x-admin.callout tone="primary" icon="fa-circle-check" size="sm">
        {{ session('mutasi_success') }}
    </x-admin.callout>
@endif

@if ($notice !== '')
    <x-admin.callout tone="primary" icon="fa-floppy-disk" wire:key="draft-notice">
        {{ $notice }}
    </x-admin.callout>
@endif

@if ($proposal)
    @php
        $isMine = (int) $proposal->created_by === (int) auth()->id();
        $isSingle = $proposal->isSingle();
        $fmtDateTime = fn ($dt) => $dt?->copy()->locale('id')->translatedFormat('d M Y H:i');
        $fmtDate = fn ($dt) => $dt?->copy()->locale('id')->translatedFormat('d M Y');
        $tone = match ($proposal->status) {
            \App\Models\MutasiChainProposal::STATUS_PENDING => ['bg-info-50 border-info-200', 'text-info-700', 'fa-hourglass-half'],
            \App\Models\MutasiChainProposal::STATUS_REJECTED => ['bg-warning-50 border-warning-200', 'text-warning-700', 'fa-rotate-left'],
            \App\Models\MutasiChainProposal::STATUS_EXECUTED => ['bg-primary-50 border-primary-200', 'text-primary-700', 'fa-circle-check'],
            \App\Models\MutasiChainProposal::STATUS_EXPIRED => ['bg-surface-50 border-surface-200', 'text-surface-500', 'fa-clock'],
            default => ['bg-white border-surface-200', 'text-surface-500', 'fa-file-pen'],
        };
    @endphp
    <div class="rounded-2xl border shadow-xs p-5 space-y-3 {{ $tone[0] }}" aria-labelledby="proposal-status-title">
        <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3">
            <div class="space-y-1">
                <div class="flex items-center gap-2">
                    <i class="fas {{ $tone[2] }} {{ $tone[1] }} text-xs shrink-0" aria-hidden="true"></i>
                    <h3 id="proposal-status-title" class="text-sm font-bold text-surface-900">
                        {{ $isSingle ? 'Usulan Mutasi Tunggal' : 'Usulan Mutasi Berantai' }} #{{ $proposal->id }}
                        <span class="font-medium text-surface-600">&middot; {{ $proposal->statusLabel() }}</span>
                    </h3>
                </div>
                <p class="text-xs text-surface-600">
                    Disusun oleh <strong>{{ $proposal->created_by_name ?? '—' }}</strong>
                    @if ($proposal->submitted_at)
                        &middot; diajukan {{ $fmtDateTime($proposal->submitted_at) }}
                    @endif
                    @if ($proposal->isPending() && $proposal->expires_at)
                        &middot; batas persetujuan <strong>{{ $fmtDate($proposal->expires_at) }}</strong>
                    @endif
                    @if ($proposal->decided_at)
                        &middot; diputuskan oleh <strong>{{ $proposal->decided_by_name }}</strong> {{ $fmtDateTime($proposal->decided_at) }}
                    @endif
                </p>
            </div>

            @if ($proposal->status === \App\Models\MutasiChainProposal::STATUS_EXECUTED)
                <x-admin.button variant="secondary" size="sm" :href="route('admin.mutasi.index', ['tab' => 'history'])" icon="fas fa-history" class="shrink-0">
                    Lihat Riwayat Mutasi
                </x-admin.button>
            @endif
        </div>

        <p class="text-xs text-surface-700 leading-relaxed">
            @switch ($proposal->status)
                @case (\App\Models\MutasiChainProposal::STATUS_PENDING)
                    @if ($isMine)
                        Menunggu persetujuan Kepala Bagian SDM. Isian dikunci; tarik usulan bila perlu mengubahnya.
                    @elseif ($reviewMode === 'approve' || (! $isSingle && ! $locked))
                        {{ $isSingle
                            ? 'Tinjau rincian penempatan dan legalitas SK di bawah, lalu setujui untuk menerbitkan SK atau kembalikan kepada penyusun dengan alasan.'
                            : 'Tinjau seluruh mata rantai di bawah, lalu setujui untuk menerbitkan SK atau kembalikan kepada penyusun dengan alasan.' }}
                    @else
                        Usulan ini menunggu keputusan Kepala Bagian SDM yang berwenang.
                    @endif
                    @break
                @case (\App\Models\MutasiChainProposal::STATUS_REJECTED)
                    Usulan dikembalikan. Perbaiki sesuai catatan penyetuju, lalu ajukan kembali.
                    @break
                @case (\App\Models\MutasiChainProposal::STATUS_EXECUTED)
                    {{ $isSingle
                        ? 'SK telah diterbitkan dan perpindahan tercatat pada riwayat mutasi. Usulan ini hanya dapat dilihat.'
                        : 'SK telah diterbitkan dan seluruh perpindahan tercatat pada riwayat mutasi. Usulan ini hanya dapat dilihat.' }}
                    @break
                @case (\App\Models\MutasiChainProposal::STATUS_EXPIRED)
                    Usulan melewati batas waktu persetujuan. Susun usulan baru bila mutasi ini masih diperlukan.
                    @break
                @default
                    @if ($isMine)
                        Draf tersimpan. Data kepegawaian diperiksa ulang setiap kali draf dibuka, sehingga hasil analisis selalu mengikuti kondisi terkini.
                    @else
                        Draf ini milik pengelola SDM lain dan hanya dapat dilihat.
                    @endif
            @endswitch
        </p>

        @if ($proposal->decision_reason && $proposal->status === \App\Models\MutasiChainProposal::STATUS_REJECTED)
            <x-admin.callout tone="warning" icon="fa-comment-dots" title="Catatan penyetuju">
                {{ $proposal->decision_reason }}
            </x-admin.callout>
        @endif

        @if ($proposal->events->isNotEmpty())
            <details class="group text-xs">
                <summary class="cursor-pointer text-surface-600 hover:text-surface-900 font-semibold inline-flex items-center gap-1.5 select-none">
                    <i class="fas fa-chevron-right text-[10px] transition group-open:rotate-90" aria-hidden="true"></i>
                    Riwayat usulan ({{ $proposal->events->count() }})
                </summary>
                <ol class="mt-2 space-y-1.5 border-l-2 border-surface-200 pl-3">
                    @foreach ($proposal->events->reverse() as $event)
                        <li class="text-surface-700">
                            <span class="font-semibold text-surface-900">{{ $event->actionLabel() }}</span>
                            &middot; {{ $event->user_name }} &middot; {{ $fmtDateTime($event->created_at) }}
                            @if ($event->reason)
                                <span class="block text-surface-600">“{{ $event->reason }}”</span>
                            @endif
                        </li>
                    @endforeach
                </ol>
            </details>
        @endif
    </div>
@endif
