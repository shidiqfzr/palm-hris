@extends('layouts.admin')

@section('content')
<div class="space-y-6 max-w-5xl mx-auto">
    <x-admin.module-header
        title="Ubah Evaluasi Karyawan"
        subtitle="Perbarui data evaluasi untuk NIK {{ $employee->nik ?? $evaluation->employee_nik }}"
        :breadcrumbs="[
            'Core HR',
            ['label' => 'Penilaian', 'url' => route('admin.evaluations.index')],
            'Ubah Evaluasi',
        ]"
    />

    <x-admin.evaluation-form
        :evaluation="$evaluation"
        :employee="$employee ?? null"
        action="{{ route('admin.evaluations.update', $evaluation->id) }}"
        method="PUT"
    />
</div>
@endsection
