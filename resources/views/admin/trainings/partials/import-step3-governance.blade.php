<div class="lg:col-span-4 bg-white rounded-2xl border border-surface-200/80 p-5 sm:p-6 shadow-xs flex flex-col justify-between space-y-5 h-full">
    <div>
        <div class="border-b border-surface-100 pb-4">
            <h3 class="text-base font-extrabold text-surface-900 flex items-center gap-2">
                <i class="fas fa-shield-halved text-primary-600" aria-hidden="true"></i>
                <span>Jaminan Integritas &amp; Tata Kelola</span>
            </h3>
            <p class="text-xs text-surface-500 mt-1 leading-relaxed">
                Standar kepatuhan tata kelola SDM terintegrasi PTPN IV Regional V.
            </p>
        </div>

        <ul class="text-xs text-surface-600 space-y-3.5 leading-relaxed mt-4">
            <li class="flex items-start gap-2.5">
                <div class="w-5 h-5 rounded-full bg-primary-100 text-primary-700 flex items-center justify-center text-[10px] shrink-0 mt-0.5 font-bold">
                    <i class="fas fa-check text-[10px]" aria-hidden="true"></i>
                </div>
                <div class="min-w-0">
                    <strong class="text-surface-800 font-bold block text-xs">Penyimpanan Transaksional Atomik</strong>
                    <span class="text-surface-500 text-[11px] block mt-0.5 leading-snug">
                        Program pelatihan, kepesertaan, Man Hours, dan biaya ditulis dalam satu transaksi basis data yang konsisten.
                    </span>
                </div>
            </li>
            <li class="flex items-start gap-2.5">
                <div class="w-5 h-5 rounded-full bg-primary-100 text-primary-700 flex items-center justify-center text-[10px] shrink-0 mt-0.5 font-bold">
                    <i class="fas fa-check text-[10px]" aria-hidden="true"></i>
                </div>
                <div class="min-w-0">
                    <strong class="text-surface-800 font-bold block text-xs">Verifikasi Sidik Jari SHA-256</strong>
                    <span class="text-surface-500 text-[11px] block mt-0.5 leading-snug">
                        Berkas yang disimpan terjamin identik dengan berkas yang dipratinjau pada Tahap 2.
                    </span>
                </div>
            </li>
            <li class="flex items-start gap-2.5">
                <div class="w-5 h-5 rounded-full bg-primary-100 text-primary-700 flex items-center justify-center text-[10px] shrink-0 mt-0.5 font-bold">
                    <i class="fas fa-check text-[10px]" aria-hidden="true"></i>
                </div>
                <div class="min-w-0">
                    <strong class="text-surface-800 font-bold block text-xs">Pembatalan Batch (Undo {{ (int) config('hris.import.undo_window_days', 7) }} Hari)</strong>
                    <span class="text-surface-500 text-[11px] block mt-0.5 leading-snug">
                        Snapshot sebelum impor tersimpan terenkripsi untuk pembatalan aman melalui Riwayat Impor.
                    </span>
                </div>
            </li>
            <li class="flex items-start gap-2.5">
                <div class="w-5 h-5 rounded-full bg-primary-100 text-primary-700 flex items-center justify-center text-[10px] shrink-0 mt-0.5 font-bold">
                    <i class="fas fa-check text-[10px]" aria-hidden="true"></i>
                </div>
                <div class="min-w-0">
                    <strong class="text-surface-800 font-bold block text-xs">Audit Trail UU PDP No. 27/2022</strong>
                    <span class="text-surface-500 text-[11px] block mt-0.5 leading-snug">
                        Jejak audit mencatat transaksi impor tanpa mengekspos data pribadi mentah.
                    </span>
                </div>
            </li>
        </ul>
    </div>

    <div class="pt-4 border-t border-surface-100 space-y-2.5">
        <a href="{{ route('admin.trainings.index') }}"
            class="w-full py-3 px-4 rounded-xl bg-primary-600 hover:bg-primary-700 active:scale-[0.99] text-white text-xs sm:text-sm font-extrabold transition shadow-md shadow-primary-600/20 flex items-center justify-center gap-2 cursor-pointer">
            <i class="fas fa-graduation-cap text-sm" aria-hidden="true"></i>
            <span>Buka Manajemen Pelatihan</span>
            <i class="fas fa-arrow-right text-xs" aria-hidden="true"></i>
        </a>

        <form action="{{ route('admin.trainings.import.downloadReport') }}" method="POST" target="_blank" class="w-full">
            @csrf
            <input type="hidden" name="token" :value="importToken">
            <x-admin.button type="submit" variant="secondary" icon="fas fa-file-excel" class="w-full">Unduh Laporan Rekapitulasi (.xlsx)</x-admin.button>
        </form>

        <div class="grid grid-cols-2 gap-2.5">
            <x-admin.button href="{{ route('admin.trainings.import.batches.index') }}" variant="soft" size="sm" icon="fas fa-clock-rotate-left">
                Riwayat Impor
            </x-admin.button>
            <x-admin.button type="button" variant="soft" size="sm" icon="fas fa-file-arrow-up" @click="resetToStep1()">
                Impor Berkas Lain
            </x-admin.button>
        </div>
    </div>
</div>
