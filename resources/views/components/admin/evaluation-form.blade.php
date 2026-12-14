{{--
    Formulir Evaluasi Kinerja & 9-Box Tahunan (tambah dan ubah).
    Bidang Tugas diturunkan otomatis dari Master Formasi jabatan karyawan (DOMAIN.md §3.6 & §4.3).
--}}
@props([
    'evaluation' => null,
    'employee' => null,
    'employees' => [],
    'bidangByNik' => [],
    'derivedBidang' => null,
    'action',
    'method' => 'POST'
])

@php
    use App\Models\Evaluation;

    $fixedEmployee = $employee ?? $evaluation?->employee;
    $resolvedDerivedBidang = $evaluation ? $evaluation->bidang_tugas : $derivedBidang;
    $resolvedBidangByNik = $bidangByNik;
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
                    <label for="bidang_display" class="block text-xs font-bold text-surface-700 mb-1.5">Bidang Fungsional</label>
                    <input id="bidang_display" type="text" value="{{ $resolvedDerivedBidang ?: '-' }}" class="w-full px-3.5 py-2.5 bg-surface-100 border border-surface-200 rounded-lg text-xs sm:text-sm font-medium text-surface-600 cursor-not-allowed" readonly>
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
                        <label for="bidang_display" class="block text-xs font-bold text-surface-700 mb-1.5">Bidang Fungsional</label>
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

    <x-admin.form.section number="2" title="Capaian Kinerja, CLI & Matriks Talenta (9-Box)" description="Skor kinerja tahunan, Performance Rating, kalkulator CLI, dan pemetaan otomatis kuadran 9-Box">
        <div
            class="grid grid-cols-1 md:grid-cols-2 gap-6"
            x-data="{
                perfScore: @js((string) old('skor_smkbk_9box', $evaluation->skor_smkbk_9box ?? '')),
                cliScore: @js((string) old('skor_cli_9box', $evaluation->skor_cli_9box ?? '')),
                showCliCalc: @js(old('cli_inti') !== null || old('cli_kepemimpinan') !== null || old('cli_manajerial') !== null || old('cli_spesifik') !== null),
                cliInti: @js((string) old('cli_inti', '')),
                cliKep: @js((string) old('cli_kepemimpinan', '')),
                cliMan: @js((string) old('cli_manajerial', '')),
                cliSpe: @js((string) old('cli_spesifik', '')),
                band(val) {
                    if (val === '' || val === null || Number.isNaN(Number(val))) return null;
                    const n = Number(val);
                    if (n < 70) return 'low';
                    if (n <= 85) return 'mid';
                    return 'high';
                },
                get cliBreakdown() {
                    const vals = [this.cliInti, this.cliKep, this.cliMan, this.cliSpe];
                    if (vals.some(v => v === '' || v === null || Number.isNaN(Number(v)))) {
                        return null;
                    }
                    const soft = (Number(this.cliInti) + Number(this.cliKep) + Number(this.cliMan)) / 3;
                    const hard = Number(this.cliSpe);
                    const total = (soft * 0.70) + (hard * 0.30);
                    return {
                        soft: soft.toFixed(2),
                        hard: hard.toFixed(2),
                        total: total.toFixed(2),
                    };
                },
                applyCliCalculator() {
                    if (!this.cliBreakdown) return;
                    this.cliScore = this.cliBreakdown.total;
                },
                get computedBox() {
                    const p = this.band(this.perfScore);
                    const c = this.band(this.cliScore);
                    if (!p || !c) return null;
                    const map = {
                        high: { low: { roman: 'V', category: 'Sleeping Tiger', meaning: 'Kinerja Rendah, Potensi Tinggi' }, mid: { roman: 'II', category: 'Promotable', meaning: 'Kinerja Sedang, Potensi Tinggi' }, high: { roman: 'I', category: 'High Potential', meaning: 'Kinerja Tinggi, Potensi Tinggi' } },
                        mid:  { low: { roman: 'VI', category: 'Sleeping Tiger', meaning: 'Kinerja Rendah, Potensi Sedang' }, mid: { roman: 'IV', category: 'Promotable', meaning: 'Kinerja Sedang, Potensi Sedang' }, high: { roman: 'III', category: 'Promotable', meaning: 'Kinerja Tinggi, Potensi Sedang' } },
                        low:  { low: { roman: 'IX', category: 'Unfit', meaning: 'Kinerja Rendah, Potensi Rendah' }, mid: { roman: 'VIII', category: 'Solid Contributor', meaning: 'Kinerja Sedang, Potensi Rendah' }, high: { roman: 'VII', category: 'Solid Contributor', meaning: 'Kinerja Tinggi, Potensi Rendah' } },
                    };
                    return map[c][p];
                },
                get computedCategory() {
                    return this.computedBox ? this.computedBox.category : '';
                }
            }"
        >
            <x-admin.form.input
                type="number"
                step="0.01"
                min="0"
                max="{{ Evaluation::SKOR_KINERJA_MAX }}"
                name="skor_smkbk_9box"
                label="Skor Kinerja (SMK-BK / APMS)"
                :hint="'Skala 0 sampai '.Evaluation::SKOR_KINERJA_MAX.' (< 70 Rendah, 70–85 Sedang, > 85 Tinggi)'"
                :value="old('skor_smkbk_9box', $evaluation->skor_smkbk_9box ?? '')"
                x-model="perfScore"
            />

            <x-admin.form.select
                name="performance_rating"
                label="Performance Rating"
                placeholder="-- Pilih Rating --"
                :options="Evaluation::ratingOptions($evaluation->performance_rating ?? null)"
                :selected="old('performance_rating', $evaluation->performance_rating ?? '')"
            />

            <div>
                <x-admin.form.input
                    type="number"
                    step="0.01"
                    min="0"
                    max="{{ Evaluation::SKOR_CLI_MAX }}"
                    name="skor_cli_9box"
                    label="Skor CLI (Potensi)"
                    :hint="'Skala 0 sampai '.Evaluation::SKOR_CLI_MAX.' (< 70 Rendah, 70–85 Sedang, > 85 Tinggi)'"
                    :value="old('skor_cli_9box', $evaluation->skor_cli_9box ?? '')"
                    x-model="cliScore"
                >
                    <x-slot:headerRight>
                        <button
                            type="button"
                            @click="showCliCalc = !showCliCalc"
                            class="text-[11px] font-semibold text-primary-700 hover:text-primary-800 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 rounded"
                        >
                            <i class="fas fa-calculator mr-1" aria-hidden="true"></i>
                            <span x-text="showCliCalc ? 'Tutup Kalkulator CLI' : 'Kalkulator CLI (70/30)'"></span>
                        </button>
                    </x-slot:headerRight>
                </x-admin.form.input>

                {{-- Kalkulator Opsional Komponen CLI (70% Soft + 30% Hard) --}}
                <div x-show="showCliCalc" x-cloak class="mt-3 rounded-xl border border-primary-200/80 bg-primary-50/40 p-3.5 space-y-3">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-[11px] font-bold text-primary-900">Kalkulator CLI Holding (Soft 70% + Hard 30%)</span>
                        <span class="text-[11px] font-mono text-primary-800" x-show="cliBreakdown" x-text="'CLI = ' + (cliBreakdown?.total ?? '–')"></span>
                    </div>
                    <div class="grid grid-cols-2 gap-2.5">
                        <div>
                            <label for="cli_inti" class="block text-[10px] font-semibold text-surface-700 mb-1">Inti</label>
                            <input id="cli_inti" name="cli_inti" type="number" step="0.01" min="0" max="100" x-model="cliInti" @input="applyCliCalculator()" placeholder="0–100" class="w-full px-2.5 py-1.5 bg-white border border-surface-200 rounded-lg text-xs font-mono text-surface-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500/30">
                        </div>
                        <div>
                            <label for="cli_kepemimpinan" class="block text-[10px] font-semibold text-surface-700 mb-1">Kepemimpinan</label>
                            <input id="cli_kepemimpinan" name="cli_kepemimpinan" type="number" step="0.01" min="0" max="100" x-model="cliKep" @input="applyCliCalculator()" placeholder="0–100" class="w-full px-2.5 py-1.5 bg-white border border-surface-200 rounded-lg text-xs font-mono text-surface-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500/30">
                        </div>
                        <div>
                            <label for="cli_manajerial" class="block text-[10px] font-semibold text-surface-700 mb-1">Manajerial</label>
                            <input id="cli_manajerial" name="cli_manajerial" type="number" step="0.01" min="0" max="100" x-model="cliMan" @input="applyCliCalculator()" placeholder="0–100" class="w-full px-2.5 py-1.5 bg-white border border-surface-200 rounded-lg text-xs font-mono text-surface-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500/30">
                        </div>
                        <div>
                            <label for="cli_spesifik" class="block text-[10px] font-semibold text-surface-700 mb-1">Spesifik (Hard 30%)</label>
                            <input id="cli_spesifik" name="cli_spesifik" type="number" step="0.01" min="0" max="100" x-model="cliSpe" @input="applyCliCalculator()" placeholder="0–100" class="w-full px-2.5 py-1.5 bg-white border border-surface-200 rounded-lg text-xs font-mono text-surface-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500/30">
                        </div>
                    </div>
                    <p class="text-[10px] text-surface-600">
                        Soft Competency = (Inti + Kepemimpinan + Manajerial) / 3 (<span class="font-mono" x-text="cliBreakdown ? cliBreakdown.soft : '–'"></span>);
                        Hard Competency = Spesifik (<span class="font-mono" x-text="cliBreakdown ? cliBreakdown.hard : '–'"></span>).
                    </p>
                </div>
            </div>

            <div>
                <label class="block text-xs font-bold text-surface-700 mb-1.5">Kategori &amp; Kuadran 9-Box (Otomatis)</label>
                <input type="hidden" name="kategori_9box" :value="computedCategory">
                <div class="w-full px-3.5 py-2.5 rounded-lg border text-xs sm:text-sm transition-colors"
                    :class="computedBox ? 'bg-primary-50/40 border-primary-200 text-primary-950' : 'bg-surface-100 border-surface-200 text-surface-600'">
                    <template x-if="computedBox">
                        <div class="flex items-center justify-between gap-2">
                            <div>
                                <span class="font-extrabold" x-text="'Kotak ' + computedBox.roman + ' — ' + computedBox.category"></span>
                                <span class="block text-[11px] text-surface-600 mt-0.5" x-text="computedBox.meaning"></span>
                            </div>
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-primary-100 text-primary-800 border border-primary-200 shrink-0" x-text="'Kotak ' + computedBox.roman"></span>
                        </div>
                    </template>
                    <template x-if="!computedBox">
                        <div>
                            <span class="font-semibold text-surface-700">N/A (Belum Terpetakan)</span>
                            <span class="block text-[11px] text-surface-500 mt-0.5">Lengkapi Skor Kinerja dan Skor CLI untuk memetakan kuadran I–IX otomatis.</span>
                        </div>
                    </template>
                </div>
                <p class="text-[10px] text-surface-500 mt-1">Dihitung otomatis dari Skor Kinerja &amp; Skor CLI sesuai standar Holding Perkebunan.</p>
                @error('kategori_9box') <p id="kategori_9box-error" class="text-danger-700 text-sm mt-1">{{ $message }}</p> @enderror
            </div>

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
