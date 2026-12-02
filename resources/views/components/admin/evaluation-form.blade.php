{{--
    Formulir Evaluasi Kinerja & 9-Box Tahunan (tambah dan ubah).
    Bidang Tugas diturunkan otomatis dari Master Formasi jabatan karyawan (DOMAIN.md §3.6 & §4.3).
--}}
@props([
    'evaluation' => null,
    'employee' => null,
    'employees' => [],
    'bidangByNik' => [],
    'action',
    'method' => 'POST'
])

@php
    use App\Models\Evaluation;
    use App\Services\ManPowerPlanningService;

    $fixedEmployee = $employee ?? $evaluation?->employee;
    $derivedBidang = $evaluation
        ? $evaluation->bidang_tugas
        : ($fixedEmployee ? app(ManPowerPlanningService::class)->determineBidang($fixedEmployee) : null);
    $resolvedBidangByNik = ! empty($bidangByNik)
        ? $bidangByNik
        : collect($employees)->mapWithKeys(function ($emp) {
            return [$emp->nik => app(ManPowerPlanningService::class)->determineBidang($emp)];
        })->all();
@endphp

<form action="{{ $action }}" method="POST" class="space-y-6">
    @csrf
    @if($method === 'PUT')
        @method('PUT')
    @endif

    <x-admin.form.error-summary />

    <x-admin.form.section number="1" title="Karyawan & Periode Penilaian" description="Karyawan aktif, tahun evaluasi, dan sistem penilaian kinerja" legend>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            @if ($fixedEmployee)
                <div>
                    <label for="employee_display" class="block text-xs font-bold text-surface-700 mb-1.5">Karyawan</label>
                    <input id="employee_display" type="text" value="{{ $fixedEmployee->nik }} - {{ $fixedEmployee->nama }}" class="w-full px-3.5 py-2.5 bg-surface-100 border border-surface-200 rounded-lg text-xs sm:text-sm font-medium text-surface-600 cursor-not-allowed" readonly>
                    @unless ($evaluation)
                        <input type="hidden" name="employee_nik" value="{{ $fixedEmployee->nik }}">
                    @endunless
                </div>

                <div>
                    <label for="bidang_display" class="block text-xs font-bold text-surface-700 mb-1.5">Bidang Tugas</label>
                    <input id="bidang_display" type="text" value="{{ $derivedBidang ?: '-' }}" class="w-full px-3.5 py-2.5 bg-surface-100 border border-surface-200 rounded-lg text-xs sm:text-sm font-medium text-surface-600 cursor-not-allowed" readonly>
                    <p class="text-[11px] text-surface-500 mt-1">Diturunkan otomatis dari Riwayat Karir dan Master Formasi sesuai tahun penilaian.</p>
                </div>

                @if ($evaluation)
                    <div class="md:col-span-2">
                        <label for="snapshot_position_display" class="block text-xs font-bold text-surface-700 mb-1.5">Jabatan &amp; Unit (Periode {{ $evaluation->tahun }})</label>
                        <input id="snapshot_position_display" type="text" value="{{ filled($evaluation->jabatan) ? ($evaluation->jabatan.($evaluation->unit_kerja ? ' — '.$evaluation->unit_kerja : '')) : 'Belum tercatat di Riwayat Karir' }}" class="w-full px-3.5 py-2.5 bg-surface-100 border border-surface-200 rounded-lg text-xs sm:text-sm font-medium text-surface-600 cursor-not-allowed" readonly>
                        <p class="text-[11px] text-surface-500 mt-1">Snapshot otomatis dari Riwayat Karir pada tahun evaluasi (diperbarui otomatis bila tahun evaluasi diubah).</p>
                    </div>
                @endif
            @else
                <div
                    class="md:col-span-2 grid grid-cols-1 md:grid-cols-2 gap-6"
                    x-data="{
                        selectedNik: @js((string) old('employee_nik', '')),
                        bidangMap: @js($resolvedBidangByNik),
                        get selectedBidang() {
                            return this.selectedNik ? (this.bidangMap[this.selectedNik] || '') : '';
                        }
                    }"
                >
                    <div @change="if ($event instanceof CustomEvent && typeof $event.detail === 'string') selectedNik = $event.detail">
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

                    <div>
                        <label for="bidang_display" class="block text-xs font-bold text-surface-700 mb-1.5">Bidang Tugas</label>
                        <input
                            id="bidang_display"
                            type="text"
                            readonly
                            placeholder="Terisi otomatis..."
                            :value="selectedBidang"
                            aria-describedby="bidang_display_hint"
                            class="w-full px-3.5 py-2.5 border rounded-lg text-xs sm:text-sm font-medium transition-colors cursor-not-allowed focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500"
                            :class="selectedBidang ? 'bg-primary-50/30 border-primary-200 text-primary-900 font-semibold' : 'bg-surface-100 border-surface-200 text-surface-600'"
                        >
                        <p id="bidang_display_hint" class="text-[11px] text-surface-500 mt-1">
                            <span x-show="!selectedBidang">Terisi otomatis setelah karyawan dipilih.</span>
                            <span x-show="selectedBidang" x-cloak>Pratinjau bidang terkini; jabatan, unit, RM Band, dan bidang historis diselaraskan otomatis dari Riwayat Karir sesuai tahun penilaian.</span>
                        </p>
                    </div>
                </div>
            @endif

            <x-admin.form.input
                type="number"
                name="tahun"
                label="Tahun Penilaian"
                min="{{ Evaluation::TAHUN_MIN }}"
                max="{{ Evaluation::TAHUN_MAX }}"
                required
                :value="old('tahun', $evaluation->tahun ?? date('Y'))"
                hint="Satu karyawan memiliki maksimal satu catatan evaluasi per tahun"
            />

            <x-admin.form.select
                name="sistem_kinerja"
                label="Sistem Kinerja"
                required
                :options="Evaluation::SISTEM_KINERJA"
                :selected="old('sistem_kinerja', $evaluation->sistem_kinerja ?? 'APMS')"
                hint="SMK-BK (2022–2024) atau APMS (2025 dst.)"
            />
        </div>
    </x-admin.form.section>

    <x-admin.form.section number="2" title="Capaian Kinerja, CLI & Matriks Talenta (9-Box)" description="Skor kinerja tahunan, Performance Rating, skor potensi CLI, dan kuadran 9-Box">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <x-admin.form.input
                type="number"
                step="0.01"
                min="0"
                max="{{ Evaluation::SKOR_KINERJA_MAX }}"
                name="skor_smkbk_9box"
                label="Skor Kinerja (SMK-BK / APMS)"
                :hint="'Skala 0 sampai '.Evaluation::SKOR_KINERJA_MAX"
                :value="old('skor_smkbk_9box', $evaluation->skor_smkbk_9box ?? '')"
            />

            <x-admin.form.select
                name="performance_rating"
                label="Performance Rating"
                placeholder="-- Pilih Rating --"
                :options="Evaluation::ratingOptions($evaluation->performance_rating ?? null)"
                :selected="old('performance_rating', $evaluation->performance_rating ?? '')"
            />

            <x-admin.form.input
                type="number"
                step="0.01"
                min="0"
                max="{{ Evaluation::SKOR_CLI_MAX }}"
                name="skor_cli_9box"
                label="Skor CLI (Potensi)"
                :hint="'Skala 0 sampai '.Evaluation::SKOR_CLI_MAX"
                :value="old('skor_cli_9box', $evaluation->skor_cli_9box ?? '')"
            />

            <x-admin.form.select
                name="kategori_9box"
                label="Kategori 9-Box"
                placeholder="-- Belum Dikategorikan --"
                hint="Taksonomi matriks talenta Holding Perkebunan"
                :options="Evaluation::boxOptions($evaluation->kategori_9box ?? null)"
                :selected="old('kategori_9box', $evaluation->kategori_9box ?? '')"
            />

            <div class="md:col-span-2">
                <x-admin.form.textarea
                    name="keterangan"
                    label="Catatan Penilaian"
                    maxlength="5000"
                    placeholder="Catatan tambahan (opsional)"
                    :value="old('keterangan', $evaluation->keterangan ?? '')"
                />
            </div>
        </div>
    </x-admin.form.section>

    <x-admin.form.footer
        :cancel-url="route('admin.evaluations.index')"
        :submit-label="$evaluation ? 'Simpan Perubahan' : 'Simpan Evaluasi'"
        note="Skor penilaian bersifat rahasia; perubahan tercatat pada riwayat perubahan tanpa memuat nilainya." />
</form>
