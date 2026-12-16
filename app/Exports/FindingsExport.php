<?php

namespace App\Exports;

use App\Models\UatFinding;
use Illuminate\Support\Collection;
use App\Exports\Concerns\SafeSpreadsheetCells;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class FindingsExport implements WithCustomValueBinder, FromArray, WithEvents, WithTitle
{
    use SafeSpreadsheetCells;

    public const HEADINGS = [
        'No', 'Judul Temuan', 'Deskripsi', 'Severity', 'Prioritas', 'Status', 'Test Case', 'Modul',
        'Proyek', 'PIC', 'Target Selesai', 'Sisa Waktu (hari)', 'Estimasi (md)', 'Dibuat', 'Umur (hari)', 'Ditutup Pada',
    ];

    /**
     * @param  Collection<int, UatFinding>  $findings
     * @param  array<string, string>  $meta
     */
    public function __construct(
        private readonly Collection $findings,
        private readonly array $meta,
    ) {}

    public function array(): array
    {
        $rows = [
            ['DAFTAR TEMUAN UAT'],
            ['Filter: '.$this->meta['filter_label']],
            ['Diekspor: '.$this->meta['exported_at'].' oleh '.$this->meta['exported_by']],
            [$this->meta['summary']],
            [' '],
            self::HEADINGS,
        ];

        foreach ($this->findings as $index => $finding) {
            $remaining = $finding->isOpen() ? $finding->remainingDays() : null;

            $rows[] = [
                $index + 1,
                $finding->title,
                $finding->description,
                $finding->severityLabel(),
                $finding->priorityLabel(),
                $finding->statusLabel(),
                $finding->testCase?->test_id ?: ($finding->test_case_id ? 'TC-'.$finding->test_case_id : '—'),
                $finding->testCase?->module ?: '—',
                $finding->project?->name ?: '—',
                $finding->assignee?->name ?: '—',
                $finding->due_date?->format('d/m/Y'),
                $remaining,
                $finding->estimated_mandays ? number_format($finding->estimated_mandays, 1, ',', '.') : '—',
                $finding->created_at?->format('d/m/Y'),
                $finding->ageInDays(),
                $finding->closed_at?->format('d/m/Y'),
            ];
        }

        if ($this->findings->isEmpty()) {
            $rows[] = ['Tidak ada temuan pada filter ini.'];
        }

        return $rows;
    }

    public function title(): string
    {
        return 'Temuan UAT';
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $lastColumn = 'P';
                $headerRow = 6;

                $sheet->mergeCells("A1:{$lastColumn}1");
                $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
                $sheet->mergeCells("A2:{$lastColumn}2");
                $sheet->mergeCells("A3:{$lastColumn}3");
                $sheet->mergeCells("A4:{$lastColumn}4");

                $sheet->getStyle("A{$headerRow}:{$lastColumn}{$headerRow}")->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['rgb' => '1E3A5F'],
                    ],
                ]);

                foreach (['A' => 6, 'B' => 38, 'C' => 55, 'D' => 11, 'E' => 11, 'F' => 12, 'G' => 14, 'H' => 20, 'I' => 24, 'J' => 20, 'K' => 14, 'L' => 13, 'M' => 12, 'N' => 12, 'O' => 12, 'P' => 14] as $column => $width) {
                    $sheet->getColumnDimension($column)->setWidth($width);
                }

                $sheet->getStyle("A{$headerRow}:{$lastColumn}{$sheet->getHighestDataRow()}")
                    ->getAlignment()->setVertical('top')->setWrapText(true);
            },
        ];
    }
}
