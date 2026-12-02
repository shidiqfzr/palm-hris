{{--
    Formulir Riwayat Asesmen Kompetensi (tambah dan ubah).
--}}
@props([
    'assessment' => null,
    'employee' => null,
    'employees' => [],
    'action',
    'method' => 'POST'
])

@php
    use App\Models\EmployeeAssessment;

    $fixedEmployee = $employee ?? $assessment?->employee;
    $tanggal = fn (string $field) => old($field, $assessment?->{$field}?->format('Y-m-d') ?? '');
@endphp

<form action="{{ $action }}" method="POST" class="space-y-6">
    @csrf
    @if($method === 'PUT')
        @method('PUT')
    @endif

    <x-admin.form.error-summary />

    <x-admin.form.section number="1" title="Karyawan & Lembaga Asesmen" description="Karyawan peserta asesmen dan lembaga penguji" legend>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            @if ($fixedEmployee)
                <div>
                    <label for="employee_display" class="block text-xs font-bold text-surface-700 mb-1.5">Karyawan</label>
                    <input id="employee_display" type="text" value="{{ $fixedEmployee->nik }} - {{ $fixedEmployee->nama }}" class="w-full px-3.5 py-2.5 bg-surface-100 border border-surface-200 rounded-lg text-xs sm:text-sm font-medium text-surface-600 cursor-not-allowed" readonly>
                    @unless ($assessment)
                        <input type="hidden" name="employee_nik" value="{{ $fixedEmployee->nik }}">
                    @endunless
                </div>
            @else
                <div>
                    <label for="employee_nik" class="block text-xs font-bold text-surface-700 mb-1.5">Pilih Karyawan <span class="text-danger">*</span></label>
                    <x-admin.searchable-select
                        name="employee_nik"
                        :selected="old('employee_nik')"
                        :options="collect($employees)->map(fn ($emp) => ['value' => $emp->nik, 'label' => $emp->nik.' - '.$emp->nama])->values()->all()"
                        placeholder="-- Pilih Karyawan --"
                        searchPlaceholder="Cari nama atau NIK..."
                        icon="fas fa-user"
                        size="form"
                    />
                    @error('employee_nik') <p id="employee_nik-error" class="text-danger-700 text-sm mt-1">{{ $message }}</p> @enderror
                </div>
            @endif

            <x-admin.form.input
                name="lembaga_asesmen"
                label="Lembaga Asesmen"
                maxlength="255"
                placeholder="Contoh: Assessment Center Holding Perkebunan"
                :value="old('lembaga_asesmen', $assessment->lembaga_asesmen ?? 'Assessment Center Holding Perkebunan')"
            />

            @if ($assessment)
                <div class="md:col-span-2">
                    <label for="assessment_snapshot_position_display" class="block text-xs font-bold text-surface-700 mb-1.5">Jabatan &amp; Unit (Saat Asesmen)</label>
                    <input id="assessment_snapshot_position_display" type="text" value="{{ filled($assessment->jabatan) ? ($assessment->jabatan.($assessment->unit_kerja ? ' — '.$assessment->unit_kerja : '')) : 'Belum tercatat di Riwayat Karir' }}" class="w-full px-3.5 py-2.5 bg-surface-100 border border-surface-200 rounded-lg text-xs sm:text-sm font-medium text-surface-600 cursor-not-allowed" readonly>
                    <p class="text-[11px] text-surface-500 mt-1">Snapshot otomatis dari Riwayat Karir pada tanggal pelaksanaan (diperbarui otomatis bila tanggal pelaksanaan diubah).</p>
                </div>
            @else
                <div class="md:col-span-2 text-[11px] text-surface-500">
                    Jabatan, unit kerja, dan RM Band saat asesmen akan diselaraskan otomatis dari Riwayat Karir berdasarkan tanggal pelaksanaan.
                </div>
            @endif
        </div>
    </x-admin.form.section>

    <x-admin.form.section number="2" title="Pelaksanaan, Skor & Masa Berlaku" description="Masa berlaku otomatis terisi +3 tahun apabila dikosongkan">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
            <x-admin.form.input
                type="date"
                name="tanggal_pelaksanaan"
                label="Tanggal Pelaksanaan"
                :value="$tanggal('tanggal_pelaksanaan')"
            />

            <x-admin.form.input
                type="date"
                name="expired_at"
                label="Tanggal Kedaluwarsa"
                hint="Otomatis +3 tahun dari Tanggal Pelaksanaan jika dikosongkan"
                :value="$tanggal('expired_at')"
            />

            <x-admin.form.input
                type="number"
                step="0.01"
                min="0"
                max="{{ EmployeeAssessment::SKOR_MAX }}"
                name="skor"
                label="Skor Asesmen"
                :hint="'Skala 0 sampai '.EmployeeAssessment::SKOR_MAX"
                :value="old('skor', $assessment->skor ?? '')"
            />

            <x-admin.form.select
                name="kategori_hasil"
                label="Kategori Hasil Asesmen"
                placeholder="-- Pilih Kategori Hasil --"
                :options="EmployeeAssessment::kategoriOptions($assessment->kategori_hasil ?? null)"
                :selected="old('kategori_hasil', $assessment->kategori_hasil ?? '')"
            />

            <x-admin.form.input
                name="keterangan_kompetensi"
                label="Keterangan Kompetensi"
                maxlength="100"
                placeholder="Contoh: 14 Kompetensi, Psikotes"
                :value="old('keterangan_kompetensi', $assessment->keterangan_kompetensi ?? '')"
            />

            <div class="md:col-span-3">
                <x-admin.form.textarea
                    name="keterangan"
                    label="Catatan Tambahan"
                    maxlength="5000"
                    placeholder="Catatan tambahan (opsional)"
                    :value="old('keterangan', $assessment->keterangan ?? '')"
                />
            </div>
        </div>
    </x-admin.form.section>

    <x-admin.form.footer
        :cancel-url="route('admin.evaluations.index', ['tab' => 'asesmen'])"
        :submit-label="$assessment ? 'Simpan Perubahan' : 'Simpan Asesmen'"
        note="Skor asesmen bersifat rahasia; perubahan tercatat pada riwayat perubahan tanpa memuat nilainya." />
</form>
