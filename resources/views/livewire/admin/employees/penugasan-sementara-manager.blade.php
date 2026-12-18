<div x-data="{ revokeOpen: false, targetId: null, targetLabel: '' }" @penugasan-revoked.window="revokeOpen = false">
    <!-- Daftar Penugasan Aktif -->
    @if(count($penugasanAktif) > 0)
        <div class="space-y-3">
            <div class="flex items-center justify-between gap-3">
                <h4 class="text-sm font-semibold text-surface-800 flex items-center gap-2">
                    <i class="fas fa-layer-group text-info" aria-hidden="true"></i>
                    <span>Penugasan Sementara Aktif</span>
                </h4>
                <x-admin.button variant="soft" size="sm" icon="fas fa-plus" wire:click="openModal" target="openModal" class="shrink-0">Tambah Penugasan</x-admin.button>
            </div>

            @foreach($penugasanAktif as $penugasan)
                <div class="bg-white border border-info-200 rounded-xl p-4 shadow-xs relative overflow-hidden">
                    <div class="absolute top-0 left-0 w-1 h-full bg-info"></div>
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pl-2">
                        <div class="space-y-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold bg-info-50 text-info-800 border border-info-200"
                                    title="{{ $penugasan->status_penugasan }}">
                                    {{ \App\Models\Employee::assignmentStatusBadge($penugasan->status_penugasan) }}
                                </span>
                                <span class="text-xs text-surface-500 tabular-nums">Sejak {{ \Carbon\Carbon::parse($penugasan->tmt_awal)->locale('id')->translatedFormat('d M Y') }}</span>
                            </div>
                            <h5 class="text-sm font-bold text-surface-900">{{ $penugasan->jabatan }}</h5>
                            <p class="text-xs text-surface-600">{{ $penugasan->unit_kerja }}</p>
                            @if($penugasan->nomor_sk)
                                <p class="text-[11px] text-surface-500 font-mono tabular-nums"><i class="fas fa-file-alt mr-1" aria-hidden="true"></i>SK: {{ $penugasan->nomor_sk }}</p>
                            @endif
                        </div>

                        <div class="shrink-0">
                            <x-admin.button variant="soft-danger" size="sm" icon="fas fa-times-circle"
                                @click="targetId = {{ $penugasan->id }}; targetLabel = {{ \Illuminate\Support\Js::from($penugasan->status_penugasan.' '.$penugasan->jabatan) }}; revokeOpen = true">Cabut Penugasan</x-admin.button>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    @else
        <div class="bg-surface-50 border border-surface-200 rounded-xl px-4 py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="flex items-center gap-3 min-w-0">
                <div class="w-8 h-8 rounded-lg bg-surface-100 border border-surface-200 text-surface-500 flex items-center justify-center text-xs shrink-0">
                    <i class="fas fa-layer-group" aria-hidden="true"></i>
                </div>
                <div class="min-w-0">
                    <h4 class="text-xs font-semibold text-surface-800">Penugasan Sementara (Plt/Pjs)</h4>
                    <p class="text-xs text-surface-500">Belum ada tugas rangkap aktif saat ini.</p>
                </div>
            </div>
            <x-admin.button variant="soft" size="sm" icon="fas fa-plus" wire:click="openModal" target="openModal" class="shrink-0">Tambah Penugasan</x-admin.button>
        </div>
    @endif

    {{-- Modal tambah penugasan sementara (cangkang x-admin.modal, DESIGN.md §7.6) --}}
    <div x-data="{ open: @entangle('showModal') }">
        <x-admin.modal size="lg" icon="fas fa-briefcase" title="Tambah Penugasan Sementara" form wire:submit="simpanPenugasan">
            <!-- Status Penugasan -->
            <div>
                <label for="penugasan-status-{{ $this->getId() }}" class="block text-xs font-semibold text-surface-700 mb-1.5">Jenis Penugasan <span class="text-danger">*</span></label>
                <x-admin.listbox
                    :id="'penugasan-status-'.$this->getId()"
                    label="Jenis Penugasan"
                    model="statusPenugasan"
                    :live="false"
                    :value="$statusPenugasan"
                    :options="[
                        'Plt' => 'Pelaksana Tugas (Plt)',
                        'Pejabat Sementara (Pjs)' => 'Pejabat Sementara (Pjs)',
                        'Diperbantukan' => 'Diperbantukan / BKO',
                    ]"
                    required
                    :invalid="$errors->has('statusPenugasan')"
                />
                @error('statusPenugasan') <span class="text-danger-700 text-xs mt-1 block">{{ $message }}</span> @enderror
            </div>

            <!-- Unit Kerja -->
            <div>
                <label for="penugasan-unit-{{ $this->getId() }}" class="block text-xs font-semibold text-surface-700 mb-1.5">Unit Kerja Tujuan <span class="text-danger">*</span></label>
                <x-admin.listbox
                    :id="'penugasan-unit-'.$this->getId()"
                    label="Unit Kerja Tujuan"
                    model="unitKerja"
                    :live="true"
                    :value="$unitKerja"
                    placeholder="-- Pilih Unit Kerja --"
                    :options="collect($units)->mapWithKeys(fn ($u) => [$u->nama => $u->nama])->all()"
                    required
                    :invalid="$errors->has('unitKerja')"
                />
                @error('unitKerja') <span class="text-danger-700 text-xs mt-1 block">{{ $message }}</span> @enderror
            </div>

            <!-- Jabatan -->
            <div>
                <label for="penugasan-jabatan-{{ $this->getId() }}" class="block text-xs font-semibold text-surface-700 mb-1.5">Jabatan Tujuan <span class="text-danger">*</span></label>
                <x-admin.listbox
                    :id="'penugasan-jabatan-'.$this->getId()"
                    label="Jabatan Tujuan"
                    model="jabatan"
                    :live="false"
                    :value="$jabatan"
                    placeholder="-- Pilih Jabatan --"
                    :options="collect($positions)->mapWithKeys(fn ($p) => [$p->nama => $p->nama])->all()"
                    :disabled="empty($positions)"
                    required
                    :invalid="$errors->has('jabatan')"
                />
                @error('jabatan') <span class="text-danger-700 text-xs mt-1 block">{{ $message }}</span> @enderror
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <!-- TMT Awal -->
                <div>
                    <label for="penugasan-tmt-{{ $this->getId() }}" class="block text-xs font-semibold text-surface-700 mb-1.5">TMT Penugasan <span class="text-danger">*</span></label>
                    <input id="penugasan-tmt-{{ $this->getId() }}" type="date" wire:model="tmtAwal" required
                        class="w-full px-3.5 py-2.5 min-h-[40px] bg-surface-50/70 border border-surface-200 rounded-lg text-xs sm:text-sm font-medium text-surface-800 focus:bg-white focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500/30 focus-visible:border-primary-500 transition">
                    @error('tmtAwal') <span class="text-danger-700 text-xs mt-1 block">{{ $message }}</span> @enderror
                </div>
                <!-- Nomor SK -->
                <div>
                    <label for="penugasan-sk-{{ $this->getId() }}" class="block text-xs font-semibold text-surface-700 mb-1.5">Nomor SK/Surat</label>
                    <input id="penugasan-sk-{{ $this->getId() }}" type="text" wire:model="nomorSk" placeholder="Opsional"
                        class="w-full px-3.5 py-2.5 min-h-[40px] bg-surface-50/70 border border-surface-200 rounded-lg text-xs sm:text-sm font-medium text-surface-800 placeholder:text-surface-400 focus:bg-white focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500/30 focus-visible:border-primary-500 transition">
                </div>
            </div>

            <!-- Catatan -->
            <div>
                <label for="penugasan-catatan-{{ $this->getId() }}" class="block text-xs font-semibold text-surface-700 mb-1.5">Catatan Tambahan</label>
                <textarea id="penugasan-catatan-{{ $this->getId() }}" wire:model="catatan" rows="2" placeholder="Keterangan penugasan..."
                    class="w-full px-3.5 py-2.5 bg-surface-50/70 border border-surface-200 rounded-lg text-xs sm:text-sm font-medium text-surface-800 placeholder:text-surface-400 focus:bg-white focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500/30 focus-visible:border-primary-500 transition"></textarea>
            </div>

            <x-slot:footer>
                <x-admin.button type="submit" icon="fas fa-check" target="simpanPenugasan">Simpan Penugasan</x-admin.button>
            </x-slot:footer>
        </x-admin.modal>
    </div>

    {{-- Modal konfirmasi pencabutan penugasan sementara (DESIGN.md §7.6) --}}
    <x-admin.modal open="revokeOpen" close="revokeOpen = false" tone="danger" title-id="confirm-cabut-penugasan-{{ $this->getId() }}" title="Cabut Penugasan Sementara?" icon="fas fa-triangle-exclamation">
        <p class="text-sm text-surface-600 leading-relaxed">
            Apakah Anda yakin ingin mencabut <strong class="text-surface-900 font-semibold" x-text="targetLabel"></strong>?
        </p>
        <p class="text-xs text-surface-600">
            Penugasan aktif akan ditutup per hari ini dan tetap tersimpan pada riwayat jabatan karyawan.
        </p>
        <x-slot:footer>
            <x-admin.button variant="danger" type="button" icon="fas fa-times-circle" target="cabutPenugasan" @click="$wire.cabutPenugasan(targetId)">Ya, Cabut Penugasan</x-admin.button>
        </x-slot:footer>
    </x-admin.modal>
</div>
