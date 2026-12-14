@extends('layouts.admin')

@section('content')
<div class="space-y-6 max-w-5xl mx-auto">
    <x-admin.module-header
        title="Tambah Riwayat Jabatan"
        subtitle="{{ $employee->nama }} · Lengkapi riwayat jabatan yang sudah selesai"
        :breadcrumbs="[
            'Core HR',
            ['label' => 'Karyawan', 'url' => route('admin.employees.index')],
            ['label' => $employee->nama, 'url' => route('admin.employees.show', $employee->nik)],
            'Tambah Riwayat Jabatan',
        ]"
    />

    @include('admin.employees.job-history.form')
</div>
@endsection
