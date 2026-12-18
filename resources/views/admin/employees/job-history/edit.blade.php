@extends('layouts.admin')

@section('content')
<div class="space-y-6 max-w-5xl mx-auto">
    <x-admin.module-header
        title="Ubah Riwayat Jabatan"
        subtitle="{{ $employee->nama }} · Koreksi data riwayat karir"
        :breadcrumbs="[
            'Core HR',
            ['label' => 'Karyawan', 'url' => route('admin.employees.index')],
            ['label' => $employee->nama, 'url' => route('admin.employees.show', $employee->nik)],
            'Ubah Riwayat Jabatan',
        ]"
    />

    @include('admin.employees.job-history.form')
</div>
@endsection
