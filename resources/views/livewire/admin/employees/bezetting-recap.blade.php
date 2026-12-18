@php
    $kpi = $recap['kpi'];
    $meta = $recap['meta'];
    $unitCounts = $recap['unit_counts'];
    $unitSummary = $recap['unit_summary'];
    $dinamika = $kpi['dinamika'] ?? ['masuk' => 0, 'mutasi' => 0, 'keluar' => 0];
    $share = fn (int $count) => $kpi['total'] > 0 ? round(($count / $kpi['total']) * 100).'%' : null;
    $loadingTargets = 'year,month,previousMonth,nextMonth,setView,selectUnit,level,wilayah,unitKerja,rmLevel,bidang,statusKhusus,search,perPage,resetFilters,clearKpiFilters,toggleKpiLevel,toggleKpiSpecial,gotoPage,nextPage,previousPage';

    $periodBadge = match ($periodState) {
        'closed' => ['label' => 'Periode Ditutup · Rev '.($period?->revision ?? 1), 'class' => 'bg-primary-50 text-primary-800 border-primary-200', 'icon' => 'fa-lock'],
        'draft' => ['label' => 'Draf Tersimpan · Rev '.($period?->revision ?? 1), 'class' => 'bg-warning-50 text-warning-800 border-warning-200', 'icon' => 'fa-file-pen'],
        default => null,
    };

    $formatDate = static fn (?string $date): string => filled($date)
        ? \Carbon\Carbon::parse($date)->locale('id')->translatedFormat('d M Y')
        : '—';

    $specialStrip = [
        'menjelang_pensiun' => [
            'label' => 'Menjelang Pensiun',
            'icon' => 'fas fa-hourglass-half',
            'count' => (int) ($kpi['menjelang_pensiun'] ?? 0),
            'title' => 'Menjelang Batas Usia Pensiun (dalam 6 bulan ke depan)',
            'on' => 'bg-warning text-white border-warning shadow-xs',
            'off' => 'bg-white text-warning-800 border-warning-200 hover:bg-warning-50',
            'badge' => 'bg-warning-100 text-warning-800',
        ],
        'rangkap' => [
            'label' => 'Tugas Rangkap',
            'icon' => 'fas fa-briefcase',
            'count' => (int) ($kpi['rangkap'] ?? 0),
            'title' => 'Karyawan yang merangkap penugasan Plt atau Pj di luar jabatan utama',
            'on' => 'bg-info text-white border-info shadow-xs',
            'off' => 'bg-white text-info-700 border-info-200 hover:bg-info-50',
            'badge' => 'bg-info-100 text-info-800',
        ],
    ];
    if (($kpi['bup'] ?? 0) > 0 || $statusKhusus === 'bup') {
        $specialStrip['bup'] = [
            'label' => 'Melewati BUP',
            'icon' => 'fas fa-user-clock',
            'count' => (int) ($kpi['bup'] ?? 0),
            'title' => 'Telah mencapai atau melewati Batas Usia Pensiun (56 tahun)',
            'on' => 'bg-danger text-white border-danger shadow-xs',
            'off' => 'bg-white text-danger-700 border-danger-200 hover:bg-danger-50',
            'badge' => 'bg-danger-100 text-danger-800',
        ];
    }

    $fmt = static fn (int|float $number): string => number_format((int) $number, 0, ',', '.');
    $summaryColumns = [
        ['key' => 'rm1', 'label' => 'RM-1', 'unit_class' => ''],
        ['key' => 'rm2', 'label' => 'RM-2', 'unit_class' => ''],
        ['key' => 'rm3', 'label' => 'RM-3', 'unit_class' => ''],
        ['key' => 'karpim', 'label' => 'Karpim', 'unit_class' => 'font-semibold text-info-700'],
        ['key' => 'karpel', 'label' => 'Karpel', 'unit_class' => 'text-surface-600'],
        ['key' => 'keu', 'label' => 'KEU', 'unit_class' => ''],
        ['key' => 'tan', 'label' => 'TAN', 'unit_class' => ''],
        ['key' => 'tek', 'label' => 'TEK', 'unit_class' => ''],
        ['key' => 'umu', 'label' => 'UMU', 'unit_class' => ''],
        ['key' => 'rangkap', 'label' => 'Rangkap', 'unit_class' => ''],
        ['key' => 'menjelang_pensiun', 'label' => 'Menjelang Pensiun', 'unit_class' => ''],
        ['key' => 'total', 'label' => 'Total', 'unit_class' => 'font-bold text-primary-800', 'sub_class' => 'font-bold'],
    ];
