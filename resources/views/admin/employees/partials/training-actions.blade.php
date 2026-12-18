<x-admin.row-menu :label="$row->judul">
    <x-admin.master.menu-item icon="fas fa-eye" :href="route('admin.trainings.show', $row->id)">Lihat Detail</x-admin.master.menu-item>
    @can(\App\Support\HrisPermission::PELATIHAN_MANAGE)
        <x-admin.master.menu-item icon="fas fa-trash-can" tone="danger" separated
            @click="targetId = {{ $row->id }}; targetLabel = {{ \Illuminate\Support\Js::from($row->judul) }}; $wire.clearDeleteState(); confirmOpen = true">Hapus Pelatihan</x-admin.master.menu-item>
    @endcan
</x-admin.row-menu>
