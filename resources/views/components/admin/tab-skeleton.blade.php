<div role="status" aria-label="Memuat data..." class="space-y-4">
    <span class="sr-only">Memuat data...</span>

    <div class="bg-white rounded-2xl border border-surface-200 p-5 shadow-2xs space-y-4 motion-safe:animate-pulse">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="h-9 w-full sm:w-72 rounded-lg bg-surface-100"></div>
            <div class="flex items-center gap-2">
                <div class="h-9 w-28 rounded-lg bg-surface-100"></div>
                <div class="h-9 w-28 rounded-lg bg-surface-100"></div>
            </div>
        </div>

        <div class="border border-surface-200 rounded-xl overflow-hidden">
            <div class="h-10 bg-surface-100 border-b border-surface-200"></div>
            <div class="divide-y divide-surface-200">
                @for ($row = 0; $row < 5; $row++)
                    <div class="px-4 py-3.5 flex items-center justify-between gap-4">
                        <div class="h-4 w-1/4 rounded bg-surface-200"></div>
                        <div class="h-4 w-1/3 rounded bg-surface-100"></div>
                        <div class="h-4 w-1/6 rounded bg-surface-100"></div>
                        <div class="h-6 w-20 rounded-full bg-surface-100"></div>
                    </div>
                @endfor
            </div>
        </div>
    </div>
</div>
