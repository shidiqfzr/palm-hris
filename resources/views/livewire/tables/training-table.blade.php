{{-- Employee profile: training history on the shared data table layer (reference: tests/Fixtures/DataTable/FixtureTable.php). --}}
@php
    $rows = $this->rows;
    $columns = $this->columns();
    $bulkActions = $this->bulkActions();
    $selectable = $bulkActions !== [];
    $rowKey = $this->rowKey();
    $pageKeys = $this->tablePageKeys();
    $loadingTargets = $this->tableLoadingTargets('detachTraining');
    $columnCount = $this->tableColumnCount();
@endphp
<div x-data="{ confirmOpen: false, targetId: null, targetLabel: '' }" @training-row-detached.window="confirmOpen = false">
    <x-admin.table.card :notice="$tableNotice">
        <x-admin.table.toolbar
            :table-id="$this->getId()"
            :filters="$this->filters()"
            :filter-values="$this->activeFilterValues()"
            :has-active-filters="$this->hasActiveFilters()"
            :search="$search"
            :search-shortcut="null"
            search-placeholder="Cari judul, penyelenggara..." />
        <x-admin.table.header :paginator="$rows" noun="Pelatihan" />

        @if ($selectable)
            <x-admin.table.bulk-bar
                :actions="$bulkActions"
                :selected="$selected"
                :select-all-matching="$selectAllMatching"
                :selected-count="$this->selectedCount()"
                :matching-count="$rows->total()"
                :page-keys="$pageKeys" />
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
                    @forelse ($rows as $training)
                        @php
                            $key = (string) $training->getAttribute($rowKey);
                            $isSelected = in_array($key, $selected, true);
                            $empPivot = $training->employees->first();
                            $sertifikat = $empPivot?->pivot?->sertifikat;
                            $days = $empPivot?->pivot?->jumlah_hari !== null ? (int) $empPivot->pivot->jumlah_hari : $training->effective_days;
                            $hours = $empPivot?->pivot?->jam_belajar_per_hari !== null ? (int) $empPivot->pivot->jam_belajar_per_hari : $training->jam_belajar_per_hari;
                            $participantJpl = ($days !== null && $hours !== null) ? max(0, (int) $days) * max(0, (int) $hours) : null;
                        @endphp
                        <tr wire:key="row-{{ $key }}" @class(['transition', 'bg-surface-50 border-l-4 border-l-primary-600' => $isSelected, 'hover:bg-surface-50/75' => ! $isSelected])>
                            @if ($selectable)
                                <x-admin.table.select-cell :key="$key" :label="$training->judul" />
                            @endif
                            <td class="px-4 py-3 text-surface-900 font-semibold">
                                <a href="{{ route('admin.trainings.show', $training->id) }}" wire:navigate class="hover:text-primary-700 hover:underline transition">
                                    {{ $training->judul }}
                                </a>
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap text-surface-700 tabular-nums">
                                @if ($training->tanggal_mulai)
                                    {{ $training->tanggal_mulai->copy()->locale('id')->translatedFormat('d M Y') }}
                                    @if ($training->tanggal_akhir && ! $training->tanggal_akhir->isSameDay($training->tanggal_mulai))
                                        &ndash; {{ $training->tanggal_akhir->copy()->locale('id')->translatedFormat('d M Y') }}
                                    @endif
                                @else
                                    <span class="text-surface-400">–</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-surface-700">
                                {{ $training->penyelenggara ?? '–' }}
                            </td>
                            <td class="px-4 py-3 text-surface-600">
                                @if ($training->jenis)
                                    <span class="inline-flex items-center whitespace-nowrap px-2.5 py-0.5 rounded-full text-[11px] font-medium bg-surface-100 text-surface-700 border border-surface-200/80">
                                        {{ $training->jenis }}
                                    </span>
                                @else
                                    <span class="text-surface-400">–</span>
                                @endif
                                @if ($training->metode)
                                    <div class="text-[11px] text-surface-500 mt-1 whitespace-nowrap">{{ $training->metode }}</div>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap font-mono tabular-nums text-surface-800">
                                @if ($participantJpl !== null)
                                    {{ number_format($participantJpl, 0, ',', '.') }}
                                    <span class="font-sans text-[11px] font-normal text-surface-500">jam</span>
                                @else
                                    <span class="text-surface-400">–</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-center whitespace-nowrap">
                                @if ($sertifikat)
                                    <a href="{{ route('admin.trainings.participants.certificate', ['training' => $training->id, 'employee' => $this->employeeId]) }}" target="_blank"
                                       class="inline-flex items-center gap-1 px-2.5 py-0.5 bg-primary-50 text-primary-800 border border-primary-200 text-[11px] font-semibold rounded-full hover:bg-primary-100 transition">
                                        <i class="fas fa-download text-[10px]" aria-hidden="true"></i>
                                        <span>Unduh</span>
                                    </a>
                                @else
                                    <span class="inline-flex items-center whitespace-nowrap px-2.5 py-0.5 bg-surface-100 text-surface-600 border border-surface-200 text-[11px] font-medium rounded-full">
                                        Belum Ada
                                    </span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                @include('admin.employees.partials.training-actions', ['row' => $training])
                            </td>
                        </tr>
                    @empty
                        @if ($this->hasActiveFilters())
                            <x-admin.table.empty-state :colspan="$columnCount" icon="fas fa-filter" message="Tidak ada data yang sesuai dengan pencarian atau filter.">
                                <x-admin.button variant="secondary" size="sm" icon="fas fa-rotate-left" wire:click="resetFilters" target="resetFilters">Reset filter</x-admin.button>
                            </x-admin.table.empty-state>
                        @else
                            <x-admin.table.empty-state :colspan="$columnCount" message="Belum ada riwayat pelatihan." icon="fas fa-chalkboard-teacher" />
                        @endif
                    @endforelse
                </tbody>

                <x-admin.table.skeleton :columns="$columnCount" :target="$loadingTargets" />
            </table>
        </div>

        <x-admin.table.pagination :paginator="$rows" noun="pelatihan" :per-page-options="$this->perPageOptions()" />
    </x-admin.table.card>

    <x-admin.modal open="confirmOpen" close="confirmOpen = false" tone="danger" title-id="confirm-delete-training-{{ $this->getId() }}" title="Hapus Riwayat Pelatihan" icon="fas fa-triangle-exclamation">
        <p class="text-sm text-surface-600 leading-relaxed">
            Apakah Anda yakin ingin menghapus pelatihan <strong class="text-surface-900 font-semibold" x-text="targetLabel"></strong> dari karyawan ini?
        </p>
        <p class="text-xs text-danger-700 font-medium">
            <i class="fas fa-circle-exclamation mr-1" aria-hidden="true"></i> Kepesertaan karyawan pada pelatihan ini akan dilepas.
        </p>
        <x-admin.form.reason-field id="delete-training-reason-{{ $this->getId() }}" name="deleteReason" label="Alasan pelepasan peserta" wire:model="deleteReason" :native-validation="false" />
        <x-slot:footer>
            <x-admin.button variant="danger" type="button" icon="fas fa-trash-can" target="detachTraining" @click="$wire.detachTraining(targetId)">Ya, Hapus</x-admin.button>
        </x-slot:footer>
    </x-admin.modal>
</div>
