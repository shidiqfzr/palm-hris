@extends('layouts.user')

@section('title', 'Employee Detail')

@section('content')
    <div class="max-w-6xl mx-auto px-4 sm:px-6 pt-2 pb-10">
        <a href="{{ route('user.employees.index') }}" class="text-info hover:underline mb-6 inline-block text-sm">
            ← Kembali ke Daftar Karyawan
        </a>

        <div class="bg-white rounded-2xl shadow-md p-6 sm:p-8 hover:shadow-lg transition duration-300">
            <div class="flex flex-col md:flex-row gap-6 md:gap-10">
                <!-- foto Section -->
                <div class="w-full md:w-1/3 flex justify-center md:justify-start">
                    <x-employee-avatar :employee="$employee"
                        size="rounded-xl w-56 h-56 sm:w-64 sm:h-64 md:w-72 md:h-72 border border-surface-300 shadow-sm"
                        text="text-6xl" />
                </div>

                <!-- Employee Info -->
                <div class="w-full md:w-2/3">
                    <!-- Header -->
                    <div class="mb-6">
                        <h1 class="text-2xl sm:text-3xl font-bold text-info-700">{{ $employee->nama }}</h1>
                        <p class="text-sm text-surface-500 mt-1">NIK: {{ $employee->nik }}</p>
                    </div>

                    @php
                        $isOwnProfile = filled(auth()->user()?->employee_nik) && auth()->user()?->employee_nik === $employee->nik;
                        $sections = [];

                        if ($isOwnProfile) {
                            $sections['Informasi Pribadi'] = [
                                'Tempat Lahir' => $employee->tempat_lahir,
                                'Tanggal Lahir' => $employee->tanggal_lahir,
                                'Agama' => $employee->agama,
                                'Susunan Keluarga' => $employee->susunan_keluarga,
                            ];
                        }

                        $sections['Informasi Pekerjaan'] = [
                            'Jabatan' => $employee->jabatan,
                            'Level' => $employee->level,
                            'Unit Kerja' => $employee->unit_kerja,
                            'Golongan' => $employee->golongan,
                            'Job Grade' => $employee->job_grade,
                            'Person Grade' => $employee->person_grade,
                            'Tanggal Dalam Jabatan' => $employee->tanggal_dalam_jabatan,
                            'TMT Bekerja' => $employee->tmt_bekerja,
                            'Tanggal Diangkat Staf' => $employee->tanggal_diangkat_staf,
                            'TMT Unit Kerja' => $employee->tmt_unit_kerja,
                            'Tanggal Pensiun' => $employee->tanggal_pensiun,
                        ];
                    @endphp

                    @foreach ($sections as $sectionTitle => $fields)
                        <div class="mb-8">
                            <h2 class="text-lg sm:text-xl font-semibold text-surface-700 mb-4 border-b pb-1">
                                {{ $sectionTitle }}
                            </h2>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm text-surface-800">
                                @foreach ($fields as $label => $value)
                                    <p>
                                        <span class="font-medium">{{ $label }}:</span>
                                        <span class="truncate-multiline"
                                            title="{{ $value }}">{{ $value }}</span>
                                    </p>
                                @endforeach
                            </div>
                        </div>
                    @endforeach

                    <div class="mb-4">
                        <h2 class="text-lg sm:text-xl font-semibold text-surface-700 mb-4 border-b pb-1">
                            Pendidikan Formal
                        </h2>
                        @if ($educations->isEmpty())
                            <p class="text-sm text-surface-500">Belum ada riwayat pendidikan formal tercatat.</p>
                        @else
                            <div class="overflow-x-auto rounded-xl border border-surface-200/80">
                                <table class="w-full text-left text-xs">
                                    <thead class="bg-surface-50 border-b border-surface-200">
                                        <tr>
                                            <x-admin.table.th>Jenjang</x-admin.table.th>
                                            <x-admin.table.th>Institusi / Universitas</x-admin.table.th>
                                            <x-admin.table.th>Jurusan / Program Studi</x-admin.table.th>
                                            <x-admin.table.th align="center">Tahun Lulus</x-admin.table.th>
                                            <x-admin.table.th>Gelar</x-admin.table.th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-surface-100 bg-white text-xs">
                                        @foreach ($educations as $education)
                                            <tr>
                                                <td class="px-4 py-3 whitespace-nowrap align-middle">
                                                    <div class="flex flex-col items-start gap-0.5">
                                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold border {{ $loop->first ? 'bg-primary-50 text-primary-800 border-primary-200' : 'bg-surface-100 text-surface-700 border-surface-200' }}">
                                                            {{ $education->jenjang }}
                                                        </span>
                                                        @if ($loop->first)
                                                            <span class="text-[10px] font-medium text-primary-700 pl-0.5">Pendidikan Terakhir</span>
                                                        @endif
                                                    </div>
                                                </td>
                                                <td class="px-4 py-3 font-semibold text-surface-900 align-middle">{{ $education->institusi ?? '–' }}</td>
                                                <td class="px-4 py-3 text-surface-700 align-middle">{{ $education->jurusan ?? '–' }}</td>
                                                <td class="px-4 py-3 text-center font-mono tabular-nums text-surface-700 whitespace-nowrap align-middle">{{ $education->tahun_lulus ?? '–' }}</td>
                                                <td class="px-4 py-3 text-surface-600 align-middle">{{ $education->gelar ?? '–' }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('styles')
    <style>
        .truncate-multiline {
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }
    </style>
@endpush
