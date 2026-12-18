<?php

namespace App\Filament\Support;

use App\Services\SalesReport;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;

/** The whole report to Excel, one sheet per section, amounts in whole currency units. */
class ReportExporter
{
    public function write(SalesReport $report, string $path): void
    {
        $factor = 10 ** $report->currency['decimals'];
        $writer = new XlsxWriter;
        $writer->openToFile($path);

        foreach ($report->sections() as $index => $section) {
            $sheet = $index === 0 ? $writer->getCurrentSheet() : $writer->addNewSheetAndMakeItCurrent();
            // Excel: at most 31 characters, and none of : \ / ? * [ ]
            $sheet->setName(mb_substr(str_replace([':', '\\', '/', '?', '*', '[', ']'], '', $section['title']), 0, 31));
            $writer->addRow(Row::fromValues($section['headers']));

            foreach ($section['rows'] as $row) {
                foreach ($section['money'] as $column) {
                    $row[$column] /= $factor;
                }
                // A string starting with `=` would become a formula cell.
                $writer->addRow(Row::fromValues(array_map(fn ($v) => is_string($v) && str_starts_with($v, '=') ? "'".$v : $v, $row)));
            }
        }

        $writer->close();
    }
}
