@extends('layouts.admin')

@section('content')
    <div class="space-y-6 max-w-5xl mx-auto">
        <x-admin.module-header
            title="Ubah Sertifikat & Data Peserta"
            :subtitle="$employee->nama.' (NIK '.$employee->nik.') · '.$training->judul"
            :breadcrumbs="[
                'Core HR',
                ['label' => 'Pelatihan', 'url' => route('admin.trainings.index')],
                ['label' => $training->judul, 'url' => route('admin.trainings.show', $training->id)],
                'Ubah Peserta',
            ]"
        />

        <form action="{{ route('admin.trainings.participants.update', ['training' => $training->id, 'employee' => $employee->nik]) }}"
              method="POST" enctype="multipart/form-data" class="space-y-6">
            @csrf
            @method('PUT')

            <x-admin.form.error-summary />

            <x-admin.form.section number="1" title="Berkas & Metadata Sertifikat" description="Sertifikat disimpan pada penyimpanan privat yang dilindungi otorisasi">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    @if ($pivotData->sertifikat)
                        <div class="md:col-span-2 flex items-center justify-between gap-3 p-3.5 rounded-xl bg-primary-50 border border-primary-200 text-xs">
                            <div class="flex items-center gap-2 text-primary-900">
                                <i class="fas fa-file-circle-check text-primary-700" aria-hidden="true"></i>
                                <span>Sertifikat saat ini sudah tersimpan.</span>
                            </div>
                            <x-admin.button href="{{ route('admin.trainings.participants.certificate', ['training' => $training->id, 'employee' => $employee->nik]) }}" target="_blank" variant="secondary" size="sm" icon="fas fa-download">
                                Unduh Sertifikat
                            </x-admin.button>
                        </div>
                    @endif

                    <div class="md:col-span-2">
                        <x-admin.file-upload
                            name="sertifikat"
                            id="sertifikat"
                            error-key="sertifikat"
                            label="Unggah Sertifikat Baru"
                            helper="(Opsional, PDF, JPG, PNG Maks. 5 MB)"
                            empty-text="Pilih berkas baru untuk mengganti sertifikat"
                            icon="fas fa-certificate"
                            icon-active="text-primary-600"
                            accept="application/pdf,image/jpeg,image/png"
                        />
                    </div>

                    <x-admin.form.input name="nomor_sertifikat" label="Nomor Sertifikat" maxlength="100" :value="$pivotData->nomor_sertifikat ?? ''" placeholder="Contoh: CERT/2026/001" />
                    <x-admin.form.input type="date" name="tanggal_sertifikat" label="Tanggal Terbit Sertifikat" :value="$pivotData->tanggal_sertifikat ?? ''" />
                    <x-admin.form.input type="date" name="berlaku_hingga" label="Berlaku Hingga (Opsional)" :value="$pivotData->berlaku_hingga ?? ''" />
                </div>
            </x-admin.form.section>

            <x-admin.form.section number="2" title="Biaya & Durasi Individual (Opsional)" description="Kosongkan durasi untuk mengikuti standar program pelatihan">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <x-admin.form.input type="number" min="0" max="{{ \App\Models\Training::BIAYA_MAX }}" name="biaya_pelatihan" label="Biaya Pelatihan Peserta (Rp)" :value="$pivotData->biaya_pelatihan ?? ''" />
                    <x-admin.form.input type="number" min="0" max="{{ \App\Models\Training::BIAYA_MAX }}" name="biaya_tiket" label="Biaya Tiket Peserta (Rp)" :value="$pivotData->biaya_tiket ?? ''" />
                    <x-admin.form.input type="number" min="0" max="{{ \App\Models\Training::HARI_MAX }}" name="jumlah_hari" label="Hari Belajar Efektif Peserta" :value="$pivotData->jumlah_hari ?? ''" hint="Bawaan program: {{ $training->effective_days ?? '-' }} hari" />
                    <x-admin.form.input type="number" min="0" max="{{ \App\Models\Training::JAM_BELAJAR_MAX }}" name="jam_belajar_per_hari" label="Jam Belajar / Hari Peserta" :value="$pivotData->jam_belajar_per_hari ?? ''" hint="Bawaan program: {{ $training->jam_belajar_per_hari }} jam/hari" />
                </div>
            </x-admin.form.section>

            <x-admin.form.footer
                :cancel-url="route('admin.trainings.show', $training->id)"
                submit-label="Simpan Perubahan"
                note="Perubahan data peserta tercatat pada riwayat perubahan." />
        </form>
    </div>
@endsection
