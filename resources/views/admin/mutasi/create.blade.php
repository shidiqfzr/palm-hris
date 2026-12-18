@extends('layouts.admin')

@section('content')
<div class="space-y-6 max-w-6xl mx-auto pb-12">

    <x-admin.module-header
        title="Buat Mutasi & Penempatan Baru"
        subtitle="Penugasan karyawan ke formasi kosong, rotasi berkala, atau promosi struktural"
        :breadcrumbs="[
            'Core HR',
            ['label' => 'Mutasi', 'url' => route('admin.mutasi.index')],
            'Buat Mutasi Baru',
        ]"
    />

    <!-- Main Smart Assignment Component -->
    @livewire('admin.mutasi-process', [
        'jabatan' => request('jabatan'),
        'unit' => request('unit'),
        'nik' => request('nik') ?: request('employee_nik'),
        'usulan' => request()->integer('usulan') ?: null,
    ])

</div>
@endsection
