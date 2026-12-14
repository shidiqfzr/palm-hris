    <!-- ── 4. ACTION SUBMIT / REVIEW BAR ── -->
    <div class="pt-2 space-y-2 sticky bottom-4 z-30">
        @if ($errors->any())
            <div class="bg-danger-50 border border-danger-200 rounded-2xl p-4 shadow-sm flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 text-xs animate-fade-in"
                role="alert" x-data="{ show: true }" x-show="show">
                <div class="flex items-start gap-2.5">
                    <div class="w-7 h-7 rounded-lg bg-danger-100 text-danger-700 flex items-center justify-center font-bold text-xs shrink-0 mt-0.5">
                        <i class="fas fa-triangle-exclamation" aria-hidden="true"></i>
                    </div>
                    <div class="space-y-0.5 text-danger-800">
                        <span class="font-bold block">Pemberitahuan Kelengkapan Data:</span>
                        <p class="font-medium text-danger-800 leading-relaxed">
                            {{ $errors->first() }}
                        </p>
                    </div>
                </div>
                <button type="button" @click="show = false" class="text-danger hover:text-danger-700 p-1.5 cursor-pointer self-end sm:self-center" title="Tutup pemberitahuan">
                    <i class="fas fa-times text-xs" aria-hidden="true"></i>
                </button>
            </div>
        @endif

        @php
            $mode = $this->reviewMode;
            $canWithdraw = $proposal?->isPending() && (int) $proposal->submitted_by === (int) auth()->id();
            $canDiscard = ! $locked && $proposal && $proposal->submitted_at === null;
            $primaryLabel = match ($mode) {
                'approve' => 'Tinjau & Setujui Usulan',
                'submit' => 'Tinjau & Ajukan Persetujuan',
                default => 'Tinjau & Eksekusi Mutasi',
            };
        @endphp

        <div data-blocked="{{ $this->blockingReason ? 'true' : 'false' }}"
            class="bg-white rounded-2xl border border-surface-200 shadow-xs p-3 sm:p-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 sm:gap-4">
            <div class="flex items-center gap-3 text-xs text-surface-600 min-w-0 flex-1">
                <div class="w-8 h-8 rounded-lg bg-surface-100 flex items-center justify-center font-bold text-surface-700 shrink-0">
                    <i class="fas {{ $locked ? 'fa-lock' : 'fa-user-check' }} text-xs" aria-hidden="true"></i>
                </div>
                <div class="min-w-0">
                    @if ($employeeDetails && $form->targetJabatan)
                        {{-- Satu baris: nama lengkap tetap tersedia lewat title bila terpotong --}}
                        <p class="truncate" title="{{ $employeeDetails['nama'] }} → {{ $form->targetJabatan }} ({{ $form->targetUnitKerja }})">
                            <span class="font-bold text-surface-900">{{ $employeeDetails['nama'] }}</span> &rarr; <span class="font-semibold text-primary-800">{{ $form->targetJabatan }}</span> ({{ $form->targetUnitKerja }})
                        </p>
                    @else
                        <span class="font-bold text-surface-900">Formulir Mutasi Individual</span>
                    @endif
                    {{-- Ringkasan kendala (DESIGN.md §7.2): jumlah lebih dulu bila lebih dari satu, lalu rincian --}}
                    <div aria-live="polite" aria-atomic="true">
                        @php $issues = ($locked && $mode !== 'approve') ? [] : $this->outstandingIssues; @endphp
                        @if (count($issues) > 1)
                            <div @if ($this->blockingReason) id="blocking-reason" @endif>
                                <p class="text-xs text-danger-800 font-semibold">{{ count($issues) }} hal perlu diselesaikan:</p>
                                <ul class="text-xs text-danger-800 font-medium list-disc pl-4">
                                    @foreach ($issues as $issue)
                                        <li>{{ $issue }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @elseif (count($issues) === 1)
                            <p @if ($this->blockingReason) id="blocking-reason" @endif class="text-xs {{ $this->blockingReason ? 'text-danger-800' : 'text-warning-800' }} font-medium">{{ $issues[0] }}</p>
                        @elseif ($mode === 'submit')
                            <p class="text-xs text-surface-600">SK diterbitkan setelah disetujui Pejabat Penyetuju SDM. Simpan draf untuk melanjutkan nanti.</p>
                        @elseif ($mode === 'approve')
                            <p class="text-xs text-surface-600">Persetujuan langsung menerbitkan SK; seluruh perubahan disimpan sekaligus.</p>
                        @elseif ($locked)
                            <p class="text-xs text-surface-600">Usulan ini terkunci dan hanya dapat dilihat.</p>
                        @else
                            <p class="text-xs text-surface-600">Seluruh perubahan disimpan sekaligus; bila gagal, tidak ada data yang berubah.</p>
                        @endif
                    </div>
                </div>
            </div>

            <div class="flex flex-wrap sm:flex-nowrap items-center justify-end gap-2.5 shrink-0">
                <x-admin.button href="{{ route('admin.mutasi.index', $proposal ? ['tab' => 'usulan'] : []) }}" variant="secondary" class="min-h-11 whitespace-nowrap">{{ $proposal ? 'Kembali' : 'Batal' }}</x-admin.button>

                @if ($canDiscard)
                    <div x-data="{ confirming: false }" class="inline-flex items-center gap-1.5">
                        <button type="button" x-show="!confirming" @click="confirming = true"
                            class="px-3 py-2.5 rounded-xl text-danger hover:bg-danger-50 text-xs sm:text-sm font-semibold transition cursor-pointer min-h-11 whitespace-nowrap">
                            Hapus Draf
                        </button>
                        <span x-show="confirming" x-cloak class="inline-flex items-center gap-1.5" role="group" aria-label="Konfirmasi hapus draf">
                            <span class="text-xs text-danger-800 font-medium">Hapus permanen?</span>
                            <button type="button" wire:click="discardDraft" wire:loading.attr="disabled" wire:target="discardDraft"
                                class="px-3 py-2 rounded-lg bg-danger hover:bg-danger-700 text-white text-xs font-bold transition cursor-pointer disabled:opacity-60">Ya, Hapus</button>
                            <button type="button" @click="confirming = false"
                                class="px-2.5 py-2 rounded-lg text-surface-600 hover:bg-surface-100 text-xs font-semibold transition cursor-pointer">Tidak</button>
                        </span>
                    </div>
                @endif

                @if ($canWithdraw)
                    <x-admin.button wire:click="withdrawProposal" variant="secondary" icon="fas fa-rotate-left" target="withdrawProposal" class="min-h-11 whitespace-nowrap">Tarik Usulan</x-admin.button>
                @endif

                @unless ($locked)
                    <x-admin.button wire:click="saveDraft" :disabled="(bool) $this->blockingReason" variant="secondary" icon="fas fa-floppy-disk" target="saveDraft, form.fileSk" class="min-h-11 whitespace-nowrap border-primary-300 text-primary-800 hover:bg-primary-50">Simpan Draf</x-admin.button>
                @endunless

                @if ($mode === 'approve')
                    <x-admin.button wire:click="openRejectModal" variant="secondary" icon="fas fa-reply" target="openRejectModal" class="min-h-11 whitespace-nowrap border-warning-300 text-warning-800 hover:bg-warning-50">Kembalikan</x-admin.button>
                @endif

                @if ($mode !== 'none')
                    {{-- Satu aksi utama per area: tautan Mutasi Berantai hanya ada di kartu kendala; di sini tombol tetap nonaktif beserta alasannya --}}
                    <x-admin.button wire:click="openSummaryModal"
                        :disabled="(bool) $this->blockingReason"
                        :aria-describedby="$this->blockingReason ? 'blocking-reason' : null"
                        icon="fas fa-clipboard-check"
                        target="openSummaryModal, submitMutasi, submitForApproval, approveProposal"
                        class="min-h-11 whitespace-nowrap">{{ $primaryLabel }}</x-admin.button>
                @endif
            </div>
        </div>
    </div>
