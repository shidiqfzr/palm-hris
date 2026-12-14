<?php

namespace App\Exports;

use App\Exports\Concerns\BuildsConfidentialWorkbook;
use App\Models\User;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithProperties;

/**
 * Multi-sheet corporate Excel export for the monthly Bezetting recap (DOMAIN.md §5.5a; SECURITY.md §5.6c).
 *
 * Sheet 1: Unit-grouped employee placement list ("Bezetting {Mon} {Year}").
 * Sheet 2: Wilayah & unit headcount summary matrix + monthly movement counters ("Ringkasan per Unit").
 */
class BezettingRecapExport implements Export, WithMultipleSheets, WithProperties
{
    use BuildsConfidentialWorkbook;

    /**
     * @param  array<string, mixed>  $recap
     * @param  array<string, string>  $filters
     */
    public function __construct(
        private readonly array $recap,
        private readonly array $filters = [],
        private readonly ?User $user = null,
    ) {}

    public function properties(): array
    {
        $periodLabel = (string) ($this->recap['meta']['period_label'] ?? '');

        return $this->confidentialPropertiesArray(
            title: "Rekap Bezetting Bulanan — {$periodLabel}",
            subject: 'Rekap Bezetting Bulanan',
            user: $this->user,
            description: 'Dokumen Sangat Rahasia Data Karyawan diekspor sesuai UU PDP No. 27/2022',
            keywords: 'ptpn4, hris, bezetting, rekap bulanan, confidential',
        );
    }

    public function sheets(): array
    {
        return [
            new BezettingRecapRosterSheet($this->recap, $this->filters, $this->user),
            new BezettingRecapSummarySheet($this->recap, $this->filters, $this->user),
        ];
    }
}
