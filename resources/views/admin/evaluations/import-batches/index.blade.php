@extends('layouts.admin')

@section('content')
    @php
        $tabs = [
            'all' => 'Semua',
            \App\Models\EvaluationImportLog::STATUS_COMPLETED => 'Tersimpan',
            \App\Models\EvaluationImportLog::STATUS_ROLLED_BACK => 'Dibatalkan',
        ];
    @endphp

    <div class="space-y-6"
        x-data="{
            rollbackOpen: false,
            rollbackUrl: '',
            rollbackName: '',
            openRollback(url, name) {
                this.rollbackUrl = url;
                this.rollbackName = name;
                this.rollbackOpen = true;
            }
        }">
        <x-admin.module-header
            title="Riwayat Impor Penilaian"
            subtitle="Daftar impor data penilaian dan asesmen karyawan. Setiap transaksi dan pembatalan tercatat beserta pelaku dan alasannya."
            :breadcrumbs="[
                'Core HR',
                ['label' => 'Penilaian', 'url' => route('admin.evaluations.index')],
                ['label' => 'Impor Data Spreadsheet', 'url' => route('admin.evaluations.import')],
                'Riwayat Impor',
            ]"
        >
            <x-admin.button href="{{ route('admin.evaluations.import') }}" variant="primary" icon="fas fa-file-import">
                Impor Data Penilaian
            </x-admin.button>
        </x-admin.module-header>

        <x-admin.flash />

        @if ($errors->any())
            <div role="alert" class="rounded-xl border border-danger-200 bg-danger-50 p-4 text-sm text-danger-800">
                <ul class="list-disc list-inside space-y-0.5">
                    @foreach ($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <x-admin.approval-policy-notice :active="false">
            <x-slot:disabled>Impor langsung disimpan setelah pratinjau dikonfirmasi.</x-slot:disabled>
            Impor yang sudah tersimpan dapat dibatalkan dalam {{ $undoWindowDays }} hari, selama data penilaian dan asesmen terkait belum berubah.
        </x-admin.approval-policy-notice>

        <x-admin.table.card>
            <nav class="flex flex-wrap items-center gap-1 px-4 pt-3 border-b border-surface-200" aria-label="Filter status impor">
                @foreach ($tabs as $key => $label)
                    @php
                        $active = ($status === '' ? 'all' : $status) === $key;
                        $tabUrl = route('admin.evaluations.import.batches.index', array_filter([
                            'status' => $key === 'all' ? '' : $key,
                            'search' => $search,
                        ], fn ($v) => $v !== ''));
                    @endphp
                    <a href="{{ $tabUrl }}"
                        @if ($active) aria-current="page" @endif
                        class="px-4 py-2.5 text-sm font-semibold border-b-2 -mb-px rounded-t transition focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 {{ $active ? 'border-primary-600 text-primary-800' : 'border-transparent text-surface-600 hover:text-surface-900 hover:border-surface-300' }}">
                        {{ $label }}
                        <span class="ml-1 font-mono tabular-nums text-xs text-surface-500">{{ $tabCounts[$key] ?? 0 }}</span>
                    </a>
                @endforeach
            </nav>

            <div class="p-4 border-b border-surface-200 bg-white">
                <form method="GET" action="{{ route('admin.evaluations.import.batches.index') }}" class="flex flex-wrap items-center gap-2.5">
                    @if ($status !== '')
                        <input type="hidden" name="status" value="{{ $status }}">
                    @endif
                    <div class="flex-1 min-w-[240px]">
                        <x-admin.search-input id="eval_batch_search" name="search" :value="$search" :shortcut="null" label="Cari berkas atau pengaju" placeholder="Cari berkas atau pengaju..." />
                    </div>
                    <x-admin.button type="submit" variant="secondary" icon="fas fa-magnifying-glass">Cari</x-admin.button>
                    @if ($search !== '' || $status !== '')
                        <x-admin.button href="{{ route('admin.evaluations.import.batches.index') }}" variant="ghost" icon="fas fa-rotate-left">Reset</x-admin.button>
                    @endif
                </form>
            </div>

            <x-admin.table.header title="Riwayat Impor" :paginator="$logs" noun="Impor" />

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="bg-surface-50 border-b border-surface-200">
                            <x-admin.table.th>Berkas</x-admin.table.th>
                            <x-admin.table.th>Pengunggah &amp; Waktu</x-admin.table.th>
                            <x-admin.table.th>Ringkasan</x-admin.table.th>
                            <x-admin.table.th>Status</x-admin.table.th>
                            <x-admin.table.th align="right">Aksi</x-admin.table.th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-surface-100 text-surface-800">
                        @forelse ($logs as $log)
                            <tr class="hover:bg-surface-50/75 transition">
                                <td class="px-4 py-3 max-w-[280px]">
                                    <div class="font-semibold text-surface-900 truncate" title="{{ $log->file_name }}">{{ $log->file_name }}</div>
                                    <span class="block text-xs text-surface-500">
                                        {{ $log->format_detected === 'rekap_multi_tahun' ? 'Rekap Multi-Tahun' : 'Template Baku' }}
                                        &bull; <span class="font-mono tabular-nums">{{ substr($log->file_sha256, 0, 12) }}</span>
                                        &bull; Impor #{{ $log->id }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <span class="block text-surface-900">{{ $log->user_name }}</span>
                                    <span class="block text-xs text-surface-500">{{ ($log->committed_at ?? $log->created_at)?->format('d/m/Y H:i') }}</span>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="flex flex-wrap gap-x-3 gap-y-0.5 text-xs text-surface-600">
                                        <span><span class="font-mono tabular-nums font-semibold text-surface-900">{{ $log->evaluations_created + $log->evaluations_updated }}</span> evaluasi</span>
                                        <span><span class="font-mono tabular-nums font-semibold text-surface-900">{{ $log->assessments_created + $log->assessments_updated }}</span> asesmen</span>
                                        <span class="{{ $log->skipped_count > 0 ? 'text-danger-700 font-semibold' : '' }}"><span class="font-mono tabular-nums">{{ $log->skipped_count }}</span> dilewati</span>
                                    </div>
                                </td>
                                <td class="px-4 py-3">
                                    <x-admin.import-status :status="$log->status" :skipped="$log->skipped_count" />
                                    @if ($log->status === \App\Models\EvaluationImportLog::STATUS_COMPLETED && $log->isWithinUndoWindow())
                                        <span class="block mt-1 text-xs text-surface-500">Undo s.d. {{ $log->undoDeadline()?->format('d/m/Y') }}</span>
                                    @elseif ($log->status === \App\Models\EvaluationImportLog::STATUS_ROLLED_BACK && $log->rolled_back_by_name)
                                        <span class="block mt-1 text-xs text-surface-500">Oleh {{ $log->rolled_back_by_name }}</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right whitespace-nowrap">
                                    @if ($log->canRollback())
                                        <x-admin.row-menu :label="'impor '.$log->file_name">
                                            <x-admin.master.menu-item
                                                icon="fas fa-rotate-left"
                                                tone="danger"
                                                @click="openRollback({{ \Illuminate\Support\Js::from(route('admin.evaluations.import.batches.rollback', $log)) }}, {{ \Illuminate\Support\Js::from($log->file_name) }})">
                                                Batalkan Impor
                                            </x-admin.master.menu-item>
                                        </x-admin.row-menu>
                                    @else
                                        <span class="text-surface-400">-</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            @if ($search !== '' || $status !== '')
                                <x-admin.table.empty-state colspan="5" icon="fas fa-filter" message="Tidak ada impor yang cocok dengan filter ini. Ubah filter atau kata kunci pencarian.">
                                    <x-admin.button href="{{ route('admin.evaluations.import.batches.index') }}" variant="secondary" size="sm" icon="fas fa-rotate-left">Reset Filter</x-admin.button>
                                </x-admin.table.empty-state>
                            @else
                                <x-admin.table.empty-state colspan="5" icon="fas fa-clipboard-list" message="Belum ada riwayat impor. Mulai dari Impor Data Penilaian." />
                            @endif
                        @endforelse
                    </tbody>
                </table>
            </div>

            <x-admin.table.pagination :paginator="$logs" noun="impor" />
        </x-admin.table.card>

        <x-admin.modal
            open="rollbackOpen"
            tone="danger"
            icon="fas fa-rotate-left"
            title="Batalkan Batch Impor Penilaian"
            form
            x-bind:action="rollbackUrl"
        >
            <x-slot:subheading>
                <p class="text-xs text-surface-600 leading-relaxed">
                    Anda akan membatalkan hasil impor berkas <strong class="text-surface-900" x-text="rollbackName"></strong>.
                    Seluruh data baru dari batch ini akan dihapus dan data yang diperbarui akan dikembalikan ke nilai sebelumnya.
                </p>
            </x-slot:subheading>

            <div class="space-y-3">
                <x-admin.form.textarea
                    name="reason"
                    label="Alasan Pembatalan"
                    required
                    minlength="10"
                    maxlength="500"
                    placeholder="Tuliskan alasan pembatalan minimal 10 karakter untuk jejak audit..."
                />
            </div>

            <x-slot:footer>
                <x-admin.button type="submit" variant="danger" once>Konfirmasi Batalkan Impor</x-admin.button>
            </x-slot:footer>
        </x-admin.modal>
    </div>
@endsection
