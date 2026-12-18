{{--
    Linimasa keputusan impor bersama seluruh modul (menggunakan ImportBatchHelper + x-admin.decision-timeline).
--}}
@php
    $steps = \App\Support\ImportBatchHelper::buildTimelineSteps($log);
@endphp

<x-admin.decision-timeline :steps="$steps" />
