@extends('layouts.admin')

@section('content')
<div class="space-y-6">
    <x-admin.module-header title="Jabatan Penampungan" subtitle="Kelola jabatan Advisor, Diperbantukan, dan CKP (Transisi) yang opsional pada sebuah unit dan berada di luar formasi, serta lihat bezetting-nya per unit." :breadcrumbs="['Core HR', ['label' => 'Formasi', 'url' => route('admin.master.formasi.index')], 'Jabatan Penampungan']">
        <x-admin.button icon="fas fa-plus" x-data @click="$dispatch('open-pool-position-create')">Tambah Jabatan</x-admin.button>
    </x-admin.module-header>

    <x-admin.master.section-nav />

    <livewire:admin.master.pool-positions />
</div>
@endsection
