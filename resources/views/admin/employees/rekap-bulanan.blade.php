@extends('layouts.admin')

@section('content')
<div class="space-y-6">
    <x-admin.module-header
        title="Manajemen Karyawan"
        subtitle="Kelola data induk karyawan, struktur jabatan, formasi, dan rekap Bezetting bulanan."
        :breadcrumbs="[
            'Core HR',
            ['label' => 'Karyawan', 'url' => route('admin.employees.index')],
            'Rekap Bulanan (Bezetting)',
        ]"
    >
        <x-admin.employees.header-actions />
    </x-admin.module-header>

    <x-admin.employees.section-nav />

    <livewire:admin.employees.bezetting-recap />
</div>
@endsection
