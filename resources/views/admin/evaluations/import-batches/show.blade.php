@extends('layouts.admin')

@section('content')
@php
    $savedEval = (int) $log->evaluations_created + (int) $log->evaluations_updated;
    $savedAssess = (int) $log->assessments_created + (int) $log->assessments_updated;
    $createdTotal = (int) $log->evaluations_created + (int) $log->assessments_created;
    $updatedTotal = (int) $log->evaluations_updated + (int) $log->assessments_updated;
    $partialBanner = $log->skipped_count > 0
        ? "{$savedEval} evaluasi & {$savedAssess} asesmen tersimpan, {$log->skipped_count} baris dilewati."
        : null;

    $kpis = [
        ['title' => 'Evaluasi', 'value' => $savedEval, 'subtitle' => 'SMKBK / CLI tersimpan', 'icon' => 'fas fa-chart-line', 'activeTheme' => 'primary'],
        ['title' => 'Asesmen', 'value' => $savedAssess, 'subtitle' => 'Kompetensi / CATL tersimpan', 'icon' => 'fas fa-clipboard-check', 'activeTheme' => 'info'],
        ['title' => 'Diperbarui', 'value' => $updatedTotal, 'subtitle' => 'Nilai disesuaikan', 'icon' => 'fas fa-pen-to-square', 'activeTheme' => 'warning'],
        ['title' => 'Dilewati', 'value' => (int) $log->skipped_count, 'subtitle' => 'Tidak diproses', 'icon' => 'fas fa-triangle-exclamation', 'activeTheme' => 'danger'],
    ];
@endphp

<x-admin.import-batches.show-page
    :log="$log"
    :breadcrumbs="[
        'Core HR',
        ['label' => 'Penilaian', 'url' => route('admin.evaluations.index')],
        ['label' => 'Riwayat Impor', 'url' => route('admin.evaluations.import.batches.index')],
        'Impor #'.$log->id,
    ]"
    :back-url="route('admin.evaluations.import.batches.index')"
    :partial-banner="$partialBanner"
    :total-rows="$log->totalRows()"
    :kpis="$kpis"
    :skipped-groups="$skippedGroups"
    :skipped-rows="$skippedRows"
    :download-failed-route="route('admin.evaluations.import.downloadFailed')"
    :skipped-export-route="route('admin.evaluations.import.batches.skipped-export', $log)"
    :can-download-failed="$canDownloadFailed"
    :correction-expires-at="$correctionExpiresAt"
    :can-rollback="$canRollback"
    :undo-deadline="$undoDeadline"
    :readiness="$readiness"
    :typed-confirmation="$typedConfirmation"
    :confirmation-word="$confirmationWord"
    :rollback-route="route('admin.evaluations.import.batches.rollback', $log)"
    entity-plural="rekaman penilaian & asesmen"
>
    <x-slot:rollbackBullets>
        <li>Data evaluasi &amp; asesmen baru <strong>dihapus</strong> dan data yang diperbarui <strong>dikembalikan</strong> ke kondisi sebelum impor dalam satu transaksi.</li>
    </x-slot:rollbackBullets>
    <x-slot:rollbackModal>
        <strong>{{ number_format($createdTotal, 0, ',', '.') }}</strong> rekaman baru akan dihapus dan <strong>{{ number_format($updatedTotal, 0, ',', '.') }}</strong> rekaman dikembalikan ke kondisi sebelum impor.
    </x-slot:rollbackModal>
</x-admin.import-batches.show-page>
@endsection
