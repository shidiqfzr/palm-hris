{{--
    Shared CTA action buttons for Manajemen Karyawan pages (Daftar Karyawan & Rekap Bulanan Bezetting).
--}}
<a href="{{ route('admin.employees.import.page') }}"
    class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl border border-surface-200 bg-white text-surface-700 hover:bg-surface-50 hover:text-surface-900 text-xs sm:text-sm font-semibold transition shadow-xs cursor-pointer">
    <i class="fas fa-file-arrow-up text-primary-600 text-xs" aria-hidden="true"></i>
    <span>Impor Excel</span>
</a>

<a href="{{ route('admin.employees.create') }}"
    class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-primary-600 hover:bg-primary-700 text-white text-xs sm:text-sm font-semibold transition shadow-sm hover:shadow">
    <i class="fas fa-plus text-xs" aria-hidden="true"></i>
    <span>Tambah Karyawan</span>
</a>
