@extends('layouts.admin')

@section('content')
    @php
        $activeTab = request('tab') === 'asesmen' ? 'asesmen' : 'evaluasi';
        $unresolvedTotal = (int) ($unresolvedEvaluations ?? 0) + (int) ($unresolvedAssessments ?? 0);
    @endphp

    <div class="space-y-6" x-data="{
        tab: '{{ $activeTab }}',
        syncModalOpen: false,
        setTab(next) {
            this.tab = next;
            const url = next === 'asesmen'
                ? '{{ route('admin.evaluations.index', ['tab' => 'asesmen']) }}'
                : '{{ route('admin.evaluations.index') }}';
            history.replaceState(null, '', url);
        },
        tabKeys(event) {
            const keys = ['ArrowLeft', 'ArrowRight', 'Home', 'End'];
            if (! keys.includes(event.key)) return;
            event.preventDefault();
            const order = ['evaluasi', 'asesmen'];
            let idx = order.indexOf(this.tab);
            if (event.key === 'Home') idx = 0;
            else if (event.key === 'End') idx = order.length - 1;
            else if (event.key === 'ArrowRight') idx = (idx + 1) % order.length;
            else if (event.key === 'ArrowLeft') idx = (idx - 1 + order.length) % order.length;
            const next = order[idx];
            this.setTab(next);
            this.$nextTick(() => document.getElementById('tab-' + next)?.focus());
        }
    }">
        <x-admin.module-header
            title="Manajemen Penilaian"
            subtitle="Kelola evaluasi kinerja tahunan (SMK-BK/APMS, 9-Box) dan riwayat asesmen kompetensi karyawan."
            :breadcrumbs="['Core HR', 'Penilaian']"
        >
            @can(\App\Support\HrisPermission::PENILAIAN_MANAGE)
                <button type="button"
                    @click="syncModalOpen = true"
                    class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl border border-surface-200 bg-white text-surface-700 hover:bg-surface-50 hover:text-surface-900 text-xs sm:text-sm font-semibold transition shadow-xs cursor-pointer">
                    <i class="fas fa-arrows-rotate text-primary-600 text-xs" aria-hidden="true"></i>
                    <span>Sinkronkan Riwayat</span>
                    @if ($unresolvedTotal > 0)
                        <span class="px-1.5 py-0.5 rounded-full text-[11px] font-bold bg-warning-100 text-warning-800 border border-warning-200 tabular-nums">
                            {{ number_format($unresolvedTotal, 0, ',', '.') }}
                        </span>
                    @endif
                </button>
            @endcan

            <a href="{{ route('admin.evaluations.import') }}"
                class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl border border-surface-200 bg-white text-surface-700 hover:bg-surface-50 hover:text-surface-900 text-xs sm:text-sm font-semibold transition shadow-xs cursor-pointer">
                <i class="fas fa-file-arrow-up text-primary-600 text-xs" aria-hidden="true"></i>
                <span>Impor Excel</span>
            </a>

            <a href="{{ route('admin.evaluations.create') }}"
                x-show="tab === 'evaluasi'"
                class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-primary-600 hover:bg-primary-700 text-white text-xs sm:text-sm font-semibold transition shadow-sm hover:shadow">
                <i class="fas fa-plus text-xs" aria-hidden="true"></i>
                <span>Tambah Evaluasi</span>
            </a>

            <a href="{{ route('admin.assessments.create') }}"
                x-show="tab === 'asesmen'"
                x-cloak
                class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-primary-600 hover:bg-primary-700 text-white text-xs sm:text-sm font-semibold transition shadow-sm hover:shadow">
                <i class="fas fa-plus text-xs" aria-hidden="true"></i>
                <span>Tambah Asesmen</span>
            </a>
        </x-admin.module-header>

        <x-admin.flash />

        {{-- Underline tabs matching Mutasi module (DESIGN.md §7.4) --}}
        <div class="border-b border-surface-200">
            <div role="tablist" aria-label="Kategori Penilaian" @keydown="tabKeys($event)" class="-mb-px flex gap-6 sm:gap-8 overflow-x-auto">
                <button
                    type="button"
                    id="tab-evaluasi"
                    role="tab"
                    aria-controls="panel-evaluasi"
                    :aria-selected="(tab === 'evaluasi').toString()"
                    :tabindex="tab === 'evaluasi' ? 0 : -1"
                    @click="setTab('evaluasi')"
                    :class="tab === 'evaluasi'
                        ? 'border-primary-600 text-primary-900 font-bold'
                        : 'border-transparent text-surface-500 hover:text-surface-800 hover:border-surface-300 font-medium'"
                    class="group inline-flex items-center gap-2 py-3 px-1 border-b-2 text-xs sm:text-sm transition whitespace-nowrap cursor-pointer"
                >
                    <i class="fas fa-chart-line text-xs" :class="tab === 'evaluasi' ? 'text-primary-600' : 'text-surface-400 group-hover:text-surface-600'" aria-hidden="true"></i>
                    <span>Evaluasi Kinerja &amp; 9-Box</span>
                    <span :class="tab === 'evaluasi' ? 'bg-primary-100 text-primary-800' : 'bg-surface-100 text-surface-600 group-hover:bg-surface-200'"
                        class="px-2 py-0.5 rounded-full text-xs font-semibold tabular-nums transition">
                        {{ $evaluationCount ?? 0 }}
                    </span>
                </button>

                <button
                    type="button"
                    id="tab-asesmen"
                    role="tab"
                    aria-controls="panel-asesmen"
                    :aria-selected="(tab === 'asesmen').toString()"
                    :tabindex="tab === 'asesmen' ? 0 : -1"
                    @click="setTab('asesmen')"
                    :class="tab === 'asesmen'
                        ? 'border-primary-600 text-primary-900 font-bold'
                        : 'border-transparent text-surface-500 hover:text-surface-800 hover:border-surface-300 font-medium'"
                    class="group inline-flex items-center gap-2 py-3 px-1 border-b-2 text-xs sm:text-sm transition whitespace-nowrap cursor-pointer"
                >
                    <i class="fas fa-certificate text-xs" :class="tab === 'asesmen' ? 'text-primary-600' : 'text-surface-400 group-hover:text-surface-600'" aria-hidden="true"></i>
                    <span>Riwayat Asesmen</span>
                    <span :class="tab === 'asesmen' ? 'bg-primary-100 text-primary-800' : 'bg-surface-100 text-surface-600 group-hover:bg-surface-200'"
                        class="px-2 py-0.5 rounded-full text-xs font-semibold tabular-nums transition">
                        {{ $assessmentCount ?? 0 }}
                    </span>
                </button>
            </div>
        </div>

        <div id="panel-evaluasi" role="tabpanel" aria-labelledby="tab-evaluasi" x-show="tab === 'evaluasi'">
            <livewire:admin.evaluation-index-table />
        </div>

        <div id="panel-asesmen" role="tabpanel" aria-labelledby="tab-asesmen" x-show="tab === 'asesmen'" x-cloak>
            <livewire:admin.assessment-index-table />
        </div>

        @can(\App\Support\HrisPermission::PENILAIAN_MANAGE)
            <x-admin.modal
                open="syncModalOpen"
                close="syncModalOpen = false"
                title="Sinkronkan Snapshot Riwayat Karir"
                icon="fas fa-arrows-rotate"
                description="Menyelaraskan jabatan, unit kerja, RM Band, dan bidang tugas periode evaluasi serta asesmen dengan catatan Riwayat Karir yang tercatat."
                form
                :action="route('admin.evaluations.syncSnapshots')"
            >
                <input type="hidden" name="tab" :value="tab">

                <div class="rounded-xl border border-surface-200 bg-surface-50 px-4 py-3 text-xs text-surface-700">
                    <span class="font-semibold text-surface-900">Belum memiliki snapshot jabatan:</span>
                    {{ number_format((int) ($unresolvedEvaluations ?? 0), 0, ',', '.') }} evaluasi dan
                    {{ number_format((int) ($unresolvedAssessments ?? 0), 0, ',', '.') }} asesmen.
                </div>

                <fieldset class="space-y-2.5">
                    <legend class="text-xs font-bold text-surface-800 mb-1">Mode Sinkronisasi</legend>

                    <label class="flex items-start gap-3 p-3 rounded-xl border border-surface-200 hover:border-primary-300 hover:bg-primary-50/30 cursor-pointer transition">
                        <input type="radio" name="mode" value="only_missing" checked class="mt-0.5 text-primary-600 focus:ring-primary-500">
                        <span class="text-xs leading-relaxed">
                            <strong class="block text-surface-900 font-semibold">Isi yang Belum Tercatat Saja (Disarankan)</strong>
                            <span class="text-surface-600">Hanya mengisi evaluasi dan asesmen yang snapshot jabatannya masih kosong; rekaman yang sudah terisi tetap dipertahankan.</span>
                        </span>
                    </label>

                    <label class="flex items-start gap-3 p-3 rounded-xl border border-surface-200 hover:border-primary-300 hover:bg-primary-50/30 cursor-pointer transition">
                        <input type="radio" name="mode" value="full" class="mt-0.5 text-primary-600 focus:ring-primary-500">
                        <span class="text-xs leading-relaxed">
                            <strong class="block text-surface-900 font-semibold">Selaraskan Ulang Semua Data</strong>
                            <span class="text-surface-600">Menghitung ulang snapshot jabatan seluruh evaluasi dan asesmen dari Riwayat Karir terkini (termasuk koreksi atau rekonstruksi riwayat terbaru).</span>
                        </span>
                    </label>
                </fieldset>

                <x-slot:footer>
                    <x-admin.button type="submit" variant="primary" icon="fas fa-arrows-rotate" once>
                        Jalankan Sinkronisasi
                    </x-admin.button>
                </x-slot:footer>
            </x-admin.modal>
        @endcan
    </div>
@endsection
