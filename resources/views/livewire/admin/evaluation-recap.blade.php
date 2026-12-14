@php
    $kpi = $overview['kpi'];
    $yoy = $overview['yoy'];
    $basis = $overview['basis'];
    $hasMatrixFilter = $bidang !== '' || $rmLevel !== '';
    $loadingTargets = 'year,setView,bidang,rmLevel,resetMatrixFilters,search,assessRm,assessBidang,assessStatus,perPage,resetAssessFilters,gotoPage,nextPage,previousPage';
    $avgScoreText = $kpi['avg_performance'] !== null
        ? number_format($kpi['avg_performance'], 2, ',', '.')
        : '–';
    $avgCliText = $kpi['avg_cli'] !== null
        ? number_format($kpi['avg_cli'], 2, ',', '.')
        : '–';

    $perfBasisText = 'Kinerja '.$basis['perf_source_year'].($basis['perf_is_carry_forward'] ? ' (nilai terakhir)' : '');
    if ($basis['cli_source_year'] === null) {
        $cliBasisText = 'CLI Belum Tersedia';
    } else {
        $cliBasisText = 'CLI '.$basis['cli_source_year'].($basis['cli_is_carry_forward'] ? ' (nilai terakhir berlaku)' : '');
    }
    $basisSummaryText = "Dasar Pemetaan 9-Box {$year}: {$perfBasisText} × {$cliBasisText}";

    $talentPoolSubtitle = 'Kotak I–IV (High Potential & Promotable)';
    if ($yoy['has_prev_year'] && $yoy['talent_pool_rate_delta'] !== null) {
        $sign = $yoy['talent_pool_rate_delta'] >= 0 ? '+' : '';
        $talentPoolSubtitle .= ' · '.$sign.number_format($yoy['talent_pool_rate_delta'], 1, ',', '.').' pp vs '.$yoy['prev_year'];
    }

    $perfDeltaBadge = null;
    if ($yoy['has_prev_year'] && $yoy['avg_performance_delta'] !== null) {
        $sign = $yoy['avg_performance_delta'] >= 0 ? '+' : '';
        $perfDeltaBadge = $sign.number_format($yoy['avg_performance_delta'], 2, ',', '.').' vs '.$yoy['prev_year'];
    }

    $naListUrl = route('admin.evaluations.index', array_filter([
        'tahun' => $basis['perf_source_year'],
        'box' => 'NA',
        'box_year' => $year,
        'bidang' => $bidang,
        'rm' => $rmLevel,
    ]));
@endphp

