@extends('layouts.admin')

@section('content')
<div class="space-y-6 max-w-6xl mx-auto">

    <x-admin.module-header
        title="Mutasi Berantai & Penugasan Kolektif"
        subtitle="Penyusunan rotasi gerbong (rantai tertutup & rantai terbuka) multi-karyawan dalam 1 SK Direksi Kolektif"
        :breadcrumbs="[
            'Core HR',
            ['label' => 'Mutasi', 'url' => route('admin.mutasi.index')],
            'Mutasi Berantai (Kolektif)',
        ]"
    />

    <!-- Main Chain Builder Component -->
    {{-- ?usulan={id} membuka draf / usulan tersimpan --}}
    @livewire('admin.mutasi-chain-process', [
        'usulan' => request()->integer('usulan') ?: null,
        'prefill' => request()->only(['nik', 'target_unit', 'target_jabatan', 'jenis', 'incumbent_nik']),
    ])

</div>
@endsection
