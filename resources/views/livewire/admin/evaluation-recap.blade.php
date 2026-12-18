@php
    $kpi = $overview['kpi'];
    $yoy = $overview['yoy'];
    $basis = $overview['basis'];
    $hasMatrixFilter = $bidang !== '' || $rmLevel !== '';
    $loadingTargets = 'year,setView,bidang,rmLevel,resetMatrixFilters,search,assessRm,assessBidang,assessStatus,perPage,resetAssessFilters,benchBidang,benchRm,benchCategory,benchSearch,selectBenchBidang,resetBenchFilters,gotoPage,nextPage,previousPage';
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
                    :options="['matriks' => 'Matriks 9-Box & Sebaran', 'bench' => 'Talent Bench Strength', 'asesmen' => 'Kepatuhan Asesmen Karpim']"
                    :current="$view"
                />

                <span wire:loading.delay wire:target="{{ $loadingTargets }}" class="text-[11px] text-surface-500">
                    <i class="fas fa-circle-notch fa-spin" aria-hidden="true"></i> Memuat data…
                </span>
            </div>

            @can(\App\Support\HrisPermission::KARYAWAN_EXPORT)
                @php
                    $exportParams = match ($view) {
                        'bench' => array_filter([
                            'view' => 'bench',
                            'year' => $year,
                            'bidang' => $benchBidang,
                            'rm' => $benchRm,
                            'kategori' => $benchCategory,
                        ], fn ($v): bool => $v !== null && $v !== ''),
                        'asesmen' => array_filter([
                            'view' => 'asesmen',
                            'year' => $year,
                            'bidang' => $assessBidang,
                            'rm' => $assessRm,
                            'status' => $assessStatus,
                        ], fn ($v): bool => $v !== null && $v !== ''),
                        default => array_filter([
                            'view' => 'matriks',
                            'year' => $year,
                            'bidang' => $bidang,
                            'rm' => $rmLevel,
                        ], fn ($v): bool => $v !== null && $v !== ''),
                    };

                    $exportLabel = match ($view) {
                        'bench' => "Ekspor Talent Bench Strength ({$year})",
                        'asesmen' => "Ekspor Kepatuhan Asesmen ({$year})",
                        default => "Ekspor Matriks 9-Box ({$year})",
                    };
                @endphp
                <div class="flex items-center gap-2.5">
                    <x-admin.button
                        href="{{ route('admin.evaluations.recap.export', $exportParams) }}"
                        variant="secondary"
                        size="sm"
                        icon="fas fa-file-excel"
                    >
                        {{ $exportLabel }}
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
    @elseif ($view === 'bench' && $benchData !== null)
        @php
            $benchSummary = $benchData['summary'];
            $benchBasis = $benchData['basis'];
            $benchPerfBasisText = 'Kinerja '.$benchBasis['perf_source_year'].($benchBasis['perf_is_carry_forward'] ? ' (nilai terakhir)' : '');
            $benchCliBasisText = $benchBasis['cli_source_year'] === null
                ? 'CLI Belum Tersedia'
                : 'CLI '.$benchBasis['cli_source_year'].($benchBasis['cli_is_carry_forward'] ? ' (nilai terakhir berlaku)' : '');
            $benchBasisSummaryText = "Dasar Pemetaan 9-Box {$year}: {$benchPerfBasisText} × {$benchCliBasisText}";

            $benchRatioDisplay = $benchSummary['ratio'] !== null
                ? number_format($benchSummary['ratio'], 2, ',', '.').'x'
                : '–';
            $benchRatioBadge = $benchSummary['percentage'] !== null
                ? number_format($benchSummary['percentage'], 1, ',', '.').'% · '.$benchSummary['status_label']
                : $benchSummary['status_label'];
            $benchRatioSubtitle = number_format($benchSummary['bench_count'], 0, ',', '.')
                .' talenta / '.number_format($benchSummary['active_rm1_positions'], 0, ',', '.')
                .' formasi RM-1 aktif';
            if ($benchSummary['has_prev_year'] && $benchSummary['ratio_delta'] !== null) {
                $deltaSign = $benchSummary['ratio_delta'] >= 0 ? '+' : '';
                $benchRatioSubtitle .= ' · '.$deltaSign.number_format($benchSummary['ratio_delta'], 2, ',', '.').'x vs '.$benchSummary['prev_year'];
            }

            $benchRegional = $benchData['regional_total'];
            $benchTotalFormasi = $benchRegional['active_rm1_positions'];

            $benchNaUrl = route('admin.evaluations.index', array_filter([
                'tahun' => $benchBasis['perf_source_year'],
                'box' => 'NA',
                'box_year' => $year,
                'bidang' => $benchBidang,
            ]));
        @endphp

        <div class="space-y-6" wire:loading.class="opacity-60 transition-opacity" wire:target="{{ $loadingTargets }}">
            {{-- Ringkasan Formula & Dasar Pemetaan --}}
            <div class="bg-white rounded-2xl border border-surface-200/80 p-4 sm:p-5 shadow-xs flex flex-col lg:flex-row lg:items-center justify-between gap-3">
                <div class="space-y-1">
                    <h3 class="text-sm font-bold text-surface-900">
                        Talent Bench Strength Formasi RM-1 ({{ $year }})
                        @if ($benchBidang !== '')
                            <span class="text-primary-700">&middot; {{ \App\Models\Position::BIDANG_LIST[$benchBidang] ?? $benchBidang }}</span>
                        @endif
                    </h3>
                    <p class="text-xs text-surface-600">
                        Rasio Karyawan Aktif RM-1 &amp; RM-2 berkategori <strong>High Potential</strong> (Kotak I) dan <strong>Promotable</strong> (Kotak II–IV) dibagi jumlah Formasi Jabatan RM-1 aktif.
                    </p>
                    <p class="text-[11px] font-medium text-primary-800">{{ $benchBasisSummaryText }}</p>
                </div>

                <div class="flex flex-wrap items-center gap-2 text-[11px] text-surface-600 shrink-0">
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-primary-50 text-primary-800 border border-primary-200 font-semibold">
                        <span class="w-1.5 h-1.5 rounded-full bg-primary-600" aria-hidden="true"></span> Kuat &ge; 2,00x
                    </span>
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-warning-50 text-warning-800 border border-warning-200 font-semibold">
                        <span class="w-1.5 h-1.5 rounded-full bg-warning" aria-hidden="true"></span> Moderat 1,00x–1,99x
                    </span>
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-danger-50 text-danger-800 border border-danger-200 font-semibold">
                        <span class="w-1.5 h-1.5 rounded-full bg-danger" aria-hidden="true"></span> Kritis &lt; 1,00x
                    </span>
                </div>
            </div>

            {{-- 4 Kartu KPI Talent Bench Strength --}}
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
                <x-admin.kpi-card
                    title="Talent Bench Strength"
                    :value="$benchRatioDisplay"
                    :badge="$benchRatioBadge"
                    :subtitle="$benchRatioSubtitle"
                    icon="fas fa-chess-king"
                    :theme="$benchSummary['kpi_theme']"
                />

                <x-admin.kpi-card
                    title="Komposisi Sumber Talenta"
                    :value="number_format($benchSummary['bench_count'], 0, ',', '.')"
                    :badge="'Dari '.number_format($benchSummary['eligible_rm1_rm2_total'], 0, ',', '.').' RM-1 & RM-2'"
                    :subtitle="number_format($benchSummary['rm1_count'], 0, ',', '.').' Lateral (RM-1) · '.number_format($benchSummary['rm2_count'], 0, ',', '.').' Vertikal (RM-2)'"
                    icon="fas fa-users-gear"
                    theme="info"
                />

                <x-admin.kpi-card
                    title="High Potential (Kotak I)"
                    :value="number_format($benchSummary['high_potential_count'], 0, ',', '.')"
                    :badge="'RM-1: '.$benchSummary['rm1_high_po'].' · RM-2: '.$benchSummary['rm2_high_po']"
                    :subtitle="'Promotable (Kotak II–IV): '.number_format($benchSummary['promotable_count'], 0, ',', '.').' karyawan'"
                    icon="fas fa-award"
                    theme="primary"
                />

                <x-admin.kpi-card
                    title="Kesiapan Data & Regenerasi"
                    :value="number_format($benchSummary['na_count'], 0, ',', '.')"
                    badge="Belum terpetakan (N/A)"
                    :subtitle="'Menjelang pensiun (≤ 6 bln): '.number_format($benchSummary['menjelang_pensiun_count'], 0, ',', '.').' talenta'"
                    icon="fas fa-hourglass-half"
                    :theme="($benchSummary['na_count'] > 0 || $benchSummary['menjelang_pensiun_count'] > 0) ? 'warning' : 'neutral'"
                />
            </div>

            @if ($benchSummary['active_rm1_positions'] === 0)
                <x-admin.callout
                    tone="warning"
                    icon="fa-circle-exclamation"
                    title="Formasi Jabatan RM-1 aktif belum tercatat untuk lingkup ini"
                >
                    <p>Rasio Talent Bench Strength memerlukan kuota Formasi Jabatan RM-1 aktif sebagai penyebut. Periksa konfigurasi Formasi Jabatan pada menu Master Organisasi.</p>
                </x-admin.callout>
            @endif

            @if ($benchSummary['na_count'] > 0)
                <x-admin.callout
                    tone="warning"
                    icon="fa-circle-info"
                    :title="number_format($benchSummary['na_count'], 0, ',', '.').' karyawan RM-1 & RM-2 berstatus N/A belum masuk hitungan cadangan talenta'"
                >
                    <p>
                        Karyawan aktif jenjang RM-1 dan RM-2 yang belum memiliki skor Kinerja atau skor CLI{{ $benchBasis['cli_source_year'] !== null ? ' tahun referensi '.$benchBasis['cli_source_year'] : '' }} tidak dihitung sebagai High Potential maupun Promotable.
                    </p>
                    <x-slot:action>
                        <x-admin.button href="{{ $benchNaUrl }}" variant="secondary" size="sm" icon="fas fa-arrow-up-right-from-square">
                            Lihat Daftar N/A
                        </x-admin.button>
                    </x-slot:action>
                </x-admin.callout>
            @endif

            @if ($benchSummary['menjelang_pensiun_count'] > 0)
                <x-admin.callout
                    tone="warning"
                    icon="fa-clock"
                    :title="number_format($benchSummary['menjelang_pensiun_count'], 0, ',', '.').' talenta cadangan memasuki masa menjelang pensiun (≤ 6 bulan)'"
                >
                    <p>Gunakan tab Seleksi Suksesor untuk memastikan kandidat pengganti tetap memenuhi batas sisa masa dinas minimal 3 tahun sebelum Batas Usia Pensiun.</p>
                </x-admin.callout>
            @endif

            {{-- Breakdown per Bidang Fungsional --}}
            <x-admin.table.card>
                <x-admin.table.header
                    title="Talent Bench Strength per Bidang Fungsional ({{ $year }})"
                    :count="count($benchData['by_bidang'])"
                    noun="Bidang"
                >
                    @if ($benchBidang !== '')
                        <x-admin.button type="button" variant="secondary" size="sm" icon="fas fa-rotate-left" wire:click="$set('benchBidang', '')">
                            Tampilkan Semua Bidang
                        </x-admin.button>
                    @endif
                    <x-admin.button type="button" variant="secondary" size="sm" icon="fas fa-list-ul" wire:click="openRm1FormasiModal()">
                        Rincian Formasi RM-1 ({{ number_format($benchTotalFormasi, 0, ',', '.') }})
                    </x-admin.button>
                </x-admin.table.header>

                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead>
                            <tr class="bg-surface-50 border-b border-surface-200">
                                <x-admin.table.th>Bidang Fungsional</x-admin.table.th>
                                <x-admin.table.th align="right">Formasi RM-1</x-admin.table.th>
                                <x-admin.table.th align="right">High Potential</x-admin.table.th>
                                <x-admin.table.th align="right">Promotable</x-admin.table.th>
                                <x-admin.table.th align="right">RM-1 (Lateral)</x-admin.table.th>
                                <x-admin.table.th align="right">RM-2 (Vertikal)</x-admin.table.th>
                                <x-admin.table.th align="right">Total Talenta</x-admin.table.th>
                                <x-admin.table.th align="right">Bench Strength</x-admin.table.th>
                                <x-admin.table.th align="center">Status</x-admin.table.th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-surface-100 text-surface-800">
                            @foreach ($benchData['by_bidang'] as $bRow)
                                @php $isSelectedBidang = $benchBidang === $bRow['code']; @endphp
                                <tr
                                    wire:key="bench-bidang-{{ $bRow['code'] }}"
                                    wire:click="selectBenchBidang('{{ $bRow['code'] }}')"
                                    class="cursor-pointer transition {{ $isSelectedBidang ? 'bg-primary-50/70' : 'hover:bg-surface-50/75' }}"
                                >
                                    <td class="px-4 py-3 font-semibold text-surface-900">
                                        <span class="inline-flex items-center gap-2">
                                            <span>{{ $bRow['label'] }}</span>
                                            @if ($isSelectedBidang)
                                                <span class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-primary-600 text-white">Dipilih</span>
                                            @endif
                                        </span>
                                    </td>
                                    <td class="px-4 py-3 text-right font-mono tabular-nums font-semibold">
                                        <button
                                            type="button"
                                            wire:click.stop="openRm1FormasiModal('{{ $bRow['code'] }}')"
                                            title="Lihat rincian Formasi RM-1 {{ $bRow['label'] }}"
                                            class="inline-flex items-center gap-1 text-primary-800 hover:text-primary-900 underline decoration-dotted underline-offset-4 cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 rounded"
                                        >
                                            <span>{{ number_format($bRow['active_rm1_positions'], 0, ',', '.') }}</span>
                                        </button>
                                    </td>
                                    <td class="px-4 py-3 text-right font-mono tabular-nums text-primary-800 font-semibold">{{ number_format($bRow['high_potential'], 0, ',', '.') }}</td>
                                    <td class="px-4 py-3 text-right font-mono tabular-nums text-info-700 font-semibold">{{ number_format($bRow['promotable'], 0, ',', '.') }}</td>
                                    <td class="px-4 py-3 text-right font-mono tabular-nums">{{ number_format($bRow['rm1_count'], 0, ',', '.') }}</td>
                                    <td class="px-4 py-3 text-right font-mono tabular-nums">{{ number_format($bRow['rm2_count'], 0, ',', '.') }}</td>
                                    <td class="px-4 py-3 text-right font-mono tabular-nums font-bold text-surface-900">{{ number_format($bRow['bench_count'], 0, ',', '.') }}</td>
                                    <td class="px-4 py-3 text-right font-mono tabular-nums font-bold text-surface-900 whitespace-nowrap">
                                        @if ($bRow['ratio'] !== null)
                                            {{ number_format($bRow['ratio'], 2, ',', '.') }}x
                                            <span class="text-[11px] font-normal text-surface-500">({{ number_format($bRow['percentage'], 1, ',', '.') }}%)</span>
                                        @else
                                            –
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-center whitespace-nowrap">
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold border {{ $bRow['status_badge_class'] }}">
                                            <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ $bRow['status_dot_class'] }}" aria-hidden="true"></span>
                                            <span>{{ $bRow['status_label'] }}</span>
                                        </span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr class="bg-surface-50 border-t border-surface-200 font-bold text-surface-900">
                                <td class="px-4 py-3">Total Regional V</td>
                                <td class="px-4 py-3 text-right font-mono tabular-nums">
                                    <button
                                        type="button"
                                        wire:click="openRm1FormasiModal()"
                                        title="Lihat semua rincian Formasi RM-1 aktif"
                                        class="inline-flex items-center gap-1 text-primary-800 hover:text-primary-900 underline decoration-dotted underline-offset-4 cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 rounded"
                                    >
                                        <span>{{ number_format($benchTotalFormasi, 0, ',', '.') }}</span>
                                    </button>
                                </td>
                                <td class="px-4 py-3 text-right font-mono tabular-nums text-primary-800">{{ number_format($benchRegional['high_potential'], 0, ',', '.') }}</td>
                                <td class="px-4 py-3 text-right font-mono tabular-nums text-info-700">{{ number_format($benchRegional['promotable'], 0, ',', '.') }}</td>
                                <td class="px-4 py-3 text-right font-mono tabular-nums">{{ number_format($benchRegional['rm1_count'], 0, ',', '.') }}</td>
                                <td class="px-4 py-3 text-right font-mono tabular-nums">{{ number_format($benchRegional['rm2_count'], 0, ',', '.') }}</td>
                                <td class="px-4 py-3 text-right font-mono tabular-nums">{{ number_format($benchRegional['bench_count'], 0, ',', '.') }}</td>
                                <td class="px-4 py-3 text-right font-mono tabular-nums whitespace-nowrap">
                                    @if ($benchRegional['ratio'] !== null)
                                        {{ number_format($benchRegional['ratio'], 2, ',', '.') }}x
                                        <span class="text-[11px] font-normal text-surface-500">({{ number_format($benchRegional['percentage'], 1, ',', '.') }}%)</span>
                                    @else
                                        –
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-center whitespace-nowrap">
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold border {{ $benchRegional['status_badge_class'] }}">
                                        <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ $benchRegional['status_dot_class'] }}" aria-hidden="true"></span>
                                        <span>{{ $benchRegional['status_label'] }}</span>
                                    </span>
                                </td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </x-admin.table.card>

            {{-- Daftar Cadangan Talenta RM-1 & RM-2 --}}
            <x-admin.table.card>
                <x-admin.table.toolbar
                    :table-id="$this->getId().'-bench'"
                    :filters="$benchToolbarFilters"
                    :filter-values="$benchFilterValues"
                    :has-active-filters="$hasActiveBenchFilters"
                    :search="$benchSearch"
                    search-model="benchSearch"
                    reset-action="resetBenchFilters"
                    :search-shortcut="null"
                    search-placeholder="Cari nama, NIK, jabatan, atau unit kerja..."
                />

                <x-admin.table.header title="Daftar Cadangan Talenta RM-1 & RM-2" :paginator="$benchRows" noun="talenta" />

                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse text-xs" wire:loading.attr="aria-busy" wire:target="{{ $loadingTargets }}">
                        <thead>
                            <tr class="bg-surface-50 border-b border-surface-200">
                                <x-admin.table.th>Karyawan</x-admin.table.th>
                                <x-admin.table.th>Jabatan &amp; Unit</x-admin.table.th>
                                <x-admin.table.th>RM Band &amp; Jalur</x-admin.table.th>
                                <x-admin.table.th>Kategori 9-Box</x-admin.table.th>
                                <x-admin.table.th align="right">Skor Kinerja / CLI</x-admin.table.th>
                                <x-admin.table.th>Keterangan Pensiun</x-admin.table.th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-surface-100 text-surface-800" wire:loading.delay.remove wire:target="{{ $loadingTargets }}">
                            @forelse ($benchRows as $row)
                                <tr wire:key="eval-bench-{{ $row['nik'] }}" class="hover:bg-surface-50/75 transition">
                                    <td class="px-4 py-3">
                                        <a href="{{ route('admin.employees.show', $row['nik']) }}#penilaian" class="font-semibold text-surface-900 hover:text-primary-700 transition">
                                            <x-highlight :term="$benchSearch" :text="$row['nama']" />
                                        </a>
                                        <div class="text-[11px] text-surface-500 font-mono tabular-nums">{{ $row['masked_nik'] }}</div>
                                    </td>
                                    <td class="px-4 py-3">
                                        <div class="font-medium text-surface-800"><x-highlight :term="$benchSearch" :text="$row['jabatan']" /></div>
                                        <div class="text-[11px] text-surface-500 mt-0.5"><x-highlight :term="$benchSearch" :text="$row['unit_kerja']" /> &bull; {{ $row['bidang'] }}</div>
                                    </td>
                                    <td class="px-4 py-3 whitespace-nowrap">
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold border {{ \App\Models\Position::rmTheme($row['rm_level']) }}">
                                            {{ $row['rm_level'] }}
                                        </span>
                                        <div class="text-[11px] text-surface-500 mt-1">{{ $row['movement_label'] }}</div>
                                    </td>
                                    <td class="px-4 py-3 whitespace-nowrap">
                                        @php
                                            $catClass = $row['category'] === 'High Potential'
                                                ? 'bg-primary-100 text-primary-800 border-primary-200'
                                                : 'bg-info-50 text-info-800 border-info-200';
                                        @endphp
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold border {{ $catClass }}">
                                            <span>Kotak {{ $row['roman'] }}</span>
                                            <span>&middot;</span>
                                            <span>{{ $row['category'] }}</span>
                                        </span>
                                    </td>
                                    <td class="px-4 py-3 text-right whitespace-nowrap font-mono tabular-nums">
                                        <div class="font-semibold text-surface-900">
                                            {{ $row['skor_kinerja'] !== null ? number_format((float) $row['skor_kinerja'], 2, ',', '.') : '–' }}
                                        </div>
                                        <div class="text-[11px] text-surface-500">
                                            CLI {{ $row['skor_cli'] !== null ? number_format((float) $row['skor_cli'], 2, ',', '.') : '–' }}
                                        </div>
                                    </td>
                                    <td class="px-4 py-3 whitespace-nowrap">
                                        <div class="font-medium text-surface-800 tabular-nums">{{ $row['tanggal_pensiun'] }}</div>
                                        @if ($row['is_menjelang_pensiun'])
                                            <span class="inline-flex items-center gap-1 mt-0.5 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-warning-100 text-warning-800 border border-warning-200">
                                                <i class="fas fa-clock text-[10px]" aria-hidden="true"></i> Menjelang Pensiun
                                            </span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                @if ($hasActiveBenchFilters)
                                    <x-admin.table.empty-state colspan="6" icon="fas fa-inbox" message="Tidak ada cadangan talenta RM-1 & RM-2 yang sesuai dengan filter atau pencarian.">
                                        <x-admin.button variant="secondary" size="sm" icon="fas fa-rotate-left" wire:click="resetBenchFilters" target="resetBenchFilters">Reset Filter</x-admin.button>
                                    </x-admin.table.empty-state>
                                @else
                                    <x-admin.table.empty-state colspan="6" icon="fas fa-inbox" message="Belum ada karyawan RM-1 & RM-2 berkategori High Potential atau Promotable untuk tahun evaluasi ini." />
                                @endif
                            @endforelse
                        </tbody>

                        <x-admin.table.skeleton :columns="6" :target="$loadingTargets" />
                    </table>
                </div>

                <x-admin.table.pagination :paginator="$benchRows" noun="talenta" :per-page-options="$perPageOptions" />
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

    @if ($showRm1FormasiModal && $rm1FormasiDetail !== null)
        <x-admin.modal
            open="true"
            close="$wire.closeRm1FormasiModal()"
            size="2xl"
            :scroll="true"
            cancel="Tutup"
            icon="fas fa-sitemap"
            :title="'Rincian Formasi Jabatan RM-1 Aktif'.($rm1FormasiDetail['bidang'] ? ' · '.$rm1FormasiDetail['bidang_label'] : '')"
            description="Daftar kursi struktural RM-1 aktif pada unit kerja dan jabatan aktif (tidak termasuk jabatan penampungan) yang menjadi penyebut Talent Bench Strength."
        >
            <div class="flex flex-wrap items-center gap-1.5">
                <button
                    type="button"
                    wire:click="openRm1FormasiModal()"
                    class="px-2.5 py-1 rounded-lg text-xs font-semibold border transition cursor-pointer {{ $rm1FormasiDetail['bidang'] === null ? 'bg-primary-600 text-white border-primary-600' : 'bg-white text-surface-700 border-surface-300 hover:bg-surface-100' }}"
                >
                    Semua ({{ number_format($rm1FormasiDetail['total_all'], 0, ',', '.') }})
                </button>
                @foreach (\App\Models\Position::BIDANG_LIST as $bCode => $bLabel)
                    <button
                        type="button"
                        wire:click="openRm1FormasiModal('{{ $bCode }}')"
                        class="px-2.5 py-1 rounded-lg text-xs font-semibold border transition cursor-pointer {{ $rm1FormasiDetail['bidang'] === $bCode ? 'bg-primary-600 text-white border-primary-600' : 'bg-white text-surface-700 border-surface-300 hover:bg-surface-100' }}"
                    >
                        {{ $bCode }} ({{ number_format($rm1FormasiDetail['counts_by_bidang'][$bCode] ?? 0, 0, ',', '.') }})
                    </button>
                @endforeach
            </div>

            <div class="overflow-x-auto border border-surface-200 rounded-xl" wire:loading.class="opacity-60 transition-opacity" wire:target="openRm1FormasiModal">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="bg-surface-50 border-b border-surface-200">
                            <x-admin.table.th align="right" class="px-3 py-2.5 w-10">No</x-admin.table.th>
                            <x-admin.table.th class="px-3 py-2.5">Bidang</x-admin.table.th>
                            <x-admin.table.th class="px-3 py-2.5">Unit Kerja</x-admin.table.th>
                            <x-admin.table.th class="px-3 py-2.5">Jabatan</x-admin.table.th>
                            <x-admin.table.th align="right" class="px-3 py-2.5">Kuota</x-admin.table.th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-surface-100 text-surface-800">
                        @forelse ($rm1FormasiDetail['items'] as $idx => $seat)
                            <tr class="hover:bg-surface-50/75">
                                <td class="px-3 py-2 text-right font-mono tabular-nums text-surface-500">{{ $idx + 1 }}</td>
                                <td class="px-3 py-2 font-semibold text-surface-700 whitespace-nowrap">{{ $seat['bidang'] }}</td>
                                <td class="px-3 py-2 text-surface-900">{{ $seat['unit'] }}</td>
                                <td class="px-3 py-2 text-surface-800">{{ $seat['jabatan'] }}</td>
                                <td class="px-3 py-2 text-right font-mono tabular-nums font-semibold text-surface-900">{{ number_format($seat['kuota'], 0, ',', '.') }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-4 py-6 text-center text-surface-500">
                                    Tidak ada formasi jabatan RM-1 aktif pada bidang ini.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                    @if ($rm1FormasiDetail['items'] !== [])
                        <tfoot>
                            <tr class="bg-surface-50 border-t border-surface-200 font-bold text-surface-900">
                                <td colspan="4" class="px-3 py-2.5">Total Formasi RM-1 Aktif ({{ $rm1FormasiDetail['bidang_label'] }})</td>
                                <td class="px-3 py-2.5 text-right font-mono tabular-nums">{{ number_format($rm1FormasiDetail['total_kuota'], 0, ',', '.') }}</td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        </x-admin.modal>
    @endif
</div>
