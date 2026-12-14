<x-admin.import-batches.skipped-rows
    :groups="$groups"
    :rows="$rows"
    :log="$log"
    :can-download-failed="$canDownloadFailed"
    :correction-expires-at="$correctionExpiresAt ?? null"
    :download-route="route('admin.employees.import.downloadFailed')"
    :skipped-export-route="$skippedExportRoute ?? null"
/>
