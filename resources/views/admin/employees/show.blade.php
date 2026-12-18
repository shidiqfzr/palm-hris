@extends('layouts.admin')

@section('content')
<div x-data="{
    activeTab: 'biodata',
    init() {
        const hash = window.location.hash;
        if (['#riwayat', '#riwayat-jabatan'].includes(hash)) {
            this.activeTab = 'riwayat';
        } else if (['#kepegawaian'].includes(hash)) {
            this.activeTab = 'kepegawaian';
        } else if (['#penilaian', '#evaluasi', '#asesmen'].includes(hash) && document.getElementById('tab-penilaian')) {
            this.activeTab = 'penilaian';
        } else if (['#pelatihan'].includes(hash)) {
            this.activeTab = 'pelatihan';
        }
    },
    setTab(next) {
        this.activeTab = next;
        history.replaceState(null, '', '#' + next);
    },
    tabKeys(event) {
        const tabs = Array.from(event.currentTarget.querySelectorAll('[role=tab]'));
        const current = tabs.indexOf(document.activeElement);
        if (current === -1) return;
        let next = null;
        if (event.key === 'ArrowRight') next = (current + 1) % tabs.length;
        else if (event.key === 'ArrowLeft') next = (current - 1 + tabs.length) % tabs.length;
        else if (event.key === 'Home') next = 0;
        else if (event.key === 'End') next = tabs.length - 1;
        if (next === null) return;
        event.preventDefault();
        tabs[next].focus();
        tabs[next].click();
    },
    copiedNik: false,
    copyNik(nik) {
        navigator.clipboard.writeText(nik);
        this.copiedNik = true;
        setTimeout(() => { this.copiedNik = false; }, 2000);
    }
}" class="max-w-6xl mx-auto space-y-6">

    <!-- Top Breadcrumbs -->
    <nav class="flex flex-wrap items-center gap-2 text-xs font-medium text-surface-500" aria-label="Breadcrumb">
        <span>Core HR</span>
        <i class="fas fa-chevron-right text-[10px] text-surface-400" aria-hidden="true"></i>
        <a href="{{ route('admin.employees.index') }}" wire:navigate class="hover:text-primary-700 hover:underline transition">Karyawan</a>
        <i class="fas fa-chevron-right text-[10px] text-surface-400" aria-hidden="true"></i>
        <span class="text-primary-700 font-semibold truncate max-w-xs" aria-current="page">{{ $employee->nama }}</span>
    </nav>

    <x-admin.flash />

    <!-- 1. PROFILE HERO BANNER (DESIGN.md §4.2, §5.1–5.2, §7.4) -->
    <div class="bg-white rounded-2xl border border-surface-200/80 shadow-xs overflow-hidden">
        <div class="p-6 sm:p-7">
            <div class="flex flex-col md:flex-row items-start md:items-center justify-between gap-6">
                <!-- Avatar & Identity Info -->
                <div class="flex flex-col sm:flex-row items-center sm:items-start md:items-center gap-5 text-center sm:text-left w-full md:w-auto min-w-0">
                    <!-- Photo Avatar (80px rounded-full, exception-driven without normal "Aktif" dot) -->
                    <div class="shrink-0">
                        <div class="w-20 h-20 rounded-full overflow-hidden bg-surface-100 border-2 border-surface-100 shadow-xs flex items-center justify-center">
                            @if ($employee->foto && Storage::disk('public')->exists($employee->foto))
                                <img src="{{ Storage::disk('public')->url($employee->foto) }}" alt="{{ $employee->nama }}" class="w-full h-full object-cover">
                            @else
                                <div class="w-full h-full bg-primary-100 flex items-center justify-center text-primary-700">
                                    <span class="text-xl font-extrabold uppercase tracking-tight">
                                        {{ substr($employee->nama, 0, 2) }}
                                    </span>
                                </div>
                            @endif
                        </div>
                    </div>

                    <!-- Name, Structural Anchor & Exception-Driven Status -->
                    <div class="space-y-1.5 min-w-0">
                        <div class="flex flex-wrap items-center justify-center sm:justify-start gap-2">
                            <h1 class="text-xl sm:text-2xl font-bold text-surface-900 tracking-tight leading-tight">
                                {{ $employee->nama }}
                            </h1>

                            @if (! empty($rmLevel))
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold border {{ \App\Models\Position::rmTheme($rmLevel) }}">
                                    {{ $rmLevel }}
                                </span>
                            @endif

                            @if ($employee->isSeparated())
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-surface-200 text-surface-700">
                                    <i class="fas fa-user-check text-[10px]" aria-hidden="true"></i>
                                    <span>{{ $employee->alasan_berhenti }} &middot; {{ $employee->tanggal_berhenti->copy()->locale('id')->translatedFormat('d M Y') }}</span>
                                </span>
                            @else
                                @if ($employee->isSanctionActive())
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-danger-50 text-danger-700 border border-danger-200">
                                        <i class="fas fa-gavel text-[10px]" aria-hidden="true"></i>
                                        <span>Masa Sanksi</span>
                                    </span>
                                @elseif ($employee->isSanctionExpired())
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-danger-50 text-danger-700 border border-danger-200 motion-safe:animate-pulse">
                                        <i class="fas fa-gavel text-[10px]" aria-hidden="true"></i>
                                        <span>Sanksi Berakhir</span>
                                    </span>
                                @endif

                                @if ($employee->isPensionReached())
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-danger-100 text-danger-800 border border-danger-200">
                                        <i class="fas fa-user-clock text-[10px]" aria-hidden="true"></i>
                                        <span>Pensiun BUP</span>
                                    </span>
                                @elseif ($employee->isApproachingPension())
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-warning-50 text-warning-800 border border-warning-200">
                                        <i class="fas fa-hourglass-half text-[10px]" aria-hidden="true"></i>
                                        <span>Menjelang Pensiun</span>
                                    </span>
                                @endif

                                @if (isset($concurrentJobs) && $concurrentJobs->isNotEmpty())
                                    @php
                                        $concurrentLabel = $concurrentJobs->pluck('status_penugasan')
                                            ->filter()
                                            ->map(fn ($s) => \App\Models\Employee::assignmentStatusBadge($s))
                                            ->unique()
                                            ->implode(' · ') ?: 'Tugas Rangkap';
                                        $concurrentTitle = $concurrentJobs
                                            ->map(fn ($job) => trim(($job->status_penugasan ?? 'Tugas Rangkap').' '.$job->jabatan.' ('.$job->unit_kerja.')'))
                                            ->implode('; ');
                                    @endphp
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-info-50 text-info-800 border border-info-200" title="{{ $concurrentTitle }}">
                                        <i class="fas fa-layer-group text-[10px]" aria-hidden="true"></i>
                                        <span>{{ $concurrentLabel }}</span>
                                    </span>
                                @endif
                            @endif
                        </div>

                        <!-- Role, Unit & Bidang Micro-chip -->
                        <p class="text-sm font-medium text-surface-600 flex flex-wrap items-center justify-center sm:justify-start gap-x-2 gap-y-1">
                            <span class="text-surface-900 font-semibold">{{ $employee->jabatan }}</span>
                            <span class="text-surface-300 hidden sm:inline" aria-hidden="true">&bull;</span>
                            <span class="text-surface-600">{{ $employee->unit_kerja }}</span>
                            @if (! empty($bidang))
                                <span class="inline-flex items-center bg-surface-100 text-surface-600 border border-surface-200 text-[10px] font-semibold px-1.5 py-0.5 rounded">
                                    {{ $bidang }}
                                </span>
                            @endif
                        </p>

                        <!-- Neutral Metadata Strip: NIK, Strata, Golongan, TMT -->
                        <div class="flex flex-wrap items-center justify-center sm:justify-start gap-x-3 gap-y-1.5 pt-1 text-xs text-surface-600">
                            <button type="button" @click="copyNik('{{ $employee->nik }}')"
                                class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-surface-100 hover:bg-surface-200 text-surface-700 font-mono tabular-nums font-medium transition cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500"
                                title="Klik untuk salin NIK">
                                <i class="fas fa-id-badge text-surface-500" aria-hidden="true"></i>
                                <span>NIK: {{ $employee->nik }}</span>
                                <i :class="copiedNik ? 'fa-check text-primary-600' : 'fa-copy text-surface-500'" class="fas text-[10px]" aria-hidden="true"></i>
                                <span x-show="copiedNik" x-cloak class="text-[10px] text-primary-700 font-bold ml-0.5">Tersalin!</span>
                            </button>

                            <span class="text-surface-300 hidden sm:inline" aria-hidden="true">&bull;</span>
                            <span class="{{ str_contains(strtolower((string) $employee->level), 'karpim') ? 'font-semibold text-surface-800' : 'font-medium text-surface-600' }}">
                                {{ $employee->level ?? 'Karpel' }}
                            </span>

                            @if($employee->golongan)
                                <span class="text-surface-300 hidden sm:inline" aria-hidden="true">&bull;</span>
                                <span class="font-mono tabular-nums font-medium text-surface-700">Gol. {{ $employee->golongan }}</span>
                            @endif

                            @if($employee->tmt_bekerja)
                                <span class="text-surface-300 hidden sm:inline" aria-hidden="true">&bull;</span>
                                <span class="text-surface-600">TMT {{ $employee->tmt_bekerja->copy()->locale('id')->translatedFormat('d M Y') }}</span>
                            @endif
                        </div>
                    </div>
                </div>

                <!-- Hero Actions -->
                @if (! $employee->isSeparated() && \Illuminate\Support\Facades\Gate::allows('separate-employee'))
                    {{-- Pemberhentian non-otomatis: tindakan destruktif ditempatkan di menu Aksi Profil agar hero bersih dan aman dari salah klik (DESIGN.md §7.2, §7.6). --}}
                    <div x-data="{
                            separateOpen: {{ $errors->hasAny(['alasan', 'tanggal_berhenti', 'nomor_sk', 'tanggal_sk']) ? 'true' : 'false' }},
                            alasan: @js(old('alasan', 'Pensiun')),
                            tanggal: @js(old('tanggal_berhenti', $separationImpact['pensiun'] ?? $separationImpact['today'])),
                            pensiun: @js($separationImpact['pensiun']),
                            syncDate() { if (this.alasan === 'Pensiun' && this.pensiun) this.tanggal = this.pensiun; }
                        }" class="flex flex-wrap items-center gap-2.5 shrink-0 self-stretch sm:self-auto justify-center">
                        <x-admin.row-menu :label="$employee->nama" text="Aksi Profil">
                            <x-admin.master.menu-item icon="fas fa-pen-to-square" :href="route('admin.employees.edit', $employee)">Edit Profil</x-admin.master.menu-item>
                            <x-admin.master.menu-item icon="fas fa-user-slash" tone="danger" separated @click="separateOpen = true">Berhentikan Karyawan</x-admin.master.menu-item>
                        </x-admin.row-menu>

                        @if(Route::has('admin.mutasi.create') && \App\Services\Mutasi\ChainProposalService::canCompose(auth()->user()))
                            <x-admin.button :href="route('admin.mutasi.create', ['employee_nik' => $employee->nik])" variant="primary" icon="fas fa-arrow-right-arrow-left">Ajukan Mutasi</x-admin.button>
                        @endif

                        <x-admin.modal open="separateOpen" tone="danger" icon="fas fa-user-slash" form :action="route('admin.employees.separate', $employee)"
                            :title="'Berhentikan '.$employee->nama.'?'"
                            description="Karyawan dilepas dari jabatan dan formasi jabatannya menjadi kosong. Tindakan ini tercatat pada Riwayat Perubahan.">
                            {{-- Dampak sebelum eksekusi --}}
                            <div class="rounded-xl border border-warning-200 bg-warning-50 p-3 text-xs text-warning-800 space-y-1" role="note">
                                <p class="font-semibold">Dampak pemberhentian</p>
                                <ul class="list-disc pl-4 space-y-0.5">
                                    <li>Formasi {{ $employee->jabatan }} di {{ $employee->unit_kerja }} menjadi kosong.</li>
                                    <li>{{ $separationImpact['active_jobs'] }} riwayat jabatan aktif ditutup pada tanggal berhenti.</li>
                                    <li>{{ $separationImpact['scheduled'] }} mutasi terjadwal dibatalkan.</li>
                                </ul>
                            </div>

                            <x-admin.form.select name="alasan" label="Alasan Pemberhentian" :options="\App\Models\Employee::ALASAN_BERHENTI" :selected="old('alasan', 'Pensiun')" :placeholder="null" required
                                x-model="alasan" @change="syncDate()" />
                            <x-admin.form.input name="tanggal_berhenti" type="date" label="Tanggal Berhenti" :value="old('tanggal_berhenti', $separationImpact['pensiun'] ?? $separationImpact['today'])" required
                                max="{{ $separationImpact['today'] }}"
                                x-model="tanggal" hint="Tanggal berhenti berlaku seketika dan tidak boleh melewati hari ini. Pensiun normal diproses otomatis pada tanggal pensiun efektif." />
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <x-admin.form.input name="nomor_sk" label="Nomor SK (opsional)" maxlength="100" />
                                <x-admin.form.input name="tanggal_sk" type="date" label="Tanggal SK" />
                            </div>

                            <x-slot:footer>
                                <x-admin.button variant="danger" type="submit" icon="fas fa-user-slash" once>Ya, Berhentikan</x-admin.button>
                            </x-slot:footer>
                        </x-admin.modal>
                    </div>
                @else
                    <div class="flex flex-wrap items-center gap-2.5 shrink-0 self-stretch sm:self-auto justify-center">
                        <x-admin.button :href="route('admin.employees.edit', $employee)" variant="secondary" icon="fas fa-pen-to-square">Edit Profil</x-admin.button>

                        @if(! $employee->isSeparated() && Route::has('admin.mutasi.create') && \App\Services\Mutasi\ChainProposalService::canCompose(auth()->user()))
                            <x-admin.button :href="route('admin.mutasi.create', ['employee_nik' => $employee->nik])" variant="primary" icon="fas fa-arrow-right-arrow-left">Ajukan Mutasi</x-admin.button>
                        @endif
                    </div>
                @endif
            </div>

            @can('separate-employee')
                @if($employee->isSeparated() && ! $employee->nomor_sk_berhenti)
                    {{-- SK boleh menyusul setelah pemberhentian otomatis, tetapi tidak boleh terlewat: pemberitahuan penuh lebar, isian di dialog (DESIGN.md §7.6). --}}
                    <div x-data="{ open: {{ $errors->hasAny(['nomor_sk', 'tanggal_sk']) ? 'true' : 'false' }} }"
                        class="mt-6 flex flex-col sm:flex-row sm:items-center justify-between gap-3 rounded-xl border border-warning-200 bg-warning-50 px-4 py-3" role="note">
                        <div class="flex items-baseline gap-3 text-sm text-warning-900">
                            <i class="fas fa-file-circle-exclamation shrink-0 text-warning-700" aria-hidden="true"></i>
                            <p><span class="font-semibold">SK Pemberhentian belum dicatat.</span> Karyawan sudah diberhentikan per {{ $employee->tanggal_berhenti->copy()->locale('id')->translatedFormat('d M Y') }} ({{ $employee->alasan_berhenti }}). Catat nomor dan tanggal SK agar arsip pemberhentian lengkap.</p>
                        </div>
                        <x-admin.button variant="secondary" size="sm" icon="fas fa-file-signature" class="shrink-0" @click="open = true">Catat SK Pemberhentian</x-admin.button>

                        <x-admin.modal icon="fas fa-file-signature" form :action="route('admin.employees.separation-sk', $employee)"
                            title="Catat SK Pemberhentian"
                            description="Nomor dan tanggal SK dicatat pada data pemberhentian {{ $employee->nama }} dan tidak mengubah tanggal berhenti.">
                            <x-admin.form.input name="nomor_sk" label="Nomor SK Pemberhentian" required maxlength="100" />
                            <x-admin.form.input name="tanggal_sk" type="date" label="Tanggal SK" required />
                            <x-slot:footer>
                                <x-admin.button type="submit" icon="fas fa-check" once>Catat SK</x-admin.button>
                            </x-slot:footer>
                        </x-admin.modal>
                    </div>
                @endif
            @endcan
        </div>

        <!-- 2. HORIZONTAL NAVIGATION TABS (Anti-Boxitis) -->
        <div class="px-6 border-t border-surface-200/80 bg-surface-50/50">
            <div role="tablist" aria-label="Bagian profil karyawan" @keydown="tabKeys($event)" class="flex space-x-1 sm:space-x-4 overflow-x-auto no-scrollbar">
                <button type="button" role="tab" id="tab-biodata" aria-controls="panel-biodata" :aria-selected="(activeTab === 'biodata').toString()" :tabindex="activeTab === 'biodata' ? 0 : -1" @click="setTab('biodata')"
                    :class="activeTab === 'biodata'
                        ? 'border-primary-600 text-primary-800 font-bold bg-white'
                        : 'border-transparent text-surface-600 hover:text-surface-900 hover:border-surface-300 font-medium'"
                    class="inline-flex items-center gap-2 py-3.5 px-4 border-b-2 text-xs sm:text-sm transition-all whitespace-nowrap cursor-pointer">
                    <i class="fas fa-user-circle text-sm" :class="activeTab === 'biodata' ? 'text-primary-600' : 'text-surface-400'" aria-hidden="true"></i>
                    <span>Biodata Pribadi</span>
                </button>

                <button type="button" role="tab" id="tab-kepegawaian" aria-controls="panel-kepegawaian" :aria-selected="(activeTab === 'kepegawaian').toString()" :tabindex="activeTab === 'kepegawaian' ? 0 : -1" @click="setTab('kepegawaian')"
                    :class="activeTab === 'kepegawaian'
                        ? 'border-primary-600 text-primary-800 font-bold bg-white'
                        : 'border-transparent text-surface-600 hover:text-surface-900 hover:border-surface-300 font-medium'"
                    class="inline-flex items-center gap-2 py-3.5 px-4 border-b-2 text-xs sm:text-sm transition-all whitespace-nowrap cursor-pointer">
                    <i class="fas fa-briefcase text-sm" :class="activeTab === 'kepegawaian' ? 'text-primary-600' : 'text-surface-400'" aria-hidden="true"></i>
                    <span>Kepegawaian &amp; Formasi</span>
                </button>

                <button type="button" role="tab" id="tab-riwayat" aria-controls="panel-riwayat" :aria-selected="(activeTab === 'riwayat').toString()" :tabindex="activeTab === 'riwayat' ? 0 : -1" @click="setTab('riwayat')"
                    :class="activeTab === 'riwayat'
                        ? 'border-primary-600 text-primary-800 font-bold bg-white'
                        : 'border-transparent text-surface-600 hover:text-surface-900 hover:border-surface-300 font-medium'"
                    class="inline-flex items-center gap-2 py-3.5 px-4 border-b-2 text-xs sm:text-sm transition-all whitespace-nowrap cursor-pointer">
                    <i class="fas fa-timeline text-sm" :class="activeTab === 'riwayat' ? 'text-primary-600' : 'text-surface-400'" aria-hidden="true"></i>
                    <span>Riwayat Karir</span>
                    @if(isset($histories) && $histories->total() > 0)
                        <span :class="activeTab === 'riwayat' ? 'bg-primary-100 text-primary-800' : 'bg-surface-100 text-surface-700'"
                            class="ml-1 px-1.5 py-0.5 rounded-full text-[10px] font-bold tabular-nums transition-colors">
                            {{ $histories->total() }}
                        </span>
                    @endif
                </button>

                @if ($canViewPenilaian)
                    @php $totalPenilaian = $evaluationCount + $assessmentCount; @endphp
                    <button type="button" role="tab" id="tab-penilaian" aria-controls="panel-penilaian" :aria-selected="(activeTab === 'penilaian').toString()" :tabindex="activeTab === 'penilaian' ? 0 : -1" @click="setTab('penilaian')"
                        :class="activeTab === 'penilaian'
                            ? 'border-primary-600 text-primary-800 font-bold bg-white'
                            : 'border-transparent text-surface-600 hover:text-surface-900 hover:border-surface-300 font-medium'"
                        class="inline-flex items-center gap-2 py-3.5 px-4 border-b-2 text-xs sm:text-sm transition-all whitespace-nowrap cursor-pointer">
                        <i class="fas fa-chart-line text-sm" :class="activeTab === 'penilaian' ? 'text-primary-600' : 'text-surface-400'" aria-hidden="true"></i>
                        <span>Penilaian</span>
                        @if($totalPenilaian > 0)
                            <span title="{{ $evaluationCount }} Evaluasi · {{ $assessmentCount }} Asesmen"
                                :class="activeTab === 'penilaian' ? 'bg-primary-100 text-primary-800' : 'bg-surface-100 text-surface-700'"
                                class="ml-1 px-1.5 py-0.5 rounded-full text-[10px] font-bold tabular-nums transition-colors">
                                {{ $totalPenilaian }}
                            </span>
                        @endif
                    </button>
                @endif

                <button type="button" role="tab" id="tab-pelatihan" aria-controls="panel-pelatihan" :aria-selected="(activeTab === 'pelatihan').toString()" :tabindex="activeTab === 'pelatihan' ? 0 : -1" @click="setTab('pelatihan')"
                    :class="activeTab === 'pelatihan'
                        ? 'border-primary-600 text-primary-800 font-bold bg-white'
                        : 'border-transparent text-surface-600 hover:text-surface-900 hover:border-surface-300 font-medium'"
                    class="inline-flex items-center gap-2 py-3.5 px-4 border-b-2 text-xs sm:text-sm transition-all whitespace-nowrap cursor-pointer">
                    <i class="fas fa-graduation-cap text-sm" :class="activeTab === 'pelatihan' ? 'text-primary-600' : 'text-surface-400'" aria-hidden="true"></i>
                    <span>Pelatihan</span>
                    @if(($learningSummary['total_trainings'] ?? 0) > 0)
                        <span :class="activeTab === 'pelatihan' ? 'bg-primary-100 text-primary-800' : 'bg-surface-100 text-surface-700'"
                            class="ml-1 px-1.5 py-0.5 rounded-full text-[10px] font-bold tabular-nums transition-colors">
                            {{ $learningSummary['total_trainings'] }}
                        </span>
                    @endif
                </button>
            </div>
        </div>
    </div>

    <!-- 3. TAB CONTENTS (Clean Definition Lists, Zero Wireframe Boxitis) -->

    <!-- TAB 1: BIODATA PRIBADI -->
    <div x-show="activeTab === 'biodata'" role="tabpanel" id="panel-biodata" aria-labelledby="tab-biodata" tabindex="0" x-cloak class="space-y-6">
        <div class="bg-white rounded-2xl border border-surface-200/80 shadow-xs p-6 sm:p-8">
            <div class="pb-4 mb-6 border-b border-surface-100 flex items-center justify-between">
                <div>
                    <h3 class="text-base font-bold text-surface-900">Informasi Pribadi &amp; Kependudukan</h3>
                    <p class="text-xs text-surface-500 mt-0.5">Data identitas kependudukan dan latar belakang keluarga</p>
                </div>
            </div>

            <!-- Definition List without individual boxed cards -->
            <dl class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-x-8 gap-y-6">
                <div class="border-b border-surface-100 pb-4">
                    <dt class="text-xs font-medium text-surface-500">Tempat Lahir</dt>
                    <dd class="mt-1 text-sm font-semibold text-surface-900">{{ $employee->tempat_lahir ?? '–' }}</dd>
                </div>

                <div class="border-b border-surface-100 pb-4">
                    <dt class="text-xs font-medium text-surface-500">Tanggal Lahir &amp; Usia</dt>
                    <dd class="mt-1 text-sm font-semibold text-surface-900 flex flex-wrap items-center gap-2">
                        @if ($employee->tanggal_lahir)
                            <span class="tabular-nums">{{ $employee->tanggal_lahir->copy()->locale('id')->translatedFormat('d F Y') }}</span>
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full bg-surface-100 text-surface-700 text-xs font-normal tabular-nums">
                                {{ $employee->tanggal_lahir->age }} tahun
                            </span>
                        @else
                            <span class="text-surface-500">–</span>
                        @endif
                    </dd>
                </div>

                <div class="border-b border-surface-100 pb-4">
                    <dt class="text-xs font-medium text-surface-500">Jenis Kelamin</dt>
                    <dd class="mt-1 text-sm font-semibold text-surface-900">
                        @if($employee->jenis_kelamin === 'L')
                            <span class="inline-flex items-center gap-1.5 text-surface-800">
                                <i class="fas fa-mars text-surface-500" aria-hidden="true"></i>
                                <span>Laki-laki (L)</span>
                            </span>
                        @elseif($employee->jenis_kelamin === 'P')
                            <span class="inline-flex items-center gap-1.5 text-surface-800">
                                <i class="fas fa-venus text-surface-500" aria-hidden="true"></i>
                                <span>Perempuan (P)</span>
                            </span>
                        @else
                            <span class="text-surface-500">{{ $employee->jenis_kelamin ?? '–' }}</span>
                        @endif
                    </dd>
                </div>

                <div class="border-b border-surface-100 pb-4">
                    <dt class="text-xs font-medium text-surface-500">Agama</dt>
                    <dd class="mt-1 text-sm font-semibold text-surface-900">{{ $employee->agama ?? '–' }}</dd>
                </div>

                <div class="border-b border-surface-100 pb-4">
                    <dt class="text-xs font-medium text-surface-500">Susunan Keluarga (PTKP)</dt>
                    <dd class="mt-1 text-sm font-semibold text-surface-900">{{ $employee->susunan_keluarga ?? '–' }}</dd>
                </div>
            </dl>

            @php
                $hasEducationErrors = $errors->hasAny(['jenjang', 'institusi', 'jurusan', 'tahun_lulus', 'gelar', 'nomor_ijazah']);
                $defaultEducationStoreUrl = route('admin.employees.educations.store', $employee);
                $educationItems = $educations->mapWithKeys(fn ($education) => [
                    $education->id => [
                        'jenjang' => $education->jenjang,
                        'institusi' => $education->institusi ?? '',
                        'jurusan' => $education->jurusan ?? '',
                        'tahun_lulus' => $education->tahun_lulus !== null ? (string) $education->tahun_lulus : '',
                        'gelar' => $education->gelar ?? '',
                        'nomor_ijazah' => $education->nomor_ijazah ?? '',
                        'update_url' => route('admin.employees.educations.update', [$employee, $education]),
                        'destroy_url' => route('admin.employees.educations.destroy', [$employee, $education]),
                        'summary' => trim($education->jenjang.' — '.($education->institusi ?? 'Institusi belum diisi')),
                    ],
                ])->all();
            @endphp
            <div x-data="{
                    eduFormOpen: {{ $hasEducationErrors ? 'true' : 'false' }},
                    eduDeleteOpen: false,
                    eduMode: @js(old('_education_mode', 'create')),
                    eduActionUrl: @js(old('_education_action', $defaultEducationStoreUrl)),
                    eduDeleteUrl: '',
                    eduDeleteSummary: '',
                    educationMap: @js($educationItems),
                    eduForm: {
                        jenjang: @js(old('jenjang', 'D4 / S1')),
                        institusi: @js(old('institusi', '')),
                        jurusan: @js(old('jurusan', '')),
                        tahun_lulus: @js(old('tahun_lulus', '')),
                        gelar: @js(old('gelar', '')),
                        nomor_ijazah: @js(old('nomor_ijazah', '')),
                    },
                    syncEduSelect(val) {
                        this.$nextTick(() => {
                            const sel = document.getElementById('jenjang-native');
                            if (sel) {
                                sel.value = val;
                                sel.dispatchEvent(new Event('change', { bubbles: true }));
                            }
                        });
                    },
                    openEduCreate() {
                        this.eduMode = 'create';
                        this.eduActionUrl = @js($defaultEducationStoreUrl);
                        this.eduForm = { jenjang: 'D4 / S1', institusi: '', jurusan: '', tahun_lulus: '', gelar: '', nomor_ijazah: '' };
                        this.syncEduSelect(this.eduForm.jenjang);
                        this.eduFormOpen = true;
                    },
                    openEduEdit(id) {
                        const entry = this.educationMap[id];
                        if (!entry) return;
                        this.eduMode = 'edit';
                        this.eduActionUrl = entry.update_url;
                        this.eduForm = {
                            jenjang: entry.jenjang || 'D4 / S1',
                            institusi: entry.institusi || '',
                            jurusan: entry.jurusan || '',
                            tahun_lulus: entry.tahun_lulus || '',
                            gelar: entry.gelar || '',
                            nomor_ijazah: entry.nomor_ijazah || '',
                        };
                        this.syncEduSelect(this.eduForm.jenjang);
                        this.eduFormOpen = true;
                    },
                    openEduDelete(id) {
                        const entry = this.educationMap[id];
                        if (!entry) return;
                        this.eduDeleteSummary = entry.summary;
                        this.eduDeleteUrl = entry.destroy_url;
                        this.eduDeleteOpen = true;
                    }
                }" class="pt-6 mt-6 border-t border-surface-100">
                <div class="mb-5 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div>
                        <h4 class="text-sm font-bold text-surface-900">Pendidikan Formal</h4>
                        <p class="text-xs text-surface-500 mt-0.5">Riwayat pendidikan formal dari jenjang tertinggi hingga terdahulu</p>
                    </div>

                    @can(\App\Support\HrisPermission::KARYAWAN_MANAGE)
                        <x-admin.button type="button" variant="soft" size="sm" icon="fas fa-plus" class="shrink-0" @click="openEduCreate()">Tambah Pendidikan</x-admin.button>
                    @endcan
                </div>

                @if ($educations->isEmpty())
                    <div class="rounded-xl border border-dashed border-surface-200 bg-surface-50/70 px-4 py-6 text-center text-xs text-surface-500">
                        Belum ada riwayat pendidikan formal tercatat.
                    </div>
                @else
                    <div class="overflow-x-auto rounded-xl border border-surface-200/80">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-surface-50 border-b border-surface-200">
                                <tr>
                                    <x-admin.table.th>Jenjang</x-admin.table.th>
                                    <x-admin.table.th>Institusi / Universitas</x-admin.table.th>
                                    <x-admin.table.th>Jurusan / Program Studi</x-admin.table.th>
                                    <x-admin.table.th align="center">Tahun Lulus</x-admin.table.th>
                                    <x-admin.table.th>Gelar &amp; No. Ijazah</x-admin.table.th>
                                    @can(\App\Support\HrisPermission::KARYAWAN_MANAGE)
                                        <x-admin.table.th align="right">Aksi</x-admin.table.th>
                                    @endcan
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-surface-100 bg-white text-xs">
                                @foreach ($educations as $education)
                                    @php
                                        $summaryText = $educationItems[$education->id]['summary'];
                                    @endphp
                                    <tr class="hover:bg-surface-50/70 transition">
                                        <td class="px-4 py-3 whitespace-nowrap align-middle">
                                            <div class="flex flex-col items-start gap-0.5">
                                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold border {{ $loop->first ? 'bg-primary-50 text-primary-800 border-primary-200' : 'bg-surface-100 text-surface-700 border-surface-200' }}">
                                                    {{ $education->jenjang }}
                                                </span>
                                                @if ($loop->first)
                                                    <span class="text-[10px] font-medium text-primary-700 pl-0.5">Pendidikan Terakhir</span>
                                                @endif
                                            </div>
                                        </td>
                                        <td class="px-4 py-3 font-semibold text-surface-900 align-middle">
                                            {{ $education->institusi ?? '–' }}
                                        </td>
                                        <td class="px-4 py-3 text-surface-700 align-middle">
                                            {{ $education->jurusan ?? '–' }}
                                        </td>
                                        <td class="px-4 py-3 text-center font-mono tabular-nums text-surface-700 whitespace-nowrap align-middle">
                                            {{ $education->tahun_lulus ?? '–' }}
                                        </td>
                                        <td class="px-4 py-3 text-surface-600 align-middle">
                                            @if ($education->gelar || $education->nomor_ijazah)
                                                <div class="space-y-0.5">
                                                    @if ($education->gelar)
                                                        <div class="font-medium text-surface-800">{{ $education->gelar }}</div>
                                                    @endif
                                                    @if ($education->nomor_ijazah)
                                                        <div class="font-mono tabular-nums text-surface-500">No. {{ $education->nomor_ijazah }}</div>
                                                    @endif
                                                </div>
                                            @else
                                                <span class="text-surface-500">–</span>
                                            @endif
                                        </td>
                                        @can(\App\Support\HrisPermission::KARYAWAN_MANAGE)
                                            <td class="px-4 py-3 text-right whitespace-nowrap align-middle">
                                                <x-admin.row-menu :label="$summaryText">
                                                    <x-admin.master.menu-item icon="fas fa-pen-to-square" @click="openEduEdit({{ $education->id }})">Ubah</x-admin.master.menu-item>
                                                    <x-admin.master.menu-item icon="fas fa-trash-can" tone="danger" separated @click="openEduDelete({{ $education->id }})">Hapus</x-admin.master.menu-item>
                                                </x-admin.row-menu>
                                            </td>
                                        @endcan
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif

                @can(\App\Support\HrisPermission::KARYAWAN_MANAGE)
                    <x-admin.modal open="eduFormOpen" icon="fas fa-graduation-cap" form x-bind:action="eduActionUrl" size="lg">
                        <x-slot:heading>
                            <span x-text="eduMode === 'edit' ? 'Ubah Riwayat Pendidikan Formal' : 'Tambah Riwayat Pendidikan Formal'"></span>
                        </x-slot:heading>
                        <x-slot:subtitle>{{ $employee->nama }} ({{ $employee->nik }})</x-slot:subtitle>
                        <x-slot:subheading>Catat setiap jenjang pendidikan yang ditempuh karyawan (misalnya D4 / S1 dan S2). Pendidikan tertinggi otomatis disinkronkan ke profil utama.</x-slot:subheading>

                        <input type="hidden" name="_method" :value="eduMode === 'edit' ? 'PUT' : 'POST'">
                        <input type="hidden" name="_education_mode" :value="eduMode">
                        <input type="hidden" name="_education_action" :value="eduActionUrl">

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <x-admin.form.select name="jenjang" label="Jenjang Pendidikan" :options="$educationLevels" :selected="old('jenjang', 'D4 / S1')" :placeholder="null" required x-model="eduForm.jenjang" />
                            <x-admin.form.input name="tahun_lulus" type="number" label="Tahun Lulus" min="1950" max="{{ (int) date('Y') + 1 }}" placeholder="Contoh: 2012" x-model="eduForm.tahun_lulus" />
                        </div>

                        <x-admin.form.input name="institusi" label="Institusi / Universitas / Sekolah" required maxlength="255" placeholder="Contoh: Universitas Gadjah Mada" x-model="eduForm.institusi" />

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <x-admin.form.input name="jurusan" label="Jurusan / Program Studi" maxlength="255" placeholder="Contoh: Akuntansi / Agroteknologi" x-model="eduForm.jurusan" />
                            <x-admin.form.input name="gelar" label="Gelar (opsional)" maxlength="50" placeholder="Contoh: S.E., M.Kn." x-model="eduForm.gelar" />
                        </div>

                        <x-admin.form.input name="nomor_ijazah" label="Nomor Ijazah (opsional)" maxlength="100" placeholder="Nomor seri ijazah resmi" x-model="eduForm.nomor_ijazah" />

                        <x-slot:footer>
                            <x-admin.button type="submit" icon="fas fa-check" once>
                                <span x-text="eduMode === 'edit' ? 'Simpan Perubahan' : 'Simpan Pendidikan'"></span>
                            </x-admin.button>
                        </x-slot:footer>
                    </x-admin.modal>

                    <x-admin.modal open="eduDeleteOpen" tone="danger" icon="fas fa-trash-can" form method="DELETE" x-bind:action="eduDeleteUrl"
                        title="Hapus Riwayat Pendidikan?"
                        description="Data riwayat pendidikan formal yang dipilih akan dihapus. Jenjang pendidikan tertinggi karyawan akan disesuaikan otomatis dari sisa riwayat yang tercatat.">
                        <div class="rounded-xl border border-surface-200 bg-surface-50 px-4 py-3 text-sm font-semibold text-surface-800" x-text="eduDeleteSummary"></div>

                        <x-slot:footer>
                            <x-admin.button variant="danger" type="submit" icon="fas fa-trash-can" once>Ya, Hapus</x-admin.button>
                        </x-slot:footer>
                    </x-admin.modal>
                @endcan
            </div>
        </div>

        <div class="px-2 flex items-center gap-2 text-xs text-surface-500">
            <i class="fas fa-shield-halved text-primary-600" aria-hidden="true"></i>
            <span>Data identitas kependudukan dan susunan keluarga (PTKP) bersifat rahasia sesuai pedoman perlindungan data kepegawaian.</span>
        </div>
    </div>

    <!-- TAB 2: KEPEGAWAIAN & FORMASI -->
    <div x-show="activeTab === 'kepegawaian'" role="tabpanel" id="panel-kepegawaian" aria-labelledby="tab-kepegawaian" tabindex="0" x-cloak class="space-y-6">
        <div class="bg-white rounded-2xl border border-surface-200/80 shadow-xs p-6 sm:p-8">
            <div class="pb-4 mb-6 border-b border-surface-100 flex items-center justify-between">
                <div>
                    <h3 class="text-base font-bold text-surface-900">Struktur Jabatan &amp; Penempatan Kerja</h3>
                    <p class="text-xs text-surface-500 mt-0.5">Rincian formasi jabatan aktif, bidang fungsional, jenjang grade, dan ketetapan masa kerja</p>
                </div>
            </div>

            <dl class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-x-8 gap-y-6">
                <div class="border-b border-surface-100 pb-4">
                    <dt class="text-xs font-medium text-surface-500">Jabatan Formasi</dt>
                    <dd class="mt-1 text-sm font-semibold text-surface-900">{{ $employee->jabatan ?? '–' }}</dd>
                </div>

                <div class="border-b border-surface-100 pb-4">
                    <dt class="text-xs font-medium text-surface-500">Unit Kerja / Entitas</dt>
                    <dd class="mt-1 text-sm font-semibold text-surface-900">{{ $employee->unit_kerja ?? '–' }}</dd>
                </div>

                <div class="border-b border-surface-100 pb-4">
                    <dt class="text-xs font-medium text-surface-500">Bidang Fungsional</dt>
                    <dd class="mt-1 text-sm font-semibold text-surface-900">{{ \App\Models\Position::BIDANG_LIST[$bidang] ?? ($bidang ?: '–') }}</dd>
                </div>

                <div class="border-b border-surface-100 pb-4">
                    <dt class="text-xs font-medium text-surface-500">Strata &amp; RM Band</dt>
                    <dd class="mt-1 text-sm font-semibold text-surface-900 flex flex-wrap items-center gap-2">
                        <span>{{ \App\Models\Employee::LEVELS[$employee->level] ?? ($employee->level ?? '–') }}</span>
                        @if (! empty($rmLevel))
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold border {{ \App\Models\Position::rmTheme($rmLevel) }}">
                                {{ $rmLevel }}
                            </span>
                        @endif
                    </dd>
                </div>

                <div class="border-b border-surface-100 pb-4">
                    <dt class="text-xs font-medium text-surface-500">Status Karyawan</dt>
                    <dd class="mt-1 text-sm font-semibold text-surface-900">
                        <span>{{ $employee->status_karyawan ?? 'Tetap (PKWTT)' }}</span>
                        @if ($employee->tanggal_berakhir_kontrak)
                            <div class="text-xs font-normal text-surface-500 tabular-nums mt-0.5">
                                Kontrak s.d. {{ $employee->tanggal_berakhir_kontrak->copy()->locale('id')->translatedFormat('d M Y') }}
                            </div>
                        @endif
                    </dd>
                </div>

                <div class="border-b border-surface-100 pb-4">
                    <dt class="text-xs font-medium text-surface-500">Status Penugasan</dt>
                    <dd class="mt-1 text-sm font-semibold text-surface-900">{{ $employee->status_penugasan ?? 'Definitif' }}</dd>
                </div>

                <div class="border-b border-surface-100 pb-4">
                    <dt class="text-xs font-medium text-surface-500">Jalur Masuk / Rekrutmen</dt>
                    <dd class="mt-1 text-sm font-semibold text-surface-900">{{ $employee->jalur_masuk ?? 'Reguler' }}</dd>
                </div>

                <div class="border-b border-surface-100 pb-4">
                    <dt class="text-xs font-medium text-surface-500">Golongan Ruang</dt>
                    <dd class="mt-1 text-sm font-semibold text-surface-900 font-mono tabular-nums">{{ $employee->golongan ?? '–' }}</dd>
                </div>

                <div class="border-b border-surface-100 pb-4">
                    <dt class="text-xs font-medium text-surface-500">Job Grade</dt>
                    <dd class="mt-1 text-sm font-semibold text-surface-900 font-mono tabular-nums">{{ $employee->job_grade ?? '–' }}</dd>
                </div>

                <div class="border-b border-surface-100 pb-4">
                    <dt class="text-xs font-medium text-surface-500">Person Grade</dt>
                    <dd class="mt-1 text-sm font-semibold text-surface-900 font-mono tabular-nums">{{ $employee->person_grade ?? '–' }}</dd>
                </div>
            </dl>

            <div class="pt-6 mt-6 border-t border-surface-100">
                <div class="mb-5">
                    <h4 class="text-sm font-bold text-surface-900">Ketetapan Masa Kerja &amp; Pensiun</h4>
                    <p class="text-xs text-surface-500 mt-0.5">Riwayat TMT, akumulasi masa dinas, serta proyeksi Batas Usia Pensiun</p>
                </div>

                <dl class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-x-8 gap-y-6">
                    <div class="border-b border-surface-100 pb-4">
                        <dt class="text-xs font-medium text-surface-500">TMT Bekerja Awal</dt>
                        <dd class="mt-1 text-sm font-semibold text-surface-900 flex flex-wrap items-center gap-2">
                            <span class="tabular-nums">{{ $employee->tmt_bekerja?->copy()->locale('id')->translatedFormat('d F Y') ?? '–' }}</span>
                            @if ($employee->masa_kerja)
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full bg-surface-100 text-surface-700 text-xs font-normal tabular-nums">
                                    {{ $employee->masa_kerja }}
                                </span>
                            @endif
                        </dd>
                    </div>

                    <div class="border-b border-surface-100 pb-4">
                        <dt class="text-xs font-medium text-surface-500">TMT Unit Kerja Aktif</dt>
                        <dd class="mt-1 text-sm font-semibold text-surface-900 flex flex-wrap items-center gap-2">
                            <span class="tabular-nums">{{ $employee->tmt_unit_kerja?->copy()->locale('id')->translatedFormat('d F Y') ?? '–' }}</span>
                            @if ($employee->masa_dinas_unit)
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full bg-surface-100 text-surface-700 text-xs font-normal tabular-nums">
                                    {{ $employee->masa_dinas_unit }}
                                </span>
                            @endif
                        </dd>
                    </div>

                    <div class="border-b border-surface-100 pb-4">
                        <dt class="text-xs font-medium text-surface-500">Tanggal Dalam Jabatan</dt>
                        <dd class="mt-1 text-sm font-semibold text-surface-900 tabular-nums">{{ $employee->tanggal_dalam_jabatan?->copy()->locale('id')->translatedFormat('d F Y') ?? '–' }}</dd>
                    </div>

                    <div class="border-b border-surface-100 pb-4">
                        <dt class="text-xs font-medium text-surface-500">Tanggal Diangkat Staf</dt>
                        <dd class="mt-1 text-sm font-semibold text-surface-900 tabular-nums">{{ $employee->tanggal_diangkat_staf?->copy()->locale('id')->translatedFormat('d F Y') ?? '–' }}</dd>
                    </div>

                    <div class="border-b border-surface-100 pb-4">
                        <dt class="text-xs font-medium text-surface-500">Perkiraan Tanggal Pensiun (BUP)</dt>
                        <dd class="mt-1 text-sm font-semibold {{ $employee->pension_date_text_class }} tabular-nums flex flex-wrap items-center gap-2">
                            <span>{{ $employee->effective_tanggal_pensiun?->copy()->locale('id')->translatedFormat('d F Y') ?? '–' }}</span>
                            @if (! $employee->isSeparated())
                                @if ($employee->isPensionReached())
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-danger-100 text-danger-800 border border-danger-200">
                                        <i class="fas fa-user-clock text-[10px]" aria-hidden="true"></i>
                                        <span>Pensiun BUP</span>
                                    </span>
                                @elseif ($employee->isApproachingPension())
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-warning-50 text-warning-800 border border-warning-200 tabular-nums">
                                        <i class="fas fa-hourglass-half text-[10px]" aria-hidden="true"></i>
                                        <span>Menjelang Pensiun ({{ $employee->pension_countdown }})</span>
                                    </span>
                                @endif
                            @endif
                        </dd>
                    </div>
                </dl>
            </div>

            @if ($employee->tanggal_berakhir_sanksi || $employee->isSeparated())
                <div class="pt-6 mt-6 border-t border-surface-100">
                    <div class="mb-5">
                        <h4 class="text-sm font-bold text-surface-900">Catatan Sanksi &amp; Pemberhentian</h4>
                        <p class="text-xs text-surface-500 mt-0.5">Rekam ketetapan indisipliner serta arsip pemberhentian hubungan kerja apabila tercatat</p>
                    </div>

                    <dl class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-x-8 gap-y-6">
                        @if ($employee->tanggal_berakhir_sanksi)
                            <div class="border-b border-surface-100 pb-4">
                                <dt class="text-xs font-medium text-surface-500">Masa Sanksi Indisipliner</dt>
                                <dd class="mt-1 text-sm font-semibold text-surface-900 flex flex-wrap items-center gap-2">
                                    <span class="tabular-nums">s.d. {{ $employee->tanggal_berakhir_sanksi->copy()->locale('id')->translatedFormat('d F Y') }}</span>
                                    @if ($employee->isSanctionActive())
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-danger-50 text-danger-700 border border-danger-200">
                                            <i class="fas fa-gavel text-[10px]" aria-hidden="true"></i>
                                            <span>Masa Sanksi</span>
                                        </span>
                                    @elseif ($employee->isSanctionExpired())
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-danger-50 text-danger-700 border border-danger-200">
                                            <i class="fas fa-gavel text-[10px]" aria-hidden="true"></i>
                                            <span>Sanksi Berakhir</span>
                                        </span>
                                    @endif
                                </dd>
                            </div>
                        @endif

                        @if ($employee->isSeparated())
                            <div class="border-b border-surface-100 pb-4">
                                <dt class="text-xs font-medium text-surface-500">Alasan Pemberhentian</dt>
                                <dd class="mt-1 text-sm font-semibold text-surface-900">{{ $employee->alasan_berhenti ?? '–' }}</dd>
                            </div>

                            <div class="border-b border-surface-100 pb-4">
                                <dt class="text-xs font-medium text-surface-500">Tanggal Pemberhentian</dt>
                                <dd class="mt-1 text-sm font-semibold text-surface-900 tabular-nums">{{ $employee->tanggal_berhenti?->copy()->locale('id')->translatedFormat('d F Y') ?? '–' }}</dd>
                            </div>

                            <div class="border-b border-surface-100 pb-4">
                                <dt class="text-xs font-medium text-surface-500">SK Pemberhentian</dt>
                                <dd class="mt-1 text-sm font-semibold text-surface-900">
                                    <span class="font-mono tabular-nums">{{ $employee->nomor_sk_berhenti ?? '–' }}</span>
                                    @if ($employee->tanggal_sk_berhenti)
                                        <div class="text-xs font-normal text-surface-500 tabular-nums mt-0.5">
                                            Tgl. SK {{ $employee->tanggal_sk_berhenti->copy()->locale('id')->translatedFormat('d M Y') }}
                                        </div>
                                    @endif
                                </dd>
                            </div>
                        @endif
                    </dl>
                </div>
            @endif
        </div>
    </div>

    <!-- TAB 3: RIWAYAT KARIR & MUTASI -->
    <div x-show="activeTab === 'riwayat'" role="tabpanel" id="panel-riwayat" aria-labelledby="tab-riwayat" tabindex="0" x-cloak class="space-y-6">
        <div class="bg-white rounded-2xl border border-surface-200/80 shadow-xs p-6 sm:p-8 space-y-5">
            <!-- Header Riwayat -->
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 border-b border-surface-100 pb-4">
                <div>
                    <h3 class="text-base font-bold text-surface-900">Rekam Jejak Mutasi &amp; Riwayat Jabatan</h3>
                    <p class="text-xs text-surface-500 mt-0.5">Histori pergerakan rotasi, promosi, dan penempatan kerja karyawan</p>
                </div>

                @can(\App\Support\HrisPermission::KARYAWAN_MANAGE)
                    <x-admin.button href="{{ route('admin.employees.job-history.create', $employee) }}" variant="soft" size="sm" icon="fas fa-plus" class="shrink-0">Tambah Riwayat Jabatan</x-admin.button>
                @endcan
            </div>

            @if ($employee->currentJob)
                <x-admin.callout tone="primary" title="Jabatan Definitif Saat Ini">
                    <p class="text-sm font-bold text-surface-900">
                        {{ $employee->currentJob->jabatan }} &mdash; <span class="font-semibold text-surface-700">{{ $employee->currentJob->unit_kerja }}</span>
                    </p>
                    <p class="text-surface-600 text-[11px] tabular-nums mt-0.5">
                        Periode Aktif: <strong>{{ $employee->currentJob->tmt_awal?->copy()->locale('id')->translatedFormat('d M Y') ?? '–' }}</strong> s.d. <strong>{{ $employee->currentJob->tmt_akhir?->copy()->locale('id')->translatedFormat('d M Y') ?? 'Sekarang' }}</strong>
                    </p>
                </x-admin.callout>
            @endif

            <!-- Komponen Penugasan Sementara (Plt/Pjs) -->
            @livewire('admin.employees.penugasan-sementara-manager', ['employee' => $employee], key('penugasan-sementara-' . $employee->nik))

            @livewire('tables.job-history-table', ['employeeId' => $employee->nik], key('riwayat-jabatan-' . $employee->nik))
        </div>
    </div>

    <!-- TAB 4: PENILAIAN (KINERJA, 9-BOX & ASESMEN KOMPETENSI) -->
    @if ($canViewPenilaian)
        <div x-show="activeTab === 'penilaian'" role="tabpanel" id="panel-penilaian" aria-labelledby="tab-penilaian" tabindex="0" x-cloak class="space-y-6">
            @if ($latestEvaluation || $latestAssessment)
                @php
                    $talentEval = $latestTalentEvaluation ?? $latestEvaluation;
                    $talentEff = $latestTalentEffective ?? null;
                    $talentCli = $talentEval?->skor_cli_9box ?? ($talentEff['cli_score'] ?? null);
                    $talentCategory = $talentEval?->kategori_9box ?: ($talentEff['category'] ?? null);
                    $talentRoman = $talentEff['roman'] ?? null;
                    $talentIsCarryCli = $talentEval
                        && $talentEval->skor_cli_9box === null
                        && ($talentEff['cli_is_carry_forward'] ?? false);
                    $hasUncalibratedNewerYear = $latestEvaluation && $talentEval && $latestEvaluation->tahun > $talentEval->tahun;

                    if ($hasUncalibratedNewerYear) {
                        $talentSubtitle = 'Periode '.$latestEvaluation->tahun.' belum dikategorikan';
                    } elseif ($talentEval) {
                        $subtitleParts = array_filter([
                            $talentRoman && ! $talentEval->kategori_9box ? 'Kotak '.$talentRoman : null,
                            \App\Models\Evaluation::boxMeaning($talentCategory),
                            $talentIsCarryCli && ($talentEff['cli_source_year'] ?? null) !== null
                                ? 'Ref. CLI '.$talentEff['cli_source_year']
                                : null,
                        ]);
                        $talentSubtitle = $subtitleParts !== []
                            ? implode(' · ', $subtitleParts)
                            : 'Pemetaan potensi & matriks talenta';
                    } else {
                        $talentSubtitle = 'Pemetaan potensi & matriks talenta';
                    }

                    $assessmentSubtitle = 'Belum ada riwayat asesmen';
                    if ($latestAssessment) {
                        $expiryLabel = $latestAssessment->expired_at
                            ? 's.d. '.$latestAssessment->expired_at->copy()->locale('id')->translatedFormat('d M Y')
                            : null;
                        $assessmentSubtitle = collect([$latestAssessment->kategori_hasil, $expiryLabel])
                            ->filter()
                            ->implode(' · ') ?: 'Asesmen kompetensi eksternal';
                    }

                    $resolvedPenilaianThemes = \App\Models\Evaluation::resolveProfileKpiThemes(
                        $latestEvaluation ? $latestEvaluation->performanceTheme() : 'neutral',
                        $talentEval ? \App\Models\Evaluation::boxKpiThemeFor($talentCategory) : 'neutral',
                        $latestAssessment ? $latestAssessment->validityKpiTheme() : 'neutral',
                    );
                @endphp

                <div role="group" aria-label="Ringkasan penilaian karyawan" class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    @if ($latestEvaluation)
                        <x-admin.kpi-card
                            :title="'Skor '.($latestEvaluation->sistem_kinerja === 'APMS' ? 'APMS' : 'SMK-BK').' ('.$latestEvaluation->tahun.')'"
                            :value="is_null($latestEvaluation->skor_smkbk_9box) ? '–' : number_format($latestEvaluation->skor_smkbk_9box, 2, ',', '.')"
                            :badge="$latestEvaluation->performance_rating"
                            :theme="$resolvedPenilaianThemes['performance']"
                            icon="fas fa-chart-line"
                            subtitle="Capaian kinerja tahun terakhir" />
                    @else
                        <x-admin.kpi-card
                            title="Skor Kinerja Terakhir"
                            value="–"
                            theme="neutral"
                            icon="fas fa-chart-line"
                            subtitle="Belum ada evaluasi tahunan" />
                    @endif

                    @if ($talentEval)
                        <x-admin.kpi-card
                            :title="'Skor CLI & 9-Box ('.$talentEval->tahun.')'"
                            :value="is_null($talentCli) ? '–' : number_format((float) $talentCli, 2, ',', '.')"
                            :badge="$talentCategory ?? 'Belum Dikategorikan'"
                            :theme="$resolvedPenilaianThemes['box']"
                            icon="fas fa-table-cells-large"
                            :subtitle="$talentSubtitle" />
                    @else
                        <x-admin.kpi-card
                            title="Skor CLI & 9-Box"
                            value="–"
                            badge="Belum Dikategorikan"
                            theme="neutral"
                            icon="fas fa-table-cells-large"
                            :subtitle="$talentSubtitle" />
                    @endif

                    @if ($latestAssessment)
                        <x-admin.kpi-card
                            title="Asesmen Kompetensi"
                            :value="is_null($latestAssessment->skor) ? '–' : number_format($latestAssessment->skor, 2, ',', '.')"
                            :badge="$latestAssessment->validityBadge()['label']"
                            :theme="$resolvedPenilaianThemes['assessment']"
                            icon="fas fa-certificate"
                            :subtitle="$assessmentSubtitle" />
                    @else
                        <x-admin.kpi-card
                            title="Asesmen Kompetensi"
                            value="–"
                            theme="neutral"
                            icon="fas fa-certificate"
                            :subtitle="$assessmentSubtitle" />
                    @endif
                </div>
            @endif

            <!-- 4.1 Evaluasi Kinerja & 9-Box Tahunan -->
            <div class="bg-white rounded-2xl border border-surface-200/80 shadow-xs p-6 sm:p-8 space-y-5">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 border-b border-surface-100 pb-4">
                    <div>
                        <h3 class="text-base font-bold text-surface-900">Evaluasi Kinerja &amp; 9-Box Tahunan</h3>
                        <p class="text-xs text-surface-500 mt-0.5">Histori capaian kinerja tahunan (SMK-BK / APMS), skor CLI, dan pemetaan matriks talenta 9-Box</p>
                    </div>
                    @can(\App\Support\HrisPermission::PENILAIAN_MANAGE)
                        <x-admin.button href="{{ route('admin.evaluations.create', $employee->nik) }}" variant="soft" size="sm" icon="fas fa-plus" class="shrink-0">Tambah Evaluasi</x-admin.button>
                    @endcan
                </div>

                @livewire('tables.evaluation-table', ['employeeId' => $employee->nik], key('riwayat-evaluasi-' . $employee->nik))
            </div>

            <!-- 4.2 Riwayat Asesmen Kompetensi -->
            <div class="bg-white rounded-2xl border border-surface-200/80 shadow-xs p-6 sm:p-8 space-y-5">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 border-b border-surface-100 pb-4">
                    <div>
                        <h3 class="text-base font-bold text-surface-900">Riwayat Asesmen Kompetensi</h3>
                        <p class="text-xs text-surface-500 mt-0.5">Rekam jejak asesmen eksternal dan status masa berlaku (3 tahun)</p>
                    </div>
                    @can(\App\Support\HrisPermission::PENILAIAN_MANAGE)
                        <x-admin.button href="{{ route('admin.assessments.create', $employee->nik) }}" variant="soft" size="sm" icon="fas fa-plus" class="shrink-0">Tambah Asesmen</x-admin.button>
                    @endcan
                </div>

                @livewire('tables.assessment-table', ['employeeId' => $employee->nik], key('riwayat-asesmen-' . $employee->nik))
            </div>

            <div class="px-2 flex items-center gap-2 text-xs text-surface-500">
                <i class="fas fa-shield-halved text-primary-600" aria-hidden="true"></i>
                <span>Data evaluasi kinerja, matriks talenta 9-Box, dan hasil asesmen bersifat rahasia sesuai pedoman perlindungan data kepegawaian.</span>
            </div>
        </div>
    @endif

    <!-- TAB 5: PELATIHAN & SERTIFIKASI (L&D) -->
    @php
        $totalTrainingsCount = (int) ($learningSummary['total_trainings'] ?? 0);
        $yearManHours = (int) ($learningSummary['year_man_hours'] ?? 0);
        $certificatesCount = (int) ($learningSummary['certificates_count'] ?? 0);
        $certificateRate = $learningSummary['certificate_rate'] ?? null;
        $pldpCompliance = $learningSummary['pldp_compliance'] ?? null;
    @endphp
    <div x-show="activeTab === 'pelatihan'" role="tabpanel" id="panel-pelatihan" aria-labelledby="tab-pelatihan" tabindex="0" x-cloak class="space-y-6">
        <div role="group" aria-label="Ringkasan pembelajaran karyawan" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <x-admin.kpi-card
                title="Total Pelatihan"
                :value="$totalTrainingsCount"
                subtitle="Program diikuti"
                icon="fas fa-graduation-cap"
                theme="primary"
            />
            <x-admin.kpi-card
                title="Total Jam Pembelajaran (JPL)"
                :value="number_format($learningSummary['total_man_hours'], 0, ',', '.').' jam'"
                subtitle="Akumulasi keseluruhan"
                icon="fas fa-clock"
                theme="neutral"
            />
            <x-admin.kpi-card
                :title="'JPL Tahun '.now()->year"
                :value="number_format($yearManHours, 0, ',', '.').' jam'"
                subtitle="Realisasi tahun berjalan"
                icon="fas fa-calendar-check"
                :theme="$yearManHours > 0 ? 'primary' : 'neutral'"
            />
            <x-admin.kpi-card
                title="Sertifikat Terunggah"
                :value="$certificatesCount"
                :badge="$certificateRate !== null ? $certificateRate.'%' : null"
                :subtitle="'dari '.number_format($totalTrainingsCount, 0, ',', '.').' pelatihan'"
                icon="fas fa-award"
                :theme="$totalTrainingsCount > 0 && $certificatesCount >= $totalTrainingsCount ? 'primary' : 'neutral'"
            />
        </div>

        <div class="bg-white rounded-2xl border border-surface-200/80 shadow-xs p-6 sm:p-8 space-y-5">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 border-b border-surface-100 pb-4">
                <div>
                    <h3 class="text-base font-bold text-surface-900">Riwayat Pelatihan &amp; Sertifikasi</h3>
                    <p class="text-xs text-surface-500 mt-0.5">Daftar kursus, workshop, akumulasi jam pembelajaran, dan sertifikasi teknis karyawan</p>
                </div>

                @can(\App\Support\HrisPermission::PELATIHAN_MANAGE)
                    <x-admin.button href="{{ route('admin.trainings.index') }}" variant="soft" size="sm" icon="fas fa-graduation-cap" class="shrink-0">Kelola Pelatihan</x-admin.button>
                @endcan
            </div>

            @if ($pldpCompliance)
                <x-admin.callout
                    :tone="$pldpCompliance['is_compliant'] ? 'primary' : 'warning'"
                    :title="'Kepatuhan Kepemimpinan ('.$pldpCompliance['label'].')'">
                    @if ($pldpCompliance['is_compliant'])
                        Telah memenuhi {{ $pldpCompliance['label'] }} ({{ $pldpCompliance['completed_year'] }})@if ($pldpCompliance['is_askep']) serta Sertifikasi Askep ({{ $pldpCompliance['askep_completed_year'] }})@endif untuk jenjang jabatan {{ $rmLevel }}.
                    @elseif ($pldpCompliance['completed_year'] === null && $pldpCompliance['is_askep'] && $pldpCompliance['askep_completed_year'] === null)
                        Belum tercatat {{ $pldpCompliance['label'] }} dan Sertifikasi Askep pada riwayat pelatihan untuk jenjang jabatan {{ $rmLevel }}.
                    @elseif ($pldpCompliance['completed_year'] === null)
                        Belum tercatat {{ $pldpCompliance['label'] }} pada riwayat pelatihan untuk jenjang jabatan {{ $rmLevel }}.
                    @else
                        {{ $pldpCompliance['label'] }} telah terpenuhi ({{ $pldpCompliance['completed_year'] }}), namun Sertifikasi Askep belum tercatat pada riwayat pelatihan.
                    @endif
                </x-admin.callout>
            @endif

            @livewire('tables.training-table', ['employeeId' => $employee->nik], key('riwayat-pelatihan-' . $employee->nik))
        </div>
    </div>

</div>
@endsection
