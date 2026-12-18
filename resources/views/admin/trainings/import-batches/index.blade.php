@extends('layouts.admin')

@section('content')
<div class="space-y-6">
    <x-admin.module-header
        title="Riwayat Impor Pelatihan"
        subtitle="Daftar impor data pelatihan dan kepesertaan karyawan. Setiap transaksi dan pembatalan tercatat beserta pelaku dan alasannya."
        :breadcrumbs="[
            'Core HR',
            ['label' => 'Pelatihan', 'url' => route('admin.trainings.index')],
            ['label' => 'Impor Data Spreadsheet', 'url' => route('admin.trainings.import')],
            'Riwayat Impor',
        ]">
        <x-admin.button href="{{ route('admin.trainings.import') }}" variant="primary" icon="fas fa-file-import">Impor Data Pelatihan</x-admin.button>
    </x-admin.module-header>

    <x-admin.flash />

    <x-admin.approval-policy-notice :active="false">
        <x-slot:disabled>Impor langsung disimpan setelah pratinjau dikonfirmasi.</x-slot:disabled>
        Impor yang sudah tersimpan dapat dibatalkan dalam {{ $undoWindowDays }} hari, selama data pelatihan dan kepesertaan terkait belum berubah.
    </x-admin.approval-policy-notice>

    <livewire:admin.trainings.import-batch-table />
</div>
@endsection
