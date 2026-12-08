@extends('layouts.admin')

@section('content')
    @php
        $participantOptions = $employees->map(fn ($emp) => [
            'nik' => (string) $emp->nik,
            'label' => $emp->nik.' - '.$emp->nama,
        ])->values()->all();
        $oldSelectedNiks = array_map('strval', (array) old('employee_niks', []));
    @endphp
    <div class="max-w-5xl mx-auto p-6 bg-white rounded-xl shadow-xs border border-surface-200 space-y-8">
        <h1 class="text-2xl font-bold text-center text-surface-800">Tambah Peserta ke: {{ $training->judul }}</h1>

        <form action="{{ route('admin.trainings.participants.store', $training->id) }}" method="POST"
            enctype="multipart/form-data" class="space-y-6">
            @csrf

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
                <label for="employee_niks_search" class="block text-sm font-semibold text-surface-700 mb-2">Pilih Karyawan</label>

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
                            placeholder="Pilih beberapa karyawan..."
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
                    <p class="text-sm text-danger mt-1">{{ $message }}</p>
                @enderror
            </div>

            <!-- Upload Sertifikat -->
            <div>
                <label for="sertifikat" class="block text-sm font-medium text-surface-700 mb-1">Upload Sertifikat <span
                        class="text-surface-500">(Opsional)</span></label>
                <input type="file" name="sertifikat" id="sertifikat" accept="application/pdf,image/*"
                    class="w-full px-3 py-2 border border-surface-300 rounded-lg shadow-2xs focus:outline-none focus:ring-2 focus:ring-primary-100 focus:border-primary-600 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-semibold file:bg-primary-50 file:text-primary-700 hover:file:bg-primary-100">
                <p class="text-xs text-surface-500 mt-1">Format yang didukung: PDF, JPG, PNG.</p>
                @error('sertifikat')
                    <p class="text-sm text-danger mt-1">{{ $message }}</p>
                @enderror
            </div>

            <!-- Tombol Aksi -->
            <div class="flex justify-end space-x-3">
                <a href="{{ route('admin.trainings.show', $training->id) }}"
                    class="bg-surface-100 text-surface-700 border border-surface-200 px-4 py-2 rounded-lg text-sm font-semibold hover:bg-surface-200 transition">Batal</a>
                <button type="submit" class="bg-primary-600 text-white px-4 py-2 rounded-lg text-sm font-semibold hover:bg-primary-700 transition cursor-pointer">Simpan</button>
            </div>
        </form>
    </div>
@endsection
