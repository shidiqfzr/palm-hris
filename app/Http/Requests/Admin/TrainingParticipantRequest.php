<?php

namespace App\Http\Requests\Admin;

use App\Models\Training;
use App\Support\HrisPermission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Validasi penambahan dan pembaruan peserta pelatihan beserta sertifikat dan biaya individual.
 */
class TrainingParticipantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows(HrisPermission::PELATIHAN_MANAGE);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = [
            'sertifikat' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
            'biaya_tiket' => ['nullable', 'integer', 'min:0', 'max:'.Training::BIAYA_MAX],
            'biaya_pelatihan' => ['nullable', 'integer', 'min:0', 'max:'.Training::BIAYA_MAX],
            'jumlah_hari' => ['nullable', 'integer', 'between:0,'.Training::HARI_MAX],
            'jam_belajar_per_hari' => ['nullable', 'integer', 'between:0,'.Training::JAM_BELAJAR_MAX],
            'nomor_sertifikat' => ['nullable', 'string', 'max:100'],
            'tanggal_sertifikat' => ['nullable', 'date'],
            'berlaku_hingga' => ['nullable', 'date', 'after_or_equal:tanggal_sertifikat'],
        ];

        if ($this->isMethod('post')) {
            $rules['employee_niks'] = ['required', 'array', 'min:1'];
            $rules['employee_niks.*'] = ['required', 'string', 'size:8', 'exists:employees,nik'];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'employee_niks' => 'Peserta Karyawan',
            'employee_niks.*' => 'NIK Karyawan',
            'sertifikat' => 'Berkas Sertifikat',
            'biaya_tiket' => 'Biaya Tiket Peserta',
            'biaya_pelatihan' => 'Biaya Pelatihan Peserta',
            'jumlah_hari' => 'Hari Belajar Efektif',
            'jam_belajar_per_hari' => 'Jam Belajar per Hari',
            'nomor_sertifikat' => 'Nomor Sertifikat',
            'tanggal_sertifikat' => 'Tanggal Sertifikat',
            'berlaku_hingga' => 'Berlaku Hingga',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'employee_niks.required' => 'Pilih minimal satu karyawan peserta pelatihan.',
            'employee_niks.min' => 'Pilih minimal satu karyawan peserta pelatihan.',
            'employee_niks.*.exists' => 'NIK karyawan tidak ditemukan pada data induk karyawan.',
            'sertifikat.mimes' => 'Berkas sertifikat harus berformat PDF, JPG, JPEG, atau PNG.',
            'sertifikat.max' => 'Ukuran berkas sertifikat maksimal 5 MB.',
            'berlaku_hingga.after_or_equal' => 'Tanggal berlaku hingga tidak boleh lebih awal dari tanggal sertifikat.',
        ];
    }
}
