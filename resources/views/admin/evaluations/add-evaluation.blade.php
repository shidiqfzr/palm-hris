@extends('layouts.admin')

@section('content')
<div class="space-y-6 max-w-5xl mx-auto">
    <x-admin.module-header
        title="Tambah Penilaian Karyawan"
        subtitle="Masukkan data evaluasi kinerja tahunan (SMK-BK/APMS), skor CLI, dan kategori 9-Box"
        :breadcrumbs="[
            'Core HR',
            ['label' => 'Penilaian', 'url' => route('admin.evaluations.index')],
            'Tambah Penilaian',
        ]"
    />

    <x-admin.evaluation-form
        :employee="$employee ?? null"
        :employees="$employees ?? []"
        :bidang-by-nik="$bidangByNik ?? []"
        :derived-bidang="$derivedBidang ?? null"
        action="{{ route('admin.evaluations.store') }}"
    />
</div>
@endsection
