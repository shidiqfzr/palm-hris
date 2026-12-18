@extends('layouts.admin')

@section('content')
<div class="space-y-6 max-w-5xl mx-auto">
    <x-admin.module-header
        title="Edit Data Karyawan"
        subtitle="Perbarui data induk karyawan untuk {{ $employee->nama }}"
        :breadcrumbs="[
            'Core HR',
            ['label' => 'Karyawan', 'url' => route('admin.employees.index')],
            ['label' => $employee->nama, 'url' => route('admin.employees.show', $employee->nik)],
            'Edit Karyawan',
        ]"
    />

    <x-admin.employee-form 
        :employee="$employee"
        method="PUT"
        action="{{ route('admin.employees.update', $employee->nik) }}" 
    />
</div>
@endsection
