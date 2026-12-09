<?php

namespace App\Imports;

use App\Models\TestCase;
use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class TestCaseSpreadsheetParser
{
    /**
     * Alias header (dinormalisasi: huruf kecil, tanpa spasi/simbol).
     */
    private const HEADER_ALIASES = [
        'no' => 'no',
        'nomor' => 'no',
        'modul' => 'module',
        'module' => 'module',
        'kodefitur' => 'feature_code',
        'featurecode' => 'feature_code',
        'fungsisubmodul' => 'function_name',
        'fungsi' => 'function_name',
        'function' => 'function_name',
        'testid' => 'test_id',
        'refbrduat' => 'reference',
        'referensi' => 'reference',
        'reference' => 'reference',
        'typetest' => 'type',
        'tipe' => 'type',
        'type' => 'type',
        'scripttestskenariouji' => 'script_test',
        'scripttest' => 'script_test',
        'skenario' => 'script_test',
        'proceduretestlangkahpengujian' => 'procedure_test',
        'proceduretest' => 'procedure_test',
        'langkahpengujian' => 'procedure_test',
        'expectedresulthasilyangdiharapkan' => 'expected_result',
        'expectedresult' => 'expected_result',
        'testresult' => 'result',
        'result' => 'result',
        'hasil' => 'result',
        'testexplaincatatanaktualhasil' => 'actual_result',
        'testexplain' => 'actual_result',
        'actualresult' => 'actual_result',
        'catatan' => 'actual_result',
        'namatester' => 'tester_name',
        'tester' => 'tester_name',
        'tanggal' => 'test_date',
        'testdate' => 'test_date',
        'evidencelampiran' => 'evidence',
        'evidence' => 'evidence',
        'lampiran' => 'evidence',
    ];

    /**
     * @return array{rows: array<int, array<string, mixed>>, skipped: int}
     */
    public function parse(string $path): array
    {
        $spreadsheet = IOFactory::load($path);
        $rows = [];
        $skipped = 0;
        $foundSheet = false;

        foreach ($spreadsheet->getAllSheets() as $sheet) {
            $header = $this->findHeader($sheet);

            if ($header === null) {
                continue;
            }

            $foundSheet = true;
            $highestRow = $sheet->getHighestDataRow();

            for ($rowNumber = $header['row'] + 1; $rowNumber <= $highestRow; $rowNumber++) {
                $values = [];

                foreach ($header['columns'] as $columnIndex => $field) {
                    $values[$field] = $this->cellValue($sheet, $columnIndex, $rowNumber);
                }

                if ($this->isEmptyRow($values)) {
                    continue;
                }

                if (($values['test_id'] ?? '') === '' && ($values['script_test'] ?? '') === '') {
                    $skipped++;

                    continue;
                }

                $rows[] = [
                    'no' => $this->parseNumber($values['no'] ?? null),
                    'module' => $this->string($values['module'] ?? null),
                    'feature_code' => $this->string($values['feature_code'] ?? null),
                    'function_name' => $this->string($values['function_name'] ?? null),
                    'test_id' => $this->string($values['test_id'] ?? null),
                    'reference' => $this->string($values['reference'] ?? null),
                    'type' => $this->parseType($values['type'] ?? null),
                    'script_test' => $this->string($values['script_test'] ?? null),
                    'procedure_test' => $this->string($values['procedure_test'] ?? null),
                    'expected_result' => $this->string($values['expected_result'] ?? null),
                    'result' => $this->parseResult($values['result'] ?? null),
                    'actual_result' => $this->string($values['actual_result'] ?? null),
                    'tester_name' => $this->string($values['tester_name'] ?? null),
                    'test_date' => $this->parseDate($values['test_date'] ?? null),
                    'evidence' => $this->string($values['evidence'] ?? null),
                ];
            }

            break;
        }

        if (! $foundSheet) {
            throw new \RuntimeException('Header test case tidak ditemukan. Pastikan file memiliki kolom seperti "Test ID", "Modul", dan "Script Test".');
        }

        return ['rows' => $rows, 'skipped' => $skipped];
    }

    /**
     * @return array{row: int, columns: array<int, string>}|null
     */
    private function findHeader(Worksheet $sheet): ?array
    {
        $maxRow = min($sheet->getHighestDataRow(), 25);
        $maxColumn = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($sheet->getHighestDataColumn());

        for ($row = 1; $row <= $maxRow; $row++) {
            $columns = [];

            for ($column = 1; $column <= $maxColumn; $column++) {
                $value = $sheet->getCell([$column, $row])->getValue();

                if (! is_string($value)) {
                    continue;
                }

                $normalized = $this->normalize($value);

                if (isset(self::HEADER_ALIASES[$normalized])) {
                    $columns[$column] = self::HEADER_ALIASES[$normalized];
                }
            }

            if (count(array_unique($columns)) >= 4 && in_array('test_id', $columns, true)) {
                return ['row' => $row, 'columns' => $columns];
            }
        }

        return null;
    }

    private function cellValue(Worksheet $sheet, int $column, int $row): mixed
    {
        $cell = $sheet->getCell([$column, $row]);
        $value = $cell->getValue();

        if ($value instanceof \PhpOffice\PhpSpreadsheet\RichText\RichText) {
            return $value->getPlainText();
        }

        return $value;
    }

    private function normalize(string $value): string
    {
        return preg_replace('/[^a-z0-9]/', '', strtolower(trim($value))) ?? '';
    }

    private function string(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function parseNumber(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return is_numeric($value) ? (int) $value : null;
    }

    private function parseType(mixed $value): string
    {
        $value = strtolower(trim((string) $value));

        return str_contains($value, 'negatif') || str_contains($value, 'negative')
            ? 'Negatif'
            : 'Positif';
    }

    private function parseResult(mixed $value): string
    {
        $value = strtolower(trim((string) $value));

        return match (true) {
            in_array($value, ['passed', 'pass', 'lulus', 'berhasil', 'ok', 'success'], true) => TestCase::RESULT_PASSED,
            in_array($value, ['failed', 'fail', 'gagal', 'tidak lulus', 'error'], true) => TestCase::RESULT_FAILED,
            in_array($value, ['blocked', 'blokir', 'terblokir'], true) => TestCase::RESULT_BLOCKED,
            default => TestCase::RESULT_NOT_RUN,
        };
    }

    private function parseDate(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            if (is_numeric($value)) {
                return Carbon::instance(ExcelDate::excelToDateTimeObject((float) $value))->toDateString();
            }

            $value = trim((string) $value);

            foreach (['d/m/Y', 'd-m-Y', 'Y-m-d', 'd M Y', 'd F Y'] as $format) {
                try {
                    return Carbon::createFromFormat($format, $value)->toDateString();
                } catch (\Throwable) {
                    // Coba format berikutnya.
                }
            }

            return Carbon::parse($value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function isEmptyRow(array $values): bool
    {
        foreach ($values as $value) {
            if ($value !== null && trim((string) $value) !== '') {
                return false;
            }
        }

        return true;
    }
}
