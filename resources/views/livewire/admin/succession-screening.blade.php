@php
    $kpi = $result['kpi'];
    $evalYearsLabel = implode('–', [$result['evaluation_years'][0], $result['evaluation_years'][array_key_last($result['evaluation_years'])]]);
    $nineBoxYearsLabel = implode('–', [$result['nine_box_years'][0], $result['nine_box_years'][array_key_last($result['nine_box_years'])]]);
    $loadingTargets = 'cutoffDate,targetBidang,bidang,movement,setMovement,status,setStatus,nineBoxEndYear,assessmentMode,search,perPage,resetFilters,openDetail,closeDetail,gotoPage,nextPage,previousPage';
    $exportParams = array_filter([
        'cutoff_date' => $result['cutoff_date'],
        'target_bidang' => $targetBidang !== '' ? $targetBidang : null,
        'bidang' => $bidang !== '' ? $bidang : null,
        'movement' => $movement !== '' ? $movement : null,
        'status' => $status !== '' ? $status : null,
        'nine_box_end_year' => $result['nine_box_end_year'],
        'assessment_mode' => $result['assessment_mode'],
    ], fn ($v) => $v !== null && $v !== '');
@endphp

<div class="space-y-6">
    {{-- Bilah Kontrol Parameter Seleksi Suksesor --}}
    <div class="bg-white rounded-2xl border border-surface-200/80 shadow-xs overflow-hidden">
        <div wire:loading.delay wire:target="{{ $loadingTargets }}" class="w-full h-1 bg-primary-600 motion-safe:animate-pulse"></div>

        <div class="px-4 sm:px-5 py-3.5 border-b border-surface-100 flex flex-col lg:flex-row lg:items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-2.5">
                <span class="text-xs font-bold text-surface-800">Parameter Seleksi</span>
                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-surface-100 text-surface-700 text-[11px] font-medium border border-surface-200">
                    <i class="fas fa-calendar-check text-primary-600" aria-hidden="true"></i>
                    <span>Kinerja: <strong class="font-semibold text-surface-900 tabular-nums">{{ $evalYearsLabel }}</strong> &bull; 9-Box: <strong class="font-semibold text-surface-900 tabular-nums">{{ $nineBoxYearsLabel }}</strong></span>
                </span>
                <span wire:loading.delay wire:target="{{ $loadingTargets }}" class="text-[11px] text-surface-500">
                    <i class="fas fa-circle-notch fa-spin" aria-hidden="true"></i> Mengevaluasi kandidat…
                </span>
            </div>

            <x-admin.segmented
                label="Jalur pergerakan suksesor"
                :options="$movementOptions"
                :current="$movement"
                action="setMovement"
            />
        </div>

        <div class="p-4 sm:p-5 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
            <div>
                <label for="suksesi-cutoff-date" class="block text-[11px] font-semibold text-surface-600 mb-1.5">Tanggal Penetapan</label>
                <input
                    id="suksesi-cutoff-date"
                    type="date"
                    wire:model.live="cutoffDate"
                    class="w-full px-3 py-1.5 bg-white border border-surface-300 rounded-xl text-xs font-medium text-surface-800 focus:outline-none focus:ring-2 focus:ring-primary-100 focus:border-primary-600 transition shadow-2xs"
                />
            </div>

            <div>
                <label for="suksesi-target-bidang" class="block text-[11px] font-semibold text-surface-600 mb-1.5">Bidang Target</label>
                <x-admin.listbox
                    id="suksesi-target-bidang"
                    label="Pilih bidang target prioritas pengalaman"
                    :options="$bidangOptions"
                    :value="$targetBidang"
                    model="targetBidang"
                    variant="compact"
                />
            </div>

            <div>
                <label for="suksesi-ninebox-period" class="block text-[11px] font-semibold text-surface-600 mb-1.5">Periode 9-Box</label>
                <x-admin.listbox
                    id="suksesi-ninebox-period"
                    label="Pilih periode 3 tahun posisi 9-Box"
                    :options="$nineBoxPeriodOptions"
                    :value="(string) $result['nine_box_end_year']"
                    model="nineBoxEndYear"
                    variant="compact"
                />
            </div>

            <div>
                <label for="suksesi-assessment-mode" class="block text-[11px] font-semibold text-surface-600 mb-1.5">Mode Asesmen</label>
                <x-admin.listbox
                    id="suksesi-assessment-mode"
                    label="Pilih mode evaluasi riwayat asesmen"
                    :options="$assessmentModeOptions"
                    :value="$assessmentMode"
                    model="assessmentMode"
                    variant="compact"
                />
            </div>
        </div>
    </div>

    {{-- 4 Kartu KPI Ringkasan Seleksi (sekaligus filter cepat status kelayakan) --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
        <x-admin.kpi-card
            title="Kandidat RM-1 & RM-2"
            :value="number_format($kpi['total_candidates'], 0, ',', '.')"
            subtitle="Karyawan pimpinan aktif yang disaring"
            icon="fas fa-users"
            theme="neutral"
            :active="$status === ''"
            wire:click="setStatus('')"
            wire:keydown.enter.prevent="setStatus('')"
            wire:keydown.space.prevent="setStatus('')"
            role="button"
            tabindex="0"
        />

        <x-admin.kpi-card
            title="Memenuhi Semua Kriteria"
            :value="number_format($kpi['qualified_count'], 0, ',', '.')"
            :badge="$kpi['qualified_rate'].'%'"
            :subtitle="'Lateral '.$kpi['lateral_qualified'].' • Vertical '.$kpi['vertical_qualified']"
            icon="fas fa-user-check"
            theme="primary"
            :active="$status === \App\Services\Succession\SuccessionPolicy::OVERALL_QUALIFIED"
            wire:click="setStatus('{{ \App\Services\Succession\SuccessionPolicy::OVERALL_QUALIFIED }}')"
            wire:keydown.enter.prevent="setStatus('{{ \App\Services\Succession\SuccessionPolicy::OVERALL_QUALIFIED }}')"
            wire:keydown.space.prevent="setStatus('{{ \App\Services\Succession\SuccessionPolicy::OVERALL_QUALIFIED }}')"
            role="button"
            tabindex="0"
        />

        <x-admin.kpi-card
            title="Data Belum Lengkap"
            :value="number_format($kpi['data_gap_count'], 0, ',', '.')"
            subtitle="Perlu kelengkapan data evaluasi/asesmen"
            icon="fas fa-clipboard-question"
            theme="warning"
            :active="$status === \App\Services\Succession\SuccessionPolicy::OVERALL_DATA_GAP"
            wire:click="setStatus('{{ \App\Services\Succession\SuccessionPolicy::OVERALL_DATA_GAP }}')"
            wire:keydown.enter.prevent="setStatus('{{ \App\Services\Succession\SuccessionPolicy::OVERALL_DATA_GAP }}')"
            wire:keydown.space.prevent="setStatus('{{ \App\Services\Succession\SuccessionPolicy::OVERALL_DATA_GAP }}')"
            role="button"
            tabindex="0"
        />

        <x-admin.kpi-card
            title="Belum Memenuhi"
            :value="number_format($kpi['not_qualified_count'], 0, ',', '.')"
            subtitle="Tidak memenuhi min. 1 kriteria wajib"
            icon="fas fa-circle-xmark"
            theme="danger"
            :active="$status === \App\Services\Succession\SuccessionPolicy::OVERALL_NOT_QUALIFIED"
            wire:click="setStatus('{{ \App\Services\Succession\SuccessionPolicy::OVERALL_NOT_QUALIFIED }}')"
            wire:keydown.enter.prevent="setStatus('{{ \App\Services\Succession\SuccessionPolicy::OVERALL_NOT_QUALIFIED }}')"
            wire:keydown.space.prevent="setStatus('{{ \App\Services\Succession\SuccessionPolicy::OVERALL_NOT_QUALIFIED }}')"
            role="button"
            tabindex="0"
        />
    </div>

    {{-- Banner Mode Transisi Asesmen Terakhir --}}
    @if ($result['assessment_mode'] === \App\Services\Succession\SuccessionPolicy::ASSESSMENT_MODE_LATEST)
        <x-admin.callout
            tone="warning"
            icon="fa-clock-rotate-left"
            title="Mode Transisi Aktif: Menggunakan Hasil Asesmen Terakhir (> 2 Tahun)."
        >
            Karena asesmen kompetensi baru belum dilaksanakan, sistem mengevaluasi kategori hasil asesmen terakhir yang tercatat pada profil masing-masing kandidat (min. Disarankan / Disarankan Dengan Pertimbangan). Ketentuan resmi tetap mensyaratkan asesmen maksimal 2 tahun terakhir.
        </x-admin.callout>
    @endif

    {{-- Banner Rekomendasi Peringkat Kesiapan ketika belum ada kandidat 8/8 --}}
    @if ($kpi['qualified_count'] === 0 && $kpi['total_candidates'] > 0)
        <x-admin.callout
            tone="info"
            icon="fa-ranking-star"
            :title="'Belum ada kandidat yang memenuhi seluruh 8/8 kriteria wajib per '.$result['cutoff_date'].'.'"
        >
            Daftar diurutkan berdasarkan <strong>Peringkat Kesiapan Tertinggi</strong> (kandidat bebas sanksi dengan pemenuhan tertinggi saat ini: <strong>{{ $kpi['best_fit_max_passed'] }}/8 kriteria</strong> pada {{ $kpi['best_fit_top_count'] }} kandidat) agar celah data maupun pengembangan dapat segera ditindaklanjuti.
        </x-admin.callout>
    @endif

    {{-- Tabel Hasil Evaluasi Kandidat Suksesor --}}
    <x-admin.table.card>
        <x-admin.table.toolbar
            :table-id="$this->getId()"
            :filters="$toolbarFilters"
            :filter-values="$filterValues"
            :has-active-filters="$hasActiveFilters"
            :search="$search"
            reset-action="resetFilters"
            :search-shortcut="null"
            search-placeholder="Cari nama, NIK, jabatan, atau unit kerja kandidat..."
        />

        <x-admin.table.header
            title="Daftar Kandidat Suksesor (RM-1 & RM-2)"
            :paginator="$rows"
            noun="Kandidat"
        >
            @can(\App\Support\HrisPermission::KARYAWAN_EXPORT)
                <x-slot:actions>
                    <x-admin.button
                        href="{{ route('admin.evaluations.succession.export', $exportParams) }}"
                        variant="secondary"
                        size="sm"
                        icon="fas fa-file-excel"
                    >
                        Ekspor Daftar Suksesor
                    </x-admin.button>
                </x-slot:actions>
            @endcan
        </x-admin.table.header>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs" wire:loading.attr="aria-busy" wire:target="{{ $loadingTargets }}">
                <thead>
                    <tr class="bg-surface-50 border-b border-surface-200">
                        <x-admin.table.th align="center">Peringkat</x-admin.table.th>
                        <x-admin.table.th>Kandidat</x-admin.table.th>
                        <x-admin.table.th>Jabatan &amp; Jalur</x-admin.table.th>
                        <x-admin.table.th align="center">Status Kelayakan</x-admin.table.th>
                        <x-admin.table.th>Matriks 8 Kriteria Wajib</x-admin.table.th>
                        <x-admin.table.th>Prioritas Experience</x-admin.table.th>
                        <x-admin.table.th align="right">Aksi</x-admin.table.th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-surface-100 text-surface-800" wire:loading.delay.remove wire:target="{{ $loadingTargets }}">
                    @forelse ($rows as $row)
                        @php
                            $overallBadge = \App\Services\Succession\SuccessionPolicy::overallBadgeMeta($row['overall_status']);
                            $rankBadgeClass = (! $row['is_sanctioned'] && ($row['rank'] ?? 999) <= 3)
                                ? 'bg-primary-50 text-primary-800 border-primary-200'
                                : 'bg-surface-100 text-surface-700 border-surface-200';
                        @endphp
                        <tr wire:key="suksesi-row-{{ $row['nik'] }}" class="hover:bg-surface-50/75 transition align-top">
                            <td class="px-4 py-3 text-center whitespace-nowrap">
                                <span class="inline-flex items-center justify-center min-w-8 px-2 py-0.5 rounded-full text-[11px] font-bold font-mono tabular-nums border {{ $rankBadgeClass }}">
                                    #{{ $row['rank'] ?? '–' }}
                                </span>
                            </td>

                            <td class="px-4 py-3">
                                <a href="{{ route('admin.employees.show', $row['nik']) }}" class="font-semibold text-surface-900 hover:text-primary-700 transition">
                                    <x-highlight :term="$search" :text="$row['nama']" />
                                </a>
                                <div class="text-[11px] text-surface-500 font-mono tabular-nums mt-0.5">{{ $row['masked_nik'] }}</div>
                                <div class="text-[11px] text-surface-500 mt-0.5">Gol. {{ $row['golongan'] }}</div>
                            </td>

                            <td class="px-4 py-3">
                                <div class="font-medium text-surface-900"><x-highlight :term="$search" :text="$row['jabatan']" /></div>
                                <div class="text-[11px] text-surface-500 mt-0.5"><x-highlight :term="$search" :text="$row['unit_kerja']" /></div>
                                <div class="mt-1.5 flex flex-wrap items-center gap-1.5">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold border {{ \App\Models\Position::rmTheme($row['rm_level']) }}">
                                        {{ $row['rm_level'] }}
                                    </span>
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-medium bg-surface-100 text-surface-700 border border-surface-200">
                                        {{ $row['movement_label'] }}
                                    </span>
                                    @if ($row['status_penugasan'] !== \App\Models\Employee::STATUS_DEFINITIF)
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold bg-warning-50 text-warning-800 border border-warning-200">
                                            {{ \App\Models\Employee::assignmentStatusBadge($row['status_penugasan']) }}
                                        </span>
                                    @endif
                                </div>
                            </td>

                            <td class="px-4 py-3 text-center whitespace-nowrap">
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold border {{ $overallBadge['class'] }}">
                                    <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ $overallBadge['dot'] }}" aria-hidden="true"></span>
                                    <span>{{ $row['overall_label'] }}</span>
                                </span>
                                <div class="text-[11px] font-mono tabular-nums text-surface-500 mt-1">
                                    <strong class="text-surface-800">{{ $row['passed_count'] }}</strong>/{{ $row['total_mandatory'] }} kriteria
                                    <span class="text-surface-400">&bull;</span>
                                    <strong class="text-surface-800">{{ number_format($row['readiness_score'], 1, ',', '.') }}%</strong>
                                </div>
                            </td>

                            <td class="px-4 py-3">
                                <div class="flex flex-wrap gap-1.5 max-w-md">
                                    @foreach ($criteriaMeta as $key => $meta)
                                        @php
                                            $crit = $row['criteria'][$key];
                                            $critBadge = \App\Services\Succession\SuccessionPolicy::statusBadgeMeta($crit['status']);
                                        @endphp
                                        <span
                                            title="{{ $meta['label'] }}: {{ $crit['summary'] }}"
                                            class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[11px] font-medium border {{ $critBadge['class'] }}"
                                        >
                                            <i class="fas {{ $critBadge['icon'] }} text-[10px]" aria-hidden="true"></i>
                                            <span>{{ $meta['short'] }}</span>
                                        </span>
                                    @endforeach
                                </div>
                            </td>

                            <td class="px-4 py-3">
                                @if ($targetBidang !== '')
                                    @if ($row['experience']['matched'])
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-semibold bg-info-50 text-info-800 border border-info-200">
                                            <i class="fas fa-award text-[10px]" aria-hidden="true"></i>
                                            <span>Sesuai {{ $targetBidang }}</span>
                                        </span>
                                        <div class="text-[11px] text-surface-600 mt-1">Durasi: {{ $row['experience']['target_duration_label'] }}</div>
                                    @else
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-medium bg-surface-100 text-surface-600 border border-surface-200">
                                            Lintas Bidang ({{ $row['bidang'] }})
                                        </span>
                                        <div class="text-[11px] text-surface-500 mt-1">{{ $row['experience']['current_duration_label'] }}</div>
                                    @endif
                                @else
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold bg-surface-100 text-surface-800 border border-surface-200">
                                            {{ $row['bidang'] }}
                                        </span>
                                        <span class="text-[11px] text-surface-600 tabular-nums">{{ $row['experience']['current_duration_label'] }}</span>
                                    </div>
                                @endif
                                @if (count($row['experience']['journey_summary']) > 1)
                                    <div class="text-[11px] text-surface-500 mt-1">
                                        Riwayat:
                                        {{ collect($row['experience']['journey_summary'])->map(fn (array $item): string => $item['bidang'].' ('.$item['duration_label'].')')->implode(', ') }}
                                    </div>
                                @endif
                            </td>

                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                <x-admin.button
                                    type="button"
                                    variant="secondary"
                                    size="sm"
                                    icon="fas fa-magnifying-glass"
                                    wire:click="openDetail('{{ $row['nik'] }}')"
                                    target="openDetail('{{ $row['nik'] }}')"
                                >
                                    Rincian
                                </x-admin.button>
                            </td>
                        </tr>
                    @empty
                        @if ($hasActiveFilters)
                            <x-admin.table.empty-state colspan="7" icon="fas fa-user-check" message="Tidak ada kandidat RM-1 atau RM-2 yang sesuai dengan filter seleksi.">
                                <x-admin.button variant="secondary" size="sm" icon="fas fa-rotate-left" wire:click="resetFilters" target="resetFilters">Reset Filter</x-admin.button>
                            </x-admin.table.empty-state>
                        @else
                            <x-admin.table.empty-state colspan="7" icon="fas fa-user-check" message="Belum ada karyawan aktif pada jenjang RM-1 atau RM-2." />
                        @endif
                    @endforelse
                </tbody>

                <x-admin.table.skeleton :columns="7" :target="$loadingTargets" />
            </table>
        </div>

        <x-admin.table.pagination :paginator="$rows" noun="Kandidat" :per-page-options="$perPageOptions" />
    </x-admin.table.card>

    {{-- Modal Rincian Evaluasi 9 Kriteria Kandidat --}}
    @if ($selectedCandidate)
        <x-admin.modal
            open="true"
            close="$wire.closeDetail()"
            size="2xl"
            :scroll="true"
            cancel="Tutup"
            icon="fas fa-user-check"
            :title="$selectedCandidate['nama']"
        >
            <x-slot:subtitle>
                {{ $selectedCandidate['masked_nik'] }} &bull; {{ $selectedCandidate['jabatan'] }} &bull; {{ $selectedCandidate['unit_kerja'] }} ({{ $selectedCandidate['rm_level'] }})
            </x-slot:subtitle>

            <div class="space-y-5">
                @php
                    $selectedOverallBadge = \App\Services\Succession\SuccessionPolicy::overallBadgeMeta($selectedCandidate['overall_status']);
                @endphp

                {{-- Ringkasan Eksekutif Kandidat --}}
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 p-3.5 rounded-xl bg-surface-50 border border-surface-200">
                    <div class="space-y-1.5">
                        <div class="text-[11px] font-medium text-surface-500">
                            Penetapan: <span class="font-semibold text-surface-700">{{ $result['cutoff_date_label'] ?? $result['cutoff_date'] }}</span>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            @if ($selectedCandidate['rank'] !== null)
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-bold font-mono tabular-nums bg-primary-50 text-primary-800 border border-primary-200">
                                    #{{ $selectedCandidate['rank'] }}
                                </span>
                            @endif
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold border {{ $selectedOverallBadge['class'] }}">
                                <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ $selectedOverallBadge['dot'] }}" aria-hidden="true"></span>
                                <span>{{ $selectedCandidate['overall_label'] }}</span>
                            </span>
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-medium bg-surface-100 text-surface-700 border border-surface-200">
                                {{ $selectedCandidate['movement_label'] }}
                            </span>
                            <span class="text-xs font-mono tabular-nums text-surface-600">
                                {{ $selectedCandidate['passed_count'] }}/{{ $selectedCandidate['total_mandatory'] }} kriteria wajib &bull; {{ number_format($selectedCandidate['readiness_score'], 1, ',', '.') }}%
                            </span>
                        </div>
                    </div>
                    <x-admin.button href="{{ route('admin.employees.show', $selectedCandidate['nik']) }}" variant="secondary" size="sm" icon="fas fa-id-card" class="shrink-0 self-start sm:self-center">
                        Lihat Profil Karyawan
                    </x-admin.button>
                </div>

                {{-- Matriks Rincian 8 Kriteria Wajib (2 Kolom) --}}
                <div class="space-y-2.5">
                    <h4 class="text-xs font-bold text-surface-800">Rincian 8 Kriteria Wajib</h4>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-2.5">
                        @foreach ($criteriaMeta as $key => $meta)
                            @php
                                $crit = $selectedCandidate['criteria'][$key];
                                $critBadge = \App\Services\Succession\SuccessionPolicy::statusBadgeMeta($crit['status']);
                            @endphp
                            <div class="p-3 rounded-xl border border-surface-200 bg-white flex flex-col justify-between gap-2 text-xs">
                                <div class="space-y-1">
                                    <div class="flex items-start justify-between gap-2">
                                        <span class="font-semibold text-surface-900">{{ $meta['label'] }}</span>
                                        <span class="inline-flex items-center gap-1 shrink-0 px-2 py-0.5 rounded-full text-[11px] font-semibold border {{ $critBadge['class'] }}">
                                            <i class="fas {{ $critBadge['icon'] }} text-[10px]" aria-hidden="true"></i>
                                            <span>{{ $critBadge['label'] }}</span>
                                        </span>
                                    </div>
                                    <div class="text-xs font-medium text-surface-800 leading-snug">{{ $crit['actual'] }}</div>
                                    @if ($key === 'hasil_asesmen' && filled($crit['details']['lembaga_asesmen'] ?? null))
                                        <div class="text-[11px] text-surface-500">Lembaga: {{ $crit['details']['lembaga_asesmen'] }}</div>
                                    @endif
                                </div>
                                <div class="text-[11px] text-surface-500 pt-1.5 border-t border-surface-100">
                                    Ketentuan: {{ $crit['requirement'] }}
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>

                {{-- Rincian Kinerja (3 Periode) & 9-Box (3 Tahun Terakhir) --}}
                <div class="space-y-2">
                    <h4 class="text-xs font-bold text-surface-800">Riwayat Kinerja ({{ $evalYearsLabel }}) &amp; Posisi 9-Box ({{ $nineBoxYearsLabel }})</h4>
                    @php
                        $perfByYear = collect($selectedCandidate['criteria']['kinerja']['details']['records'])->keyBy('tahun');
                        $boxByYear = collect($selectedCandidate['criteria']['posisi_9box']['details']['records'])->keyBy('tahun');
                        $combinedYears = array_values(array_unique(array_merge($result['evaluation_years'], $result['nine_box_years'])));
                        sort($combinedYears);
                    @endphp
                    <div class="overflow-x-auto border border-surface-200 rounded-xl">
                        <table class="w-full text-left border-collapse text-xs">
                            <thead>
                                <tr class="bg-surface-50 border-b border-surface-200">
                                    <x-admin.table.th>Tahun</x-admin.table.th>
                                    <x-admin.table.th>Sistem</x-admin.table.th>
                                    <x-admin.table.th align="right">Skor Kinerja</x-admin.table.th>
                                    <x-admin.table.th>Performance Rating</x-admin.table.th>
                                    <x-admin.table.th>Posisi 9-Box</x-admin.table.th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-surface-100 text-surface-800">
                                @foreach ($combinedYears as $yr)
                                    @php
                                        $inPerfWindow = in_array($yr, $result['evaluation_years'], true);
                                        $inNineBoxWindow = in_array($yr, $result['nine_box_years'], true);
                                        $perfRow = $perfByYear->get($yr);
                                        $boxRow = $boxByYear->get($yr);
                                    @endphp
                                    <tr>
                                        <td class="px-3 py-2 font-semibold tabular-nums">{{ $yr }}</td>
                                        <td class="px-3 py-2 text-surface-600">{{ $perfRow['sistem_kinerja'] ?? '–' }}</td>
                                        <td class="px-3 py-2 text-right font-mono tabular-nums">{{ ($inPerfWindow && ($perfRow['skor'] ?? null) !== null) ? number_format((float) $perfRow['skor'], 2, ',', '.') : '–' }}</td>
                                        <td class="px-3 py-2">
                                            @if ($inPerfWindow)
                                                {{ $perfRow['rating'] ?? 'Belum ada data' }}
                                            @else
                                                <span class="text-surface-400">– (di luar jendela 3 thn)</span>
                                            @endif
                                        </td>
                                        <td class="px-3 py-2">
                                            @if ($inNineBoxWindow)
                                                @if (! empty($boxRow['kategori_9box']))
                                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold border {{ \App\Models\Evaluation::boxBadgeClass($boxRow['kategori_9box']) }}">
                                                        {{ $boxRow['kategori_9box'] }}
                                                    </span>
                                                @else
                                                    <span class="text-surface-500">Belum ada data</span>
                                                @endif
                                            @else
                                                <span class="text-surface-400">– (di luar jendela 3 thn)</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>

                {{-- Prioritas Experience (Bidang Fungsional) --}}
                <div class="p-3.5 rounded-xl border border-surface-200 bg-surface-50 space-y-2 text-xs">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h4 class="font-bold text-surface-800">Prioritas Experience (Bidang Fungsional)</h4>
                        @if ($targetBidang !== '')
                            @if ($selectedCandidate['experience']['matched'])
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-semibold bg-info-50 text-info-800 border border-info-200">
                                    <i class="fas fa-award text-[10px]" aria-hidden="true"></i>
                                    <span>Sesuai {{ $targetBidang }} ({{ $selectedCandidate['experience']['target_duration_label'] }})</span>
                                </span>
                            @else
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-medium bg-surface-100 text-surface-600 border border-surface-200">
                                    Lintas Bidang ({{ $selectedCandidate['bidang'] }})
                                </span>
                            @endif
                        @endif
                    </div>
                    <div class="flex flex-wrap items-center gap-x-4 gap-y-1.5 text-surface-700">
                        <div>
                            Bidang Saat Ini:
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold bg-white text-surface-800 border border-surface-200 ml-1">
                                {{ $selectedCandidate['bidang'] }} &bull; {{ $selectedCandidate['experience']['current_duration_label'] }}
                            </span>
                        </div>
                        <div class="flex flex-wrap items-center gap-1.5">
                            <span>Rekam Jejak Bidang:</span>
                            @foreach ($selectedCandidate['experience']['journey_summary'] as $item)
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-medium bg-white text-surface-700 border border-surface-200">
                                    {{ $item['bidang'] }} ({{ $item['duration_label'] }})
                                </span>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
        </x-admin.modal>
    @endif
</div>
