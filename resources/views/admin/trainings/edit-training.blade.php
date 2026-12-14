@extends('layouts.admin')

@section('content')
<div class="space-y-6 max-w-5xl mx-auto">
    <x-admin.module-header
        title="Edit Data Pelatihan"
        subtitle="Perbarui detail pelatihan {{ $training->judul }}"
        :breadcrumbs="[
            'Core HR',
            ['label' => 'Pelatihan', 'url' => route('admin.trainings.index')],
            ['label' => $training->judul, 'url' => route('admin.trainings.show', $training)],
            'Edit Pelatihan',
        ]"
    />

    <x-admin.training-form
        :training="$training"
        action="{{ route('admin.trainings.update', $training->id) }}"
        method="PUT"
    />
</div>
@endsection
