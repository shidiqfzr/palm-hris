{{-- Daftar peserta pada detail pelatihan di atas lapisan tabel data bersama (referensi: tests/Fixtures/DataTable/FixtureTable.php). --}}
@php
    $rows = $this->rows;
    $columns = $this->columns();
    $selectable = $this->bulkActions() !== [];
    $rowKey = $this->rowKey();
    $pageKeys = $this->tablePageKeys();
    $loadingTargets = $this->tableLoadingTargets();
    $columnCount = $this->tableColumnCount();
    $canManage = auth()->user()?->can(\App\Support\HrisPermission::PELATIHAN_MANAGE) ?? false;
@endphp
<div>
    <x-admin.table.card :notice="$tableNotice">
        <x-admin.table.toolbar
            :table-id="$this->getId()"
            :filters="$this->filters()"
            :filter-values="$this->activeFilterValues()"
            :has-active-filters="$this->hasActiveFilters()"
            :search="$search"
            :search-shortcut="null"
            search-placeholder="Cari NIK, nama, jabatan, atau unit..." />
        <x-admin.table.header :paginator="$rows" noun="Peserta" />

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
                    @forelse ($rows as $employee)
                        @php
                            $key = (string) $employee->getAttribute($rowKey);
                            $pivotTraining = $employee->trainings->first();
                            $pivot = $pivotTraining?->pivot;
                            $sertifikat = $pivot?->sertifikat;
                            $snapshotJabatan = $pivot?->jabatan ?: $employee->jabatan;
                            $snapshotUnit = $pivot?->unit_kerja ?: $employee->unit_kerja;
                            $snapshotRm = $pivot?->rm_level ?: $employee->rm_level;
                            $days = $pivot?->jumlah_hari !== null ? (int) $pivot->jumlah_hari : ($pivotTraining?->effective_days ?? 0);
                            $hours = $pivot?->jam_belajar_per_hari !== null ? (int) $pivot->jam_belajar_per_hari : (int) ($pivotTraining?->jam_belajar_per_hari ?? 0);
                            $jpl = max(0, $days) * max(0, $hours);
                            $hasTrackedCost = $pivot?->biaya_pelatihan !== null || $pivot?->biaya_tiket !== null;
                            $participantCost = (int) ($pivot?->biaya_pelatihan ?? 0) + (int) ($pivot?->biaya_tiket ?? 0);
                        @endphp
                        <tr wire:key="row-{{ $key }}" class="hover:bg-surface-50/75 transition">
                            <td class="px-4 py-3">
                                <a href="{{ route('admin.employees.show', $employee->nik) }}" class="font-semibold text-surface-900 hover:text-primary-700 hover:underline transition">
                                    {{ $employee->nama }}
                                </a>
                                <div class="text-[11px] text-surface-500 font-mono tabular-nums">{{ $employee->nik }}</div>
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-medium text-surface-800">{{ $snapshotJabatan }}</div>
                                <div class="text-[11px] text-surface-500 mt-0.5">{{ $snapshotUnit }}</div>
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                <span class="font-medium text-surface-800">{{ $employee->level }}</span>
                                @if (filled($snapshotRm))
                                    <span class="ml-1.5 inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold border {{ \App\Models\Position::rmTheme($snapshotRm) }}">
                                        {{ $snapshotRm }}
                                    </span>
                                @endif
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                <div class="font-semibold font-mono tabular-nums text-surface-900">{{ $jpl }} JPL</div>
                                @if ($hasTrackedCost)
                                    <div class="text-[11px] font-mono tabular-nums text-surface-600 mt-0.5">Rp {{ number_format($participantCost, 0, ',', '.') }}</div>
                                @else
                                    <div class="text-[11px] text-surface-400 mt-0.5">Biaya kolektif</div>
                                @endif
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                @if ($sertifikat)
                                    <a href="{{ route('admin.trainings.participants.certificate', ['training' => $trainingId, 'employee' => $employee->nik]) }}" target="_blank"
                                        class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-primary-50 text-primary-800 border border-primary-200 text-[11px] font-semibold hover:bg-primary-100 transition">
                                        <i class="fas fa-download text-[10px]" aria-hidden="true"></i>
                                        <span>Unduh</span>
                                    </a>
                                    @if (filled($pivot?->nomor_sertifikat))
                                        <div class="text-[11px] text-surface-500 font-mono mt-0.5">{{ $pivot->nomor_sertifikat }}</div>
                                    @endif
                                @else
                                    <span class="text-surface-400">Tidak ada</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right">
                                @if ($canManage)
                                    <x-admin.row-menu :label="$employee->nama">
                                        <x-admin.master.menu-item icon="fas fa-pencil-alt" :href="route('admin.trainings.participants.edit', ['training' => $trainingId, 'employee' => $employee->nik])">Ubah Sertifikat &amp; Biaya</x-admin.master.menu-item>
                                        <x-admin.master.menu-item icon="fas fa-trash-can" tone="danger" separated
                                            @click="$dispatch('confirm-delete', { action: {{ \Illuminate\Support\Js::from(route('admin.trainings.participants.destroy', ['training' => $trainingId, 'employee' => $employee->nik])) }}, name: {{ \Illuminate\Support\Js::from($employee->nama) }} })">Hapus Peserta</x-admin.master.menu-item>
                                    </x-admin.row-menu>
                                @else
                                    <span class="text-[11px] text-surface-500">Hanya baca</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        @if ($this->hasActiveFilters())
                            <x-admin.table.empty-state :colspan="$columnCount" icon="fas fa-filter" message="Tidak ada peserta yang sesuai dengan pencarian atau filter.">
                                <x-admin.button variant="secondary" size="sm" icon="fas fa-rotate-left" wire:click="resetFilters" target="resetFilters">Reset Filter</x-admin.button>
                            </x-admin.table.empty-state>
                        @else
                            <x-admin.table.empty-state :colspan="$columnCount" icon="fas fa-inbox" message="Belum ada data peserta pelatihan yang ditambahkan saat ini." />
                        @endif
                    @endforelse
                </tbody>

                <x-admin.table.skeleton :columns="$columnCount" :target="$loadingTargets" />
            </table>
        </div>

        <x-admin.table.pagination :paginator="$rows" noun="peserta" :per-page-options="$this->perPageOptions()" />
    </x-admin.table.card>

    @if ($canManage)
        <x-admin.confirm-delete-modal title="Hapus Peserta Pelatihan" noun="peserta" reason consequence="Keikutsertaan karyawan pada pelatihan ini akan dihapus dan total man-hours dihitung ulang." />
    @endif
</div>
