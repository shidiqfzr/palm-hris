@extends('layouts.admin')

@section('content')
<div class="space-y-6 max-w-5xl mx-auto">
    <x-admin.module-header
        title="Tambah Data Pelatihan"
        subtitle="Masukkan detail program pelatihan, jadwal, biaya, dan surat tugas"
        :breadcrumbs="[
            'Core HR',
            ['label' => 'Pelatihan', 'url' => route('admin.trainings.index')],
            'Tambah Pelatihan',
        ]"
    />

    <x-admin.training-form action="{{ route('admin.trainings.store') }}" />
</div>
@endsection
