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

    <!-- Top Breadcrumbs & Back Navigation -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <nav class="flex items-center gap-2 text-xs font-medium text-surface-500" aria-label="Breadcrumb">
            <a href="{{ route('admin.employees.index') }}" class="hover:text-primary-700 transition">Core HR</a>
            <i class="fas fa-chevron-right text-[10px] text-surface-400" aria-hidden="true"></i>
            <a href="{{ route('admin.employees.index') }}" class="hover:text-primary-700 transition">Karyawan</a>
            <i class="fas fa-chevron-right text-[10px] text-surface-400" aria-hidden="true"></i>
            <span class="text-surface-900 font-semibold truncate max-w-xs">{{ $employee->nama }}</span>
        </nav>

        <a href="{{ route('admin.employees.index') }}"
            class="inline-flex items-center gap-2 text-xs font-semibold text-surface-600 hover:text-surface-900 hover:underline transition self-start sm:self-auto">
            <i class="fas fa-arrow-left text-[11px]" aria-hidden="true"></i>
            <span>Kembali ke Direktori</span>
        </a>
    </div>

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
                                @elseif ($employee->isMbtActive())
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-warning-100 text-warning-800 border border-warning-200">
                                        <i class="fas fa-hourglass-half text-[10px]" aria-hidden="true"></i>
                                        <span>MBT</span>
                                    </span>
                                @elseif ($employee->isApproachingMbt())
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-warning-50 text-warning-800 border border-warning-200">
                                        <i class="fas fa-hourglass-start text-[10px]" aria-hidden="true"></i>
                                        <span>Menjelang MBT</span>
                                    </span>
                                @endif

                                @if (isset($concurrentJobs) && $concurrentJobs->isNotEmpty())
                                    @php
                                        $concurrentLabel = $concurrentJobs->pluck('status_penugasan')->filter()->unique()->implode(' · ') ?: 'Tugas Rangkap';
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
                            open: {{ $errors->hasAny(['alasan', 'tanggal_berhenti', 'nomor_sk', 'tanggal_sk']) ? 'true' : 'false' }},
                            alasan: @js(old('alasan', 'Pensiun')),
                            tanggal: @js(old('tanggal_berhenti', $separationImpact['pensiun'] ?? $separationImpact['today'])),
                            pensiun: @js($separationImpact['pensiun']),
                            syncDate() { if (this.alasan === 'Pensiun' && this.pensiun) this.tanggal = this.pensiun; }
                        }" class="flex flex-wrap items-center gap-2.5 shrink-0 self-stretch sm:self-auto justify-center">
                        <x-admin.row-menu :label="$employee->nama" text="Aksi Profil">
                            <x-admin.master.menu-item icon="fas fa-pen-to-square" :href="route('admin.employees.edit', $employee)">Edit Profil</x-admin.master.menu-item>
                            <x-admin.master.menu-item icon="fas fa-user-slash" tone="danger" separated @click="open = true">Berhentikan Karyawan</x-admin.master.menu-item>
                        </x-admin.row-menu>

                        @if(Route::has('admin.mutasi.create'))
                            <x-admin.button :href="route('admin.mutasi.create', ['employee_nik' => $employee->nik])" variant="primary" icon="fas fa-arrow-right-arrow-left">Ajukan Mutasi</x-admin.button>
                        @endif

                        <x-admin.modal tone="danger" icon="fas fa-user-slash" form :action="route('admin.employees.separate', $employee)"
                            :title="'Berhentikan '.$employee->nama.'?'"
                            description="Karyawan dilepas dari jabatan dan kursi formasinya menjadi kosong. Tindakan ini tercatat pada Riwayat Perubahan.">
                            {{-- Dampak sebelum eksekusi --}}
                            <div class="rounded-xl border border-warning-200 bg-warning-50 p-3 text-xs text-warning-800 space-y-1" role="note">
                                <p class="font-semibold">Dampak pemberhentian</p>
                                <ul class="list-disc pl-4 space-y-0.5">
                                    <li>Kursi {{ $employee->jabatan }} di {{ $employee->unit_kerja }} menjadi kosong.</li>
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

                        @if(! $employee->isSeparated() && Route::has('admin.mutasi.create'))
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
                        <div class="flex items-start gap-3 text-sm text-warning-900">
                            <i class="fas fa-file-circle-exclamation mt-0.5 text-warning-700" aria-hidden="true"></i>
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
                        <span class="ml-1 px-1.5 py-0.5 rounded-full text-[10px] font-bold bg-surface-200 text-surface-700">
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
                            <span class="ml-1 px-1.5 py-0.5 rounded-full text-[10px] font-bold bg-info-100 text-info-800">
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
                        <span class="ml-1 px-1.5 py-0.5 rounded-full text-[10px] font-bold bg-primary-100 text-primary-800">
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
                    <p class="text-xs text-surface-500 mt-0.5">Data identitas kependudukan, latar belakang keluarga, dan pendidikan formal</p>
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

                <div class="border-b border-surface-100 pb-4">
                    <dt class="text-xs font-medium text-surface-500">Jenjang Pendidikan Terakhir</dt>
                    <dd class="mt-1 text-sm font-semibold text-surface-900">{{ $employee->pendidikan_terakhir ?? '–' }}</dd>
                </div>

                <div class="border-b border-surface-100 pb-4">
                    <dt class="text-xs font-medium text-surface-500">Institusi / Universitas / Sekolah</dt>
                    <dd class="mt-1 text-sm font-semibold text-surface-900">{{ $employee->sekolah ?? '–' }}</dd>
                </div>
            </dl>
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

            <div class="pt-6 mt-6 border-t border-surface-200/80">
                <div class="mb-5">
                    <h4 class="text-sm font-bold text-surface-900">Ketetapan Masa Kerja, MBT &amp; Pensiun</h4>
                    <p class="text-xs text-surface-500 mt-0.5">Riwayat TMT, akumulasi masa dinas, serta proyeksi Masa Bebas Tugas dan Batas Usia Pensiun</p>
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
                        <dt class="text-xs font-medium text-surface-500">Masa Bebas Tugas (MBT)</dt>
                        <dd class="mt-1 text-sm font-semibold {{ $employee->mbt_date_text_class }} font-mono tabular-nums flex flex-wrap items-center gap-2">
                            <span>{{ $employee->effective_tanggal_mbt?->copy()->locale('id')->translatedFormat('d F Y') ?? '–' }}</span>
                            @if (! $employee->isSeparated())
                                @if ($employee->isMbtActive())
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold font-sans bg-warning-50 text-warning-800 border border-warning-200">
                                        Sedang MBT
                                    </span>
                                @elseif ($employee->isApproachingMbt())
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold font-sans bg-warning-50 text-warning-800 border border-warning-200 tabular-nums">
                                        Menjelang MBT ({{ $employee->mbt_countdown }})
                                    </span>
                                @endif
                            @endif
                        </dd>
                    </div>

                    <div class="border-b border-surface-100 pb-4">
                        <dt class="text-xs font-medium text-surface-500">Perkiraan Tanggal Pensiun (BUP)</dt>
                        <dd class="mt-1 text-sm font-semibold {{ ! $employee->isSeparated() && $employee->isPensionReached() ? 'text-danger-700' : 'text-surface-900' }} font-mono tabular-nums flex flex-wrap items-center gap-2">
                            <span>{{ $employee->effective_tanggal_pensiun?->copy()->locale('id')->translatedFormat('d F Y') ?? '–' }}</span>
                            @if (! $employee->isSeparated() && $employee->isPensionReached())
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold font-sans bg-danger-50 text-danger-800 border border-danger-200">
                                    Mencapai BUP
                                </span>
                            @endif
                        </dd>
                    </div>
                </dl>
            </div>

            @if ($employee->tanggal_berakhir_sanksi || $employee->isSeparated())
                <div class="pt-6 mt-6 border-t border-surface-200/80">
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
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold bg-danger-50 text-danger-800 border border-danger-200">
                                            Sanksi Aktif
                                        </span>
                                    @elseif ($employee->isSanctionExpired())
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold bg-warning-50 text-warning-800 border border-warning-200">
                                            Sanksi Berakhir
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
        <div class="bg-white rounded-2xl border border-surface-200/80 shadow-xs overflow-hidden">
            <!-- Header Riwayat -->
            <div class="p-6 border-b border-surface-200/80 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <h3 class="text-base font-bold text-surface-900">Rekam Jejak Mutasi &amp; Riwayat Jabatan</h3>
                    <p class="text-xs text-surface-500 mt-0.5">Histori pergerakan rotasi, promosi, dan penempatan kerja karyawan</p>
                </div>

                @can(\App\Support\HrisPermission::KARYAWAN_MANAGE)
                    <x-admin.button href="{{ route('admin.employees.job-history.create', $employee) }}" variant="soft" size="sm" icon="fas fa-plus" class="shrink-0">Tambah Riwayat Jabatan</x-admin.button>
                @endcan
            </div>

            <div class="p-6 space-y-5">
                @if ($employee->currentJob)
                    <div class="p-4 rounded-xl bg-primary-50/70 border border-primary-200/80 flex items-start gap-3.5">
                        <div class="w-8 h-8 rounded-lg bg-primary-600 text-white flex items-center justify-center text-xs shrink-0 mt-0.5">
                            <i class="fas fa-circle-check" aria-hidden="true"></i>
                        </div>
                        <div class="text-xs text-primary-950 space-y-0.5">
                            <span class="text-xs font-semibold text-primary-800">Jabatan Definitif Saat Ini</span>
                            <p class="text-sm font-bold text-surface-900">
                                {{ $employee->currentJob->jabatan }} &mdash; <span class="font-semibold text-surface-700">{{ $employee->currentJob->unit_kerja }}</span>
                            </p>
                            <p class="text-surface-600 text-[11px] tabular-nums">
                                Periode Aktif: <strong>{{ $employee->currentJob->tmt_awal?->copy()->locale('id')->translatedFormat('d M Y') ?? '–' }}</strong> s.d. <strong>{{ $employee->currentJob->tmt_akhir?->copy()->locale('id')->translatedFormat('d M Y') ?? 'Sekarang' }}</strong>
                            </p>
                        </div>
                    </div>
                @endif

                <!-- Komponen Penugasan Sementara (Plt/Pjs) -->
                @livewire('admin.employees.penugasan-sementara-manager', ['employee' => $employee], key('penugasan-sementara-' . $employee->nik))

                @livewire('tables.job-history-table', ['employeeId' => $employee->nik], key('riwayat-jabatan-' . $employee->nik))
            </div>
        </div>
    </div>

    <!-- TAB 4: PENILAIAN (KINERJA, 9-BOX & ASESMEN KOMPETENSI) -->
    @if ($canViewPenilaian)
        <div x-show="activeTab === 'penilaian'" role="tabpanel" id="panel-penilaian" aria-labelledby="tab-penilaian" tabindex="0" x-cloak class="space-y-6">
            @if ($latestEvaluation || $latestAssessment)
                @php
                    $talentEval = $latestTalentEvaluation ?? $latestEvaluation;
                    $hasUncalibratedNewerYear = $latestEvaluation && $talentEval && $latestEvaluation->tahun > $talentEval->tahun;
                    $talentSubtitle = $talentEval
                        ? ($hasUncalibratedNewerYear
                            ? 'Periode '.$latestEvaluation->tahun.' belum dikategorikan'
                            : (\App\Models\Evaluation::boxMeaning($talentEval->kategori_9box) ?? 'Pemetaan potensi & matriks talenta'))
                        : 'Pemetaan potensi & matriks talenta';

                    $assessmentSubtitle = 'Belum ada riwayat asesmen';
                    if ($latestAssessment) {
                        $expiryLabel = $latestAssessment->expired_at
                            ? 's.d. '.$latestAssessment->expired_at->copy()->locale('id')->translatedFormat('d M Y')
                            : null;
                        $assessmentSubtitle = collect([$latestAssessment->kategori_hasil, $expiryLabel])
                            ->filter()
                            ->implode(' · ') ?: 'Asesmen kompetensi eksternal';
                    }
                @endphp

                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    @if ($latestEvaluation)
                        <x-admin.kpi-card
                            :title="'Skor '.($latestEvaluation->sistem_kinerja === 'APMS' ? 'APMS' : 'SMK-BK').' ('.$latestEvaluation->tahun.')'"
                            :value="is_null($latestEvaluation->skor_smkbk_9box) ? '–' : number_format($latestEvaluation->skor_smkbk_9box, 2, ',', '.')"
                            :badge="$latestEvaluation->performance_rating"
                            :theme="$latestEvaluation->performanceTheme()"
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
                            :value="is_null($talentEval->skor_cli_9box) ? '–' : number_format($talentEval->skor_cli_9box, 2, ',', '.')"
                            :badge="$talentEval->kategori_9box ?? 'Belum Dikategorikan'"
                            :theme="$talentEval->boxKpiTheme()"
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
                            :theme="$latestAssessment->validityKpiTheme()"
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
    <div x-show="activeTab === 'pelatihan'" role="tabpanel" id="panel-pelatihan" aria-labelledby="tab-pelatihan" tabindex="0" x-cloak class="space-y-6">
        <div class="bg-white rounded-2xl border border-surface-200/80 shadow-xs overflow-hidden">
            <div class="p-6 border-b border-surface-200/80 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <h3 class="text-base font-bold text-surface-900">Riwayat Pelatihan &amp; Sertifikasi</h3>
                    <p class="text-xs text-surface-500 mt-0.5">Daftar kursus, workshop, akumulasi jam pembelajaran, dan sertifikasi teknis karyawan</p>
                </div>

                @can(\App\Support\HrisPermission::PELATIHAN_MANAGE)
                    <x-admin.button href="{{ route('admin.trainings.index') }}" variant="secondary" size="sm" icon="fas fa-graduation-cap" class="shrink-0">Modul Pelatihan</x-admin.button>
                @endcan
            </div>

            <dl role="group" aria-label="Ringkasan pembelajaran karyawan"
                class="grid grid-cols-1 sm:grid-cols-3 gap-x-6 gap-y-3 px-6 py-4 bg-surface-50 border-b border-surface-200">
                <div>
                    <dt class="text-[11px] font-medium text-surface-500">Total Pelatihan</dt>
                    <dd class="font-mono tabular-nums text-sm font-bold text-surface-900 mt-0.5">{{ number_format($learningSummary['total_trainings'], 0, ',', '.') }}</dd>
                </div>
                <div>
                    <dt class="text-[11px] font-medium text-surface-500">Total Jam Pembelajaran (JPL)</dt>
                    <dd class="font-mono tabular-nums text-sm font-bold text-surface-900 mt-0.5">
                        {{ number_format($learningSummary['total_man_hours'], 0, ',', '.') }}
                        <span class="font-sans text-[11px] font-normal text-surface-500">jam</span>
                    </dd>
                </div>
                <div>
                    <dt class="text-[11px] font-medium text-surface-500">Sertifikat Terunggah</dt>
                    <dd class="font-mono tabular-nums text-sm font-bold text-surface-900 mt-0.5">
                        {{ number_format($learningSummary['certificates_count'], 0, ',', '.') }}
                        <span class="font-sans text-[11px] font-normal text-surface-500">dari {{ number_format($learningSummary['total_trainings'], 0, ',', '.') }}</span>
                    </dd>
                </div>
            </dl>

            <div class="p-6">
                @livewire('tables.training-table', ['employeeId' => $employee->nik], key('riwayat-pelatihan-' . $employee->nik))
            </div>
        </div>
    </div>

</div>
@endsection
