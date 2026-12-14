{{--
    Pemberitahuan kebijakan persetujuan dua pihak (empat mata) di atas daftar yang memakainya (Riwayat & Persetujuan Impor,
    Surat Keputusan). Satu komponen agar teks judul, warna, ikon, dan peran aksesibilitasnya sama di setiap layar (DESIGN.md §7.7).

    <x-admin.approval-policy-notice :active="$requiresApproval">
        <x-slot:enabled>Impor harus diajukan lalu disetujui Pejabat Penyetuju SDM sebelum data karyawan berubah.</x-slot:enabled>
        <x-slot:disabled>Impor langsung disimpan setelah pratinjau dikonfirmasi.</x-slot:disabled>
        Kalimat penutup yang berlaku pada kedua keadaan.
    </x-admin.approval-policy-notice>

    active : true bila kebijakan aktif (ikon perisai hijau); false bila belum diaktifkan (ikon info abu). Kartunya sama pada kedua keadaan: hanya ikon dan judul yang membedakan, agar layar terlihat konsisten.
    enabled/disabled : penjelasan sesuai keadaan kebijakan, ditulis setelah judul tebal.
    slot   : kalimat penutup yang sama untuk kedua keadaan (opsional).
--}}
@props([
    'active' => false,
])

<x-admin.callout
    tone="neutral"
    size="sm"
    :icon="$active ? 'fa-user-shield' : 'fa-circle-info'"
    :icon-class="$active ? 'text-primary-600' : 'text-surface-500'"
>
    <p>
        @if ($active)
            <span class="font-semibold">Persetujuan dua pihak (empat mata) aktif.</span> {{ $enabled ?? '' }}
        @else
            <span class="font-semibold">Persetujuan dua pihak (empat mata) belum diaktifkan.</span> {{ $disabled ?? '' }}
        @endif
        {{ $slot }}
    </p>
</x-admin.callout>
