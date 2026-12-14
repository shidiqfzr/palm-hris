{{-- Tabel pratinjau impor penilaian (tahap 2): koleksi di memori pada komponen bersama x-admin.table.* --}}
<div>
    @php
        $loadingTargets = 'search,perPage,resetFilters,gotoPage,nextPage,previousPage,setPage,setTab,load';
        $columnCount = 5;
    @endphp

    <x-admin.table.card>
        <x-admin.table.toolbar
            :table-id="$this->getId()"
            :filters="[]"
            :filter-values="[]"
            :has-active-filters="trim($search) !== ''"
            :search="$search"
            :search-shortcut="null"
            search-placeholder="Cari NIK, nama, tahun, kategori 9-box, atau hasil asesmen..." />
        <x-admin.table.header :title="$title" :paginator="$rows" noun="Baris" />

        @if ($isErrors && $failedCount > 0)
            <div class="px-5 py-3 border-b border-danger-200 bg-danger-50 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs" role="status">
                <div class="flex items-baseline gap-3 text-surface-800">
                    <i class="fas fa-triangle-exclamation text-danger-700 shrink-0" aria-hidden="true"></i>
                    <div>
                        <p class="font-semibold text-surface-900">{{ number_format($failedCount, 0, ',', '.') }} baris terkendala validasi dan tidak diimpor.</p>
                        <p class="text-surface-700">Unduh berkas koreksi untuk memeriksa dan memperbaiki data di Excel, lalu unggah kembali.</p>
                    </div>
                </div>
                <form action="{{ route('admin.evaluations.import.downloadFailed') }}" method="POST" target="_blank" class="shrink-0 w-full sm:w-auto">
                    @csrf
                    <input type="hidden" name="token" value="{{ $token }}">
                    <x-admin.button type="submit" variant="secondary" size="sm" icon="fas fa-file-arrow-down" class="w-full sm:w-auto">Unduh Berkas Koreksi</x-admin.button>
                </form>
            </div>
        @endif

        <div class="relative overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs" wire:loading.attr="aria-busy" wire:target="{{ $loadingTargets }}">
                <thead>
                    <tr class="bg-surface-50 border-b border-surface-200">
                        @if ($isErrors)
                            <x-admin.table.th class="px-4 py-3.5 w-24">Baris</x-admin.table.th>
                            <x-admin.table.th class="px-4 py-3.5 w-[24%]">Karyawan Terkait</x-admin.table.th>
                            <x-admin.table.th align="center" class="px-4 py-3.5 w-[14%]">Status</x-admin.table.th>
                            <x-admin.table.th class="px-4 py-3.5" colspan="2">Penyebab Kendala</x-admin.table.th>
                        @else
                            <x-admin.table.th class="px-4 py-3.5 w-[24%]">Karyawan</x-admin.table.th>
                            <x-admin.table.th class="px-4 py-3.5 w-[22%]">Jenis &amp; Periode</x-admin.table.th>
                            <x-admin.table.th class="px-4 py-3.5 w-[28%]">Ringkasan Nilai &amp; Kategori</x-admin.table.th>
                            <x-admin.table.th align="center" class="px-4 py-3.5 w-[12%]">Status Aksi</x-admin.table.th>
                            <x-admin.table.th align="right" class="px-4 py-3.5 w-[14%]">Rincian Perubahan</x-admin.table.th>
                        @endif
                    </tr>
                </thead>
                <tbody class="divide-y divide-surface-100 text-surface-800" wire:loading.delay.remove wire:target="{{ $loadingTargets }}">
                    @forelse ($rows as $row)
                        @if ($isErrors)
                            <tr wire:key="eval-err-{{ $rows->currentPage() }}-{{ $loop->index }}" class="align-top hover:bg-surface-50/75 transition">
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-md bg-surface-100 text-surface-700 border border-surface-200 font-mono font-semibold tabular-nums">{{ $row['row'] ?? '-' }}</span>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="font-semibold text-surface-900">{{ ($row['nama'] ?? '') !== '' ? $row['nama'] : '-' }}</div>
                                    <div class="text-surface-500 font-mono tabular-nums mt-0.5">NIK: {{ $this->maskedNik($row['nik'] ?? '') }}</div>
                                </td>
                                <td class="px-4 py-3 text-center whitespace-nowrap">
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-danger-100 text-danger-800 border border-danger-200 font-semibold text-[10px] uppercase tracking-wider">
                                        <i class="fas fa-circle-exclamation text-[10px]" aria-hidden="true"></i> Perlu Koreksi
                                    </span>
                                </td>
                                <td class="px-4 py-3" colspan="2">
                                    <div class="space-y-1">
                                        @foreach ((array) ($row['errors'] ?? []) as $message)
                                            <div class="flex items-baseline gap-1.5 text-danger-800 font-medium leading-relaxed">
                                                <i class="fas fa-circle-exclamation text-[11px] shrink-0 text-danger" aria-hidden="true"></i>
                                                <span>{{ $message }}</span>
                                            </div>
                                        @endforeach
                                    </div>
                                </td>
                            </tr>
                        @else
                            <tr wire:key="eval-row-{{ $rows->currentPage() }}-{{ $loop->index }}" class="align-top hover:bg-surface-50/75 transition">
                                <td class="px-4 py-3">
                                    <div class="font-semibold text-surface-900">{{ $row['nama'] ?? '-' }}</div>
                                    <div class="text-surface-500 font-mono tabular-nums mt-0.5">NIK: {{ $this->maskedNik($row['nik'] ?? '') }}</div>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="font-semibold text-surface-900">{{ $row['period_label'] ?? '-' }}</div>
                                    <div class="text-[11px] text-surface-500 mt-0.5">{{ $row['sub_label'] ?? '-' }}</div>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="font-mono font-medium text-surface-800">{{ $row['score_summary'] ?? '-' }}</div>
                                    <div class="text-[11px] text-surface-600 mt-0.5">
                                        <span class="font-semibold">{{ $row['category_label'] ?? '-' }}</span>
                                        @if (! empty($row['rating_label']) && $row['rating_label'] !== ($row['category_label'] ?? null))
                                            <span> · {{ $row['rating_label'] }}</span>
                                        @endif
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-center whitespace-nowrap">
                                    @if (($row['action'] ?? '') === 'CREATE')
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-primary-100 text-primary-800 border border-primary-200">BARU</span>
                                    @elseif (($row['action'] ?? '') === 'UPDATE')
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-warning-100 text-warning-800 border border-warning-200">PERUBAHAN</span>
                                    @else
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-info-100 text-info-800 border border-info-200">TETAP</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right whitespace-nowrap">
                                    @if (($row['action'] ?? '') === 'UPDATE' && ! empty($row['diff']))
                                        @php
                                            $diffPayload = [
                                                'nama' => $row['nama'] ?? '-',
                                                'nik' => $this->maskedNik($row['nik'] ?? ''),
                                                'diff' => $row['diff'],
                                            ];
                                        @endphp
                                        <x-admin.button type="button" variant="secondary" size="sm" icon="fas fa-code-compare"
                                            @click="$dispatch('open-import-diff', {{ \Illuminate\Support\Js::from($diffPayload) }})">
                                            Lihat Perubahan ({{ count($row['diff']) }})
                                        </x-admin.button>
                                    @elseif (($row['action'] ?? '') === 'CREATE')
                                        <span class="text-[11px] text-primary-700 font-medium">Rekaman baru</span>
                                    @else
                                        <span class="text-[11px] text-surface-400">Tidak ada perubahan</span>
                                    @endif
                                </td>
                            </tr>
                        @endif
                    @empty
                        @if (! $loaded)
                            <x-admin.table.empty-state :colspan="$columnCount" icon="fas fa-file-excel" message="Unggah berkas spreadsheet pada Tahap 1 untuk menampilkan pratinjau." />
                        @elseif (trim($search) !== '')
                            <x-admin.table.empty-state :colspan="$columnCount" icon="fas fa-filter" message="Tidak ada baris yang sesuai dengan kata kunci pencarian.">
                                <x-admin.button variant="secondary" size="sm" icon="fas fa-rotate-left" wire:click="resetFilters" target="resetFilters">Reset Pencarian</x-admin.button>
                            </x-admin.table.empty-state>
                        @else
                            <x-admin.table.empty-state :colspan="$columnCount" icon="fas fa-clipboard-check" message="Tidak ada baris pada kategori ini." />
                        @endif
                    @endforelse
                </tbody>

                <x-admin.table.skeleton :columns="$columnCount" :target="$loadingTargets" />
            </table>
        </div>

        <x-admin.table.pagination :paginator="$rows" noun="baris" :per-page-options="$perPageOptions" />
    </x-admin.table.card>
</div>
