@extends('layouts.admin')

@section('content')
@php
    $guideTotal = collect($dictionaryCategories)->flatMap(fn ($category) => $category['columns'])->count();
@endphp
<div x-data="employeeImportWizard(@js($wizard))" @open-import-diff.window="openDiffModal($event.detail)" class="space-y-6 max-w-7xl mx-auto pb-12">
    @include('admin.employees.partials.import-diff-modal')

    <x-admin.page-header
        title="Impor Data Penilaian & Asesmen"
        subtitle="Alur unggah massal evaluasi tahunan (SMK-BK/APMS, 9-Box) dan riwayat asesmen dengan validasi multi-tahap, pratinjau diff, dan mitigasi kesalahan."
        icon="fas fa-file-excel"
        :breadcrumbs="[
            ['label' => 'Core HR'],
            ['label' => 'Penilaian', 'url' => route('admin.evaluations.index')],
            ['label' => 'Impor Data Spreadsheet']
        ]"
        back-url="{{ route('admin.evaluations.index') }}"
        back-label="Kembali ke Daftar Penilaian"
    >
        <x-admin.button href="{{ route('admin.evaluations.import.batches.index') }}" variant="secondary" icon="fas fa-clock-rotate-left">
            Riwayat Impor
        </x-admin.button>
    </x-admin.page-header>

    <x-admin.flash />

    {{-- Umpan balik gagal: tidak menutup otomatis agar pesan dapat dibaca lengkap --}}
    <div x-show="errorMessage" x-cloak role="alert" class="flex items-start gap-3 rounded-xl border border-danger-200 bg-danger-50 p-4 text-sm text-danger-800">
        <i class="fas fa-exclamation-circle mt-0.5" aria-hidden="true"></i>
        <p class="flex-1 whitespace-pre-line" x-text="errorMessage"></p>
        <button type="button" @click="errorMessage = ''" aria-label="Tutup pesan galat" class="text-danger-700 hover:text-danger-800 focus-visible:ring-2 focus-visible:ring-primary-500 rounded">
            <i class="fas fa-times" aria-hidden="true"></i>
        </button>
    </div>

    <x-admin.stepper current-expression="currentStep" label="Tahap impor data penilaian" :steps="[
        ['title' => 'Unggah & Panduan Kolom', 'description' => 'Pilih spreadsheet & format '.$guideTotal.' kolom'],
        ['title' => 'Analisis & Pratinjau Perubahan', 'description' => 'Verifikasi data baru, perubahan, tetap & kendala'],
        ['title' => 'Konfirmasi & Selesai', 'description' => 'Penyimpanan data & ringkasan hasil'],
    ]" />

    @include('admin.employees.partials.import-column-guide-modal')

    @include('admin.evaluations.partials.import-step1')

    @include('admin.evaluations.partials.import-step2')

    @include('admin.evaluations.partials.import-step3')
</div>
@endsection
