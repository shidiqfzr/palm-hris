@extends('layouts.admin')

@section('content')
@php
    $savedPrograms = (int) $log->trainings_created + (int) $log->trainings_updated;
    $savedParticipants = (int) $log->participants_created + (int) $log->participants_updated;
    $partialBanner = $log->skipped_count > 0
        ? "{$savedParticipants} kepesertaan pada {$savedPrograms} program tersimpan, {$log->skipped_count} baris dilewati."
        : null;

    $kpis = [
        ['title' => 'Program Baru', 'value' => (int) $log->trainings_created, 'subtitle' => 'Program ditambahkan', 'icon' => 'fas fa-chalkboard-user', 'activeTheme' => 'primary'],
        ['title' => 'Peserta Baru', 'value' => (int) $log->participants_created, 'subtitle' => 'Kepesertaan ditambahkan', 'icon' => 'fas fa-user-plus', 'activeTheme' => 'primary'],
        ['title' => 'Diperbarui', 'value' => (int) $log->participants_updated, 'subtitle' => 'Atribut disesuaikan', 'icon' => 'fas fa-pen-to-square', 'activeTheme' => 'warning'],
        ['title' => 'Dilewati', 'value' => (int) $log->skipped_count, 'subtitle' => 'Tidak diproses', 'icon' => 'fas fa-triangle-exclamation', 'activeTheme' => 'danger'],
    ];
@endphp

<x-admin.import-batches.show-page
    :log="$log"
    :breadcrumbs="[
        'Core HR',
        ['label' => 'Pelatihan', 'url' => route('admin.trainings.index')],
        ['label' => 'Riwayat Impor', 'url' => route('admin.trainings.import.batches.index')],
        'Impor #'.$log->id,
    ]"
    :back-url="route('admin.trainings.import.batches.index')"
    :partial-banner="$partialBanner"
    :total-rows="$log->totalRows()"
    :kpis="$kpis"
    :skipped-groups="$skippedGroups"
    :skipped-rows="$skippedRows"
    :download-failed-route="route('admin.trainings.import.downloadFailed')"
    :skipped-export-route="route('admin.trainings.import.batches.skipped-export', $log)"
    :can-download-failed="$canDownloadFailed"
    :correction-expires-at="$correctionExpiresAt"
    :can-rollback="$canRollback"
    :undo-deadline="$undoDeadline"
    :readiness="$readiness"
    :typed-confirmation="$typedConfirmation"
    :confirmation-word="$confirmationWord"
    :rollback-route="route('admin.trainings.import.batches.rollback', $log)"
    entity-plural="kepesertaan"
>
    <x-slot:rollbackBullets>
        <li>Kepesertaan baru <strong>dihapus</strong> dan data peserta/program yang diperbarui <strong>dikembalikan</strong> ke kondisi sebelum impor dalam satu transaksi.</li>
        <li>Program pelatihan baru hasil impor akan ikut dihapus apabila tidak lagi memiliki peserta.</li>
    </x-slot:rollbackBullets>
    <x-slot:rollbackModal>
        <strong>{{ number_format((int) $log->participants_created, 0, ',', '.') }}</strong> kepesertaan baru akan dihapus dan <strong>{{ number_format((int) $log->participants_updated, 0, ',', '.') }}</strong> kepesertaan dikembalikan ke kondisi sebelum impor.
    </x-slot:rollbackModal>
</x-admin.import-batches.show-page>
@endsection
