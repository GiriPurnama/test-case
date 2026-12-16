<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class TestCaseTemplateExport implements WithCustomValueBinder, FromArray, ShouldAutoSize, WithEvents, WithTitle
{
    use SafeSpreadsheetCells;

    public function array(): array
    {
        return [
            [
                'No', 'Modul', 'Kode Fitur', 'Fungsi / Sub-Modul', 'Test ID', 'Ref. BRD / UAT',
                'Type Test', 'Script Test (Skenario Uji)', 'Procedure Test (Langkah Pengujian)',
                'Expected Result (Hasil yang Diharapkan)', 'Test Result',
                'Test Explain (Catatan / Aktual Hasil)', 'Nama Tester', 'Tanggal Uji', 'Evidence / Lampiran',
            ],
            [
                1, 'Modul 1: Tanya-Jawab Regulasi', 'F-07', 'Retrieval Hibrida', 'F07-01', 'U-01',
                'Positif', 'Pertanyaan dengan istilah formal menemukan pasal yang relevan.',
                "1. Login dengan akun tester.\n2. Ajukan pertanyaan regulasi.\n3. Periksa jawaban.",
                'Jawaban menyitasi dokumen dan pasal yang benar.', 'Passed',
                'Hasil sesuai expected result.', 'Nama Tester', '09/12/2026', 'Link screenshot',
            ],
        ];
    }

    public function title(): string
    {
        return 'Template Test Case';
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $lastColumn = 'O';

                $sheet->getStyle("A1:{$lastColumn}1")->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1E3A5F']],
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
                ]);
                $sheet->getRowDimension(1)->setRowHeight(32);
                $sheet->getStyle("A1:{$lastColumn}2")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
                $sheet->getStyle("A1:{$lastColumn}2")->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
                $sheet->freezePane('A2');
            },
        ];
    }
}
