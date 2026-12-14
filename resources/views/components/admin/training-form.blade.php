{{--
    Formulir Pelatihan (tambah dan ubah). Empat segmen bernomor, bar aksi menempel di bawah (DESIGN.md §7.1).
    Daftar baku berasal dari model Training; batas isian dari konstanta model yang sama dengan TrainingRequest.

    <x-admin.training-form action="{{ route('admin.trainings.store') }}" />
    <x-admin.training-form :training="$training" action="{{ route('admin.trainings.update', $training) }}" method="PUT" />
--}}
@props([
    'training' => null,
    'action',
    'method' => 'POST'
])

<form action="{{ $action }}" method="POST" class="space-y-6">
    @csrf
    @if($method === 'PUT')
        @method('PUT')
    @endif

    <x-admin.form.error-summary />

    <x-admin.form.section number="1" title="Informasi Program & Klasifikasi Kompetensi" description="Judul program, jenis kompetensi, metode, model pembelajaran 70-20-10, dan bidang fungsional" legend>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <div class="md:col-span-2">
                <x-admin.form.input name="judul" label="Judul Pelatihan" maxlength="255" placeholder="Contoh: Sertifikasi Kompetensi Asisten Kepala Batch I" :value="$training->judul ?? ''" required />
            </div>
            <x-admin.form.select name="jenis" label="Jenis Pelatihan" :options="\App\Models\Training::jenisOptions($training->jenis ?? null)" :selected="$training->jenis ?? ''" required />
            <x-admin.form.select name="metode" label="Metode" :options="\App\Models\Training::metodeOptions($training->metode ?? null)" :selected="$training->metode ?? ''" required />
            <x-admin.form.select name="kategori_pembelajaran" label="Model Pembelajaran (70-20-10)" :options="\App\Models\Training::kategoriPembelajaranOptions($training->kategori_pembelajaran ?? null)" :selected="$training->kategori_pembelajaran ?? ''" placeholder="-- Pilih model (opsional) --" />
            <x-admin.form.select name="bidang_pelatihan" label="Bidang Pelatihan" :options="\App\Models\Training::bidangOptions($training->bidang_pelatihan ?? null)" :selected="$training->bidang_pelatihan ?? ''" required />
            <x-admin.form.select name="kategori_program" label="Kategori Program" :options="\App\Models\Training::kategoriProgramOptions($training->kategori_program ?? null)" :selected="$training->kategori_program ?? ''" placeholder="-- Pilih kategori program (opsional) --" />
            <x-admin.form.select name="klasifikasi_sertifikasi" label="Klasifikasi Sertifikasi / PLDP" :options="\App\Models\Training::klasifikasiSertifikasiOptions($training->klasifikasi_sertifikasi ?? null)" :selected="$training->klasifikasi_sertifikasi ?? ''" placeholder="-- Otomatis dari judul (opsional) --" />
        </div>
    </x-admin.form.section>

    <x-admin.form.section number="2" title="Jadwal, Durasi & Lokasi" description="Periode pelaksanaan, hari belajar efektif untuk perhitungan Man Hours, dan lokasi kegiatan">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
            <x-admin.form.input type="date" name="tanggal_mulai" label="Tanggal Mulai" :value="$training?->tanggal_mulai?->format('Y-m-d') ?? ''" required />
            <x-admin.form.input type="date" name="tanggal_akhir" label="Tanggal Akhir" :value="$training?->tanggal_akhir?->format('Y-m-d') ?? ''" required hint="Tidak boleh lebih awal dari Tanggal Mulai" />
            <x-admin.form.input type="number" min="1" max="{{ \App\Models\Training::HARI_MAX }}" name="jumlah_hari" label="Hari Belajar Efektif (Opsional)" placeholder="Otomatis dari rentang tanggal" :value="$training->jumlah_hari ?? ''" hint="Isi bila berbeda dari rentang kalender (mis. e-learning)" />
            <x-admin.form.input type="number" min="1" max="{{ \App\Models\Training::JAM_BELAJAR_MAX }}" name="jam_belajar_per_hari" label="Jam Belajar per Hari" placeholder="Contoh: 8" :value="$training->jam_belajar_per_hari ?? ''" required hint="Dasar perhitungan Man Hours" />
            <div class="md:col-span-2">
                <x-admin.form.input name="lokasi_pelatihan" label="Lokasi Pelatihan" maxlength="255" placeholder="Contoh: Yogyakarta, Pontianak, atau Unit Kerja Masing-masing" :value="$training->lokasi_pelatihan ?? ''" />
            </div>
            <div class="md:col-span-3">
                <x-admin.form.textarea name="jadwal_detail" label="Rincian Jadwal Multi-Tahap (Opsional)" maxlength="2000" placeholder="Contoh: Pre-Learning 19-31 Jan · Tatap Muka 02-14 Feb · Implementasi PA 16 Feb - 11 Apr" :value="$training->jadwal_detail ?? ''" />
            </div>
        </div>
    </x-admin.form.section>

    <x-admin.form.section number="3" title="Anggaran & Alokasi Biaya" description="Klasifikasi LPP/Non-LPP, pos mata anggaran RKAP Holding, serta rincian biaya">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <x-admin.form.select name="pembebanan" label="Pembebanan Biaya" :options="\App\Models\Training::pembebananOptions($training->pembebanan ?? null)" :selected="$training->pembebanan ?? ''" placeholder="-- Pilih LPP / Non-LPP (opsional) --" />
            <x-admin.form.select name="rkap_sumber" label="Pos RKAP yang Digunakan" :options="\App\Models\Training::rkapOptions($training->rkap_sumber ?? null)" :selected="$training->rkap_sumber ?? ''" placeholder="-- Pilih pos RKAP (opsional) --" />
            <x-admin.form.input type="number" min="0" max="{{ \App\Models\Training::BIAYA_MAX }}" name="biaya_pelatihan" label="Biaya Pelatihan (Rp)" placeholder="Contoh: 5000000" :value="$training->biaya_pelatihan ?? 0" required />
            <x-admin.form.input type="number" min="0" max="{{ \App\Models\Training::BIAYA_MAX }}" name="biaya_tiket_peserta" label="Biaya Tiket Peserta (Rp)" placeholder="Contoh: 1500000" :value="$training->biaya_tiket_peserta ?? 0" required />
        </div>
    </x-admin.form.section>

    <x-admin.form.section number="4" title="Penyelenggara & Surat Tugas" description="Lembaga penyelenggara, dasar surat tugas (opsional), dan catatan tambahan">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <div class="md:col-span-2">
                <x-admin.form.input name="penyelenggara" label="Penyelenggara" maxlength="255" placeholder="Contoh: PT LPP Agro Nusantara / PT Perkebunan Nusantara IV" :value="$training->penyelenggara ?? ''" required />
            </div>
            <x-admin.form.input name="nomor_surat" label="Nomor Surat (Opsional)" maxlength="255" placeholder="Contoh: 5BSH/KOL/eM-89/IV/2026" :value="$training->nomor_surat ?? ''" />
            <x-admin.form.input type="date" name="tanggal_surat" label="Tanggal Surat (Opsional)" :value="$training?->tanggal_surat?->format('Y-m-d') ?? ''" />
            <div class="md:col-span-2">
                <x-admin.form.textarea name="keterangan" label="Keterangan" maxlength="5000" placeholder="Catatan tambahan (opsional)" :value="$training->keterangan ?? ''" />
            </div>
        </div>
    </x-admin.form.section>

    <x-admin.form.footer
        :cancel-url="$training ? route('admin.trainings.show', $training) : route('admin.trainings.index')"
        :submit-label="$training ? 'Simpan Perubahan' : 'Simpan Pelatihan'"
        note="Penambahan dan perubahan data pelatihan tercatat pada riwayat perubahan." />
</form>
