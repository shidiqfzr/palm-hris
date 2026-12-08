@extends('layouts.admin')

@section('content')
<div class="space-y-6 max-w-5xl mx-auto">
    <x-admin.page-header
        title="Tambah Penilaian Karyawan"
        subtitle="Masukkan data evaluasi kinerja tahunan (SMK-BK/APMS), skor CLI, dan kategori 9-Box"
        icon="fas fa-clipboard-check"
        :breadcrumbs="[
            ['label' => 'Core HR'],
            ['label' => 'Penilaian', 'url' => route('admin.evaluations.index')],
            ['label' => 'Tambah Penilaian']
        ]"
        back-url="{{ route('admin.evaluations.index') }}"
        back-label="Kembali ke Daftar Penilaian"
    />

    <x-admin.evaluation-form
        :employee="$employee ?? null"
        :employees="$employees ?? []"
        :bidang-by-nik="$bidangByNik ?? []"
        action="{{ route('admin.evaluations.store') }}"
    />
</div>
@endsection