@endphp

<div class="space-y-6" x-data="{
    copiedNik: null,
    copyNik(nik) {
        navigator.clipboard?.writeText(nik);
        this.copiedNik = nik;
        setTimeout(() => { this.copiedNik = null; }, 2000);
    }
}">
    @if ($flash)
        <div role="status" class="rounded-xl border border-primary-200 bg-primary-50 px-4 py-3 text-xs font-semibold text-primary-800 flex items-center justify-between gap-3">
            <span class="flex items-center gap-2">
                <i class="fas fa-check-circle text-primary-600" aria-hidden="true"></i>
                <span>{{ $flash }}</span>
            </span>
            <button type="button" wire:click="$set('flash', null)" class="text-primary-700 hover:text-primary-900 cursor-pointer" aria-label="Tutup pemberitahuan">
                <i class="fas fa-times" aria-hidden="true"></i>
            </button>
        </div>
    @endif

    {{-- Period Selector & Governance Card --}}
    <div class="bg-white rounded-2xl border border-surface-200/80 shadow-xs overflow-hidden">
        <div class="px-5 py-3.5 flex flex-col lg:flex-row lg:items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-2.5">
                <span class="text-xs font-semibold text-surface-600 flex items-center gap-1.5">
                    <i class="fas fa-calendar-alt text-primary-600" aria-hidden="true"></i>
                    <span>Periode Rekap:</span>
                </span>

                <div class="inline-flex items-center gap-1 rounded-lg border border-surface-200 bg-surface-50 p-1">
                    <button type="button" wire:click="previousMonth" @disabled(! $canGoPrevious)
                        aria-label="Bulan sebelumnya" title="Bulan sebelumnya"
                        class="inline-flex items-center justify-center w-7 h-7 rounded-md bg-white border border-surface-200 text-surface-700 hover:bg-surface-100 disabled:opacity-40 disabled:cursor-not-allowed cursor-pointer transition">
                        <i class="fas fa-chevron-left text-[10px]" aria-hidden="true"></i>
                    </button>

                    <div class="inline-flex items-center gap-2 px-2 py-0.5 rounded-md bg-white border border-surface-200 text-xs">
                        <x-admin.listbox
                            id="bezetting-recap-month"
                            label="Bulan rekap"
                            model="month"
                            :value="$month"
                            :options="$monthOptions"
                            variant="inline"
                        />
                        <span class="text-surface-300" aria-hidden="true">/</span>
                        <x-admin.listbox
                            id="bezetting-recap-year"
                            label="Tahun rekap"
                            model="year"
                            :value="$year"
                            :options="$availableYears"
                            variant="inline"
                        />
                    </div>

                    <button type="button" wire:click="nextMonth" @disabled(! $canGoNext)
                        aria-label="Bulan berikutnya" title="Bulan berikutnya"
                        class="inline-flex items-center justify-center w-7 h-7 rounded-md bg-white border border-surface-200 text-surface-700 hover:bg-surface-100 disabled:opacity-40 disabled:cursor-not-allowed cursor-pointer transition">
                        <i class="fas fa-chevron-right text-[10px]" aria-hidden="true"></i>
                    </button>
                </div>

                @if ($periodBadge)
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full border text-[11px] font-semibold {{ $periodBadge['class'] }}">
                        <i class="fas {{ $periodBadge['icon'] }} text-[10px]" aria-hidden="true"></i>
                        <span>{{ $periodBadge['label'] }}</span>
                    </span>
                @endif

                <span wire:loading.delay wire:target="year,month,previousMonth,nextMonth" class="text-[11px] text-surface-500">
                    <i class="fas fa-circle-notch fa-spin" aria-hidden="true"></i> Memuat periode…
                </span>
            </div>

            <div class="flex flex-wrap items-center gap-2 shrink-0">
                <span class="text-[11px] text-surface-500 hidden sm:inline">
                    Posisi akhir bulan ({{ $formatDate($meta['as_of']) }})
                </span>
                @if ($canExport)
                    <x-admin.button :href="$this->exportUrl()" variant="secondary" size="sm" icon="fas fa-file-excel">
                        Unduh Bezetting (.xlsx)
                    </x-admin.button>
                @endif
            </div>
        </div>

        {{-- Historical Period Governance Banner (follows MPP period pattern) --}}
        @if ($periodState !== 'live')
            <div role="status" class="px-5 py-2.5 border-t flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-xs
                {{ $periodState === 'closed' ? 'bg-primary-50/70 border-primary-200 text-primary-800' : 'bg-warning-50 border-warning-200 text-warning-800' }}">
                <div class="space-y-0.5">
                    <p class="flex items-center gap-2 font-semibold">
                        <i class="fas {{ $periodState === 'closed' ? 'fa-lock' : 'fa-triangle-exclamation' }}" aria-hidden="true"></i>
                        <span>
                            @if ($periodState === 'closed')
                                Periode {{ $meta['short_label'] }} ditutup oleh {{ $period->closer?->name ?? 'sistem' }} · {{ $periodStamps['closed'] }} · Revisi {{ $period->revision }}
                            @elseif ($periodState === 'draft')
                                Draf periode {{ $meta['short_label'] }} direkam oleh {{ $period->capturer?->name ?? 'sistem' }} · {{ $periodStamps['captured'] }}. Belum ditutup.
                            @else
                                Periode {{ $meta['short_label'] }} belum ditutup: daftar dibangun dari riwayat jabatan per {{ $formatDate($meta['as_of']) }}.
                            @endif
                        </span>
                    </p>
                    @if ($periodState === 'closed' && $period?->close_note)
                        <p class="pl-6 text-[11px]">Catatan: {{ $period->close_note }}</p>
                    @endif
                </div>

                @if ($canManagePeriod && $periodAction === '')
                    <div class="flex items-center gap-2 self-start sm:self-auto shrink-0">
                        @if ($periodState === 'unclosed')
                            <button type="button" wire:click="capturePeriod" wire:loading.attr="disabled" wire:target="capturePeriod"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-lg bg-white border border-warning-200 text-warning-800 hover:bg-warning-100 disabled:opacity-60 transition cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500">
                                <i class="fas fa-circle-notch fa-spin" wire:loading wire:target="capturePeriod" aria-hidden="true"></i>
                                <span>Rekam Draf</span>
                            </button>
                        @elseif ($periodState === 'draft')
                            <button type="button" wire:click="capturePeriod" wire:loading.attr="disabled" wire:target="capturePeriod"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-lg bg-white border border-warning-200 text-warning-800 hover:bg-warning-100 disabled:opacity-60 transition cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500">
                                <i class="fas fa-circle-notch fa-spin" wire:loading wire:target="capturePeriod" aria-hidden="true"></i>
                                <span>Perbarui Draf</span>
                            </button>
                            <button type="button" wire:click="requestPeriodAction('close')"
                                class="px-3 py-1.5 text-xs font-semibold rounded-lg bg-primary-700 text-white hover:bg-primary-800 transition cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500">
                                Tutup Periode
                            </button>
                        @else
                            <button type="button" wire:click="requestPeriodAction('reopen')"
                                class="px-3 py-1.5 text-xs font-semibold rounded-lg bg-white border border-primary-300 text-primary-800 hover:bg-primary-100 transition cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500">
                                Buka Kembali
                            </button>
                        @endif
                    </div>
                @endif
            </div>

            @if ($canManagePeriod && $periodAction !== '')
                <div role="alertdialog" aria-labelledby="bezetting-period-action-title" class="px-5 py-3 border-t border-warning-200 bg-warning-50 text-xs text-warning-800 space-y-2.5">
                    @if ($periodAction === 'close')
                        <p id="bezetting-period-action-title" class="font-bold">Tutup periode Bezetting {{ $meta['short_label'] }}?</p>
                        <p>Rekap Bezetting dan ringkasan per unit pada bulan ini dibekukan sesuai draf. Perubahan data karyawan setelahnya tidak memengaruhi arsip ini.</p>
                        <div>
                            <label for="bezetting-period-note" class="block font-semibold mb-1">Catatan penutupan (opsional)</label>
                            <textarea id="bezetting-period-note" wire:model="periodNote" rows="2" maxlength="500"
                                placeholder="Contoh: Rekonsiliasi Bezetting bulanan disetujui Bagian SDM"
                                class="w-full px-3 py-2 bg-white border border-surface-200 text-surface-800 rounded-lg text-xs focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500/30 focus-visible:border-primary-500"></textarea>
                        </div>
                    @else
                        <p id="bezetting-period-action-title" class="font-bold">Buka kembali periode Bezetting {{ $meta['short_label'] }}?</p>
                        <p>Periode kembali berstatus draf dengan nomor revisi bertambah dan perlu ditutup ulang. Alasan tercatat pada riwayat perubahan.</p>
                        <div>
                            <label for="bezetting-period-reason" class="block font-semibold mb-1">Alasan membuka kembali <span class="text-danger-700">*</span></label>
                            <textarea id="bezetting-period-reason" wire:model="periodReason" rows="2" maxlength="500" required aria-required="true"
                                placeholder="Contoh: Koreksi riwayat mutasi susulan bulan tersebut"
                                class="w-full px-3 py-2 bg-white border border-surface-200 text-surface-800 rounded-lg text-xs focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500/30 focus-visible:border-primary-500"></textarea>
                            <p class="text-[11px] text-surface-500 mt-1">Minimal 10 karakter, maksimal 500 karakter.</p>
                        </div>
                    @endif

                    @if ($periodError)
                        <p role="alert" class="font-semibold text-danger-700">{{ $periodError }}</p>
                    @endif

                    <div class="flex items-center gap-2">
                        <button type="button" wire:click="cancelPeriodAction"
                            class="px-3 py-1.5 text-xs font-semibold rounded-lg bg-white border border-surface-200 text-surface-700 hover:bg-surface-50 transition cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500">
                            Batal
                        </button>
                        <button type="button" wire:click="confirmPeriodAction" wire:loading.attr="disabled" wire:target="confirmPeriodAction"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-lg bg-primary-700 text-white hover:bg-primary-800 disabled:opacity-60 transition cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500">
                            <i class="fas fa-circle-notch fa-spin" wire:loading wire:target="confirmPeriodAction" aria-hidden="true"></i>
                            <span wire:loading.remove wire:target="confirmPeriodAction">{{ $periodAction === 'close' ? 'Tutup Periode' : 'Buka Kembali' }}</span>
                            <span wire:loading wire:target="confirmPeriodAction">Memproses…</span>
                        </button>
                    </div>
                </div>
            @endif
        @endif

        @if ($periodError && $periodAction === '')
            <div role="alert" class="px-5 py-2.5 bg-danger-50 border-t border-danger-200 text-xs font-semibold text-danger-700">
                {{ $periodError }}
            </div>
        @endif

        @if (($meta['missing_history_count'] ?? 0) > 0)
            <div class="px-5 py-2.5 bg-info-50/70 border-t border-info-200 text-xs text-info-800 flex items-center gap-2">
                <i class="fas fa-circle-info text-info-600 shrink-0" aria-hidden="true"></i>
                <span>
                    Terdapat <strong>{{ $fmt($meta['missing_history_count']) }}</strong> karyawan aktif pada periode {{ $meta['short_label'] }} yang belum memiliki catatan riwayat jabatan untuk bulan tersebut, sehingga tidak ditampilkan pada daftar historis ini.
                </span>
            </div>
        @endif
    </div>

    {{-- 4 KPI Cards (aligned with Daftar Karyawan: Total · Karpim · Karpel · Unit Kerja) --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
        <x-admin.kpi-card
            title="Total Karyawan"
            :value="$kpi['total']"
            subtitle="Aktif per akhir {{ $meta['short_label'] }}"
            icon="fas fa-users"
            theme="primary"
            :active="$level === '' && $statusKhusus === ''"
            :aria-current="$level === '' && $statusKhusus === '' ? 'true' : null"
            wire:click="clearKpiFilters"
        />

        <x-admin.kpi-card
            title="Karyawan Pimpinan"
            :value="$kpi['karpim']"
            :badge="$share((int) $kpi['karpim'])"
            subtitle="Pimpinan & Manajerial"
            icon="fas fa-user-tie"
            theme="info"
            :active="$level === \App\Models\Employee::LEVEL_KARPIM"
            :aria-current="$level === \App\Models\Employee::LEVEL_KARPIM ? 'true' : null"
            wire:click="toggleKpiLevel('{{ \App\Models\Employee::LEVEL_KARPIM }}')"
        />

        <x-admin.kpi-card
            title="Karyawan Pelaksana"
            :value="$kpi['karpel']"
            :badge="$share((int) $kpi['karpel'])"
            subtitle="Staf & Lapangan"
            icon="fas fa-id-badge"
            theme="earth"
            :active="$level === \App\Models\Employee::LEVEL_KARPEL"
            :aria-current="$level === \App\Models\Employee::LEVEL_KARPEL ? 'true' : null"
            wire:click="toggleKpiLevel('{{ \App\Models\Employee::LEVEL_KARPEL }}')"
        />

        <x-admin.kpi-card
            title="Unit Kerja"
            :value="$kpi['units']"
            subtitle="Entitas pada {{ $meta['short_label'] }}"
            icon="fas fa-building"
            theme="teal"
        />
    </div>

    {{-- Governance & Monthly Movement Quick Strip --}}
    <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-2.5 bg-surface-50 border border-surface-200/80 rounded-xl text-xs shadow-2xs">
        <div class="flex flex-wrap items-center gap-2">
            <span class="font-bold text-surface-700 flex items-center gap-1.5 mr-1">
                <i class="fas fa-shield-alt text-primary-600" aria-hidden="true"></i> Status Kepegawaian &amp; Penugasan:
            </span>

            @foreach ($specialStrip as $value => $chip)
                @php $on = $statusKhusus === $value; @endphp
                <button type="button" wire:key="recap-strip-{{ $value }}"
                    wire:click="toggleKpiSpecial('{{ $value }}')"
                    title="{{ $chip['title'] }}"
                    aria-pressed="{{ $on ? 'true' : 'false' }}"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border text-xs font-semibold transition cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 {{ $on ? $chip['on'] : $chip['off'] }}">
                    <i class="{{ $chip['icon'] }} text-[11px]" aria-hidden="true"></i>
                    <span>{{ $chip['label'] }}</span>
                    <span class="px-1.5 py-0.5 rounded-full text-[10px] font-bold tabular-nums {{ $on ? 'bg-white/20 text-white' : $chip['badge'] }}">
                        {{ $fmt($chip['count']) }}
                    </span>
                </button>
            @endforeach
        </div>

        <div class="flex flex-wrap items-center gap-2 text-xs text-surface-600">
            <span class="font-semibold text-surface-700">Pergerakan {{ $meta['short_label'] }}:</span>
            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-white border border-surface-200 font-medium tabular-nums">
                <span class="text-primary-700 font-semibold">{{ $fmt($dinamika['masuk']) }} Masuk</span>
                <span class="text-surface-300" aria-hidden="true">·</span>
                <span class="text-info-700 font-semibold">{{ $fmt($dinamika['mutasi']) }} Mutasi</span>
                <span class="text-surface-300" aria-hidden="true">·</span>
                <span class="text-surface-700 font-semibold">{{ $fmt($dinamika['keluar']) }} Keluar</span>
            </span>
        </div>
    </div>

    {{-- Main Recap Card --}}
    <x-admin.table.card>
        <x-admin.table.toolbar
            :table-id="$this->getId()"
            :filters="$toolbarFilters"
            :filter-values="$this->activeFilterValues()"
            :has-active-filters="$hasActiveFilters"
            :search="$search"
            search-placeholder="Cari NIK, Nama, Jabatan, atau Unit Kerja..."
        />

        @if ($view === 'daftar')
            <x-admin.table.header
                title="Daftar Bezetting — {{ $meta['period_label'] }}"
                :paginator="$paginator"
                noun="Karyawan"
            >
                <x-slot:actions>
                    <x-admin.segmented
                        label="Tampilan Rekap Bezetting"
                        :options="['daftar' => 'Daftar Bezetting', 'ringkasan' => 'Ringkasan per Unit']"
                        :current="$view"
                        action="setView"
                    />
                </x-slot:actions>
            </x-admin.table.header>

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs" wire:loading.attr="aria-busy" wire:target="{{ $loadingTargets }}">
                    <thead class="bg-surface-50 border-b border-surface-200">
                        <tr>
                            <x-admin.table.th align="center" class="w-12">No.</x-admin.table.th>
                            <x-admin.table.th>Karyawan &amp; NIK</x-admin.table.th>
                            <x-admin.table.th>Jabatan &amp; Penugasan</x-admin.table.th>
                            <x-admin.table.th align="center" title="Golongan, Resource Management (RM) Band, dan Bidang Fungsional">Gol / RM / Bidang</x-admin.table.th>
                            <x-admin.table.th title="Terhitung Mulai Tanggal (TMT) Jabatan dan TMT Penempatan di Unit Kerja">Tgl. Jabatan &amp; TMT Unit</x-admin.table.th>
                            <x-admin.table.th align="center" title="Tanggal Pensiun (BUP) serta status Menjelang Pensiun / BUP pada periode ini">Pensiun &amp; Catatan</x-admin.table.th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-surface-100 text-surface-800" wire:loading.delay.remove wire:target="{{ $loadingTargets }}">
                        @php $lastRenderedUnit = null; @endphp
                        @forelse ($paginator as $row)
                            @if ($row['unit_kerja'] !== $lastRenderedUnit)
                                @php $lastRenderedUnit = $row['unit_kerja']; @endphp
                                <tr class="bg-primary-50/60 border-y border-primary-100">
                                    <td colspan="6" class="px-4 py-2">
                                        <div class="flex flex-wrap items-center justify-between gap-2">
                                            <div class="flex flex-wrap items-center gap-1.5">
                                                <span class="font-bold text-primary-900">{{ $row['unit_kerja'] ?: 'Tanpa Unit Kerja' }}</span>
                                                @if (filled($row['wilayah']))
                                                    <span class="text-surface-400" aria-hidden="true">—</span>
                                                    <span class="text-[11px] text-surface-500">{{ $row['wilayah'] }}</span>
                                                @endif
                                            </div>
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold bg-white border border-primary-200 text-primary-800 tabular-nums">
                                                {{ $fmt((int) ($unitCounts[$row['unit_kerja']] ?? 0)) }} Karyawan
                                            </span>
                                        </div>
                                    </td>
                                </tr>
                            @endif

                            <tr class="hover:bg-surface-50/80 transition duration-150" wire:key="bezetting-row-{{ $row['nik'] }}">
                                <td class="px-4 py-3 text-center font-mono text-[11px] text-surface-500 tabular-nums">
                                    {{ $paginator->firstItem() + $loop->index }}
                                </td>

                                <td class="px-4 py-3">
                                    <div class="min-w-0">
                                        @if ($row['exists_in_employees'])
                                            <a href="{{ route('admin.employees.show', $row['nik']) }}"
                                                class="font-semibold text-surface-900 hover:text-primary-700 hover:underline transition block">
                                                <x-highlight :term="$search" :text="$row['nama']" />
                                            </a>
                                        @else
                                            <span class="font-semibold text-surface-700 block">{{ $row['nama'] }}</span>
                                        @endif

                                        <div class="flex flex-wrap items-center gap-1.5 mt-0.5">
                                            <span class="font-mono text-[11px] text-surface-500 tabular-nums">
                                                <x-highlight :term="$search" :text="$row['nik']" />
                                            </span>
                                            <button type="button" @click="copyNik('{{ $row['nik'] }}')"
                                                class="text-surface-400 hover:text-surface-700 text-[11px] transition cursor-pointer"
                                                title="Salin NIK" aria-label="Salin NIK {{ $row['nik'] }}">
                                                <i :class="copiedNik === '{{ $row['nik'] }}' ? 'fas fa-check text-primary-600' : 'far fa-copy'" aria-hidden="true"></i>
                                            </button>

                                            @if ($row['is_sanction'])
                                                <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] font-bold bg-danger-50 text-danger-700 border border-danger-200">
                                                    <i class="fas fa-gavel text-[10px]" aria-hidden="true"></i> Diperbantukan
                                                </span>
                                            @endif
                                            @if ($row['is_overflow'])
                                                <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] font-medium bg-surface-100 text-surface-700 border border-surface-200">
                                                    Overflow
                                                </span>
                                            @endif
                                            @if (! empty($row['is_ckp']))
                                                <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] font-semibold bg-earth-50 text-earth-800 border border-earth-200">
                                                    <i class="fas fa-seedling text-[10px]" aria-hidden="true"></i> CKP (Transisi)
                                                </span>
                                            @endif
                                        </div>
                                    </div>
                                </td>

                                <td class="px-4 py-3">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span class="font-medium text-surface-900">
                                            <x-highlight :term="$search" :text="$row['jabatan']" />
                                        </span>
                                        @if ($row['status_penugasan'] !== \App\Models\Employee::STATUS_DEFINITIF)
                                            <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold bg-info-50 text-info-800 border border-info-200"
                                                title="{{ $row['status_penugasan'] }}">
                                                {{ \App\Models\Employee::assignmentStatusBadge($row['status_penugasan']) }}
                                            </span>
                                        @endif
                                    </div>
                                    <div class="text-[11px] text-surface-500 mt-0.5">
                                        {{ $row['level'] ?? '—' }}
                                    </div>
                                    @if (filled($row['tugas_rangkap']))
                                        <div class="mt-1 flex flex-wrap gap-1">
                                            @foreach (explode('; ', (string) $row['tugas_rangkap']) as $duty)
                                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[11px] font-medium bg-info-50 text-info-800 border border-info-200">
                                                    <i class="fas fa-briefcase text-[10px]" aria-hidden="true"></i>
                                                    <span>{{ $duty }}</span>
                                                </span>
                                            @endforeach
                                        </div>
                                    @endif
                                </td>

                                <td class="px-4 py-3 text-center whitespace-nowrap">
                                    <div class="flex flex-col items-center gap-1">
                                        <span class="font-mono text-xs font-semibold text-surface-800 tabular-nums">
                                            {{ $row['golongan'] ?: '—' }}
                                        </span>
                                        <div class="flex items-center gap-1.5">
                                            @if ($row['rm_level'])
                                                <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-semibold border {{ \App\Models\Position::rmTheme($row['rm_level']) }}">
                                                    {{ $row['rm_level'] }}
                                                </span>
                                            @endif
                                            @if ($row['bidang'])
                                                <span class="text-[11px] font-medium text-surface-600">{{ $row['bidang'] }}</span>
                                            @endif
                                        </div>
                                    </div>
                                </td>

                                <td class="px-4 py-3 whitespace-nowrap">
                                    <div class="text-xs text-surface-800">
                                        <span class="text-surface-500">Jabatan:</span>
                                        <span class="font-mono tabular-nums">{{ $formatDate($row['tanggal_dalam_jabatan']) }}</span>
                                    </div>
                                    <div class="text-[11px] text-surface-500 mt-0.5">
                                        <span>Unit:</span>
                                        <span class="font-mono tabular-nums">{{ $formatDate($row['tmt_unit_kerja']) }}</span>
                                    </div>
                                </td>

                                <td class="px-4 py-3 text-center whitespace-nowrap">
                                    <div class="flex flex-col items-center gap-1">
                                        @if ($row['status_kepegawaian'] === 'Menjelang Pensiun')
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[10px] font-bold border bg-warning-100 text-warning-800 border-warning-200">
                                                <i class="fas fa-hourglass-half text-[10px]" aria-hidden="true"></i>
                                                <span>Menjelang Pensiun</span>
                                            </span>
                                        @elseif ($row['status_kepegawaian'] === 'Melewati BUP')
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[10px] font-bold border bg-danger-100 text-danger-800 border-danger-200">
                                                <i class="fas fa-user-clock text-[10px]" aria-hidden="true"></i>
                                                <span>Melewati BUP</span>
                                            </span>
                                        @endif
                                        <span class="text-[11px] text-surface-600 font-mono tabular-nums">
                                            {{ $formatDate($row['tanggal_pensiun']) }}
                                        </span>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            @if ($hasActiveFilters)
                                <x-admin.table.empty-state :colspan="6" icon="fas fa-users-slash" message="Tidak ada karyawan pada periode ini yang sesuai dengan pencarian atau filter.">
                                    <x-admin.button variant="secondary" size="sm" icon="fas fa-rotate-left" wire:click="resetFilters" target="resetFilters">Reset Filter</x-admin.button>
                                </x-admin.table.empty-state>
                            @else
                                <x-admin.table.empty-state :colspan="6" icon="fas fa-calendar-xmark" message="Belum ada data penempatan karyawan yang tercatat untuk periode {{ $meta['period_label'] }}." />
                            @endif
                        @endforelse
                    </tbody>

                    <x-admin.table.skeleton :columns="6" :target="$loadingTargets" />
                </table>
            </div>

            <x-admin.table.pagination :paginator="$paginator" noun="karyawan" />
        @else
            {{-- Ringkasan per Unit View --}}
            <x-admin.table.header
                title="Ringkasan Bezetting per Unit — {{ $meta['period_label'] }}"
                :count="count($unitSummary['units'])"
                :meta-badge="$fmt(count($unitSummary['units'])).' Unit · '.$fmt($unitSummary['grand_total']['total']).' Karyawan'"
            >
                <x-slot:actions>
                    <x-admin.segmented
                        label="Tampilan Rekap Bezetting"
                        :options="['daftar' => 'Daftar Bezetting', 'ringkasan' => 'Ringkasan per Unit']"
                        :current="$view"
                        action="setView"
                    />
                </x-slot:actions>
            </x-admin.table.header>

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs" wire:loading.attr="aria-busy" wire:target="{{ $loadingTargets }}">
                    <thead class="bg-surface-50 border-b border-surface-200">
                        <tr>
                            <x-admin.table.th>Unit Kerja</x-admin.table.th>
                            @foreach ($summaryColumns as $col)
                                <x-admin.table.th align="center">{{ $col['label'] }}</x-admin.table.th>
                            @endforeach
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-surface-100 text-surface-800" wire:loading.delay.remove wire:target="{{ $loadingTargets }}">
                        @php $showSubtotals = count($unitSummary['groups']) > 1; @endphp
                        @forelse ($unitSummary['groups'] as $group)
                            <tr class="bg-primary-50/50 border-y border-primary-100">
                                <td colspan="13" class="px-4 py-2 font-bold text-primary-900">
                                    {{ $group['wilayah'] }}
                                </td>
                            </tr>

                            @foreach ($group['units'] as $u)
                                <tr class="hover:bg-primary-50/40 transition">
                                    <td class="px-4 py-2.5">
                                        <button type="button" wire:click="selectUnit(@js($u['unit_kerja']), @js($group['wilayah']))"
                                            class="text-left font-medium text-surface-900 hover:text-primary-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 rounded cursor-pointer">
                                            {{ $u['unit_kerja'] }}
                                        </button>
                                    </td>
                                    @foreach ($summaryColumns as $col)
                                        <td class="px-4 py-2.5 text-center font-mono tabular-nums {{ $col['unit_class'] }}">
                                            {{ $fmt($u[$col['key']]) }}
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach

                            @if ($showSubtotals)
                                @php $sub = $group['subtotal']; @endphp
                                <tr class="bg-surface-50 font-semibold text-surface-800">
                                    <td class="px-4 py-2">Subtotal {{ $group['wilayah'] }}</td>
                                    @foreach ($summaryColumns as $col)
                                        <td class="px-4 py-2 text-center font-mono tabular-nums {{ $col['sub_class'] ?? '' }}">
                                            {{ $fmt($sub[$col['key']]) }}
                                        </td>
                                    @endforeach
                                </tr>
                            @endif
                        @empty
                            <x-admin.table.empty-state :colspan="13" icon="fas fa-building-circle-xmark" message="Tidak ada data unit kerja untuk filter dan periode yang dipilih." />
                        @endforelse
                    </tbody>

                    @if ($unitSummary['grand_total']['total'] > 0)
                        @php $grand = $unitSummary['grand_total']; @endphp
                        <tfoot class="bg-primary-800 text-white font-bold">
                            <tr>
                                <td class="px-4 py-2.5">{{ $hasActiveFilters ? 'TOTAL HASIL FILTER' : 'TOTAL REGIONAL V' }}</td>
                                @foreach ($summaryColumns as $col)
                                    <td class="px-4 py-2.5 text-center font-mono tabular-nums">{{ $fmt($grand[$col['key']]) }}</td>
                                @endforeach
                            </tr>
                        </tfoot>
                    @endif

                    <x-admin.table.skeleton :columns="13" :target="$loadingTargets" />
                </table>
            </div>
        @endif
    </x-admin.table.card>
</div>
