@extends('layouts.admin')

@section('content')
    @php
        $activeTab = in_array(request('tab'), ['asesmen', 'rekap', 'suksesi'], true) ? request('tab') : 'evaluasi';
    @endphp

    <div class="space-y-6" x-data="{
        tab: '{{ $activeTab }}',
        setTab(next) {
            this.tab = next;
            const url = new URL(window.location);
            if (next === 'evaluasi') {
                url.searchParams.delete('tab');
            } else {
                url.searchParams.set('tab', next);
            }
            if (next !== 'rekap') {
                url.searchParams.delete('recap_year');
                url.searchParams.delete('recap_view');
            }
            if (next !== 'suksesi') {
                url.searchParams.delete('suksesi_tgl');
                url.searchParams.delete('suksesi_bidang');
                url.searchParams.delete('suksesi_jalur');
                url.searchParams.delete('suksesi_status');
                url.searchParams.delete('suksesi_9box');
                url.searchParams.delete('suksesi_asesmen');
                url.searchParams.delete('suksesi_page');
            }
            history.replaceState(null, '', url);
        },
        tabKeys(event) {
            const keys = ['ArrowLeft', 'ArrowRight', 'Home', 'End'];
            if (! keys.includes(event.key)) return;
            event.preventDefault();
            const order = ['evaluasi', 'asesmen', 'rekap', 'suksesi'];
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
                <x-admin.button href="{{ route('admin.evaluations.import') }}" variant="secondary" icon="fas fa-file-arrow-up text-primary-600">Impor Excel</x-admin.button>
                <x-admin.button href="{{ route('admin.evaluations.create') }}" variant="primary" icon="fas fa-plus" x-show="tab === 'evaluasi'">Tambah Evaluasi</x-admin.button>
                <x-admin.button href="{{ route('admin.assessments.create') }}" variant="primary" icon="fas fa-plus" x-show="tab === 'asesmen'" x-cloak>Tambah Asesmen</x-admin.button>
            @endcan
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
                    class="group inline-flex items-center gap-2 py-3 px-1 border-b-2 text-xs sm:text-sm transition whitespace-nowrap cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500"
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
                    class="group inline-flex items-center gap-2 py-3 px-1 border-b-2 text-xs sm:text-sm transition whitespace-nowrap cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500"
                >
                    <i class="fas fa-certificate text-xs" :class="tab === 'asesmen' ? 'text-primary-600' : 'text-surface-400 group-hover:text-surface-600'" aria-hidden="true"></i>
                    <span>Riwayat Asesmen</span>
                    <span :class="tab === 'asesmen' ? 'bg-primary-100 text-primary-800' : 'bg-surface-100 text-surface-600 group-hover:bg-surface-200'"
                        class="px-2 py-0.5 rounded-full text-xs font-semibold tabular-nums transition">
                        {{ $assessmentCount ?? 0 }}
                    </span>
                </button>

                <button
                    type="button"
                    id="tab-rekap"
                    role="tab"
                    aria-controls="panel-rekap"
                    :aria-selected="(tab === 'rekap').toString()"
                    :tabindex="tab === 'rekap' ? 0 : -1"
                    @click="setTab('rekap')"
                    :class="tab === 'rekap'
                        ? 'border-primary-600 text-primary-900 font-bold'
                        : 'border-transparent text-surface-500 hover:text-surface-800 hover:border-surface-300 font-medium'"
                    class="group inline-flex items-center gap-2 py-3 px-1 border-b-2 text-xs sm:text-sm transition whitespace-nowrap cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500"
                >
                    <i class="fas fa-table-cells text-xs" :class="tab === 'rekap' ? 'text-primary-600' : 'text-surface-400 group-hover:text-surface-600'" aria-hidden="true"></i>
                    <span>Rekap &amp; Matriks 9-Box</span>
                </button>

                <button
                    type="button"
                    id="tab-suksesi"
                    role="tab"
                    aria-controls="panel-suksesi"
                    :aria-selected="(tab === 'suksesi').toString()"
                    :tabindex="tab === 'suksesi' ? 0 : -1"
                    @click="setTab('suksesi')"
                    :class="tab === 'suksesi'
                        ? 'border-primary-600 text-primary-900 font-bold'
                        : 'border-transparent text-surface-500 hover:text-surface-800 hover:border-surface-300 font-medium'"
                    class="group inline-flex items-center gap-2 py-3 px-1 border-b-2 text-xs sm:text-sm transition whitespace-nowrap cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500"
                >
                    <i class="fas fa-user-check text-xs" :class="tab === 'suksesi' ? 'text-primary-600' : 'text-surface-400 group-hover:text-surface-600'" aria-hidden="true"></i>
                    <span>Seleksi Suksesor</span>
                </button>
            </div>
        </div>

        <div id="panel-evaluasi" role="tabpanel" aria-labelledby="tab-evaluasi" x-show="tab === 'evaluasi'">
            <livewire:admin.evaluation-index-table :lazy="$activeTab !== 'evaluasi'" />
        </div>

        <div id="panel-asesmen" role="tabpanel" aria-labelledby="tab-asesmen" x-show="tab === 'asesmen'" x-cloak>
            <livewire:admin.assessment-index-table :lazy="$activeTab !== 'asesmen'" />
        </div>

        <div id="panel-rekap" role="tabpanel" aria-labelledby="tab-rekap" x-show="tab === 'rekap'" x-cloak>
            <livewire:admin.evaluation-recap :lazy="$activeTab !== 'rekap'" />
        </div>

        <div id="panel-suksesi" role="tabpanel" aria-labelledby="tab-suksesi" x-show="tab === 'suksesi'" x-cloak>
            <livewire:admin.succession-screening :lazy="$activeTab !== 'suksesi'" />
        </div>
    </div>
@endsection
