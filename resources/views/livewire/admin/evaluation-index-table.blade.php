@php
    $rows = $this->rows;
    $columns = $this->columns();
    $selectable = $this->bulkActions() !== [];
    $rowKey = $this->rowKey();
    $pageKeys = $this->tablePageKeys();
    $loadingTargets = $this->tableLoadingTargets('clearKpiFilters');
    $columnCount = $this->tableColumnCount();
    $kpi = $this->kpi();
    $share = fn (int $count) => $kpi['total'] > 0 ? round(($count / $kpi['total']) * 100).'%' : null;
    $noKpiFilter = $kelompok === '';
    $kelompokCards = [
        [
            'key' => \App\Livewire\Admin\EvaluationIndexTable::KELOMPOK_HIGH_POTENTIAL_PROMOTABLE,
            'title' => 'High Potential & Promotable',
            'subtitle' => 'Kotak I–IV (High Potential & Promotable)',
            'icon' => 'fas fa-star',
            'theme' => 'primary',
            'count' => $kpi['high_potential_promotable'],
        ],
        [
            'key' => \App\Livewire\Admin\EvaluationIndexTable::KELOMPOK_SOLID,
            'title' => 'Solid Contributor',
            'subtitle' => 'Kontributor inti stabil',
            'icon' => 'fas fa-thumbs-up',
            'theme' => 'info',
            'count' => $kpi['solid'],
        ],
        [
            'key' => \App\Livewire\Admin\EvaluationIndexTable::KELOMPOK_PEMBINAAN,
            'title' => 'Perlu Pembinaan',
            'subtitle' => 'Sleeping Tiger & Unfit',
            'icon' => 'fas fa-triangle-exclamation',
            'theme' => 'warning',
            'count' => $kpi['pembinaan'],
        ],
    ];
@endphp

