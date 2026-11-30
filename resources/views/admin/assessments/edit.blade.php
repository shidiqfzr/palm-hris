@extends('layouts.admin')

@section('content')
<div class="space-y-6 max-w-5xl mx-auto">
    <x-admin.page-header
        title="Ubah Riwayat Asesmen"
        subtitle="Perbarui hasil asesmen kompetensi karyawan"
        icon="fas fa-certificate"
        :breadcrumbs="[
            ['label' => 'Core HR'],
            ['label' => 'Penilaian', 'url' => route('admin.evaluations.index', ['tab' => 'asesmen'])],
            ['label' => 'Ubah Asesmen']
        ]"
        back-url="{{ route('admin.evaluations.index', ['tab' => 'asesmen']) }}"
        back-label="Kembali ke Daftar Asesmen"
    />

    <x-admin.assessment-form
        :assessment="$assessment"
        :employee="$employee"
        action="{{ route('admin.assessments.update', $assessment) }}"
        method="PUT"
    />
</div>
@endsection
