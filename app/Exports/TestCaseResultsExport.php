<?php

namespace App\Exports;

use App\Exports\Sheets\TestCaseResultSheet;
use App\Exports\Sheets\TestCaseSummarySheet;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class TestCaseResultsExport implements WithMultipleSheets
{
    /**
     * @param  Collection<int, \App\Models\TestCase>  $cases
     * @param  array<string, string>  $meta
     */
    public function __construct(
        private readonly Collection $cases,
        private readonly array $meta,
    ) {}

    public function sheets(): array
    {
        return [
            new TestCaseResultSheet($this->cases, $this->meta),
            new TestCaseSummarySheet($this->cases, $this->meta),
        ];
    }
}