<div class="space-y-6">
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
        <x-admin.kpi-card
            title="Total Evaluasi"
            :value="$kpi['total']"
            :subtitle="$kpi['rata_rata'] === null ? 'Belum ada skor kinerja' : 'Rata-rata skor '.number_format($kpi['rata_rata'], 2, ',', '.')"
            icon="fas fa-clipboard-check"
            theme="neutral"
            :active="$noKpiFilter"
            :aria-current="$noKpiFilter ? 'true' : null"
            :href="$this->kpiUrl(['kelompok' => ''])"
            wire:click.prevent="clearKpiFilters" />

        @foreach ($kelompokCards as $card)
            @php $isActive = $kelompok === $card['key']; @endphp
            <x-admin.kpi-card
                :title="$card['title']"
                :value="$card['count']"
                :badge="$share($card['count'])"
                :subtitle="$card['subtitle']"
                :icon="$card['icon']"
                :theme="$card['theme']"
                :active="$isActive"
                :aria-current="$isActive ? 'true' : null"
                :href="$this->kpiUrl(['kelompok' => $isActive ? '' : $card['key']])"
                wire:click.prevent="$set('kelompok', '{{ $isActive ? '' : $card['key'] }}')" />
        @endforeach
    </div>

    <x-admin.table.card :notice="$tableNotice">
        <x-admin.table.toolbar
            :table-id="$this->getId()"
            :filters="$this->filters()"
            :filter-values="$this->activeFilterValues()"
            :has-active-filters="$this->hasActiveFilters()"
            :search="$search"
            search-placeholder="Cari NIK, nama, jabatan periode, atau unit kerja..." />
        <x-admin.table.header title="Daftar Evaluasi Tahunan" :paginator="$rows" noun="Evaluasi" :export="$this->exportName() !== null" />

        @if ($boxContext !== null)
            <div class="px-4 py-2.5 bg-primary-50/60 border-b border-primary-200/70 flex flex-wrap items-center justify-between gap-2 text-xs text-primary-900">
                <div class="flex items-center gap-2">
                    <i class="fas fa-table-cells text-primary-700" aria-hidden="true"></i>
                    <span>
                        Menampilkan hasil pemetaan <strong>9-Box {{ $boxContext['target_year'] }}</strong>
                        (Kinerja {{ $boxContext['perf_source_year'] }} &times; CLI {{ $boxContext['cli_source_year'] ?? '–' }})
                    </span>
                </div>
            </div>
        @endif

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs" wire:loading.attr="aria-busy" wire:target="{{ $loadingTargets }}">
                <x-admin.table.head
                    :columns="$columns"
                    :sort-field="$sortField"
                    :sort-direction="$sortDirection"
                    :selectable="$selectable"
                    :page-keys="$pageKeys"
                    :selected="$selected"
                    :select-all-matching="$selectAllMatching" />

                <tbody class="divide-y divide-surface-100 text-surface-800" wire:loading.delay.remove wire:target="{{ $loadingTargets }}">
                    @forelse ($rows as $eval)
                        @php $key = (string) $eval->getAttribute($rowKey); @endphp
                        <tr wire:key="eval-row-{{ $key }}" class="hover:bg-surface-50/75 transition">
                            <td class="px-3 py-3">
                                <div class="font-medium text-surface-900">{{ $eval->employee->nama ?? '–' }}</div>
                                <div class="text-[11px] text-surface-500 font-mono tabular-nums">{{ $eval->employee_nik }}</div>
                            </td>
                            <td class="px-3 py-3 text-surface-700">
                                @if (filled($eval->jabatan) || filled($eval->unit_kerja))
                                    <div>{{ $eval->jabatan ?? '–' }}</div>
                                    <div class="text-[11px] text-surface-500">{{ $eval->unit_kerja ?? '–' }}</div>
                                @else
                                    <div class="text-surface-400">–</div>
                                    <div class="text-[11px] italic text-surface-400">Riwayat karir belum tercatat</div>
                                @endif
                            </td>
                            <td class="px-3 py-3 text-center whitespace-nowrap text-xs font-medium text-surface-700">
                                {{ $eval->bidang_tugas ?: '–' }}
                            </td>
                            <td class="px-3 py-3 whitespace-nowrap">
                                <div class="font-bold font-mono tabular-nums text-surface-900">{{ $eval->tahun }}</div>
                                <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold bg-surface-100 text-surface-700">
                                    {{ $eval->sistem_kinerja === 'APMS' ? 'APMS' : 'SMK-BK' }}
                                </span>
                            </td>
                            <td class="px-3 py-3 whitespace-nowrap">
                                <div class="font-mono tabular-nums font-semibold text-surface-900">
                                    {{ is_null($eval->skor_smkbk_9box) ? '–' : number_format($eval->skor_smkbk_9box, 2, ',', '.') }}
                                </div>
                                @if ($eval->performance_rating)
                                    <div class="text-[11px] text-surface-500">{{ $eval->performance_rating }}</div>
                                @endif
                            </td>
                            @php
                                $eff = $effectiveMap[$eval->id] ?? null;
                                $displayCli = $box !== '' ? ($eff['cli_score'] ?? null) : ($eval->skor_cli_9box ?? ($eff['cli_score'] ?? null));
                                $isCarryCli = $displayCli !== null && ($eval->skor_cli_9box === null || ($eff['cli_is_carry_forward'] ?? false));
                                $displayCategory = $box !== '' ? ($eff['category'] ?? null) : ($eval->kategori_9box ?: ($eff['category'] ?? null));
                                $displayRoman = $eff['roman'] ?? null;
                            @endphp
                            <td class="px-3 py-3 whitespace-nowrap">
                                @if ($displayCli !== null)
                                    <div class="font-mono tabular-nums font-semibold text-surface-900">{{ number_format((float) $displayCli, 2, ',', '.') }}</div>
                                    @if ($isCarryCli && ($eff['cli_source_year'] ?? null) !== null)
                                        <div class="text-[11px] text-surface-500">Ref. CLI {{ $eff['cli_source_year'] }}</div>
                                    @endif
                                @else
                                    <span class="font-mono text-surface-400">–</span>
                                @endif
                            </td>
                            <td class="px-3 py-3">
                                @if ($displayCategory)
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-medium border {{ \App\Models\Evaluation::boxBadgeClass($displayCategory) }}">
                                        {{ $displayCategory }}
                                    </span>
                                    @if ($displayRoman && ($box !== '' || ! $eval->kategori_9box))
                                        <div class="text-[11px] text-surface-500 mt-0.5">Kotak {{ $displayRoman }}</div>
                                    @endif
                                @elseif ($box === 'NA')
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-medium border bg-warning-50 text-warning-800 border-warning-200">
                                        N/A
                                    </span>
                                @else
                                    <span class="text-surface-400">–</span>
                                @endif
                            </td>
                            <td class="px-3 py-3 text-center">
                                @php $evalName = $eval->employee->nama ?? $eval->employee_nik; @endphp
                                <x-admin.row-menu :label="'evaluasi '.$evalName">
                                    <x-admin.master.menu-item icon="fas fa-eye" :href="route('admin.evaluations.show', $eval->id)">Lihat Detail</x-admin.master.menu-item>
                                    @can(\App\Support\HrisPermission::PENILAIAN_MANAGE)
                                        <x-admin.master.menu-item icon="fas fa-pencil-alt" :href="route('admin.evaluations.edit', $eval->id)">Ubah Evaluasi</x-admin.master.menu-item>
                                        <x-admin.master.menu-item icon="fas fa-trash-can" tone="danger" separated
                                            @click="$dispatch('confirm-delete-evaluation', { action: {{ \Illuminate\Support\Js::from(route('admin.evaluations.destroy', $eval->id)) }}, name: {{ \Illuminate\Support\Js::from($evalName.' (Tahun '.$eval->tahun.')') }} })">Hapus Evaluasi</x-admin.master.menu-item>
                                    @endcan
                                </x-admin.row-menu>
                            </td>
                        </tr>
                    @empty
                        @if ($this->hasActiveFilters())
                            <x-admin.table.empty-state :colspan="$columnCount" icon="fas fa-filter" message="Tidak ada evaluasi yang sesuai dengan pencarian atau filter.">
                                <x-admin.button variant="secondary" size="sm" icon="fas fa-rotate-left" wire:click="resetFilters" target="resetFilters">Reset Filter</x-admin.button>
                            </x-admin.table.empty-state>
                        @else
                            <x-admin.table.empty-state :colspan="$columnCount" icon="fas fa-clipboard-list" message="Belum ada data evaluasi tahunan." />
                        @endif
                    @endforelse
                </tbody>

                <x-admin.table.skeleton :columns="$columnCount" :target="$loadingTargets" />
            </table>
        </div>

        <x-admin.table.pagination :paginator="$rows" noun="evaluasi" :per-page-options="$this->perPageOptions()" />
    </x-admin.table.card>

    @can(\App\Support\HrisPermission::PENILAIAN_MANAGE)
        <x-admin.confirm-delete-modal
            event="confirm-delete-evaluation"
            id-prefix="confirm-delete-evaluation"
            title="Hapus Evaluasi"
            noun="evaluasi"
            reason
            consequence="Skor kinerja, CLI, dan kategori 9-Box tahun tersebut akan dihapus permanen." />
    @endcan
</div>
