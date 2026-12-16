<?php

namespace App\Exports\Sheets;

use App\Models\TestCase;
use App\Exports\Concerns\SafeSpreadsheetCells;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class TestCaseSummarySheet implements WithCustomValueBinder, FromArray, WithEvents, WithStrictNullComparison, WithTitle
{
    use SafeSpreadsheetCells;

    /**
     * @param  Collection<int, \App\Models\TestCase>  $cases
     * @param  array<string, string>  $meta
     */
    public function __construct(
        private readonly Collection $cases,
        private readonly array $meta,
    ) {}

    public function array(): array
    {
        $counts = $this->cases->countBy('result');
        $total = $this->cases->count();
        $passed = (int) ($counts[TestCase::RESULT_PASSED] ?? 0);
        $failed = (int) ($counts[TestCase::RESULT_FAILED] ?? 0);
        $blocked = (int) ($counts[TestCase::RESULT_BLOCKED] ?? 0);
        $notRun = (int) ($counts[TestCase::RESULT_NOT_RUN] ?? 0);
        $executed = $passed + $failed + $blocked;

        $rows = [
            ['RINGKASAN HASIL TEST CASE'],
            ['Periode: '.$this->meta['period_label']],
            [' '],
            ['Total Test Case', $total],
            ['Passed', $passed],
            ['Failed', $failed],
            ['Blocked', $blocked],
            ['Belum Diuji', $notRun],
            ['Pass Rate (dari yang dieksekusi)', $executed > 0 ? round($passed / $executed * 100, 1).'%' : '0%'],
            [' '],
            ['RINGKASAN PER MODUL'],
            ['Modul', 'Total', 'Passed', 'Failed', 'Blocked', 'Belum Diuji'],
        ];

        $byModule = $this->cases->groupBy(fn (TestCase $case) => $case->module ?: 'Tanpa Modul');

        foreach ($byModule as $module => $cases) {
            $moduleCounts = $cases->countBy('result');
            $rows[] = [
                $module,
                $cases->count(),
                (int) ($moduleCounts[TestCase::RESULT_PASSED] ?? 0),
                (int) ($moduleCounts[TestCase::RESULT_FAILED] ?? 0),
                (int) ($moduleCounts[TestCase::RESULT_BLOCKED] ?? 0),
                (int) ($moduleCounts[TestCase::RESULT_NOT_RUN] ?? 0),
            ];
        }

        $rows[] = [' '];
        $rows[] = ['RINGKASAN PER JENIS TEST'];
        $rows[] = ['Jenis Test', 'Total', 'Passed', 'Failed', 'Blocked', 'Belum Diuji'];

        foreach ($this->cases->groupBy('type') as $type => $cases) {
            $typeCounts = $cases->countBy('result');
            $rows[] = [
                $type ?: '-',
                $cases->count(),
                (int) ($typeCounts[TestCase::RESULT_PASSED] ?? 0),
                (int) ($typeCounts[TestCase::RESULT_FAILED] ?? 0),
                (int) ($typeCounts[TestCase::RESULT_BLOCKED] ?? 0),
                (int) ($typeCounts[TestCase::RESULT_NOT_RUN] ?? 0),
            ];
        }

        return $rows;
    }

    public function title(): string
    {
        return 'Ringkasan';
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $lastRow = $sheet->getHighestDataRow();

                $sheet->mergeCells('A1:F1');
                $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(15)->getColor()->setRGB('1E3A5F');
                $sheet->getRowDimension(1)->setRowHeight(26);

                $sheet->getStyle('A4:B9')->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
                $sheet->getStyle('A4:A9')->getFont()->setBold(true);

                foreach ([11, 12] as $row) {
                    $sheet->getStyle("A{$row}:F{$row}")->applyFromArray([
                        'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1E3A5F']],
                        'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
                    ]);
                }

                $sheet->getStyle("A11:F{$lastRow}")->applyFromArray([
                    'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']]],
                    'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
                ]);

                foreach (['A' => 38, 'B' => 12, 'C' => 12, 'D' => 12, 'E' => 12, 'F' => 14] as $column => $width) {
                    $sheet->getColumnDimension($column)->setWidth($width);
                }

                $sheet->getStyle('B4:B9')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
                $sheet->getStyle('B12:F'.$lastRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            },
        ];
    }
}
