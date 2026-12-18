{{--
    Halaman rincian batch impor terpadu untuk Pelatihan & Penilaian (selaras dengan Riwayat & Persetujuan Impor Karyawan).
--}}
@props([
    'log',
    'breadcrumbs' => [],
    'backUrl',
    'partialBanner' => null,
    'totalRows' => 0,
    'kpis' => [],
    'skippedGroups' => [],
    'skippedRows' => [],
    'downloadFailedRoute',
    'skippedExportRoute' => null,
    'canDownloadFailed' => false,
    'correctionExpiresAt' => null,
    'canRollback' => false,
    'undoDeadline' => null,
    'readiness' => null,
    'typedConfirmation' => false,
    'confirmationWord' => \App\Support\ImportBatchHelper::CONFIRMATION_WORD,
    'rollbackRoute',
    'entityPlural' => 'rekaman',
])
@php
    $confirmExpression = $typedConfirmation ? "confirmText.trim().toUpperCase() !== '".$confirmationWord."'" : 'false';
    $timestamp = ($log->committed_at ?? $log->created_at);
    $timelineSteps = \App\Support\ImportBatchHelper::buildTimelineSteps($log);
@endphp
<div x-data="{ rollbackOpen: false, confirmText: '' }" class="space-y-6">
    <x-admin.module-header
        title="Impor #{{ $log->id }}"
        subtitle="{{ $log->file_name }}"
        :breadcrumbs="$breadcrumbs" />

    <x-admin.flash />

    @error('reason')
        <div role="alert" class="flex items-baseline gap-2.5 p-4 bg-danger-50 text-danger-700 border border-danger-200 rounded-xl shadow-xs text-sm font-medium">
            <i class="fas fa-triangle-exclamation shrink-0" aria-hidden="true"></i><span>{{ $message }}</span>
        </div>
    @enderror

    @if ($log->status === 'completed' && $log->skipped_count > 0 && $partialBanner)
        <div role="status" class="flex items-baseline gap-3 rounded-xl border border-warning-200 bg-warning-50 px-4 py-3 text-sm text-warning-800">
            <i class="fas fa-triangle-exclamation shrink-0" aria-hidden="true"></i>
            <p><span class="font-semibold">{{ $partialBanner }}</span> Lihat alasannya pada panel di bawah untuk memperbaiki baris tersebut.</p>
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        <div class="lg:col-span-8 space-y-6">
            <section class="bg-white rounded-2xl border border-surface-200/80 p-5 shadow-xs space-y-4" aria-labelledby="result-title">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h3 id="result-title" class="text-base font-bold text-surface-900">Ringkasan Hasil</h3>
                    <x-admin.import-status :status="$log->status" :skipped="$log->skipped_count" />
                </div>
                <dl class="flex flex-wrap items-center gap-x-5 gap-y-1 text-sm text-surface-600">
                    <div class="flex items-center gap-1.5"><dt class="sr-only">Total baris</dt><dd><span class="font-mono tabular-nums font-semibold text-surface-900">{{ number_format($totalRows, 0, ',', '.') }}</span> baris dalam berkas</dd></div>
                    <div class="flex items-center gap-1.5"><dt class="sr-only">Pengaju</dt><dd><i class="fas fa-user text-surface-400 mr-1" aria-hidden="true"></i>{{ $log->user_name ?? '-' }}</dd></div>
                    <div class="flex items-center gap-1.5"><dt class="sr-only">Waktu</dt><dd><i class="far fa-clock text-surface-400 mr-1" aria-hidden="true"></i>{{ $timestamp?->format('d/m/Y H:i') ?? '-' }}</dd></div>
                </dl>
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                    @foreach ($kpis as $kpi)
                        <x-admin.kpi-card
                            :title="$kpi['title']"
                            :value="$kpi['value']"
                            :subtitle="$kpi['subtitle']"
                            :icon="$kpi['icon']"
                            :theme="$kpi['value'] > 0 ? $kpi['activeTheme'] : 'neutral'"
                        />
                    @endforeach
                </div>
            </section>

            <x-admin.import-batches.skipped-rows
                :groups="$skippedGroups"
                :rows="$skippedRows"
                :log="$log"
                :can-download-failed="$canDownloadFailed"
                :correction-expires-at="$correctionExpiresAt"
                :download-route="$downloadFailedRoute"
                :skipped-export-route="$skippedExportRoute"
            />

            @if ($log->status === 'completed')
                <section class="bg-white rounded-2xl border border-danger-200 shadow-xs overflow-hidden" aria-labelledby="risk-title">
                    <div class="px-5 py-3.5 bg-danger-50 border-b border-danger-200">
                        <h3 id="risk-title" class="text-base font-bold text-danger-800"><i class="fas fa-triangle-exclamation mr-1.5" aria-hidden="true"></i>Tindakan Berisiko: Batalkan Impor</h3>
                    </div>
                    <div class="p-5 space-y-4">
                        <ul class="text-sm text-surface-700 space-y-1.5 list-disc pl-5">
                            {{ $rollbackBullets ?? '' }}
                            @if ($log->skipped_count > 0)
                                <li>Baris yang dilewati tidak pernah disimpan sehingga tidak terpengaruh.</li>
                            @endif
                        </ul>

                        @if ($canRollback && $readiness)
                            <div class="flex items-baseline gap-2.5 rounded-xl border px-4 py-3 text-sm {{ $readiness['ready'] ? 'border-primary-200 bg-primary-50 text-primary-900' : 'border-warning-200 bg-warning-50 text-warning-800' }}" role="status">
                                @if ($readiness['ready'])
                                    <i class="fas fa-circle-check shrink-0" aria-hidden="true"></i>
                                    <p><span class="font-semibold">Siap dibatalkan.</span> <span class="font-mono tabular-nums">{{ number_format($readiness['total'], 0, ',', '.') }}</span> {{ $entityPlural }} belum berubah sejak impor.</p>
                                @else
                                    <i class="fas fa-triangle-exclamation shrink-0" aria-hidden="true"></i>
                                    <p>
                                        <span class="font-semibold">Belum dapat dibatalkan.</span>
                                        <span class="font-mono tabular-nums">{{ number_format($readiness['conflicts'], 0, ',', '.') }}</span> rekaman telah berubah atau dihapus setelah impor.
                                        Rapikan data tersebut lebih dulu; pembatalan dilakukan seluruhnya atau tidak sama sekali.
                                    </p>
                                @endif
                            </div>
                            @if ($undoDeadline)
                                <p class="text-xs text-surface-500">Dapat dibatalkan sampai {{ $undoDeadline->format('d/m/Y H:i') }}.</p>
                            @endif
                            <x-admin.button type="button" variant="danger" icon="fas fa-rotate-left" :disabled="! $readiness['ready']" @click="rollbackOpen = true">Batalkan Impor</x-admin.button>
                        @else
                            <p class="text-sm font-semibold text-surface-600">
                                <i class="fas fa-lock mr-1" aria-hidden="true"></i>
                                Impor ini tidak dapat lagi dibatalkan (masa pembatalan berakhir atau rekaman cadangan perubahan sudah dihapus).
                            </p>
                        @endif
                    </div>
                </section>
            @endif
        </div>

        <aside class="lg:col-span-4 space-y-6">
            <section class="bg-white rounded-2xl border border-surface-200/80 p-5 shadow-xs" aria-labelledby="timeline-title">
                <h3 id="timeline-title" class="text-base font-bold text-surface-900 mb-4">Jejak Keputusan</h3>
                <x-admin.decision-timeline :steps="$timelineSteps" />
            </section>

            <x-admin.file-verification :hash="$log->file_sha256" :size="$log->file_size ?: null" />
        </aside>
    </div>

    @if ($canRollback && ($readiness['ready'] ?? false))
        <x-admin.modal open="rollbackOpen" tone="danger" icon="fas fa-rotate-left" form :action="$rollbackRoute"
            :title="'Batalkan impor #'.$log->id.'?'">
            <p class="text-sm text-surface-600 leading-relaxed">{{ $rollbackModal ?? '' }}</p>
            <div>
                <label for="rollback-reason" class="block text-sm font-medium text-surface-700 mb-1.5">Alasan pembatalan <span class="text-danger" aria-hidden="true">*</span></label>
                <textarea id="rollback-reason" name="reason" rows="3" minlength="10" required placeholder="Jelaskan alasan (minimal 10 karakter)" class="w-full rounded-lg border border-surface-200 px-3.5 py-2.5 text-sm focus:outline-hidden focus:border-primary-500 focus:ring-1 focus:ring-primary-500"></textarea>
            </div>
            @if ($typedConfirmation)
                <div>
                    <label for="rollback-confirmation" class="block text-sm font-medium text-surface-700 mb-1.5">Ketik <span class="font-mono font-semibold">{{ $confirmationWord }}</span> untuk mengonfirmasi <span class="text-danger" aria-hidden="true">*</span></label>
                    <input id="rollback-confirmation" name="confirmation" type="text" x-model="confirmText" autocomplete="off" required class="w-full rounded-lg border border-surface-200 px-3.5 py-2.5 min-h-[40px] text-sm font-mono focus:outline-hidden focus:border-primary-500 focus:ring-1 focus:ring-primary-500">
                </div>
            @endif
            <x-slot:footer>
                <x-admin.button type="submit" variant="danger" once x-bind:disabled="{{ $confirmExpression }}">Batalkan Impor</x-admin.button>
            </x-slot:footer>
        </x-admin.modal>
    @endif
</div>
