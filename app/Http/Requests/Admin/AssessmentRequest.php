<?php

namespace App\Http\Requests\Admin;

use App\Models\EmployeeAssessment;
use App\Support\HrisPermission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Validasi tunggal untuk simpan dan ubah Riwayat Asesmen Kompetensi (DOMAIN.md §2.3).
 */
class AssessmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can(HrisPermission::PENILAIAN_MANAGE);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $current = $this->route('assessment');
        $current = $current instanceof EmployeeAssessment ? $current : null;

        $rules = [
            'tanggal_pelaksanaan' => ['nullable', 'date'],
            'expired_at' => $this->filled('tanggal_pelaksanaan')
                ? ['nullable', 'date', 'after_or_equal:tanggal_pelaksanaan']
                : ['nullable', 'date'],
            'skor' => ['nullable', 'numeric', 'between:0,'.EmployeeAssessment::SKOR_MAX],
            'kategori_hasil' => ['nullable', 'string', Rule::in(array_keys(EmployeeAssessment::kategoriOptions($current?->kategori_hasil)))],
            'keterangan_kompetensi' => ['nullable', 'string', 'max:100'],
            'lembaga_asesmen' => ['nullable', 'string', 'max:255'],
            'keterangan' => ['nullable', 'string', 'max:5000'],
        ];

        if ($this->isMethod('POST')) {
            $rules['employee_nik'] = ['required', 'string', 'regex:/^\d{8}$/', 'exists:employees,nik'];
        }

        return $rules;
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $hasAssessmentData = $this->filled('tanggal_pelaksanaan')
                || $this->filled('skor')
                || $this->filled('kategori_hasil')
                || $this->filled('keterangan_kompetensi')
                || $this->filled('keterangan');

            if (! $hasAssessmentData) {
                $validator->errors()->add(
                    'tanggal_pelaksanaan',
                    'Minimal satu data asesmen (tanggal pelaksanaan, skor, kategori hasil, kompetensi, atau catatan) wajib diisi.'
                );
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'employee_nik' => 'Nomor Induk Karyawan',
            'tanggal_pelaksanaan' => 'Tanggal Pelaksanaan Asesmen',
            'expired_at' => 'Tanggal Kedaluwarsa',
            'skor' => 'Skor Asesmen',
            'kategori_hasil' => 'Kategori Hasil Asesmen',
            'keterangan_kompetensi' => 'Keterangan Kompetensi',
            'lembaga_asesmen' => 'Lembaga Asesmen',
            'keterangan' => 'Catatan Tambahan',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'employee_nik.required' => 'Karyawan yang mengikuti asesmen wajib dipilih.',
            'employee_nik.regex' => 'Nomor Induk Karyawan harus terdiri dari 8 digit angka.',
            'employee_nik.exists' => 'Karyawan yang dipilih tidak terdaftar.',
            'kategori_hasil.in' => 'Kategori Hasil Asesmen harus dipilih dari daftar baku.',
            'expired_at.after_or_equal' => 'Tanggal Kedaluwarsa tidak boleh lebih awal dari Tanggal Pelaksanaan.',
            'numeric' => ':attribute harus berupa angka.',
            'date' => ':attribute harus berupa tanggal yang valid.',
            'between' => [
                'numeric' => ':attribute harus berada pada rentang :min sampai :max.',
            ],
            'max' => [
                'string' => ':attribute tidak boleh lebih dari :max karakter.',
            ],
        ];
    }
}
