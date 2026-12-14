@extends('layouts.admin')

@section('content')
@php
    $guideTotal = collect($dictionaryCategories)->flatMap(fn ($category) => $category['columns'])->count();
@endphp
<div x-data="employeeImportWizard(@js($wizard))" @open-import-diff.window="openDiffModal($event.detail)" class="space-y-6 max-w-7xl mx-auto pb-12">
    @include('admin.employees.partials.import-async-modal')
    @include('admin.employees.partials.import-diff-modal')

    <x-admin.module-header
        title="Impor Data Pelatihan & Diklat"
        subtitle="Alur unggah massal program pelatihan dan kepesertaan karyawan (Template Baku maupun Laporan Diklat Holding 30 Kolom) dengan validasi multi-tahap dan pratinjau diff."
        :breadcrumbs="[
            'Core HR',
            ['label' => 'Pelatihan', 'url' => route('admin.trainings.index')],
            'Impor Data Spreadsheet',
        ]"
    >
        <x-admin.button href="{{ route('admin.trainings.import.batches.index') }}" variant="secondary" icon="fas fa-clock-rotate-left">
            Riwayat Impor
        </x-admin.button>
    </x-admin.module-header>

    <x-admin.flash />

    {{-- Umpan balik gagal: tidak menutup otomatis agar pesan dapat dibaca lengkap --}}
    <div x-show="errorMessage" x-cloak role="alert" class="flex items-baseline gap-3 rounded-xl border border-danger-200 bg-danger-50 p-4 text-sm text-danger-800">
        <i class="fas fa-exclamation-circle shrink-0" aria-hidden="true"></i>
        <p class="flex-1 whitespace-pre-line" x-text="errorMessage"></p>
        <button type="button" @click="errorMessage = ''" aria-label="Tutup pesan galat" class="text-danger-700 hover:text-danger-800 focus-visible:ring-2 focus-visible:ring-primary-500 rounded">
            <i class="fas fa-times" aria-hidden="true"></i>
        </button>
    </div>

    <x-admin.stepper current-expression="currentStep" label="Tahap impor data pelatihan" :steps="[
        ['title' => 'Unggah & Panduan Kolom', 'description' => 'Pilih spreadsheet & format '.$guideTotal.' kolom'],
        ['title' => 'Analisis & Pratinjau Perubahan', 'description' => 'Verifikasi data baru, perubahan, tetap & kendala'],
        ['title' => 'Konfirmasi & Selesai', 'description' => 'Penyimpanan data & ringkasan hasil'],
    ]" />

    @include('admin.employees.partials.import-column-guide-modal', ['templateDownloadUrl' => route('admin.trainings.import.template')])

    @include('admin.trainings.partials.import-step1')

    @include('admin.trainings.partials.import-step2')

    @include('admin.trainings.partials.import-step3')
</div>
@endsection
