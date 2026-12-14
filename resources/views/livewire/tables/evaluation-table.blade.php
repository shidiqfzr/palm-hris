@php
    $rows = $this->rows;
    $columns = $this->columns();
    $bulkActions = $this->bulkActions();
    $selectable = $bulkActions !== [];
    $rowKey = $this->rowKey();
    $pageKeys = $this->tablePageKeys();
    $loadingTargets = $this->tableLoadingTargets('deleteRow');
    $columnCount = $this->tableColumnCount();
@endphp
<div x-data="{ confirmOpen: false, targetId: null, targetLabel: '' }" @evaluation-row-deleted.window="confirmOpen = false">
    <x-admin.table.card :notice="$tableNotice">
        <x-admin.table.toolbar
            :table-id="$this->getId()"
            :filters="$this->filters()"
            :filter-values="$this->activeFilterValues()"
            :has-active-filters="$this->hasActiveFilters()"
            :search="$search"
            :search-shortcut="null"
            search-placeholder="Cari jabatan, unit, kategori 9-box, rating..." />
        <x-admin.table.header :paginator="$rows" noun="Evaluasi" />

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
                    @forelse ($rows as $evaluation)
                        @php
                            $key = (string) $evaluation->getAttribute($rowKey);
                            $eff = $effectiveMap[$evaluation->id] ?? null;
                            $displayCli = $evaluation->skor_cli_9box ?? ($eff['cli_score'] ?? null);
                            $isCarryCli = $evaluation->skor_cli_9box === null && ($eff['cli_is_carry_forward'] ?? false);
                            $displayCategory = $evaluation->kategori_9box ?: ($eff['category'] ?? null);
                            $displayRoman = $eff['roman'] ?? null;
                        @endphp
                        <tr wire:key="emp-eval-{{ $key }}" class="hover:bg-surface-50/75 transition">
                            <td class="px-4 py-3 whitespace-nowrap">
                                <div class="font-bold font-mono tabular-nums text-surface-900">{{ $evaluation->tahun }}</div>
                                <span class="text-[11px] text-surface-500">{{ $evaluation->sistem_kinerja === 'APMS' ? 'APMS' : 'SMK-BK' }}</span>
                            </td>
                            <td class="px-4 py-3 text-surface-700">
                                @if (filled($evaluation->jabatan) || filled($evaluation->unit_kerja))
                                    <div>{{ $evaluation->jabatan ?? '–' }}</div>
                                    <div class="text-[11px] text-surface-500">{{ $evaluation->unit_kerja ?? '–' }}</div>
                                @else
                                    <div class="text-surface-400">–</div>
                                    <div class="text-[11px] italic text-surface-400">Riwayat karir belum tercatat</div>
                                @endif
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                <div class="font-mono tabular-nums font-semibold text-surface-900">
                                    {{ is_null($evaluation->skor_smkbk_9box) ? '–' : number_format($evaluation->skor_smkbk_9box, 2, ',', '.') }}
                                </div>
                                @if ($evaluation->performance_rating)
                                    <div class="text-[11px] text-surface-500">{{ $evaluation->performance_rating }}</div>
                                @endif
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                @if ($displayCli !== null)
                                    <div class="font-mono tabular-nums font-semibold text-surface-900">{{ number_format((float) $displayCli, 2, ',', '.') }}</div>
                                    @if ($isCarryCli && ($eff['cli_source_year'] ?? null) !== null)
                                        <div class="text-[11px] text-surface-500">Ref. CLI {{ $eff['cli_source_year'] }}</div>
                                    @endif
                                @else
                                    <span class="font-mono text-surface-400">–</span>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                @if ($displayCategory)
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-medium border {{ \App\Models\Evaluation::boxBadgeClass($displayCategory) }}">
                                        {{ $displayCategory }}
                                    </span>
                                    @if ($displayRoman && ! $evaluation->kategori_9box)
                                        <div class="text-[11px] text-surface-500 mt-0.5">Kotak {{ $displayRoman }}</div>
                                    @endif
                                @else
                                    <span class="text-surface-500">–</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-surface-700">
                                {{ $evaluation->bidang_tugas ?? '–' }}
                            </td>
                            <td class="px-4 py-3 text-center whitespace-nowrap">
                                @include('admin.employees.partials.evaluation-actions', ['row' => $evaluation])
                            </td>
                        </tr>
                    @empty
                        @if ($this->hasActiveFilters())
                            <x-admin.table.empty-state :colspan="$columnCount" icon="fas fa-filter" message="Tidak ada evaluasi tahunan yang sesuai dengan pencarian.">
                                <x-admin.button variant="secondary" size="sm" icon="fas fa-rotate-left" wire:click="resetFilters" target="resetFilters">Reset Filter</x-admin.button>
                            </x-admin.table.empty-state>
                        @else
                            <x-admin.table.empty-state :colspan="$columnCount" message="Belum ada riwayat evaluasi tahunan." />
                        @endif
                    @endforelse
                </tbody>

                <x-admin.table.skeleton :columns="$columnCount" :target="$loadingTargets" />
            </table>
        </div>

        <x-admin.table.pagination :paginator="$rows" noun="evaluasi" :per-page-options="$this->perPageOptions()" />
    </x-admin.table.card>

    <x-admin.modal open="confirmOpen" close="confirmOpen = false" tone="danger" title-id="confirm-delete-eval-{{ $this->getId() }}" title="Hapus Evaluasi" icon="fas fa-triangle-exclamation">
        <p class="text-sm text-surface-600 leading-relaxed">
            Apakah Anda yakin ingin menghapus <strong class="text-surface-900 font-semibold" x-text="targetLabel"></strong>?
        </p>
        <p class="text-xs text-danger-700 font-medium">
            <i class="fas fa-circle-exclamation mr-1" aria-hidden="true"></i> Skor kinerja, CLI, dan kategori 9-Box tahun tersebut akan dihapus permanen.
        </p>
        <x-admin.form.reason-field id="delete-eval-reason-{{ $this->getId() }}" name="deleteReason" wire:model="deleteReason" :native-validation="false" />
        <x-slot:footer>
            <x-admin.button variant="danger" type="button" icon="fas fa-trash-can" target="deleteRow" @click="$wire.deleteRow(targetId)">Ya, Hapus</x-admin.button>
        </x-slot:footer>
    </x-admin.modal>
</div>
