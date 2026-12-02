<!-- STEP 3: WORKBENCH RINGKASAN EKSEKUTIF & AKSI OPERASIONAL -->
<div x-show="currentStep === 3" x-transition.opacity.duration.300ms class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-stretch">

    <div class="lg:col-span-8 bg-white rounded-2xl border border-surface-200/80 p-6 shadow-xs flex flex-col justify-between space-y-5 h-full">
        <div class="space-y-4">
            <div class="border-b border-surface-100 pb-4">
                <div class="flex items-center gap-3.5">
                    <div class="w-12 h-12 rounded-xl bg-primary-600 text-white flex items-center justify-center text-xl shrink-0 shadow-sm">
                        <i class="fas fa-clipboard-check" aria-hidden="true"></i>
                    </div>
                    <div>
                        <h3 class="text-base sm:text-lg font-black text-surface-900">Ringkasan Eksekutif Impor Penilaian</h3>
                        <p class="text-xs text-surface-500 mt-1 leading-relaxed">
                            Berita acara pemutakhiran data evaluasi kinerja tahunan dan riwayat asesmen kompetensi karyawan.
                        </p>
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5 text-xs bg-surface-50/70 p-3.5 rounded-xl border border-surface-200/60">
                <div class="flex items-center gap-2.5 min-w-0">
                    <i class="fas fa-file-excel text-primary-600 text-base shrink-0" aria-hidden="true"></i>
                    <div class="min-w-0">
                        <span class="text-[10px] font-bold uppercase tracking-wider text-surface-500 block">Berkas Spreadsheet</span>
                        <span class="font-bold text-surface-800 text-xs block truncate" :title="importFileName" x-text="importFileName || '-'"></span>
                    </div>
                </div>

                <div class="flex items-center gap-2.5 min-w-0">
                    <i class="fas fa-clock text-surface-400 text-base shrink-0" aria-hidden="true"></i>
                    <div class="min-w-0">
                        <span class="text-[10px] font-bold uppercase tracking-wider text-surface-500 block">Waktu Selesai Eksekusi</span>
                        <span class="font-bold text-surface-800 text-xs block" x-text="commitTimestamp || 'Selesai'"></span>
                    </div>
                </div>

                <div class="flex items-center gap-2.5 min-w-0">
                    <i class="fas fa-layer-group text-surface-400 text-base shrink-0" aria-hidden="true"></i>
                    <div class="min-w-0">
                        <span class="text-[10px] font-bold uppercase tracking-wider text-surface-500 block">Rincian Disimpan</span>
                        <span class="font-bold text-surface-800 text-xs block">
                            <span x-text="commitSummary?.evaluations_saved ?? 0"></span> Evaluasi &bull;
                            <span x-text="commitSummary?.assessments_saved ?? 0"></span> Asesmen
                        </span>
                    </div>
                </div>

                <div class="flex items-center gap-2.5 min-w-0">
                    <i class="fas fa-user-shield text-primary-600 text-base shrink-0" aria-hidden="true"></i>
                    <div class="min-w-0">
                        <span class="text-[10px] font-bold uppercase tracking-wider text-surface-500 block">Otorisator Sistem</span>
                        <span class="font-bold text-surface-800 text-xs block">{{ auth()->user()->name ?? 'Administrator SDM' }}</span>
                    </div>
                </div>
            </div>

            <div>
                <h4 class="text-xs font-bold uppercase tracking-wider text-surface-500 mb-2.5 flex items-center justify-between">
                    <span>Hasil Pemrosesan Batch Data</span>
                    <span class="text-[11px] font-normal text-surface-500 lowercase">transaksi atomik terverifikasi</span>
                </h4>
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                    <x-admin.kpi-card
                        title="Perubahan"
                        x-text="commitSummary?.updated ?? 0"
                        subtitle="Rekaman diperbarui"
                        icon="fas fa-pen-to-square"
                        theme="warning" />

                    <x-admin.kpi-card
                        title="Data Baru"
                        x-text="commitSummary?.created ?? 0"
                        subtitle="Rekaman ditambahkan"
                        icon="fas fa-plus-circle"
                        theme="primary" />

                    <x-admin.kpi-card
                        title="Data Tetap"
                        x-text="commitSummary?.unchanged ?? 0"
                        subtitle="Sudah mutakhir"
                        icon="fas fa-shield-halved"
                        theme="info" />

                    <x-admin.kpi-card
                        title="Terkendala"
                        x-text="commitSummary?.skipped ?? 0"
                        subtitle="Perlu koreksi"
                        icon="fas fa-triangle-exclamation"
                        theme="danger" />
                </div>
            </div>
        </div>

        <div class="pt-2">
            <template x-if="commitSummary?.skipped > 0">
                <div class="p-4 rounded-xl bg-danger-50/80 border border-danger-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs">
                    <div class="flex items-start gap-3 text-danger-800 min-w-0">
                        <div class="w-8 h-8 rounded-lg bg-danger-100 text-danger flex items-center justify-center shrink-0 mt-0.5 shadow-2xs">
                            <i class="fas fa-triangle-exclamation text-sm" aria-hidden="true"></i>
                        </div>
                        <div class="min-w-0">
                            <p class="font-bold">
                                Terdapat <span x-text="commitSummary?.skipped"></span> baris data yang dilewati saat impor.
                            </p>
                            <p class="text-[11px] text-danger-800/90 mt-0.5 leading-relaxed">
                                Anda dapat mengunduh daftar baris terkendala untuk melengkapi data karyawan terkait dan mengunggah ulang.
                            </p>
                        </div>
                    </div>
                    <form action="{{ route('admin.evaluations.import.downloadFailed') }}" method="POST" target="_blank" class="shrink-0 w-full sm:w-auto">
                        @csrf
                        <input type="hidden" name="token" :value="importToken">
                        <x-admin.button type="submit" variant="secondary" size="sm" icon="fas fa-file-arrow-down" class="w-full sm:w-auto">Unduh Berkas Koreksi</x-admin.button>
                    </form>
                </div>
            </template>

            <template x-if="!commitSummary?.skipped || commitSummary?.skipped === 0">
                <div class="p-3.5 rounded-xl bg-primary-50/80 border border-primary-200 flex items-center gap-3 text-xs text-primary-950">
                    <div class="w-8 h-8 rounded-lg bg-primary-100 text-primary-700 flex items-center justify-center shrink-0">
                        <i class="fas fa-circle-check text-sm" aria-hidden="true"></i>
                    </div>
                    <div>
                        <p class="font-bold">100% Data Penilaian &amp; Asesmen Berhasil Disimpan Sempurna</p>
                        <p class="text-[11px] text-primary-800 mt-0.5">
                            Seluruh rekaman memenuhi aturan integritas data dan dapat langsung dipantau pada Manajemen Penilaian maupun Profil Talenta.
                        </p>
                    </div>
                </div>
            </template>
        </div>
    </div>

    @include('admin.evaluations.partials.import-step3-governance')
</div>