<div class="space-y-6">
    {{-- Bilah Kontrol Tahun, Pengalih Tampilan & Ekspor Rekapitulasi --}}
    <div class="bg-white rounded-2xl border border-surface-200/80 shadow-xs overflow-hidden">
        <div wire:loading.delay wire:target="{{ $loadingTargets }}" class="w-full h-1 bg-primary-600 motion-safe:animate-pulse"></div>
        <div class="p-4 sm:p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div class="flex flex-wrap items-center gap-3">
                <div class="flex items-center gap-2">
                    <span class="text-xs font-semibold text-surface-600">Tahun Evaluasi:</span>
                    <div class="w-28">
                        <x-admin.listbox
                            id="eval-recap-year"
                            label="Pilih tahun evaluasi"
                            :options="$yearOptions"
                            :value="(string) $year"
                            model="year"
                            variant="compact"
                        />
                    </div>
                </div>

                <x-admin.segmented
                    label="Tampilan rekapitulasi penilaian"
                    :options="['matriks' => 'Matriks 9-Box & Sebaran', 'asesmen' => 'Kepatuhan Asesmen Karpim']"
                    :current="$view"
                />

                <span wire:loading.delay wire:target="{{ $loadingTargets }}" class="text-[11px] text-surface-500">
                    <i class="fas fa-circle-notch fa-spin" aria-hidden="true"></i> Memuat data…
                </span>
            </div>

            @can(\App\Support\HrisPermission::KARYAWAN_EXPORT)
                <div class="flex items-center gap-2.5">
                    <x-admin.button
                        href="{{ route('admin.evaluations.recap.export', array_filter(['year' => $year, 'bidang' => $bidang, 'rm' => $rmLevel])) }}"
                        variant="secondary"
                        size="sm"
                        icon="fas fa-file-excel"
                    >
                        Ekspor Rekap Penilaian ({{ $year }})
                    </x-admin.button>
                </div>
            @endcan
        </div>
    </div>

    {{-- 4 Kartu KPI Ringkasan Eksekutif --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
        <x-admin.kpi-card
            title="Total Evaluasi Karpim {{ $year }}"
            :value="number_format($kpi['total_evaluated'], 0, ',', '.')"
            :badge="$kpi['coverage_rate'].'% cakupan'"
            :subtitle="'Dari '.number_format($kpi['eligible_headcount'], 0, ',', '.').' Karpim aktif (RM-1, RM-2, RM-3)'"
            icon="fas fa-clipboard-check"
            theme="neutral"
        />

        <x-admin.kpi-card
            title="Talent Pool 9-Box"
            :value="number_format($kpi['talent_pool_count'], 0, ',', '.')"
            :badge="$kpi['talent_pool_rate'].'%'"
            :subtitle="$talentPoolSubtitle"
            icon="fas fa-star"
            theme="primary"
        />

        <x-admin.kpi-card
            title="Rata-rata Kinerja"
            :value="$avgScoreText"
            :badge="$perfDeltaBadge"
            :subtitle="'Rata-rata skor CLI '.$avgCliText"
            icon="fas fa-chart-line"
            theme="info"
        />

        <x-admin.kpi-card
            title="Perlu Pembinaan"
            :value="number_format($kpi['pembinaan_count'], 0, ',', '.')"
            :badge="$kpi['pembinaan_rate'].'%'"
            subtitle="Kotak V, VI & IX (Sleeping Tiger & Unfit)"
            icon="fas fa-triangle-exclamation"
            theme="warning"
        />
    </div>

    @if ($view === 'matriks')
        <div class="space-y-6" wire:loading.class="opacity-60 transition-opacity" wire:target="year,setView,bidang,rmLevel,resetMatrixFilters">
        {{-- Filter Matriks 9-Box berdasarkan Bidang Fungsional & RM Band Karpim --}}
        <div class="bg-white rounded-2xl border border-surface-200/80 p-4 shadow-xs flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-3">
                <span class="text-xs font-semibold text-surface-600">Saring Matriks:</span>
                <div class="w-48">
                    <x-admin.listbox id="eval-matrix-bidang" label="Filter Bidang Fungsional" :options="$bidangFilterItems" :value="$bidang" model="bidang" variant="compact" />
                </div>
                <div class="w-48">
                    <x-admin.listbox id="eval-matrix-rm" label="Filter RM Band Karpim" :options="$rmKarpimFilterItems" :value="$rmLevel" model="rmLevel" variant="compact" />
                </div>
                @if ($hasMatrixFilter)
                    <x-admin.button type="button" variant="secondary" size="sm" icon="fas fa-rotate-left" wire:click="resetMatrixFilters" target="resetMatrixFilters">Reset</x-admin.button>
                @endif
            </div>

            <div class="text-xs text-surface-500 flex flex-wrap items-center gap-2">
                <span>Terpetakan 9-Box: <strong class="font-mono tabular-nums text-surface-800">{{ number_format($kpi['categorized_count'], 0, ',', '.') }}</strong></span>
                @if ($kpi['na_count'] > 0)
                    <span>&bull;</span>
                    <a href="{{ $naListUrl }}" class="font-medium text-warning-800 hover:underline">
                        Status N/A: <strong class="font-mono tabular-nums">{{ number_format($kpi['na_count'], 0, ',', '.') }}</strong>
                    </a>
                @endif
            </div>
        </div>

        {{-- Peringatan Status N/A bila skor Kinerja atau CLI belum lengkap --}}
        @if ($kpi['na_count'] > 0)
            <x-admin.callout
                tone="warning"
                icon="fa-circle-info"
                :title="number_format($kpi['na_count'], 0, ',', '.').' evaluasi berstatus N/A (belum terpetakan ke kuadran I–IX)'"
            >
                <p>
                    Sesuai aturan pemetaan talenta Holding Perkebunan, hasil pemetaan bernilai <strong>N/A</strong> apabila skor kinerja atau skor CLI{{ $basis['cli_source_year'] !== null ? ' tahun referensi '.$basis['cli_source_year'] : '' }} belum tersedia
                    ({{ number_format($kpi['missing_cli_count'], 0, ',', '.') }} tanpa skor CLI; {{ number_format($kpi['missing_performance_count'], 0, ',', '.') }} tanpa skor kinerja).
                </p>
                <x-slot:action>
                    <x-admin.button href="{{ $naListUrl }}" variant="secondary" size="sm" icon="fas fa-arrow-up-right-from-square">
                        Lihat Daftar N/A
                    </x-admin.button>
                </x-slot:action>
            </x-admin.callout>
        @endif

        {{-- Matriks Talenta 9-Box (Sumbu X: Kinerja, Sumbu Y: Potensi CLI) --}}
        <div class="bg-white rounded-2xl border border-surface-200/80 p-5 sm:p-6 shadow-xs space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                <div>
                    <h3 class="text-sm font-bold text-surface-900">Matriks Talenta 9-Box ({{ $year }})</h3>
                    <p class="text-xs text-surface-500 mt-0.5">Pemetaan skor kinerja tahunan (sumbu X) terhadap potensi kepemimpinan CLI (sumbu Y) untuk Karpim RM-1, RM-2, RM-3.</p>
                    <p class="text-[11px] font-medium text-primary-800 mt-1">{{ $basisSummaryText }}</p>
                </div>
                <span class="text-[11px] font-medium text-surface-500 whitespace-nowrap">Klik kuadran untuk membuka daftar karyawan</span>
            </div>

            <div class="overflow-x-auto">
                <div class="min-w-[680px] space-y-3">
                    @foreach ($overview['matrix'] as $row)
                        <div class="grid grid-cols-12 gap-3 items-stretch">
                            <div class="col-span-2 flex flex-col justify-center items-end pr-2 text-right">
                                <span class="text-xs font-bold text-surface-700">{{ $row['row_label'] }}</span>
                                <span class="text-[11px] font-mono text-surface-500">{{ $row['sub_label'] }}</span>
                            </div>
                            <div class="col-span-10 grid grid-cols-3 gap-3">
                                @foreach ($row['cells'] as $cell)
                                    <a href="{{ route('admin.evaluations.index', array_filter(['tahun' => $basis['perf_source_year'], 'box' => $cell['roman'], 'box_year' => $year, 'bidang' => $bidang, 'rm' => $rmLevel])) }}"
                                        class="rounded-xl border p-4 transition hover:shadow-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 flex flex-col justify-between gap-2 {{ $cell['cell_class'] }}">
                                        <div class="flex items-start justify-between gap-2">
                                            <div>
                                                <span class="text-[10px] font-bold uppercase tracking-wider opacity-75 block">Kotak {{ $cell['roman'] }}</span>
                                                <span class="text-xs sm:text-sm font-extrabold block mt-0.5">{{ $cell['title'] }}</span>
                                            </div>
                                            <span class="text-xl font-black font-mono tabular-nums leading-none">{{ number_format($cell['count'], 0, ',', '.') }}</span>
                                        </div>
                                        <div class="flex items-center justify-between gap-2 text-[11px] pt-1 border-t border-current/15">
                                            <span class="truncate">{{ $cell['meaning'] }}</span>
                                            <span class="font-mono tabular-nums font-bold shrink-0">{{ $cell['percentage'] }}%</span>
                                        </div>
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    @endforeach

                    <div class="grid grid-cols-12 gap-3 pt-1">
                        <div class="col-span-2"></div>
                        <div class="col-span-10 grid grid-cols-3 gap-3 text-center">
                            <div>
                                <div class="text-xs font-bold text-surface-700">Kinerja Rendah</div>
                                <div class="text-[11px] font-mono text-surface-500">&lt; 70</div>
                            </div>
                            <div>
                                <div class="text-xs font-bold text-surface-700">Kinerja Sedang</div>
                                <div class="text-[11px] font-mono text-surface-500">70 – 85</div>
                            </div>
                            <div>
                                <div class="text-xs font-bold text-surface-700">Kinerja Tinggi</div>
                                <div class="text-[11px] font-mono text-surface-500">&gt; 85</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Sebaran Bidang Fungsional & Performance Rating --}}
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-4">
            <div class="lg:col-span-8">
                <x-admin.table.card>
                    <x-admin.table.header
                        title="Sebaran Penilaian per Bidang Fungsional ({{ $year }})"
                        :count="count($overview['by_bidang'])"
                        noun="Bidang"
                    />
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse text-xs">
                            <thead>
                                <tr class="bg-surface-50 border-b border-surface-200">
                                    <x-admin.table.th>Bidang Fungsional</x-admin.table.th>
                                    <x-admin.table.th align="right">Evaluasi</x-admin.table.th>
                                    <x-admin.table.th align="right">Talent Pool</x-admin.table.th>
                                    <x-admin.table.th align="right">Solid</x-admin.table.th>
                                    <x-admin.table.th align="right">Pembinaan</x-admin.table.th>
                                    <x-admin.table.th align="right">Rata-rata Kinerja</x-admin.table.th>
                                    <x-admin.table.th align="right">Rata-rata CLI</x-admin.table.th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-surface-100 text-surface-800">
                                @foreach ($overview['by_bidang'] as $row)
                                    @php
                                        $bidangUrl = route('admin.evaluations.index', array_filter([
                                            'tahun' => $basis['perf_source_year'],
                                            'bidang' => $row['code'],
                                            'rm' => $rmLevel,
                                        ]));
                                    @endphp
                                    <tr class="hover:bg-surface-50/75 transition">
                                        <td class="px-4 py-3 font-semibold text-surface-900">
                                            <a href="{{ $bidangUrl }}" class="hover:text-primary-700 hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 rounded">
                                                {{ $row['label'] }}
                                            </a>
                                        </td>
                                        <td class="px-4 py-3 text-right font-mono tabular-nums font-semibold">{{ number_format($row['total'], 0, ',', '.') }}</td>
                                        <td class="px-4 py-3 text-right font-mono tabular-nums text-primary-800 font-semibold">{{ number_format($row['talent_pool'], 0, ',', '.') }}</td>
                                        <td class="px-4 py-3 text-right font-mono tabular-nums">{{ number_format($row['solid'], 0, ',', '.') }}</td>
                                        <td class="px-4 py-3 text-right font-mono tabular-nums text-warning-800">{{ number_format($row['pembinaan'], 0, ',', '.') }}</td>
                                        <td class="px-4 py-3 text-right font-mono tabular-nums">{{ $row['avg_performance'] !== null ? number_format($row['avg_performance'], 2, ',', '.') : '–' }}</td>
                                        <td class="px-4 py-3 text-right font-mono tabular-nums">{{ $row['avg_cli'] !== null ? number_format($row['avg_cli'], 2, ',', '.') : '–' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </x-admin.table.card>
            </div>

            <div class="lg:col-span-4 bg-white rounded-2xl border border-surface-200/80 p-5 shadow-xs space-y-3">
                <h3 class="text-sm font-bold text-surface-900">Distribusi Performance Rating</h3>
                <div class="divide-y divide-surface-100 text-xs">
                    @foreach ($overview['by_rating'] as $ratingRow)
                        @php
                            $ratingUrl = route('admin.evaluations.index', array_filter([
                                'tahun' => $basis['perf_source_year'],
                                'rating' => $ratingRow['rating'],
                                'bidang' => $bidang,
                                'rm' => $rmLevel,
                            ]));
                        @endphp
                        <a href="{{ $ratingUrl }}" class="py-2.5 flex items-center justify-between gap-3 hover:bg-surface-50/75 rounded px-1 -mx-1 transition focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500">
                            <span class="text-surface-700 font-medium">{{ $ratingRow['rating'] }}</span>
                            <span class="font-mono tabular-nums font-semibold text-surface-900 whitespace-nowrap">
                                {{ number_format($ratingRow['count'], 0, ',', '.') }}
                                <span class="text-surface-500 font-normal">({{ $ratingRow['percentage'] }}%)</span>
                            </span>
                        </a>
                    @endforeach
                </div>
            </div>
        </div>

        {{-- Sebaran per RM Band Karpim --}}
        <x-admin.table.card>
            <x-admin.table.header
                title="Sebaran Penilaian per RM Band Karpim ({{ $year }})"
                :count="count($overview['by_rm_band'])"
                noun="RM Band"
            />
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="bg-surface-50 border-b border-surface-200">
                            <x-admin.table.th>RM Band</x-admin.table.th>
                            <x-admin.table.th align="right">Total Evaluasi</x-admin.table.th>
                            <x-admin.table.th align="right">High Potential &amp; Promotable</x-admin.table.th>
                            <x-admin.table.th align="right">Solid Contributor</x-admin.table.th>
                            <x-admin.table.th align="right">Perlu Pembinaan</x-admin.table.th>
                            <x-admin.table.th align="right">Rata-rata Kinerja</x-admin.table.th>
                            <x-admin.table.th align="right">Rata-rata CLI</x-admin.table.th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-surface-100 text-surface-800">
                        @foreach ($overview['by_rm_band'] as $row)
                            @php
                                $rmUrl = route('admin.evaluations.index', array_filter([
                                    'tahun' => $basis['perf_source_year'],
                                    'rm' => $row['filter_value'],
                                    'bidang' => $bidang,
                                ]));
                            @endphp
                            <tr class="hover:bg-surface-50/75 transition">
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <a href="{{ $rmUrl }}" class="inline-flex items-center hover:opacity-85 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 rounded">
                                        @if (str_starts_with($row['rm_level'], 'RM-'))
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold border {{ \App\Models\Position::rmTheme($row['rm_level']) }}">
                                                {{ $row['rm_level'] }}
                                            </span>
                                        @else
                                            <span class="font-medium text-surface-600 hover:underline">{{ $row['rm_level'] }}</span>
                                        @endif
                                    </a>
                                </td>
                                <td class="px-4 py-3 text-right font-mono tabular-nums font-semibold">{{ number_format($row['total'], 0, ',', '.') }}</td>
                                <td class="px-4 py-3 text-right font-mono tabular-nums text-primary-800 font-semibold">{{ number_format($row['talent_pool'], 0, ',', '.') }}</td>
                                <td class="px-4 py-3 text-right font-mono tabular-nums">{{ number_format($row['solid'], 0, ',', '.') }}</td>
                                <td class="px-4 py-3 text-right font-mono tabular-nums text-warning-800">{{ number_format($row['pembinaan'], 0, ',', '.') }}</td>
                                <td class="px-4 py-3 text-right font-mono tabular-nums">{{ $row['avg_performance'] !== null ? number_format($row['avg_performance'], 2, ',', '.') : '–' }}</td>
                                <td class="px-4 py-3 text-right font-mono tabular-nums">{{ $row['avg_cli'] !== null ? number_format($row['avg_cli'], 2, ',', '.') : '–' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-admin.table.card>
        </div>
    @else
        {{-- Kepatuhan Asesmen Kompetensi (3 Tahun) Karyawan Pimpinan --}}
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
            <x-admin.kpi-card
                title="Masih Berlaku"
                :value="number_format($complianceSummary['active'], 0, ',', '.')"
                :badge="$complianceSummary['compliant_rate'].'% patuh'"
                subtitle="Masa berlaku > 6 bulan"
                icon="fas fa-circle-check"
                theme="primary"
            />
            <x-admin.kpi-card
                title="Segera Kedaluwarsa"
                :value="number_format($complianceSummary['expiring_soon'], 0, ',', '.')"
                subtitle="Berakhir dalam ≤ 6 bulan"
                icon="fas fa-clock"
                theme="warning"
            />
            <x-admin.kpi-card
                title="Kedaluwarsa"
                :value="number_format($complianceSummary['expired'], 0, ',', '.')"
                subtitle="Perlu penjadwalan ulang"
                icon="fas fa-triangle-exclamation"
                theme="danger"
            />
            <x-admin.kpi-card
                title="Belum Asesmen"
                :value="number_format($complianceSummary['never'], 0, ',', '.')"
                :subtitle="'Dari '.$complianceSummary['total_karpim'].' Karpim aktif'"
                icon="fas fa-user-clock"
                theme="neutral"
            />
        </div>

        <x-admin.table.card>
            <x-admin.table.toolbar
                :table-id="$this->getId().'-asesmen'"
                :filters="$assessToolbarFilters"
                :filter-values="$assessFilterValues"
                :has-active-filters="$hasActiveAssessFilters"
                :search="$search"
                reset-action="resetAssessFilters"
                :search-shortcut="null"
                search-placeholder="Cari nama, NIK, jabatan, atau unit kerja..."
            />

            <x-admin.table.header title="Matriks Kepatuhan Asesmen Kompetensi Karpim" :paginator="$assessRows" noun="Karpim" />

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs" wire:loading.attr="aria-busy" wire:target="{{ $loadingTargets }}">
                    <thead>
                        <tr class="bg-surface-50 border-b border-surface-200">
                            <x-admin.table.th>Karyawan</x-admin.table.th>
                            <x-admin.table.th>Jabatan &amp; Unit</x-admin.table.th>
                            <x-admin.table.th>RM Band</x-admin.table.th>
                            <x-admin.table.th>Pelaksanaan Terakhir</x-admin.table.th>
                            <x-admin.table.th align="right">Skor</x-admin.table.th>
                            <x-admin.table.th>Kategori Hasil</x-admin.table.th>
                            <x-admin.table.th align="center">Status Berlaku</x-admin.table.th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-surface-100 text-surface-800" wire:loading.delay.remove wire:target="{{ $loadingTargets }}">
                        @forelse ($assessRows as $row)
                            <tr wire:key="eval-assess-{{ $row['nik'] }}" class="hover:bg-surface-50/75 transition">
                                <td class="px-4 py-3">
                                    <a href="{{ route('admin.employees.show', $row['nik']) }}#penilaian" class="font-semibold text-surface-900 hover:text-primary-700 transition">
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
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <div class="font-semibold text-surface-900 tabular-nums">{{ $row['tanggal_pelaksanaan'] }}</div>
                                    @if ($row['expired_at'] !== '-')
                                        <div class="text-[11px] text-surface-500 tabular-nums">Berlaku s.d. {{ $row['expired_at'] }}</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right whitespace-nowrap font-mono tabular-nums font-semibold">
                                    {{ $row['skor'] !== null ? number_format((float) $row['skor'], 2, ',', '.') : '–' }}
                                </td>
                                <td class="px-4 py-3">
                                    @if ($row['kategori_hasil'])
                                        <span class="inline-block px-2.5 py-0.5 rounded-xl text-[11px] font-semibold leading-snug border {{ \App\Models\EmployeeAssessment::kategoriBadgeClass($row['kategori_hasil']) }}">
                                            {{ $row['kategori_hasil'] }}
                                        </span>
                                    @else
                                        <span class="text-surface-400">–</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-center whitespace-nowrap">
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold border {{ $row['badge']['class'] }}">
                                        <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ $row['badge']['dot'] }}" aria-hidden="true"></span>
                                        <span>{{ $row['badge']['label'] }}</span>
                                    </span>
                                </td>
                            </tr>
                        @empty
                            @if ($hasActiveAssessFilters)
                                <x-admin.table.empty-state colspan="7" icon="fas fa-inbox" message="Tidak ada data Karpim yang sesuai dengan filter atau pencarian.">
                                    <x-admin.button variant="secondary" size="sm" icon="fas fa-rotate-left" wire:click="resetAssessFilters" target="resetAssessFilters">Reset Filter</x-admin.button>
                                </x-admin.table.empty-state>
                            @else
                                <x-admin.table.empty-state colspan="7" icon="fas fa-inbox" message="Belum ada data Karpim aktif yang tercatat." />
                            @endif
                        @endforelse
                    </tbody>

                    <x-admin.table.skeleton :columns="7" :target="$loadingTargets" />
                </table>
            </div>

            <x-admin.table.pagination :paginator="$assessRows" noun="Karpim" :per-page-options="$perPageOptions" />
        </x-admin.table.card>
    @endif
</div>
