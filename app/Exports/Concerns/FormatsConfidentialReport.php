<?php

namespace App\Exports\Concerns;

use App\Models\User;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

/**
 * Tata letak dan metadata kerahasiaan UU PDP bersama untuk ekspor data evaluasi & asesmen.
 */
trait FormatsConfidentialReport
{
    private int $rowNumber = 0;

    public function chunkSize(): int
    {
        return 500;
    }

    /** @return array<string, string> */
    protected function confidentialProperties(
        string $title,
        string $description,
        string $subject,
        string $keywords,
        ?User $user = null,
    ): array {
        $userName = $user?->name ?? 'Administrator HRIS';
        $userNik = $user?->nik ?? 'ADMIN';

        return [
            'creator' => "{$userName} ({$userNik})",
            'lastModifiedBy' => 'PTPN IV Regional V HRIS System',
            'title' => $title,
            'description' => $description,
            'subject' => $subject,
            'keywords' => $keywords,
            'category' => 'HR Confidential Document',
            'manager' => 'Bagian SDM & TI PTPN IV Regional V',
            'company' => 'PT Perkebunan Nusantara IV (Persero) Regional V',
        ];
    }

    /**
     * @param  list<string>  $wrapColumns
     * @return array<class-string, callable>
     */
    protected function confidentialSheetEvents(
        string $lastColumn,
        string $lastAutoSizeColumn,
        array $wrapColumns,
        ?User $user = null,
    ): array {
        return [
            AfterSheet::class => function (AfterSheet $event) use ($lastColumn, $lastAutoSizeColumn, $wrapColumns, $user): void {
                $sheet = $event->sheet->getDelegate();

                $sheet->freezePane('A2');
                $sheet->getRowDimension(1)->setRowHeight(28);
                $sheet->getStyle("A1:{$lastColumn}1")->applyFromArray([
                    'font' => [
                        'bold' => true,
                        'color' => ['rgb' => 'FFFFFF'],
                        'size' => 10,
                    ],
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['rgb' => '1B5330'],
                    ],
                    'alignment' => [
                        'horizontal' => Alignment::HORIZONTAL_CENTER,
                        'vertical' => Alignment::VERTICAL_CENTER,
                        'wrapText' => true,
                    ],
                    'borders' => [
                        'allBorders' => [
                            'borderStyle' => Border::BORDER_THIN,
                            'color' => ['rgb' => 'CBD5E1'],
                        ],
                    ],
                ]);

                $sheet->setAutoFilter("A1:{$lastColumn}1");

                foreach (range('A', $lastAutoSizeColumn) as $column) {
                    $sheet->getColumnDimension($column)->setAutoSize(true);
                }

                foreach ($wrapColumns as $wrapColumn) {
                    $sheet->getColumnDimension($wrapColumn)->setWidth(40);
                    $sheet->getStyle($wrapColumn)->getAlignment()->setWrapText(true);
                }

                $userName = str_replace('&', '&&', $user?->name ?? 'Administrator HRIS');
                $sheet->getHeaderFooter()->setOddFooter(
                    '&L&8Dokumen Sangat Rahasia PT Perkebunan Nusantara IV Regional V - UU PDP No. 27/2022&R&8Diunduh oleh: '.$userName.' (&D &T) - Hal &P dari &N'
                );
            },
        ];
    }
}
