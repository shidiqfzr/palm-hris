@extends('layouts.admin')

@section('content')
<div class="space-y-6 max-w-5xl mx-auto">
    <x-admin.module-header
        title="Ubah Riwayat Asesmen"
        subtitle="Perbarui hasil asesmen kompetensi karyawan"
        :breadcrumbs="[
            'Core HR',
            ['label' => 'Penilaian', 'url' => route('admin.evaluations.index', ['tab' => 'asesmen'])],
            'Ubah Asesmen',
        ]"
    />

    <x-admin.assessment-form
        :assessment="$assessment"
        :employee="$employee"
        action="{{ route('admin.assessments.update', $assessment) }}"
        method="PUT"
    />
</div>
@endsection
