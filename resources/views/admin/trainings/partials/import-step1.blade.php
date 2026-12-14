<!-- STEP 1: WORKBENCH 2-KOLOM (UNGGAH BERKAS & TATA KELOLA HR) -->
<div x-show="currentStep === 1" x-transition.opacity.duration.300ms class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-stretch">

    <!-- KOLOM KIRI: DROPZONE & AKSI (col-span-7) -->
    <div class="lg:col-span-7 bg-white rounded-2xl border border-surface-200/80 p-6 shadow-xs flex flex-col justify-between space-y-5 h-full">
        <div class="border-b border-surface-100 pb-3.5">
            <h3 class="text-base font-extrabold text-surface-900 flex items-center gap-2">
                <i class="fas fa-cloud-arrow-up text-primary-600" aria-hidden="true"></i>
                <span>Unggah Berkas Spreadsheet</span>
            </h3>
            <p class="text-xs text-surface-500 mt-0.5 leading-relaxed">
                Mendukung <strong>Template Baku Pelatihan PALM</strong> maupun berkas resmi <strong>Laporan Program Pelatihan Holding (Diklat 30 Kolom)</strong>.
            </p>
        </div>

        <x-admin.file-dropzone id="page_import_file" accept=".xlsx, .xls" file="selectedFile" error="fileErrorMessage"
            select="handleFileSelected($event)" clear="clearFile()" size="formatFileSize(selectedFile.size)"
            hint="Mendukung format Microsoft Excel .xlsx atau .xls (Maks. 20MB)"
            error-hint="Silakan pilih berkas Excel (.xlsx / .xls) maksimal 20MB." />

        <div class="space-y-2.5 pt-3 border-t border-surface-100">
            <x-admin.button type="button" variant="primary" class="w-full" @click="runDryRunPreview()" x-bind:disabled="!selectedFile || isValidating">
                <template x-if="!isValidating">
                    <span class="inline-flex items-center gap-2">
                        <span>Mulai Analisis Validasi Spreadsheet</span>
                        <i class="fas fa-arrow-right text-xs" aria-hidden="true"></i>
                    </span>
                </template>

                <template x-if="isValidating">
                    <span class="inline-flex items-center gap-2">
                        <i class="fas fa-circle-notch fa-spin" aria-hidden="true"></i>
                        <span>Menganalisis Format &amp; Data Pelatihan...</span>
                    </span>
                </template>
            </x-admin.button>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                <x-admin.button href="{{ route('admin.trainings.import.template') }}" variant="secondary" icon="fas fa-file-arrow-down">Unduh Template Excel Resmi</x-admin.button>

                <x-admin.button type="button" variant="soft" icon="fas fa-book-bookmark" @click="openDictionaryDrawer()">Kamus Format ({{ $guideTotal }} Kolom)</x-admin.button>
            </div>
        </div>
    </div>

    @include('admin.trainings.partials.import-step1-governance')
</div>
