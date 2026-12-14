@extends('layouts.admin')

@section('content')
<div class="space-y-6 max-w-5xl mx-auto">
    <x-admin.module-header
        title="Tambah Riwayat Asesmen"
        subtitle="Catat hasil asesmen kompetensi karyawan beserta masa berlaku 3 tahun"
        :breadcrumbs="[
            'Core HR',
            ['label' => 'Penilaian', 'url' => route('admin.evaluations.index', ['tab' => 'asesmen'])],
            'Tambah Asesmen',
        ]"
    />

    <x-admin.assessment-form
        :employee="$employee ?? null"
        :employees="$employees ?? []"
        action="{{ route('admin.assessments.store') }}"
    />
</div>
@endsection
