<x-admin.row-menu :label="'asesmen '.($row->tanggal_pelaksanaan?->copy()->locale('id')->translatedFormat('d M Y') ?? $row->id)">
    <x-admin.master.menu-item icon="fas fa-eye" :href="route('admin.assessments.show', $row->id)">Lihat Detail</x-admin.master.menu-item>
    @can(\App\Support\HrisPermission::PENILAIAN_MANAGE)
        <x-admin.master.menu-item icon="fas fa-pencil-alt" :href="route('admin.assessments.edit', $row->id)">Ubah Asesmen</x-admin.master.menu-item>
        <x-admin.master.menu-item icon="fas fa-trash-can" tone="danger" separated
            @click="targetId = {{ $row->id }}; targetLabel = {{ \Illuminate\Support\Js::from('Asesmen '.($row->tanggal_pelaksanaan?->copy()->locale('id')->translatedFormat('d M Y') ?? '#'.$row->id)) }}; $wire.clearDeleteState(); confirmOpen = true">Hapus Asesmen</x-admin.master.menu-item>
    @endcan
</x-admin.row-menu>
