@extends('layouts.admin')

@section('content')
    @php
        $activeTab = request('tab') === 'rekap' ? 'rekap' : 'daftar';
    @endphp

    <div class="space-y-6" x-data="{
        tab: '{{ $activeTab }}',
        setTab(next) {
            this.tab = next;
            const url = new URL(window.location);
            if (next === 'rekap') {
                url.searchParams.set('tab', 'rekap');
            } else {
                url.searchParams.delete('tab');
                url.searchParams.delete('recap_year');
                url.searchParams.delete('recap_view');
            }
            history.replaceState(null, '', url);
        },
        tabKeys(event) {
            const keys = ['ArrowLeft', 'ArrowRight', 'Home', 'End'];
            if (! keys.includes(event.key)) return;
            event.preventDefault();
            const order = ['daftar', 'rekap'];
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
        <x-admin.module-header title="Manajemen Pelatihan" subtitle="Kelola program diklat, jadwal pelaksanaan, alokasi biaya, dan investasi pengembangan karyawan." :breadcrumbs="['Core HR', 'Pelatihan']">
            @can(\App\Support\HrisPermission::PELATIHAN_MANAGE)
                <x-admin.button href="{{ route('admin.trainings.import') }}" variant="secondary" icon="fas fa-file-arrow-up">Impor Excel</x-admin.button>
                <x-admin.button href="{{ route('admin.trainings.create') }}" variant="primary" icon="fas fa-plus">Tambah Pelatihan</x-admin.button>
            @endcan
        </x-admin.module-header>

        <x-admin.flash />

        {{-- Tab ARIA sesuai DESIGN.md §7.4 --}}
        <div class="border-b border-surface-200">
            <div role="tablist" aria-label="Bagian Manajemen Pelatihan" @keydown="tabKeys($event)" class="-mb-px flex gap-6 sm:gap-8 overflow-x-auto">
                <button
                    type="button"
                    id="tab-daftar"
                    role="tab"
                    aria-controls="panel-daftar"
                    :aria-selected="(tab === 'daftar').toString()"
                    :tabindex="tab === 'daftar' ? 0 : -1"
                    @click="setTab('daftar')"
                    :class="tab === 'daftar'
                        ? 'border-primary-600 text-primary-900 font-bold'
                        : 'border-transparent text-surface-500 hover:text-surface-800 hover:border-surface-300 font-medium'"
                    class="group inline-flex items-center gap-2 py-3 px-1 border-b-2 text-xs sm:text-sm transition whitespace-nowrap cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500"
                >
                    <i class="fas fa-graduation-cap text-xs" :class="tab === 'daftar' ? 'text-primary-600' : 'text-surface-400 group-hover:text-surface-600'" aria-hidden="true"></i>
                    <span>Daftar Pelatihan</span>
                    <span :class="tab === 'daftar' ? 'bg-primary-100 text-primary-800' : 'bg-surface-100 text-surface-600 group-hover:bg-surface-200'"
                        class="px-2 py-0.5 rounded-full text-xs font-semibold tabular-nums transition">
                        {{ $trainingCount ?? 0 }}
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
                    <i class="fas fa-chart-bar text-xs" :class="tab === 'rekap' ? 'text-primary-600' : 'text-surface-400 group-hover:text-surface-600'" aria-hidden="true"></i>
                    <span>Rekap &amp; Analitik L&amp;D</span>
                </button>
            </div>
        </div>

        <div id="panel-daftar" role="tabpanel" aria-labelledby="tab-daftar" x-show="tab === 'daftar'">
            <livewire:admin.training-index-table />
        </div>

        <div id="panel-rekap" role="tabpanel" aria-labelledby="tab-rekap" x-show="tab === 'rekap'" x-cloak>
            @if ($activeTab === 'rekap')
                <livewire:admin.training-recap />
            @else
                <livewire:admin.training-recap lazy />
            @endif
        </div>
    </div>
@endsection
