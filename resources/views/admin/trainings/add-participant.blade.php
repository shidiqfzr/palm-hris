@extends('layouts.admin')

@section('content')
    @php
        $participantOptions = $employees->map(fn ($emp) => [
            'nik' => (string) $emp->nik,
            'label' => $emp->nik.' - '.$emp->nama.' ('.$emp->unit_kerja.')',
        ])->values()->all();
        $oldSelectedNiks = array_map('strval', (array) old('employee_niks', []));
    @endphp

    <div class="space-y-6 max-w-5xl mx-auto">
        <x-admin.module-header
            title="Tambah Peserta Pelatihan"
            :subtitle="$training->judul"
            :breadcrumbs="[
                'Core HR',
                ['label' => 'Pelatihan', 'url' => route('admin.trainings.index')],
                ['label' => $training->judul, 'url' => route('admin.trainings.show', $training->id)],
                'Tambah Peserta',
            ]"
        />

        <form action="{{ route('admin.trainings.participants.store', $training->id) }}" method="POST"
            enctype="multipart/form-data" class="space-y-6">
            @csrf

            <x-admin.form.error-summary />

            <x-admin.form.section number="1" title="Pilih Karyawan Peserta" description="Posisi jabatan, unit kerja, dan RM Band peserta pada tanggal pelatihan akan dicatat otomatis" legend>
                {{-- Pilih Karyawan (plantation-green searchable multi-select) --}}
                <div x-data="{
                        open: false,
                        query: '',
                        selected: @js($oldSelectedNiks),
                        options: @js($participantOptions),
                        get filtered() {
                            const tokens = this.query.trim().toLowerCase().split(/\s+/).filter(Boolean);
                            if (tokens.length === 0) return this.options;
                            return this.options.filter(o => {
                                const label = o.label.toLowerCase();
                                return tokens.every(tok => label.includes(tok));
                            });
                        },
                        isSelected(nik) {
                            return this.selected.includes(String(nik));
                        },
                        toggle(nik) {
                            const key = String(nik);
                            if (this.isSelected(key)) {
                                this.selected = this.selected.filter(item => item !== key);
                            } else {
                                this.selected.push(key);
                            }
                        },
                        labelFor(nik) {
                            const found = this.options.find(o => o.nik === String(nik));
                            return found ? found.label : String(nik);
                        }
                    }"
                    @keydown.escape="if (open) { open = false; $nextTick(() => $refs.pickerInput?.focus()); }"
                    @click.outside="open = false">
                    <label for="employee_niks_search" class="block text-xs font-semibold text-surface-700 mb-1.5">
                        Karyawan Peserta <span class="text-danger">*</span>
                    </label>

                    <template x-for="nik in selected" :key="'hidden-' + nik">
                        <input type="hidden" name="employee_niks[]" :value="nik">
                    </template>

                    <div class="relative">
                        <div class="min-h-[44px] w-full px-3 py-2 bg-surface-50/70 border border-surface-300 rounded-xl focus-within:bg-white focus-within:ring-2 focus-within:ring-primary-100 focus-within:border-primary-600 transition flex flex-wrap items-center gap-1.5"
                            @click="open = true; $nextTick(() => $refs.pickerInput?.focus())">
                            <template x-for="nik in selected" :key="'chip-' + nik">
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-xs font-semibold bg-primary-50 text-primary-800 border border-primary-200">
                                    <span x-text="labelFor(nik)"></span>
                                    <button type="button"
                                        @click.stop="toggle(nik)"
                                        aria-label="Hapus pilihan"
                                        class="text-primary-600 hover:text-danger cursor-pointer rounded focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500">
                                        <i class="fas fa-times text-[10px]" aria-hidden="true"></i>
                                    </button>
                                </span>
                            </template>
                            <input id="employee_niks_search"
                                x-ref="pickerInput"
                                type="text"
                                x-model="query"
                                @focus="open = true"
                                placeholder="Ketik NIK, nama, atau unit kerja..."
                                class="flex-1 min-w-44 bg-transparent text-xs sm:text-sm text-surface-800 placeholder-surface-400 focus:outline-none focus-visible:ring-0 py-0.5">
                        </div>

                        <div x-show="open"
                            x-cloak
                            x-transition:enter="transition ease-out duration-100"
                            x-transition:enter-start="opacity-0 -translate-y-1 scale-95"
                            x-transition:enter-end="opacity-100 translate-y-0 scale-100"
                            class="absolute left-0 right-0 mt-1.5 z-40 rounded-xl bg-white border border-surface-200 shadow-xl ring-1 ring-surface-900/5 overflow-hidden">
                            <ul role="listbox" aria-multiselectable="true" aria-label="Pilih Karyawan" class="max-h-60 overflow-y-auto py-1 scrollbar-soft divide-y divide-surface-50">
                                <template x-for="opt in filtered" :key="opt.nik">
                                    <li role="option"
                                        :aria-selected="isSelected(opt.nik).toString()"
                                        @click="toggle(opt.nik)"
                                        class="px-3.5 py-2 text-xs sm:text-sm cursor-pointer transition flex items-center justify-between gap-2"
                                        :class="isSelected(opt.nik)
                                            ? 'bg-primary-100/70 text-primary-900 font-semibold'
                                            : 'text-surface-700 hover:bg-primary-50 hover:text-primary-800'">
                                        <span class="truncate" x-text="opt.label"></span>
                                        <i x-show="isSelected(opt.nik)" class="fas fa-check text-primary-600 text-xs shrink-0" aria-hidden="true"></i>
                                    </li>
                                </template>
                                <li x-show="filtered.length === 0" class="px-3.5 py-4 text-center text-xs text-surface-500">
                                    Tidak ada karyawan yang cocok.
                                </li>
                            </ul>
                        </div>
                    </div>
                    @error('employee_niks')
                        <p class="text-xs text-danger-700 mt-1">{{ $message }}</p>
                    @enderror
                </div>
            </x-admin.form.section>

            <x-admin.form.section number="2" title="Sertifikat & Rincian Peserta (Opsional)" description="Bukti kelulusan disimpan pada penyimpanan privat yang hanya dapat diakses melalui otorisasi resmi">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div class="md:col-span-2">
                        <x-admin.file-upload
                            name="sertifikat"
                            id="sertifikat"
                            error-key="sertifikat"
                            label="Unggah Sertifikat Kolektif / Awal"
                            helper="(Opsional, PDF, JPG, PNG Maks. 5 MB)"
                            empty-text="Belum ada berkas sertifikat dipilih"
                            icon="fas fa-certificate"
                            icon-active="text-primary-600"
                            accept="application/pdf,image/jpeg,image/png"
                        />
                    </div>
                    <x-admin.form.input type="number" min="0" max="{{ \App\Models\Training::BIAYA_MAX }}" name="biaya_pelatihan" label="Biaya Pelatihan per Peserta (Rp)" placeholder="Kosongkan jika biaya global" />
                    <x-admin.form.input type="number" min="0" max="{{ \App\Models\Training::BIAYA_MAX }}" name="biaya_tiket" label="Biaya Tiket per Peserta (Rp)" placeholder="Kosongkan jika biaya global" />
                </div>
            </x-admin.form.section>

            <x-admin.form.footer
                :cancel-url="route('admin.trainings.show', $training->id)"
                submit-label="Simpan Peserta"
                note="Penambahan peserta otomatis menghitung ulang Man Hours dan tercatat di jejak audit." />
        </form>
    </div>
@endsection
