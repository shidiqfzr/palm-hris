    <!-- ── 2. PANEL UJI KELAYAKAN REGULASI & DISPENSASI (PRE-FLIGHT CLEARANCE PANEL) ── -->
    @if ($this->isSelfMutation)
        <x-admin.callout tone="danger" icon="fa-user-shield" title="Pemisahan Tugas: Tidak Dapat Memproses Mutasi Diri Sendiri" role="alert">
            {{ \App\Services\Mutasi\MutasiGovernanceGuard::SELF_MUTATION_MESSAGE }}
        </x-admin.callout>
    @endif

    @if (!empty($form->targetJabatan) && !empty($form->targetUnitKerja) && $targetAnalysis)
        @php
            // Same applicability rules as x-admin.mutasi.compliance-guard so the header status agrees with its cards
            $isTenureNonCompliant = $tenureAnalysis && !($tenureAnalysis['is_compliant'] ?? true) && ($tenureAnalysis['is_applicable'] ?? true);
            $isPromoNonCompliant = $promotionAnalysis && ($promotionAnalysis['is_applicable'] ?? false) && !($promotionAnalysis['is_eligible'] ?? true);
            $isSwapBlocked = ($targetAnalysis['type'] === 'occupied') && (!($isSwapAllowed ?? true));
            $isOccupancyIssue = $isSwapBlocked || in_array($targetAnalysis['type'], ['reserved', 'same']);
            $hasAnyWarning = $isTenureNonCompliant || $isPromoNonCompliant || $isOccupancyIssue;
        @endphp

        <div class="bg-white rounded-2xl border border-surface-200 shadow-xs p-5 sm:p-6 space-y-4 animate-fade-in"
             wire:key="preflight-compliance-panel-{{ $form->employeeNik }}-{{ $form->targetJabatan }}-{{ $form->targetUnitKerja }}">

            <!-- Header Panel Kepatuhan -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pb-3 border-b border-surface-100">
                <div class="flex items-center gap-3">
                    <div class="w-9 h-9 rounded-xl {{ $this->blockingReason ? 'bg-danger-100 text-danger-800' : ($hasAnyWarning ? 'bg-warning-100 text-warning-800' : 'bg-primary-100 text-primary-800') }} flex items-center justify-center font-bold text-sm shadow-2xs transition">
                        <i aria-hidden="true" class="fas {{ $this->blockingReason ? 'fa-ban' : ($hasAnyWarning ? 'fa-shield-halved' : 'fa-clipboard-check') }}"></i>
                    </div>
                    <div>
                        <h3 class="text-sm sm:text-base font-bold text-surface-900">Uji Kelayakan Regulasi &amp; Kepatuhan Penugasan</h3>
                        {{-- Status is plain text: the header icon box already carries the state color --}}
                        @if ($this->blockingReason)
                            {{-- "Tunggal" only fits an occupied formasi that a chain mutation can free up --}}
                            <p class="text-xs font-semibold text-danger-800 mt-0.5">{{ $isSwapBlocked && ! ($employeeDetails['is_retired'] ?? false) ? 'Tidak Dapat Diproses Tunggal' : 'Tidak Dapat Diproses' }}</p>
                        @elseif ($hasAnyWarning)
                            <p class="text-xs font-semibold text-warning-800 mt-0.5">{{ $isTenureNonCompliant || $isPromoNonCompliant ? 'Perlu Dispensasi' : 'Perlu Perhatian' }}</p>
                        @else
                            <p class="text-xs font-semibold text-primary-800 mt-0.5">Memenuhi Standar Regulasi</p>
                        @endif
                    </div>
                </div>
            </div>

            <!-- 1. Top Banner: Status Okupansi & Aksesibilitas Formasi -->
            @if ($targetAnalysis['type'] === 'vacant')
                @if (! empty($targetAnalysis['acting_holders']))
                    @php
                        $actingSummary = collect($targetAnalysis['acting_holders'])
                            ->map(fn ($h) => "{$h['status']} {$h['nama']} (NIK: {$h['nik']})")
                            ->implode(', ');
                    @endphp
                    <x-admin.callout tone="info" icon="fa-user-clock" title="Pengisian Formasi Definitif (Menutup Penugasan Sementara)">
                        Formasi ini saat ini dijabat sementara oleh <strong class="font-bold text-info-950">{{ $actingSummary }}</strong>. Penugasan sementara akan otomatis berakhir pada H-1 saat SK Definitif ini berlaku.
                    </x-admin.callout>
                @else
                    <x-admin.callout tone="info" icon="fa-door-open" title="Pengisian Formasi Lowong (Clean Transfer)">
                        Formasi ini saat ini sedang kosong definitif. Penempatan mutasi ini akan menutup formasi lowong secara otomatis.
                    </x-admin.callout>
                @endif
            @elseif ($targetAnalysis['type'] === 'occupied')
                @if ($isSwapAllowed && ! empty($targetAnalysis['occupant']))
                    <x-admin.callout tone="neutral" icon="fa-arrows-rotate" title="Target Terisi: Tukar Jabatan 2-Arah (Lateral Swap)">
                        Diduduki oleh <strong class="font-bold text-surface-900">{{ $targetAnalysis['occupant']['nama'] }}</strong>
                        (NIK: {{ $targetAnalysis['occupant']['nik'] }}, RM Band: {{ $targetAnalysis['occupant']['rm_level'] ?? '—' }}).
                        Kedua posisi memiliki RM Band setara (Net Zero Vacancy). Simulasi visual alur pertukaran dan konfirmasi verifikasi ditampilkan pada panel di bawah.
                    </x-admin.callout>
                @else
                    @php
                        $occ = $targetAnalysis['occupant'] ?? null;
                        $chainHandoffUrl = route('admin.mutasi.chain', array_filter([
                            'nik' => $form->employeeNik,
                            'target_unit' => $form->targetUnitKerja,
                            'target_jabatan' => $form->targetJabatan,
                            'jenis' => $form->jenisMutasi,
                            'incumbent_nik' => $occ['nik'] ?? null,
                        ]));
                    @endphp
                    <div class="space-y-3.5">
                        <x-admin.callout tone="danger" icon="fa-user-lock" :title="! empty($occ) ? 'Formasi Masih Terisi Pejabat Definitif' : 'Formasi Belum Tersedia untuk Penempatan'" role="alert">
                            {{ $swapIncompatibilityMessage ?? 'Formasi target saat ini masih terisi oleh pejabat lain dan tidak dapat diproses melalui Mutasi Tunggal.' }}
                            @if (\App\Services\Mutasi\ChainProposalService::canCompose(auth()->user()))
                                <x-slot:action>
                                    <x-admin.button href="{{ $chainHandoffUrl }}"
                                        variant="soft-danger"
                                        aria-label="Selesaikan melalui Mutasi Berantai untuk memindahkan {{ $occ['nama'] ?? 'pejabat petahana' }}"
                                        icon="fas fa-link"
                                        size="sm"
                                        class="min-h-9">Selesaikan melalui Mutasi Berantai</x-admin.button>
                                </x-slot:action>
                            @endif
                        </x-admin.callout>

                        <!-- Horizontal Incumbent Profile Strip (no nested box-in-box) -->
                        @if (!empty($occ))
                            <div class="space-y-1.5">
                                <span class="text-xs font-bold text-surface-500 uppercase tracking-wider flex items-center gap-1.5">
                                    <i class="fas fa-id-card text-surface-400" aria-hidden="true"></i>
                                    Profil Pejabat Petahana Saat Ini
                                </span>
                                <x-admin.employee-profile-card
                                    :employee="$occ"
                                    :nik="$occ['nik']"
                                    :show-readiness-metrics="true"
                                    layout="horizontal"
                                />
                            </div>
                        @endif
                    </div>
                @endif
            @elseif ($targetAnalysis['type'] === 'pool')
                <x-admin.callout tone="neutral" icon="fa-users" title="Formasi Penampungan Multi-Occupancy (Pool)">
                    Formasi ini tidak dibatasi kuota tunggal. Penempatan karyawan ke posisi ini tidak menggeser pejabat lain.
                </x-admin.callout>
            @elseif ($targetAnalysis['type'] === 'reserved')
                <x-admin.callout tone="warning" icon="fa-lock" title="Formasi Telah Dipesan (Reserved)">
                    Posisi ini telah dipesan oleh mutasi terjadwal atas nama <strong>{{ $targetAnalysis['reserved_occupant']['nama'] ?? 'karyawan lain' }}</strong> (TMT Efektif: {{ $targetAnalysis['reserved_occupant']['tmt_awal'] ?? '-' }}). Pilih formasi lain yang tersedia.
                </x-admin.callout>
            @elseif ($targetAnalysis['type'] === 'same')
                <x-admin.callout tone="danger" icon="fa-ban" role="alert">
                    <span class="font-bold">Karyawan yang dipilih sudah menjabat pada formasi dan unit kerja yang sama.</span>
                </x-admin.callout>
            @endif

            {{-- :locked = kendala penempatan (mis. formasi terisi) belum selesai: persetujuan dikunci sampai formasi tersedia (DESIGN.md §7.2) --}}
            <!-- 2. Adaptive Compliance Guard (Clean Enterprise HRIS) -->
            <x-admin.mutasi.compliance-guard
                :tenure-analysis="$tenureAnalysis"
                :promotion-analysis="$promotionAnalysis"
                :current-unit="$employeeDetails['unit_kerja'] ?? 'unit saat ini'"
                :current-rm="$employeeDetails['rm_level'] ?? 'RM'"
                :employee-nik="$form->employeeNik"
                reference-model="form.alasanDispensasiDireksi"
                date-model="form.tanggalDispensasiDireksi"
                :is-approved="$this->dispensasiApproved"
                :locked="(bool) $this->blockingReason"
                error-reference-key="alasanDispensasiDireksi"
                error-date-key="tanggalDispensasiDireksi"
            />
        </div>
    @endif
