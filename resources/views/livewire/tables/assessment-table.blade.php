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
<div x-data="{ confirmOpen: false, targetId: null, targetLabel: '' }">
    <x-admin.table.card :notice="$tableNotice">
        <x-admin.table.toolbar
            :table-id="$this->getId()"
            :filters="$this->filters()"
            :filter-values="$this->activeFilterValues()"
            :has-active-filters="$this->hasActiveFilters()"
            :search="$search"
            :search-shortcut="null"
            search-placeholder="Cari kompetensi, lembaga..." />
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
                                <div class="font-medium text-surface-900">{{ $assess->tanggal_pelaksanaan?->format('d M Y') ?? '-' }}</div>
                                <div class="mt-1 flex items-center gap-1.5">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold border {{ $badge['class'] }}">
                                        {{ $badge['label'] }}
                                    </span>
                                    @if ($assess->expired_at)
                                        <span class="text-[11px] text-surface-500">s.d. {{ $assess->expired_at->format('d M Y') }}</span>
                                    @endif
                                </div>
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap font-mono tabular-nums font-bold">
                                {{ is_null($assess->skor) ? '-' : number_format($assess->skor, 2) }}
                            </td>
                            <td class="px-4 py-3">
                                {{ $assess->kategori_hasil ?? '-' }}
                            </td>
                            <td class="px-4 py-3 text-surface-700">
                                <div>{{ $assess->keterangan_kompetensi ?? '-' }}</div>
                                @if ($assess->lembaga_asesmen)
                                    <div class="text-[11px] text-surface-500">{{ $assess->lembaga_asesmen }}</div>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-center whitespace-nowrap">
                                @include('admin.employees.partials.assessment-actions', ['row' => $assess])
                            </td>
                        </tr>
                    @empty
                        <x-admin.table.empty-state :colspan="$columnCount" message="Belum ada riwayat asesmen kompetensi." />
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
        <p class="text-xs text-danger font-medium">
            <i class="fas fa-circle-exclamation mr-1" aria-hidden="true"></i> Data skor, kategori hasil, dan masa berlaku asesmen ini akan dihapus permanen.
        </p>
        <x-slot:footer>
            <x-admin.button variant="danger" type="button" icon="fas fa-trash-can" target="deleteRow" @click="$wire.deleteRow(targetId); confirmOpen = false">Ya, Hapus</x-admin.button>
        </x-slot:footer>
    </x-admin.modal>
</div>
