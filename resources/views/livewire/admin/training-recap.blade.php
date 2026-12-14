@php
    $kpi = $overview['kpi'];
    $monthly = $overview['monthly'];
    $totalLpp = (int) collect($monthly)->sum('biaya_lpp');
    $totalNonLpp = (int) collect($monthly)->sum('biaya_non_lpp');
    $totalRspoIspo = (int) collect($monthly)->sum('biaya_sertifikasi_rspo_ispo');
    $loadingTargets = 'year,setView,search,pldpRm,pldpBidang,pldpStatus,perPage,resetPldpFilters,gotoPage,nextPage,previousPage';
@endphp

<div class="space-y-6">
    {{-- Filter Tahun & Ekspor Laporan Buku Kerja 3 Lembar --}}
    <div class="bg-white rounded-2xl border border-surface-200/80 shadow-xs overflow-hidden">
        <div wire:loading.delay wire:target="{{ $loadingTargets }}" class="w-full h-1 bg-primary-600 motion-safe:animate-pulse"></div>
        <div class="p-4 sm:p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div class="flex flex-wrap items-center gap-3">
                <div class="flex items-center gap-2">
                    <span class="text-xs font-semibold text-surface-600">Tahun Pelaksanaan:</span>
                    <div class="w-28">
                        <x-admin.listbox
                            id="recap-year-select"
                            label="Pilih tahun pelaksanaan"
                            :options="$yearOptions"
                            :value="(string) $year"
                            model="year"
                            variant="compact"
                        />
                    </div>
                </div>

                <x-admin.segmented
                    label="Tampilan rekapitulasi pelatihan"
                    :options="['bulanan' => 'Realisasi Bulanan & Alokasi Biaya', 'pldp' => 'Kepatuhan PLDP & Sertifikasi']"
                    :current="$view"
                />

                <span wire:loading.delay wire:target="{{ $loadingTargets }}" class="text-[11px] text-surface-500">
                    <i class="fas fa-circle-notch fa-spin" aria-hidden="true"></i> Memuat data…
                </span>
            </div>

            @can(\App\Support\HrisPermission::KARYAWAN_EXPORT)
                <div class="flex items-center gap-2.5">
                    <x-admin.button
                        href="{{ route('admin.trainings.recap.export', ['year' => $year]) }}"
                        variant="secondary"
                        size="sm"
                        icon="fas fa-file-excel"
                    >
                        Ekspor Laporan Diklat ({{ $year }})
                    </x-admin.button>
                </div>
            @endcan
        </div>
    </div>

    {{-- 4 Kartu KPI Tahunan (DESIGN.md §5.3) --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
        <x-admin.kpi-card
            title="Total Man Hours {{ $year }}"
            :value="number_format($kpi['total_man_hours'], 0, ',', '.')"
            :subtitle="'Dari '.$kpi['total_programs'].' program pelatihan'"
            icon="fas fa-clock"
            theme="primary"
        />

        <x-admin.kpi-card
            title="Rata-rata JPL / Karyawan"
            :value="number_format($kpi['avg_jpl_per_employee'], 2, ',', '.')"
            :subtitle="number_format($kpi['active_headcount'], 0, ',', '.').' aktif ('.$kpi['karpim_count'].' Karpim · '.$kpi['karpel_count'].' Karpel)'"
            icon="fas fa-chart-line"
            theme="info"
        />

        <x-admin.kpi-card
            title="Total Partisipasi (Org)"
            :value="number_format($kpi['total_participations'], 0, ',', '.')"
            :badge="$kpi['certification_rate'].'% bersertifikat'"
            :subtitle="number_format($kpi['unique_participants'], 0, ',', '.').' karyawan unik'"
            icon="fas fa-users"
            theme="earth"
        />

        <x-admin.kpi-card
            title="Total Investasi SDM"
            :value="'Rp '.number_format($kpi['total_investasi'], 0, ',', '.')"
            :subtitle="'Pelatihan Rp '.number_format($kpi['biaya_pelatihan'], 0, ',', '.').' · Tiket Rp '.number_format($kpi['biaya_tiket'], 0, ',', '.')"
            icon="fas fa-coins"
            theme="neutral"
        />
    </div>

    @if ($view === 'bulanan')
        <div class="space-y-6" wire:loading.class="opacity-60 transition-opacity" wire:target="year,setView">
        {{-- Realisasi Bulanan & Alokasi Biaya --}}
        <x-admin.table.card>
            <x-admin.table.header
                title="Realisasi Bulanan & Alokasi Biaya Pelatihan ({{ $year }})"
                :count="count($monthly)"
                noun="Bulan"
            />

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="bg-surface-50 border-b border-surface-200">
                            <x-admin.table.th>Bulan</x-admin.table.th>
                            <x-admin.table.th align="right">Program</x-admin.table.th>
                            <x-admin.table.th align="right">Peserta</x-admin.table.th>
                            <x-admin.table.th align="right">Man Hours</x-admin.table.th>
                            <x-admin.table.th align="right">JPL / Org</x-admin.table.th>
                            <x-admin.table.th align="right">Biaya Pelatihan</x-admin.table.th>
                            <x-admin.table.th align="right">Biaya Tiket</x-admin.table.th>
                            <x-admin.table.th align="right">Alokasi LPP</x-admin.table.th>
                            <x-admin.table.th align="right">Alokasi Non-LPP</x-admin.table.th>
                            <x-admin.table.th align="right">RSPO / ISPO</x-admin.table.th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-surface-100 text-surface-800">
                        @foreach ($monthly as $row)
                            <tr class="hover:bg-surface-50/75 transition">
                                <td class="px-4 py-2.5 font-semibold text-surface-900">{{ $row['label'] }}</td>
                                <td class="px-4 py-2.5 text-right font-mono tabular-nums">{{ number_format($row['programs'], 0, ',', '.') }}</td>
                                <td class="px-4 py-2.5 text-right font-mono tabular-nums">{{ number_format($row['participations'], 0, ',', '.') }}</td>
                                <td class="px-4 py-2.5 text-right font-mono tabular-nums font-semibold text-surface-900">{{ number_format($row['man_hours'], 0, ',', '.') }}</td>
                                <td class="px-4 py-2.5 text-right font-mono tabular-nums text-surface-600">{{ number_format($row['jpl_per_employee'], 2, ',', '.') }}</td>
                                <td class="px-4 py-2.5 text-right font-mono tabular-nums">Rp {{ number_format($row['biaya_pelatihan'], 0, ',', '.') }}</td>
                                <td class="px-4 py-2.5 text-right font-mono tabular-nums">Rp {{ number_format($row['biaya_tiket'], 0, ',', '.') }}</td>
                                <td class="px-4 py-2.5 text-right font-mono tabular-nums">Rp {{ number_format($row['biaya_lpp'], 0, ',', '.') }}</td>
                                <td class="px-4 py-2.5 text-right font-mono tabular-nums">Rp {{ number_format($row['biaya_non_lpp'], 0, ',', '.') }}</td>
                                <td class="px-4 py-2.5 text-right font-mono tabular-nums">Rp {{ number_format($row['biaya_sertifikasi_rspo_ispo'], 0, ',', '.') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr class="bg-surface-100 border-t-2 border-surface-200 font-bold text-surface-900">
                            <td class="px-4 py-3">Total {{ $year }}</td>
                            <td class="px-4 py-3 text-right font-mono tabular-nums">{{ number_format($kpi['total_programs'], 0, ',', '.') }}</td>
                            <td class="px-4 py-3 text-right font-mono tabular-nums">{{ number_format($kpi['total_participations'], 0, ',', '.') }}</td>
                            <td class="px-4 py-3 text-right font-mono tabular-nums">{{ number_format($kpi['total_man_hours'], 0, ',', '.') }}</td>
                            <td class="px-4 py-3 text-right font-mono tabular-nums">{{ number_format($kpi['avg_jpl_per_employee'], 2, ',', '.') }}</td>
                            <td class="px-4 py-3 text-right font-mono tabular-nums">Rp {{ number_format($kpi['biaya_pelatihan'], 0, ',', '.') }}</td>
                            <td class="px-4 py-3 text-right font-mono tabular-nums">Rp {{ number_format($kpi['biaya_tiket'], 0, ',', '.') }}</td>
                            <td class="px-4 py-3 text-right font-mono tabular-nums">Rp {{ number_format($totalLpp, 0, ',', '.') }}</td>
                            <td class="px-4 py-3 text-right font-mono tabular-nums">Rp {{ number_format($totalNonLpp, 0, ',', '.') }}</td>
                            <td class="px-4 py-3 text-right font-mono tabular-nums">Rp {{ number_format($totalRspoIspo, 0, ',', '.') }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </x-admin.table.card>

        {{-- Distribusi Model 70-20-10, Kompetensi & Bidang --}}
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
            <div class="bg-white rounded-2xl border border-surface-200/80 p-5 shadow-xs space-y-3">
                <h3 class="text-sm font-bold text-surface-900">Model Pembelajaran (70-20-10)</h3>
                <div class="divide-y divide-surface-100 text-xs">
                    @foreach ($overview['by_learning_model'] as $item)
                        <div class="py-2.5 flex items-center justify-between gap-3">
                            <span class="text-surface-700 font-medium">{{ $item['label'] }}</span>
                            <span class="font-mono tabular-nums font-semibold text-surface-900 whitespace-nowrap">
                                {{ number_format($item['man_hours'], 0, ',', '.') }} JPL
                                <span class="text-surface-500 font-normal">({{ $item['participations'] }} org)</span>
                            </span>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="bg-white rounded-2xl border border-surface-200/80 p-5 shadow-xs space-y-3">
                <h3 class="text-sm font-bold text-surface-900">Kompetensi &amp; Pembebanan</h3>
                <div class="divide-y divide-surface-100 text-xs">
                    @foreach ($overview['by_competency'] as $name => $item)
                        <div class="py-2.5 flex items-center justify-between gap-3">
                            <span class="text-surface-700 font-medium">{{ $name }}</span>
                            <span class="font-mono tabular-nums font-semibold text-surface-900 whitespace-nowrap">
                                {{ number_format($item['man_hours'], 0, ',', '.') }} JPL
                                <span class="text-surface-500 font-normal">({{ $item['programs'] }} prog)</span>
                            </span>
                        </div>
                    @endforeach
                    @foreach ($overview['by_pembebanan'] as $item)
                        <div class="py-2.5 flex items-center justify-between gap-3">
                            <span class="text-surface-700 font-medium">{{ $item['label'] }}</span>
                            <span class="font-mono tabular-nums font-semibold text-surface-900 whitespace-nowrap">
                                Rp {{ number_format($item['total'], 0, ',', '.') }}
                            </span>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="bg-white rounded-2xl border border-surface-200/80 p-5 shadow-xs space-y-3">
                <h3 class="text-sm font-bold text-surface-900">Realisasi per Bidang Fungsional</h3>
                <div class="divide-y divide-surface-100 text-xs">
                    @foreach ($overview['by_bidang'] as $item)
                        <div class="py-2.5 flex items-center justify-between gap-3">
                            <span class="text-surface-700 font-medium">{{ $item['label'] }}</span>
                            <span class="font-mono tabular-nums font-semibold text-surface-900 whitespace-nowrap">
                                {{ number_format($item['man_hours'], 0, ',', '.') }} JPL
                                <span class="text-surface-500 font-normal">({{ $item['participations'] }} org)</span>
                            </span>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
        </div>
    @else
        {{-- Kepatuhan PLDP & Sertifikasi Karpim (RM-1, RM-2, RM-3) --}}
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
            @foreach ($pldpSummary['plp_tiers'] as $tierKey => $stats)
                @php
                    $rate = $stats['rate'];
                    $tierTheme = $rate >= 90 ? 'primary' : ($rate >= 70 ? 'warning' : 'danger');
                @endphp
                <x-admin.kpi-card
                    :title="$stats['label'].' ('.$stats['target_rm'].')'"
                    :value="$stats['completed'].' / '.$stats['eligible']"
                    :badge="$rate.'%'"
                    :subtitle="$stats['pending'].' belum mengikuti'"
                    icon="fas fa-award"
                    :theme="$tierTheme"
                />
            @endforeach
        </div>

        <x-admin.table.card>
            <x-admin.table.toolbar
                :table-id="$this->getId().'-pldp'"
                :filters="$pldpToolbarFilters"
                :filter-values="$pldpFilterValues"
                :has-active-filters="$hasActivePldpFilters"
                :search="$search"
                reset-action="resetPldpFilters"
                :search-shortcut="null"
                search-placeholder="Cari nama, NIK, jabatan, atau unit kerja..."
            />

            <x-admin.table.header title="Matriks Kepatuhan PLDP & Sertifikasi Askep" :paginator="$pldpRows" noun="Karpim" />

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs" wire:loading.attr="aria-busy" wire:target="{{ $loadingTargets }}">
                    <thead>
                        <tr class="bg-surface-50 border-b border-surface-200">
                            <x-admin.table.th>Karyawan</x-admin.table.th>
                            <x-admin.table.th>Jabatan &amp; Unit</x-admin.table.th>
                            <x-admin.table.th>RM Band</x-admin.table.th>
                            <x-admin.table.th align="center">PLDP 3</x-admin.table.th>
                            <x-admin.table.th align="center">PLDP 2</x-admin.table.th>
                            <x-admin.table.th align="center">PLDP 1</x-admin.table.th>
                            <x-admin.table.th align="center">PEDP</x-admin.table.th>
                            <x-admin.table.th align="center">Sert. Askep</x-admin.table.th>
                            <x-admin.table.th align="center">Status RM</x-admin.table.th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-surface-100 text-surface-800" wire:loading.delay.remove wire:target="{{ $loadingTargets }}">
                        @forelse ($pldpRows as $row)
                            <tr wire:key="pldp-{{ $row['nik'] }}" class="hover:bg-surface-50/75 transition">
                                <td class="px-4 py-3">
                                    <a href="{{ route('admin.employees.show', $row['nik']) }}" class="font-semibold text-surface-900 hover:text-primary-700 transition">
                                        <x-highlight :term="$search" :text="$row['nama']" />
                                    </a>
                                    <div class="text-[11px] text-surface-500 font-mono tabular-nums">{{ $row['masked_nik'] }}</div>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="font-medium text-surface-800"><x-highlight :term="$search" :text="$row['jabatan']" /></div>
                                    <div class="text-[11px] text-surface-500 mt-0.5"><x-highlight :term="$search" :text="$row['unit_kerja']" /> &bull; {{ $row['bidang'] }}</div>
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold border {{ \App\Models\Position::rmTheme($row['rm_level']) }}">
                                        {{ $row['rm_level'] }}
                                    </span>
                                </td>
                                @foreach (['pldp_3_year', 'pldp_2_year', 'pldp_1_year', 'pedp_year', 'askep_year'] as $colKey)
                                    <td class="px-4 py-3 text-center whitespace-nowrap font-mono tabular-nums">
                                        @if ($row[$colKey])
                                            <span class="inline-flex items-center px-2 py-0.5 rounded bg-primary-100 text-primary-800 font-semibold text-[11px]">{{ $row[$colKey] }}</span>
                                        @else
                                            <span class="text-surface-400">–</span>
                                        @endif
                                    </td>
                                @endforeach
                                <td class="px-4 py-3 text-center whitespace-nowrap">
                                    @if ($row['is_compliant'])
                                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full bg-primary-100 text-primary-800 text-[11px] font-semibold">
                                            <i class="fas fa-check text-[10px]" aria-hidden="true"></i> Memenuhi
                                        </span>
                                    @else
                                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full bg-warning-100 text-warning-800 border border-warning-200 text-[11px] font-semibold">
                                            <i class="fas fa-clock text-[10px]" aria-hidden="true"></i> Belum {{ $row['required_tier'] }}
                                        </span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            @if ($hasActivePldpFilters)
                                <x-admin.table.empty-state colspan="9" icon="fas fa-inbox" message="Tidak ada data Karpim yang sesuai dengan filter atau pencarian.">
                                    <x-admin.button variant="secondary" size="sm" icon="fas fa-rotate-left" wire:click="resetPldpFilters" target="resetPldpFilters">Reset Filter</x-admin.button>
                                </x-admin.table.empty-state>
                            @else
                                <x-admin.table.empty-state colspan="9" icon="fas fa-inbox" message="Belum ada data Karpim aktif yang tercatat." />
                            @endif
                        @endforelse
                    </tbody>

                    <x-admin.table.skeleton :columns="9" :target="$loadingTargets" />
                </table>
            </div>

            <x-admin.table.pagination :paginator="$pldpRows" noun="Karpim" :per-page-options="$perPageOptions" />
        </x-admin.table.card>
    @endif
</div>
