<?php

namespace App\Exports\Sheets;

use App\Exports\Concerns\SafeSpreadsheetCells;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class TestCaseResultSheet implements WithCustomValueBinder, FromArray, WithEvents, WithTitle
{
    use SafeSpreadsheetCells;

    public const HEADINGS = [
        'No', 'Modul', 'Kode Fitur', 'Fungsi / Sub-Modul', 'Test ID', 'Ref. BRD / UAT',
        'Type Test', 'Script Test (Skenario Uji)', 'Procedure Test (Langkah Pengujian)',
        'Expected Result (Hasil yang Diharapkan)', 'Test Result',
        'Test Explain (Catatan / Aktual Hasil)', 'Nama Tester', 'Tanggal Uji', 'Evidence / Lampiran',
    ];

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
        $rows = [
            ['HASIL EKSEKUSI TEST CASE'],
            ['Aplikasi: '.$this->meta['application']],
            ['Periode: '.$this->meta['period_label'].'   |   Work Order: '.$this->meta['work_order'].'   |   Environment: '.$this->meta['environment']],
            ['Diekspor: '.$this->meta['exported_at'].' oleh '.$this->meta['exported_by']],
            [' '],
            self::HEADINGS,
        ];

        foreach ($this->cases as $index => $case) {
            $rows[] = [
                $case->no ?? $index + 1,
                $case->module,
                $case->feature_code,
                $case->function_name,
                $case->test_id,
                $case->reference,
                $case->type,
                $case->script_test,
                $case->procedure_test,
                $case->expected_result,
                $case->result,
                $case->actual_result,
                $case->tester_name,
                $case->test_date?->format('d/m/Y'),
                $case->evidenceSummary(),
            ];
        }

        return $rows;
    }

    public function title(): string
    {
        return 'Hasil Test Case';
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $lastRow = max($sheet->getHighestDataRow(), 6);
                $lastColumn = 'O';

                $sheet->mergeCells("A1:{$lastColumn}1");
                $sheet->mergeCells("A2:{$lastColumn}2");
                $sheet->mergeCells("A3:{$lastColumn}3");
                $sheet->mergeCells("A4:{$lastColumn}4");

                $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(16)->getColor()->setRGB('1E3A5F');
                $sheet->getStyle('A2:A4')->getFont()->setSize(10)->getColor()->setRGB('475569');
                $sheet->getRowDimension(1)->setRowHeight(28);

                $sheet->getStyle("A6:{$lastColumn}6")->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 10],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1E3A5F']],
                    'alignment' => [
                        'horizontal' => Alignment::HORIZONTAL_CENTER,
                        'vertical' => Alignment::VERTICAL_CENTER,
                        'wrapText' => true,
                    ],
                ]);
                $sheet->getRowDimension(6)->setRowHeight(38);

                $sheet->getStyle("A6:{$lastColumn}{$lastRow}")->applyFromArray([
                    'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']]],
                    'alignment' => ['vertical' => Alignment::VERTICAL_TOP, 'wrapText' => true],
                    'font' => ['size' => 9],
                ]);

                for ($row = 7; $row <= $lastRow; $row++) {
                    $sheet->getRowDimension($row)->setRowHeight(42);

                    if ($row % 2 === 0) {
                        $sheet->getStyle("A{$row}:{$lastColumn}{$row}")
                            ->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F8FAFC');
                    }
                }

                $widths = ['A' => 6, 'B' => 28, 'C' => 11, 'D' => 28, 'E' => 11, 'F' => 14, 'G' => 10,
                    'H' => 45, 'I' => 45, 'J' => 40, 'K' => 13, 'L' => 38, 'M' => 20, 'N' => 12, 'O' => 22];

                foreach ($widths as $column => $width) {
                    $sheet->getColumnDimension($column)->setWidth($width);
                }

                $sheet->getStyle("A7:A{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet->getStyle("E7:G{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet->getStyle("K7:K{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet->getStyle("N7:N{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

                $sheet->freezePane('A7');
                $sheet->setAutoFilter("A6:{$lastColumn}{$lastRow}");
                $sheet->getSheetView()->setZoomScale(85);
            },
        ];
    }
}
