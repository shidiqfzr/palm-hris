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
<div x-data="{ confirmOpen: false, targetId: null, targetLabel: '' }" @assessment-row-deleted.window="confirmOpen = false">
    <x-admin.table.card :notice="$tableNotice">
        <x-admin.table.toolbar
            :table-id="$this->getId()"
            :filters="$this->filters()"
            :filter-values="$this->activeFilterValues()"
            :has-active-filters="$this->hasActiveFilters()"
            :search="$search"
            :search-shortcut="null"
            search-placeholder="Cari jabatan, unit, kompetensi, lembaga..." />
        <x-admin.table.header :paginator="$rows" noun="Asesmen" />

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
                        <tr wire:key="emp-assess-{{ $key }}" class="hover:bg-surface-50/75 transition">
                            <td class="px-4 py-3 whitespace-nowrap">
                                <div class="font-semibold text-surface-900 tabular-nums">{{ $assess->tanggal_pelaksanaan?->copy()->locale('id')->translatedFormat('d M Y') ?? '–' }}</div>
                                @if ($assess->expired_at)
                                    <div class="text-[11px] text-surface-500 tabular-nums">Berlaku s.d. {{ $assess->expired_at->copy()->locale('id')->translatedFormat('d M Y') }}</div>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-surface-700">
                                @if (filled($assess->jabatan) || filled($assess->unit_kerja))
                                    <div>{{ $assess->jabatan ?? '–' }}</div>
                                    <div class="text-[11px] text-surface-500">{{ $assess->unit_kerja ?? '–' }}</div>
                                @else
                                    <div class="text-surface-400">–</div>
                                    <div class="text-[11px] italic text-surface-400">Riwayat karir belum tercatat</div>
                                @endif
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold border {{ $badge['class'] }}">
                                    <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ $badge['dot'] }}" aria-hidden="true"></span>
                                    <span>{{ $badge['label'] }}</span>
                                </span>
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap font-mono tabular-nums font-semibold text-surface-900">
                                {{ is_null($assess->skor) ? '–' : number_format($assess->skor, 2, ',', '.') }}
                            </td>
                            <td class="px-4 py-3 max-w-[210px]">
                                @if ($assess->kategori_hasil)
                                    <span class="inline-block px-2.5 py-0.5 rounded-xl text-[11px] font-semibold leading-snug border {{ \App\Models\EmployeeAssessment::kategoriBadgeClass($assess->kategori_hasil) }}">
                                        {{ $assess->kategori_hasil }}
                                    </span>
                                @else
                                    <span class="text-surface-500">–</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-surface-700">
                                <div>{{ $assess->keterangan_kompetensi ?? '–' }}</div>
                                @if ($assess->lembaga_asesmen)
                                    <div class="text-[11px] text-surface-500">{{ $assess->lembaga_asesmen }}</div>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-center whitespace-nowrap">
                                @include('admin.employees.partials.assessment-actions', ['row' => $assess])
                            </td>
                        </tr>
                    @empty
                        @if ($this->hasActiveFilters())
                            <x-admin.table.empty-state :colspan="$columnCount" icon="fas fa-filter" message="Tidak ada asesmen kompetensi yang sesuai dengan pencarian.">
                                <x-admin.button variant="secondary" size="sm" icon="fas fa-rotate-left" wire:click="resetFilters" target="resetFilters">Reset Filter</x-admin.button>
                            </x-admin.table.empty-state>
                        @else
                            <x-admin.table.empty-state :colspan="$columnCount" message="Belum ada riwayat asesmen kompetensi." />
                        @endif
                    @endforelse
                </tbody>

                <x-admin.table.skeleton :columns="$columnCount" :target="$loadingTargets" />
            </table>
        </div>

        <x-admin.table.pagination :paginator="$rows" noun="asesmen" :per-page-options="$this->perPageOptions()" />
    </x-admin.table.card>

    <x-admin.modal open="confirmOpen" close="confirmOpen = false" tone="danger" title-id="confirm-delete-assess-{{ $this->getId() }}" title="Hapus Riwayat Asesmen" icon="fas fa-triangle-exclamation">
        <p class="text-sm text-surface-600 leading-relaxed">
            Apakah Anda yakin ingin menghapus <strong class="text-surface-900 font-semibold" x-text="targetLabel"></strong>?
        </p>
        <p class="text-xs text-danger-700 font-medium">
            <i class="fas fa-circle-exclamation mr-1" aria-hidden="true"></i> Data skor, kategori hasil, dan masa berlaku asesmen ini akan dihapus permanen.
        </p>
        <x-admin.form.reason-field id="delete-assess-reason-{{ $this->getId() }}" name="deleteReason" wire:model="deleteReason" :native-validation="false" />
        <x-slot:footer>
            <x-admin.button variant="danger" type="button" icon="fas fa-trash-can" target="deleteRow" @click="$wire.deleteRow(targetId)">Ya, Hapus</x-admin.button>
        </x-slot:footer>
    </x-admin.modal>
</div>
