<?php

namespace App\Http\Requests\Admin;

use App\Models\Evaluation;
use App\Support\HrisPermission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Validasi tunggal untuk simpan dan ubah Evaluasi Kinerja & 9-Box Tahunan (DOMAIN.md §2.3 dan §6).
 * Bidang Tugas diturunkan otomatis dari Master Formasi jabatan karyawan (DOMAIN.md §3.6 & §4.3).
 */
class EvaluationRequest extends FormRequest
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
        $current = $this->route('evaluation');
        $current = $current instanceof Evaluation ? $current : null;
        $nik = $current?->employee_nik ?? $this->input('employee_nik');

        $allowedKategori = array_keys(Evaluation::allKnownBoxCategories());
        if ($current?->kategori_9box !== null && $current->kategori_9box !== '' && ! in_array($current->kategori_9box, $allowedKategori, true)) {
            $allowedKategori[] = $current->kategori_9box;
        }

        $rules = [
            'tahun' => [
                'required',
                'integer',
                'between:'.Evaluation::TAHUN_MIN.','.Evaluation::TAHUN_MAX,
                Rule::unique('evaluations', 'tahun')
                    ->where(fn ($query) => $query->where('employee_nik', $nik))
                    ->ignore($current?->id),
            ],
            'sistem_kinerja' => ['required', 'string', Rule::in(array_keys(Evaluation::SISTEM_KINERJA))],
            'skor_smkbk_9box' => ['nullable', 'numeric', 'between:0,'.Evaluation::SKOR_KINERJA_MAX],
            'performance_rating' => ['nullable', 'string', Rule::in(array_keys(Evaluation::ratingOptions($current?->performance_rating)))],
            'skor_cli_9box' => ['nullable', 'numeric', 'between:0,'.Evaluation::SKOR_CLI_MAX],
            'cli_inti' => ['nullable', 'numeric', 'between:0,'.Evaluation::SKOR_CLI_MAX],
            'cli_kepemimpinan' => ['nullable', 'numeric', 'between:0,'.Evaluation::SKOR_CLI_MAX],
            'cli_manajerial' => ['nullable', 'numeric', 'between:0,'.Evaluation::SKOR_CLI_MAX],
            'cli_spesifik' => ['nullable', 'numeric', 'between:0,'.Evaluation::SKOR_CLI_MAX],
            'kategori_9box' => ['nullable', 'string', Rule::in($allowedKategori)],
            'keterangan' => ['nullable', 'string', 'max:5000'],
        ];

        // Karyawan hanya dipilih saat penilaian dibuat; pada perubahan, pemilik penilaian tidak boleh diganti.
        if ($this->isMethod('POST')) {
            $rules['employee_nik'] = ['required', 'string', 'regex:/^\d{8}$/', 'exists:employees,nik'];
        }

        return $rules;
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $hasAllCliComponents = $this->filled('cli_inti')
                && $this->filled('cli_kepemimpinan')
                && $this->filled('cli_manajerial')
                && $this->filled('cli_spesifik');

            $hasAnyCliComponent = $this->filled('cli_inti')
                || $this->filled('cli_kepemimpinan')
                || $this->filled('cli_manajerial')
                || $this->filled('cli_spesifik');

            if ($hasAnyCliComponent && ! $hasAllCliComponents) {
                $validator->errors()->add(
                    'skor_cli_9box',
                    'Komponen kalkulator CLI (Inti, Kepemimpinan, Manajerial, dan Spesifik) harus diisi lengkap jika digunakan.'
                );
            }

            $hasIndicator = $this->filled('skor_smkbk_9box')
                || $this->filled('performance_rating')
                || $this->filled('skor_cli_9box')
                || $hasAllCliComponents
                || $this->filled('kategori_9box')
                || $this->filled('keterangan');

            if (! $hasIndicator) {
                $validator->errors()->add(
                    'skor_smkbk_9box',
                    'Minimal satu indikator evaluasi (skor kinerja, rating, skor CLI, kategori 9-Box, atau catatan) wajib diisi.'
                );
            }

            if ($this->filled('kategori_9box') && (! $this->filled('skor_smkbk_9box') || (! $this->filled('skor_cli_9box') && ! $hasAllCliComponents))) {
                $validator->errors()->add(
                    'kategori_9box',
                    'Kategori 9-Box bernilai N/A apabila Skor Kinerja atau Skor CLI belum terisi.'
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
            'tahun' => 'Tahun Penilaian',
            'sistem_kinerja' => 'Sistem Kinerja',
            'skor_smkbk_9box' => 'Skor Kinerja',
            'performance_rating' => 'Performance Rating',
            'skor_cli_9box' => 'Skor CLI',
            'cli_inti' => 'Kompetensi Inti',
            'cli_kepemimpinan' => 'Kompetensi Kepemimpinan',
            'cli_manajerial' => 'Kompetensi Manajerial',
            'cli_spesifik' => 'Kompetensi Spesifik',
            'kategori_9box' => 'Kategori 9-Box',
            'keterangan' => 'Catatan Penilaian',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'employee_nik.required' => 'Karyawan yang dinilai wajib dipilih.',
            'employee_nik.regex' => 'Nomor Induk Karyawan harus terdiri dari 8 digit angka.',
            'employee_nik.exists' => 'Karyawan yang dipilih tidak terdaftar.',
            'tahun.required' => 'Tahun penilaian wajib diisi.',
            'tahun.unique' => 'Evaluasi untuk karyawan dan tahun tersebut sudah tercatat.',
            'sistem_kinerja.in' => 'Sistem Kinerja harus SMK-BK atau APMS.',
            'kategori_9box.in' => 'Kategori 9-Box harus dipilih dari daftar resmi.',
            'performance_rating.in' => 'Performance Rating harus dipilih dari daftar resmi.',
            'numeric' => ':attribute harus berupa angka.',
            'integer' => ':attribute harus berupa bilangan bulat.',
            'between' => [
                'numeric' => ':attribute harus berada pada rentang :min sampai :max.',
                'integer' => ':attribute harus berada pada rentang :min sampai :max.',
            ],
            'max' => [
                'string' => ':attribute tidak boleh lebih dari :max karakter.',
            ],
        ];
    }
}
