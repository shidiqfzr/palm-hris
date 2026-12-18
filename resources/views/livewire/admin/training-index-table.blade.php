{{-- Manajemen Pelatihan di atas lapisan tabel data bersama (referensi: tests/Fixtures/DataTable/FixtureTable.php). --}}
@php
    $rows = $this->rows;
    $columns = $this->columns();
    $selectable = $this->bulkActions() !== [];
    $rowKey = $this->rowKey();
    $pageKeys = $this->tablePageKeys();
    $loadingTargets = $this->tableLoadingTargets('clearKpiFilters');
    $columnCount = $this->tableColumnCount();
    $summary = $this->summary();
    $totalManHours = $summary['man_hours'];
    $totalKaryawan = $summary['karyawan'];
    $totalInvestasi = $summary['biaya'] + $summary['tiket'];
    $canManage = auth()->user()?->can(\App\Support\HrisPermission::PELATIHAN_MANAGE) ?? false;
@endphp
<div class="space-y-6">
    @php
        $counts = $this->statusCounts();
        $share = fn (int $count) => $counts['total'] > 0 ? round(($count / $counts['total']) * 100).'%' : null;
        $noKpiFilter = $status === '';
        $statusCards = [
            ['key' => \App\Livewire\Admin\TrainingIndexTable::STATUS_AKAN_DATANG, 'title' => 'Akan Datang', 'subtitle' => 'Belum dimulai', 'icon' => 'fas fa-calendar-plus', 'theme' => 'info', 'count' => $counts['akan_datang']],
            ['key' => \App\Livewire\Admin\TrainingIndexTable::STATUS_BERLANGSUNG, 'title' => 'Sedang Berlangsung', 'subtitle' => 'Pelatihan aktif hari ini', 'icon' => 'fas fa-person-chalkboard', 'theme' => 'earth', 'count' => $counts['berlangsung']],
            ['key' => \App\Livewire\Admin\TrainingIndexTable::STATUS_SELESAI, 'title' => 'Selesai', 'subtitle' => 'Sudah terlaksana', 'icon' => 'fas fa-circle-check', 'theme' => 'teal', 'count' => $counts['selesai']],
        ];
    @endphp

    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
        <x-admin.kpi-card
            title="Total Pelatihan"
            :value="$counts['total']"
            subtitle="Seluruh pelatihan terdaftar"
            icon="fas fa-graduation-cap"
            theme="primary"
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
            search-placeholder="Cari judul, penyelenggara, nomor surat, atau lokasi..." />
        <x-admin.table.header title="Daftar Pelatihan" :paginator="$rows" noun="Pelatihan" :export="$this->exportName() !== null" />

        {{-- Ringkasan investasi sesuai pencarian dan filter aktif (DESIGN.md §8.7). --}}
        <dl role="group" aria-label="Ringkasan investasi pelatihan sesuai pencarian dan filter"
            class="grid grid-cols-2 lg:grid-cols-4 gap-x-6 gap-y-3 px-5 py-3 bg-surface-50 border-b border-surface-200">
            <div>
                <dt class="text-[11px] font-medium text-surface-500">Total Man Hours</dt>
                <dd class="font-mono tabular-nums text-sm font-bold text-surface-900">{{ number_format($totalManHours, 0, ',', '.') }} <span class="font-sans text-[11px] font-normal text-surface-500">jam</span></dd>
            </div>
            <div>
                <dt class="text-[11px] font-medium text-surface-500">Total Tiket Peserta</dt>
                <dd class="font-mono tabular-nums text-sm font-bold text-surface-900">Rp {{ number_format($summary['tiket'], 0, ',', '.') }}</dd>
            </div>
            <div>
                <dt class="text-[11px] font-medium text-surface-500">Total Biaya Pelatihan</dt>
                <dd class="font-mono tabular-nums text-sm font-bold text-surface-900">Rp {{ number_format($summary['biaya'], 0, ',', '.') }} <span class="font-sans text-[11px] font-normal text-surface-500">(Total: Rp {{ number_format($totalInvestasi, 0, ',', '.') }})</span></dd>
            </div>
            <div>
                <dt class="text-[11px] font-medium text-surface-500">Rata-rata JPL / Karyawan</dt>
                <dd class="font-mono tabular-nums text-sm font-bold text-surface-900">
                    {{ $totalKaryawan > 0 ? number_format($totalManHours / $totalKaryawan, 2, ',', '.') : '-' }}
                    <span class="font-sans text-[11px] font-normal text-surface-500">{{ $totalKaryawan > 0 ? 'jam per '.number_format($totalKaryawan, 0, ',', '.').' karyawan aktif' : 'Belum ada data karyawan' }}</span>
                </dd>
            </div>
        </dl>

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
                        @php $key = (string) $training->getAttribute($rowKey); @endphp
                        <tr wire:key="row-{{ $key }}" class="hover:bg-surface-50/75 transition">
                            <td class="px-4 py-3 max-w-[300px]">
                                <a href="{{ route('admin.trainings.show', $training->id) }}" class="font-semibold text-surface-900 hover:text-primary-700 transition block truncate" title="{{ $training->judul }}">
                                    {{ $training->judul }}
                                </a>
                                <div class="text-[11px] text-surface-500 mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-0.5">
                                    <span class="truncate max-w-[180px]" title="{{ $training->penyelenggara }}">{{ $training->penyelenggara }}</span>
                                    @if (filled($training->klasifikasi_sertifikasi))
                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded bg-earth-50 text-earth-700 border border-earth-200 text-[10px] font-semibold">
                                            {{ $training->klasifikasi_sertifikasi }}
                                        </span>
                                    @endif
                                    @if (filled($training->pembebanan))
                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded bg-surface-100 text-surface-600 border border-surface-200 text-[10px] font-semibold">
                                            {{ $training->pembebanan }}
                                        </span>
                                    @endif
                                </div>
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-medium text-surface-800">{{ $training->jenis }}</div>
                                <div class="text-[11px] text-surface-500 mt-0.5">
                                    {{ $training->metode }}
                                    @if (filled($training->kategori_pembelajaran))
                                        &bull; {{ $training->kategori_pembelajaran }}
                                    @endif
                                </div>
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap font-medium text-surface-700" title="{{ \App\Models\Position::BIDANG_LIST[$training->bidang_pelatihan] ?? $training->bidang_pelatihan }}">
                                {{ $training->bidang_pelatihan }}
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap text-surface-700">
                                <div>{{ \Carbon\Carbon::parse($training->tanggal_mulai)->locale('id')->translatedFormat('d M Y') }}</div>
                                @if ($training->effective_days)
                                    <div class="text-[11px] text-surface-500 font-mono tabular-nums mt-0.5">{{ $training->effective_days }} hr &bull; {{ $training->individual_jpl ?? 0 }} JPL</div>
                                @endif
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap font-mono tabular-nums font-semibold text-surface-900">{{ number_format((int) $training->jumlah_man_hours, 0, ',', '.') }}</td>
                            <td class="px-4 py-3 whitespace-nowrap font-mono tabular-nums">{{ number_format((int) ($training->employees_count ?? 0), 0, ',', '.') }}</td>
                            <td class="px-4 py-3 text-center">
                                <x-admin.row-menu :label="$training->judul">
                                    <x-admin.master.menu-item icon="fas fa-eye" :href="route('admin.trainings.show', $training->id)">Lihat Detail</x-admin.master.menu-item>
                                    @if ($canManage)
                                        <x-admin.master.menu-item icon="fas fa-pencil-alt" :href="route('admin.trainings.edit', $training->id)">Ubah Pelatihan</x-admin.master.menu-item>
                                        <x-admin.master.menu-item icon="fas fa-trash-can" tone="danger" separated
                                            @click="$dispatch('confirm-delete', { action: {{ \Illuminate\Support\Js::from(route('admin.trainings.destroy', $training->id)) }}, name: {{ \Illuminate\Support\Js::from($training->judul) }} })">Hapus Pelatihan</x-admin.master.menu-item>
                                    @endif
                                </x-admin.row-menu>
                            </td>
                        </tr>
                    @empty
                        @if ($this->hasActiveFilters())
                            <x-admin.table.empty-state :colspan="$columnCount" icon="fas fa-filter" message="Tidak ada pelatihan yang sesuai dengan pencarian atau filter.">
                                <x-admin.button variant="secondary" size="sm" icon="fas fa-rotate-left" wire:click="resetFilters" target="resetFilters">Reset Filter</x-admin.button>
                            </x-admin.table.empty-state>
                        @else
                            <x-admin.table.empty-state :colspan="$columnCount" icon="fas fa-inbox" message="Belum ada data pelatihan." />
                        @endif
                    @endforelse
                </tbody>

                <x-admin.table.skeleton :columns="$columnCount" :target="$loadingTargets" />
            </table>
        </div>

        <x-admin.table.pagination :paginator="$rows" noun="pelatihan" :per-page-options="$this->perPageOptions()" />
    </x-admin.table.card>

    @if ($canManage)
        <x-admin.confirm-delete-modal title="Hapus Pelatihan" noun="pelatihan" reason consequence="Data peserta pada pelatihan ini ikut terhapus permanen. Tindakan ini tidak dapat dibatalkan." />
    @endif
</div>
