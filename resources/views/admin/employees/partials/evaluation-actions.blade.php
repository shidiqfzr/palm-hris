<x-admin.row-menu :label="'evaluasi tahun '.$row->tahun">
    <x-admin.master.menu-item icon="fas fa-eye" :href="route('admin.evaluations.show', $row->id)">Lihat Detail</x-admin.master.menu-item>
    @can(\App\Support\HrisPermission::PENILAIAN_MANAGE)
        <x-admin.master.menu-item icon="fas fa-pencil-alt" :href="route('admin.evaluations.edit', $row->id)">Ubah Evaluasi</x-admin.master.menu-item>
        <x-admin.master.menu-item icon="fas fa-trash-can" tone="danger" separated
            @click="targetId = {{ $row->id }}; targetLabel = {{ \Illuminate\Support\Js::from('Evaluasi Tahun '.$row->tahun) }}; $wire.clearDeleteState(); confirmOpen = true">Hapus Evaluasi</x-admin.master.menu-item>
    @endcan
</x-admin.row-menu>
