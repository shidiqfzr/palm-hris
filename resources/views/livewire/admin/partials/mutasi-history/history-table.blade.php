{{-- Riwayat Mutasi di atas lapisan tabel data bersama (referensi: tests/Fixtures/DataTable/FixtureTable.php, ENGINEERING.md §2.3). --}}
@php
    $rows = $this->rows;
    $columns = $this->columns();
    $selectable = $this->bulkActions() !== [];
    $pageKeys = $this->tablePageKeys();
    // Activation, cancellation and the KPI-card status toggle show the loading skeleton; opening the detail or batch popup does not.
    $loadingTargets = $this->tableLoadingTargets('applyNow', 'cancelScheduled', 'applyAllDue', 'toggleStatusFilter');
    $columnCount = $this->tableColumnCount();
@endphp
<div x-data="{ actionModal: null, targetId: null, targetLabel: '' }">
<x-admin.table.card :notice="$tableNotice">
    {{-- Tanpa tombol pintas: tabel ini juga disematkan sebagai tab di halaman Mutasi & Penempatan. --}}
    <x-admin.table.toolbar
        :table-id="$this->getId()"
        :filters="$this->filters()"
        :filter-values="$this->activeFilterValues()"
        :has-active-filters="$this->hasActiveFilters()"
        :search="$search"
        :search-shortcut="null"
        search-placeholder="Cari nama karyawan, NIK, jabatan, atau unit..." />
    <x-admin.table.header title="Riwayat Mutasi" :paginator="$rows" noun="Riwayat" :export="$this->exportName() !== null" />

    <div class="overflow-x-auto">
        <table class="w-full table-fixed text-left border-collapse text-xs" wire:loading.attr="aria-busy" wire:target="{{ $loadingTargets }}">
            <x-admin.table.head
                :columns="$columns"
                :sort-field="$sortField"
                :sort-direction="$sortDirection"
                :selectable="$selectable"
                :page-keys="$pageKeys"
                :selected="$selected"
                :select-all-matching="$selectAllMatching" />

            <tbody class="divide-y divide-surface-100 text-surface-800" wire:loading.delay.remove wire:target="{{ $loadingTargets }}">
                @forelse ($rows as $record)
                    @php
                        $isActive = $record->is_applied && $record->tmt_akhir === null;
                        $isScheduled = ! $record->is_applied;
                    @endphp
                    <tr wire:key="history-row-{{ $record->id }}"
                        class="hover:bg-surface-50/75 transition duration-150 {{ $isScheduled ? 'bg-warning-50/20' : ($isActive ? 'bg-primary-50/15' : '') }}">
                        <!-- 1. Karyawan -->
                        <td class="py-3 px-4 align-middle">
                            <div class="min-w-0">
                                @if ($record->employee)
                                    <a href="{{ route('admin.employees.show', $record->employee_nik) }}"
                                        class="font-semibold text-surface-900 hover:text-primary-700 transition block truncate leading-snug"
                                        title="{{ $record->employee->nama }}">
                                        {{ $record->employee->nama }}
                                    </a>
                                @else
                                    <span class="font-semibold text-surface-900 block truncate leading-snug">{{ $record->employee_nik }}</span>
                                @endif
                                <span class="text-[11px] text-surface-500 font-mono tabular-nums block truncate mt-0.5">{{ $record->employee_nik }}</span>
                            </div>
                        </td>

                        <!-- 2. Jabatan & Unit Kerja -->
                        <td class="py-3 px-4 align-middle min-w-0">
                            <div class="font-medium text-surface-900 leading-relaxed line-clamp-2" title="{{ $record->jabatan }}">
                                {{ $record->jabatan }}
                            </div>
                            <div class="text-[11px] text-surface-500 mt-0.5 truncate" title="{{ $record->unit_kerja }}">
                                {{ $record->unit_kerja }}
                            </div>
                        </td>

                        <!-- 3. Jenis Mutasi & Kepatuhan -->
                        <td class="py-3 px-2 align-middle text-center whitespace-nowrap">
                            <div class="inline-flex flex-col items-center gap-1">
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold border {{ $record->jenis_mutasi_badge_class }}">
                                    {{ $record->jenis_mutasi_label }}
                                </span>
                                @if ($record->isRecordOnly())
                                    <span class="inline-flex items-center gap-1 px-1.5 py-0.2 rounded-full text-[10px] font-bold bg-info-50 text-info-800 border border-info-200"
                                        title="Catatan data kepegawaian, bukan SK mutasi resmi">
                                        <i class="fas fa-database text-[10px]" aria-hidden="true"></i> {{ $record->sumber_label }}
                                    </span>
                                @endif
                                @if ($record->is_dispensasi)
                                    <span class="inline-flex items-center gap-1 px-1.5 py-0.2 rounded-full text-[10px] font-bold bg-warning-50 text-warning-800 border border-warning-200"
                                        title="{{ $record->alasan_dispensasi ?? 'Dispensasi Khusus Direksi' }}">
                                        <i class="fas fa-shield text-[10px] text-warning-700" aria-hidden="true"></i> Dispensasi
                                    </span>
                                @endif
                            </div>
                        </td>

                        <!-- 4. TMT Efektif -->
                        <td class="py-3 px-3 align-middle text-xs">
                            <div class="font-medium text-surface-900 tabular-nums text-xs">
                                {{ $record->tmt_awal ? \Carbon\Carbon::parse($record->tmt_awal)->translatedFormat('d M Y') : '—' }}
                            </div>
                            @if ($isScheduled)
                                <span class="text-[10px] text-warning-700 font-medium block mt-0.5 tabular-nums truncate" title="Jatuh tempo dlm {{ \Carbon\Carbon::parse($record->tmt_awal)->diffForHumans(null, true) }}">
                                    Jatuh tempo dlm {{ \Carbon\Carbon::parse($record->tmt_awal)->diffForHumans(null, true) }}
                                </span>
                            @else
                                <span class="text-[10px] text-surface-500 block mt-0.5 tabular-nums truncate">
                                    Sampai: {{ $record->tmt_akhir ? \Carbon\Carbon::parse($record->tmt_akhir)->translatedFormat('d M Y') : 'Sekarang' }}
                                </span>
                            @endif
                        </td>

                        <!-- 5. Status Siklus Hidup (Minimalist Indicator Dot) -->
                        <td class="py-3 px-2 align-middle text-center whitespace-nowrap">
                            <div class="flex items-center justify-center">
                                @if ($isScheduled)
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-warning-50 text-warning-800 border border-warning-200 text-[11px] font-bold shadow-2xs">
                                        <i class="fas fa-hourglass-half text-[10px] text-warning-700" aria-hidden="true"></i>
                                        <span>Staging (Belum Aktif)</span>
                                    </span>
                                @elseif ($isActive)
                                    <span class="inline-flex items-center gap-1.5 text-xs font-semibold text-primary-800">
                                        <span class="w-2 h-2 rounded-full bg-primary-500 motion-safe:animate-pulse"></span>
                                        <span>Aktif Menjabat</span>
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1 text-xs text-surface-500 font-medium">
                                        <i class="fas fa-check text-[10px] text-surface-400" aria-hidden="true"></i>
                                        <span>Selesai</span>
                                    </span>
                                @endif
                            </div>
                        </td>

                        <!-- 6. Dasar SK & Rantai Kolektif (Clean Inline) -->
                        <td class="py-3 px-3 align-middle text-xs min-w-0">
                            <div class="flex items-center gap-1.5 flex-wrap">
                                @if ($record->nomor_sk)
                                    <span class="font-mono text-[10px] font-semibold text-surface-800 bg-surface-100 px-1.5 py-0.5 rounded border border-surface-200 tabular-nums truncate max-w-[130px] inline-block" title="{{ $record->nomor_sk }}">
                                        {{ $record->nomor_sk }}
                                    </span>
                                @else
                                    <span class="text-surface-500 italic text-[10px]">—</span>
                                @endif

                                @if ($record->batch_id)
                                    <button type="button" wire:click="viewBatch('{{ $record->batch_id }}')"
                                        class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] font-bold bg-primary-100 text-primary-800 border border-primary-200/70 hover:bg-primary-200 transition cursor-pointer shrink-0"
                                        title="Lihat seluruh gerbong mutasi berantai ini">
                                        <i class="fas fa-diagram-project text-[10px]" aria-hidden="true"></i>
                                        <span>Gerbong #{{ $record->chain_order ?? 1 }}</span>
                                    </button>
                                @endif
                            </div>
                        </td>

                        <!-- 7. Aksi Dedikasi (Dedicated Action Column) -->
                        <td class="py-3 px-2 align-middle text-center whitespace-nowrap">
                            @php $actorName = $record->employee?->nama ?? $record->employee_nik; @endphp
                            @if ($isScheduled || $record->file_sk)
                                <x-admin.row-menu :label="'mutasi '.$actorName">
                                    <x-admin.master.menu-item icon="fas fa-eye" wire:click="showDetail({{ $record->id }})">Lihat Detail</x-admin.master.menu-item>
                                    @if ($isScheduled)
                                        <x-admin.master.menu-item icon="fas fa-bolt"
                                            @click="targetId = {{ $record->id }}; targetLabel = {{ \Illuminate\Support\Js::from($actorName) }}; actionModal = 'apply'">Aktivasi Sekarang</x-admin.master.menu-item>
                                        <x-admin.master.menu-item icon="fas fa-ban" tone="danger" separated
                                            @click="targetId = {{ $record->id }}; targetLabel = {{ \Illuminate\Support\Js::from($actorName) }}; actionModal = 'cancel'">Batalkan Jadwal</x-admin.master.menu-item>
                                    @endif
                                    @if ($record->file_sk)
                                        <x-admin.master.menu-item icon="fas fa-file-pdf" :href="route('admin.mutasi.downloadSk', $record->id)" target="_blank">Unduh SK (PDF)</x-admin.master.menu-item>
                                    @endif
                                </x-admin.row-menu>
                            @else
                                <x-admin.button size="sm" variant="secondary" icon="fas fa-eye" wire:click="showDetail({{ $record->id }})" target="showDetail">Detail</x-admin.button>
                            @endif
                        </td>
                    </tr>
                @empty
                    @if ($this->hasActiveFilters())
                        <x-admin.table.empty-state :colspan="$columnCount" icon="fas fa-filter" message="Tidak ada data yang sesuai dengan pencarian atau filter.">
                            <x-admin.button variant="secondary" size="sm" icon="fas fa-rotate-left" wire:click="resetFilters" target="resetFilters">Reset filter</x-admin.button>
                        </x-admin.table.empty-state>
                    @else
                        <x-admin.table.empty-state :colspan="$columnCount" icon="fas fa-history" message="Belum ada mutasi atau alih tugas yang tercatat dalam sistem." />
                    @endif
                @endforelse
            </tbody>

            <x-admin.table.skeleton :columns="$columnCount" :target="$loadingTargets" />
        </table>
    </div>

    <x-admin.table.pagination :paginator="$rows" noun="riwayat" :per-page-options="$this->perPageOptions()" />
