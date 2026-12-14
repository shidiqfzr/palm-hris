@php
    $guideColumns = collect($dictionaryCategories)->flatMap(fn ($category) => $category['columns']);
    $guideTotal = $guideColumns->count();
    $guideMandatory = $guideColumns->where('is_mandatory', true)->count();
@endphp
<div class="lg:col-span-5 bg-white rounded-2xl border border-surface-200/80 p-6 shadow-xs flex flex-col justify-between space-y-4 h-full">
    <div>
        <div class="border-b border-surface-100 pb-3.5">
            <h3 class="text-base font-extrabold text-surface-900 flex items-center gap-2">
                <i class="fas fa-shield-halved text-primary-600" aria-hidden="true"></i>
                <span>Tata Kelola L&amp;D &amp; Spesifikasi</span>
            </h3>
            <p class="text-xs text-surface-500 mt-0.5 leading-relaxed">
                Pedoman Tata Kelola SDM &amp; Standar Pelatihan PTPN IV Regional V.
            </p>
        </div>

        <div class="grid grid-cols-2 gap-3 my-3.5">
            <div class="p-3 bg-surface-50 border border-surface-200/70 rounded-xl">
                <span class="text-[10px] uppercase font-bold text-surface-500 tracking-wider block">Template Baku</span>
                <div class="flex items-baseline gap-1 mt-0.5">
                    <span class="text-lg font-black text-surface-900">{{ $guideTotal }}</span>
                    <span class="text-xs font-bold text-surface-500">Kolom</span>
                </div>
                <span class="text-[11px] text-surface-500 mt-0.5 block">{{ $guideMandatory }} wajib &bull; {{ $guideTotal - $guideMandatory }} opsional</span>
            </div>
            <div class="p-3 bg-primary-50/60 border border-primary-200/60 rounded-xl">
                <span class="text-[10px] uppercase font-bold text-primary-700 tracking-wider block">Format Didukung</span>
                <div class="flex items-baseline gap-1 mt-0.5">
                    <span class="text-lg font-black text-primary-950">2</span>
                    <span class="text-xs font-bold text-primary-700">Tata Letak</span>
                </div>
                <span class="text-[11px] text-primary-700 mt-0.5 block">Template Baku &amp; Diklat 30 Kolom</span>
            </div>
        </div>

        <ul class="text-xs text-surface-600 space-y-2.5 leading-relaxed">
            <li class="flex items-start gap-2.5">
                <div class="w-5 h-5 rounded-full bg-primary-100 text-primary-700 flex items-center justify-center text-[10px] shrink-0 mt-0.5 font-bold">1</div>
                <div class="min-w-0">
                    <strong class="text-surface-800 font-bold">Deteksi Format Otomatis:</strong>
                    <span class="text-surface-500 block text-[11px] mt-0.5">Mengenali Template Baku PALM maupun sheet Laporan Diklat Holding (30 kolom A–AD) tanpa perlu ubah header.</span>
                </div>
            </li>
            <li class="flex items-start gap-2.5">
                <div class="w-5 h-5 rounded-full bg-primary-100 text-primary-700 flex items-center justify-center text-[10px] shrink-0 mt-0.5 font-bold">2</div>
                <div class="min-w-0">
                    <strong class="text-surface-800 font-bold">Normalisasi Cerdas &amp; Hari Efektif:</strong>
                    <span class="text-surface-500 block text-[11px] mt-0.5">Mengurai notasi ilmiah NIK, rentang tanggal Indonesia, multi-tahap PLDP, kode bidang (<code class="font-mono">UMUM &rarr; UMU</code>), serta klasifikasi PLDP/Askep/RSPO otomatis.</span>
                </div>
            </li>
            <li class="flex items-start gap-2.5">
                <div class="w-5 h-5 rounded-full bg-primary-100 text-primary-700 flex items-center justify-center text-[10px] shrink-0 mt-0.5 font-bold">3</div>
                <div class="min-w-0">
                    <strong class="text-surface-800 font-bold">Pratinjau Diff &amp; Snapshot Posisi:</strong>
                    <span class="text-surface-500 block text-[11px] mt-0.5">NIK wajib 8 digit dan terdaftar pada data karyawan; jabatan, unit, dan RM Band peserta saat pelatihan diturunkan otomatis dari Riwayat Karir.</span>
                </div>
            </li>
            <li class="flex items-start gap-2.5">
                <div class="w-5 h-5 rounded-full bg-primary-100 text-primary-700 flex items-center justify-center text-[10px] shrink-0 mt-0.5 font-bold">4</div>
                <div class="min-w-0">
                    <strong class="text-surface-800 font-bold">Audit Trail UU PDP &amp; Pembatalan {{ (int) config('hris.import.undo_window_days', 7) }} Hari:</strong>
                    <span class="text-surface-500 block text-[11px] mt-0.5">NIK disamarkan pada tampilan pratinjau dan seluruh batch dapat dibatalkan secara atomik dalam {{ (int) config('hris.import.undo_window_days', 7) }} hari.</span>
                </div>
            </li>
        </ul>
    </div>
</div>
