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
    $noKpiFilter = $status === '';
    $statusCards = [
        [
            'key' => \App\Livewire\Admin\AssessmentIndexTable::STATUS_ACTIVE,
            'title' => 'Masih Berlaku',
            'subtitle' => 'Masa berlaku > 6 bulan',
            'icon' => 'fas fa-circle-check',
            'theme' => 'primary',
            'count' => $kpi['active'],
        ],
        [
            'key' => \App\Livewire\Admin\AssessmentIndexTable::STATUS_EXPIRING_SOON,
            'title' => 'Segera Kedaluwarsa',
            'subtitle' => 'Berakhir dalam ≤ 6 bulan',
            'icon' => 'fas fa-clock',
            'theme' => 'warning',
            'count' => $kpi['expiring_soon'],
        ],
        [
            'key' => \App\Livewire\Admin\AssessmentIndexTable::STATUS_EXPIRED,
            'title' => 'Kedaluwarsa',
            'subtitle' => 'Perlu asesmen ulang',
            'icon' => 'fas fa-triangle-exclamation',
            'theme' => 'danger',
            'count' => $kpi['expired'],
        ],
    ];
@endphp

<div class="space-y-6">
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
        <x-admin.kpi-card
            title="Total Asesmen"
            :value="$kpi['total']"
            subtitle="Seluruh riwayat asesmen"
            icon="fas fa-certificate"
            theme="neutral"
            :active="$noKpiFilter"
            :aria-current="$noKpiFilter ? 'true' : null"
            :href="$this->kpiUrl(['status' => ''])"
            wire:click.prevent="clearKpiFilters" />

        @foreach ($statusCards as $card)
            @php $isActive = $status === $card['key']; @endphp
            <x-admin.kpi-card
                :title="$card['title']"
                :value="$card['count']"
                :badge="$share($card['count'])"
                :subtitle="$card['subtitle']"
                :icon="$card['icon']"
                :theme="$card['theme']"
                :active="$isActive"
                :aria-current="$isActive ? 'true' : null"
                :href="$this->kpiUrl(['status' => $isActive ? '' : $card['key']])"
                wire:click.prevent="$set('status', '{{ $isActive ? '' : $card['key'] }}')" />
        @endforeach
    </div>

    <x-admin.table.card :notice="$tableNotice">
        <x-admin.table.toolbar
            :table-id="$this->getId()"
            :filters="$this->filters()"
            :filter-values="$this->activeFilterValues()"
            :has-active-filters="$this->hasActiveFilters()"
            :search="$search"
            search-placeholder="Cari NIK, nama, jabatan, unit, kompetensi, atau lembaga..." />
        <x-admin.table.header title="Daftar Riwayat Asesmen" :paginator="$rows" noun="Asesmen" :export="$this->exportName() !== null" />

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
                    @forelse ($rows as $assess)
                        @php
                            $key = (string) $assess->getAttribute($rowKey);
                            $badge = $assess->validityBadge();
                        @endphp
                        <tr wire:key="assess-row-{{ $key }}" class="hover:bg-surface-50/75 transition">
                            <td class="px-3 py-3">
                                <div class="font-medium text-surface-900">{{ $assess->employee->nama ?? '–' }}</div>
                                <div class="text-[11px] text-surface-500 font-mono tabular-nums">{{ $assess->employee_nik }}</div>
                            </td>
                            <td class="px-3 py-3 text-surface-700">
                                @if (filled($assess->jabatan) || filled($assess->unit_kerja))
                                    <div>{{ $assess->jabatan ?? '–' }}</div>
                                    <div class="text-[11px] text-surface-500">{{ $assess->unit_kerja ?? '–' }}</div>
                                @else
                                    <div class="text-surface-400">–</div>
                                    <div class="text-[11px] italic text-surface-400">Riwayat karir belum tercatat</div>
                                @endif
                            </td>
                            <td class="px-3 py-3 whitespace-nowrap">
                                <div class="font-semibold text-surface-900 tabular-nums">
                                    {{ $assess->tanggal_pelaksanaan?->copy()->locale('id')->translatedFormat('d M Y') ?? '–' }}
                                </div>
                                @if ($assess->expired_at)
                                    <div class="text-[11px] text-surface-500 tabular-nums">Berlaku s.d. {{ $assess->expired_at->copy()->locale('id')->translatedFormat('d M Y') }}</div>
                                @endif
                            </td>
                            <td class="px-3 py-3 whitespace-nowrap">
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold border {{ $badge['class'] }}">
                                    <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ $badge['dot'] }}" aria-hidden="true"></span>
                                    <span>{{ $badge['label'] }}</span>
                                </span>
                            </td>
                            <td class="px-3 py-3 whitespace-nowrap font-mono tabular-nums font-semibold text-surface-900">
                                {{ is_null($assess->skor) ? '–' : number_format($assess->skor, 2, ',', '.') }}
                            </td>
                            <td class="px-3 py-3 max-w-[185px]">
                                @if ($assess->kategori_hasil)
                                    <span class="inline-block px-2.5 py-0.5 rounded-xl text-[11px] font-semibold leading-snug border {{ \App\Models\EmployeeAssessment::kategoriBadgeClass($assess->kategori_hasil) }}">
                                        {{ $assess->kategori_hasil }}
                                    </span>
                                @else
                                    <span class="text-surface-500">–</span>
                                @endif
                            </td>
                            <td class="px-3 py-3 text-surface-700">
                                <div>{{ $assess->keterangan_kompetensi ?? '–' }}</div>
                                @if ($assess->lembaga_asesmen)
                                    <div class="text-[11px] text-surface-500">{{ $assess->lembaga_asesmen }}</div>
                                @endif
                            </td>
                            <td class="px-3 py-3 text-center">
                                @php $assessName = $assess->employee->nama ?? $assess->employee_nik; @endphp
                                <x-admin.row-menu :label="'asesmen '.$assessName">
                                    <x-admin.master.menu-item icon="fas fa-eye" :href="route('admin.assessments.show', $assess->id)">Lihat Detail</x-admin.master.menu-item>
                                    @can(\App\Support\HrisPermission::PENILAIAN_MANAGE)
                                        <x-admin.master.menu-item icon="fas fa-pencil-alt" :href="route('admin.assessments.edit', $assess->id)">Ubah Asesmen</x-admin.master.menu-item>
                                        <x-admin.master.menu-item icon="fas fa-trash-can" tone="danger" separated
                                            @click="$dispatch('confirm-delete-assessment', { action: {{ \Illuminate\Support\Js::from(route('admin.assessments.destroy', $assess->id)) }}, name: {{ \Illuminate\Support\Js::from($assessName.' ('.($assess->tanggal_pelaksanaan?->copy()->locale('id')->translatedFormat('d M Y') ?? 'tanpa tanggal').')') }} })">Hapus Asesmen</x-admin.master.menu-item>
                                    @endcan
                                </x-admin.row-menu>
                            </td>
                        </tr>
                    @empty
                        @if ($this->hasActiveFilters())
                            <x-admin.table.empty-state :colspan="$columnCount" icon="fas fa-filter" message="Tidak ada asesmen yang sesuai dengan pencarian atau filter.">
                                <x-admin.button variant="secondary" size="sm" icon="fas fa-rotate-left" wire:click="resetFilters" target="resetFilters">Reset Filter</x-admin.button>
                            </x-admin.table.empty-state>
                        @else
                            <x-admin.table.empty-state :colspan="$columnCount" icon="fas fa-certificate" message="Belum ada data riwayat asesmen." />
                        @endif
                    @endforelse
                </tbody>

                <x-admin.table.skeleton :columns="$columnCount" :target="$loadingTargets" />
            </table>
        </div>

        <x-admin.table.pagination :paginator="$rows" noun="asesmen" :per-page-options="$this->perPageOptions()" />
    </x-admin.table.card>

    @can(\App\Support\HrisPermission::PENILAIAN_MANAGE)
        <x-admin.confirm-delete-modal
            event="confirm-delete-assessment"
            id-prefix="confirm-delete-assessment"
            title="Hapus Riwayat Asesmen"
            noun="asesmen"
            reason
            consequence="Data skor, kategori hasil, dan masa berlaku asesmen ini akan dihapus permanen." />
    @endcan
</div>
