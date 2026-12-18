<?php

namespace App\Exports\Concerns;

use App\Models\User;
use Maatwebsite\Excel\Events\AfterSheet;

/**
 * Tata letak dan metadata kerahasiaan UU PDP bersama untuk ekspor data tabular bervolume besar.
 */
trait FormatsConfidentialReport
{
    use BuildsConfidentialWorkbook;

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
        return $this->confidentialPropertiesArray(
            title: $title,
            subject: $subject,
            user: $user,
            description: $description,
            keywords: $keywords,
        );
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
                $highestRow = max(1, $sheet->getHighestRow());

                $this->stylePrimaryHeaderRow($sheet, "A1:{$lastColumn}1", true, self::REPORT_HEADER_BG, 32);

                if ($highestRow >= 2) {
                    foreach ($wrapColumns as $wrapColumn) {
                        $sheet->getStyle("{$wrapColumn}2:{$wrapColumn}{$highestRow}")->getAlignment()->setWrapText(true);
                    }
                }

                $sheet->setAutoFilter("A1:{$lastColumn}{$highestRow}");

                $this->autoSizeColumnsWithFilterBuffer($sheet, $this->columnRange('A', $lastAutoSizeColumn));

                foreach ($wrapColumns as $wrapColumn) {
                    $sheet->getColumnDimension($wrapColumn)->setAutoSize(false)->setWidth(40);
                }

                $sheet->freezePane('A2', 'A2');
                $this->applyConfidentialFooter($sheet, $user, 1);
            },
        ];
    }
}
