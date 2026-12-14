@extends('layouts.admin')

@section('content')
<div class="space-y-6">
    <x-admin.module-header
        title="Riwayat Impor Penilaian"
        subtitle="Daftar impor data penilaian dan asesmen karyawan. Setiap transaksi dan pembatalan tercatat beserta pelaku dan alasannya."
        :breadcrumbs="[
            'Core HR',
            ['label' => 'Penilaian', 'url' => route('admin.evaluations.index')],
            ['label' => 'Impor Data Spreadsheet', 'url' => route('admin.evaluations.import')],
            'Riwayat Impor',
        ]">
        <x-admin.button href="{{ route('admin.evaluations.import') }}" variant="primary" icon="fas fa-file-import">Impor Data Penilaian</x-admin.button>
    </x-admin.module-header>

    <x-admin.flash />

    <x-admin.approval-policy-notice :active="false">
        <x-slot:disabled>Impor langsung disimpan setelah pratinjau dikonfirmasi.</x-slot:disabled>
        Impor yang sudah tersimpan dapat dibatalkan dalam {{ $undoWindowDays }} hari, selama data penilaian dan asesmen terkait belum berubah.
    </x-admin.approval-policy-notice>

    <livewire:admin.evaluations.import-batch-table />
</div>
@endsection
