<?php

namespace App\Http\Requests\Admin;

use App\Models\Employee;
use App\Support\HrisPermission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class EmployeeEducationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows(HrisPermission::KARYAWAN_MANAGE);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $maxYear = (int) date('Y') + 1;

        return [
            'jenjang' => ['required', 'string', Rule::in(Employee::EDUCATION_LEVELS)],
            'institusi' => ['required', 'string', 'max:255'],
            'jurusan' => ['nullable', 'string', 'max:255'],
            'tahun_lulus' => ['nullable', 'integer', 'min:1950', "max:{$maxYear}"],
            'gelar' => ['nullable', 'string', 'max:50'],
            'nomor_ijazah' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $maxYear = (int) date('Y') + 1;

        return [
            'jenjang.required' => 'Jenjang pendidikan wajib dipilih.',
            'jenjang.in' => 'Jenjang pendidikan tidak sesuai standar resmi perusahaan.',
            'institusi.required' => 'Nama institusi / universitas / sekolah wajib diisi.',
            'institusi.max' => 'Nama institusi maksimal 255 karakter.',
            'jurusan.max' => 'Jurusan / program studi maksimal 255 karakter.',
            'tahun_lulus.integer' => 'Tahun lulus harus berupa angka.',
            'tahun_lulus.min' => 'Tahun lulus minimal 1950.',
            'tahun_lulus.max' => "Tahun lulus maksimal {$maxYear}.",
            'gelar.max' => 'Gelar akademik maksimal 50 karakter.',
            'nomor_ijazah.max' => 'Nomor ijazah maksimal 100 karakter.',
        ];
    }
}