</x-admin.table.card>

<x-admin.modal open="actionModal === 'apply'" close="actionModal = null" tone="primary" title-id="confirm-apply-mutasi" title="Aktivasi Mutasi Sekarang" icon="fas fa-bolt">
    <p class="text-sm text-surface-600 leading-relaxed">
        Aktifkan mutasi untuk <strong class="text-surface-900 font-semibold" x-text="targetLabel"></strong> sekarang dan perbarui jabatan karyawan di data induk?
    </p>
    <x-slot:footer>
        <x-admin.button variant="primary" type="button" icon="fas fa-bolt" target="applyNow" @click="$wire.applyNow(targetId); actionModal = null">Aktivasi Sekarang</x-admin.button>
    </x-slot:footer>
</x-admin.modal>

<x-admin.modal open="actionModal === 'cancel'" close="actionModal = null" tone="danger" title-id="confirm-cancel-mutasi" title="Batalkan Jadwal Mutasi" icon="fas fa-triangle-exclamation">
    <p class="text-sm text-surface-600 leading-relaxed">
        Apakah Anda yakin ingin membatalkan jadwal mutasi <strong class="text-surface-900 font-semibold" x-text="targetLabel"></strong>?
    </p>
    <p class="text-xs text-danger font-medium">
        <i class="fas fa-circle-exclamation mr-1" aria-hidden="true"></i> Formasi target yang dicadangkan akan dilepaskan kembali.
    </p>
    <x-slot:footer>
        <x-admin.button variant="danger" type="button" icon="fas fa-ban" target="cancelScheduled" @click="$wire.cancelScheduled(targetId); actionModal = null">Ya, Batalkan</x-admin.button>
    </x-slot:footer>
</x-admin.modal>
</div>
