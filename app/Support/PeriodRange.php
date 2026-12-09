<?php

namespace App\Support;

use Illuminate\Support\Carbon;

class PeriodRange
{
    public const PERIODS = [
        'all' => 'Semua Periode',
        'daily' => 'Harian',
        'weekly' => 'Mingguan',
        'monthly' => 'Bulanan',
    ];

    private const MONTHS = [
        1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
    ];

    public function __construct(
        public string $period,
        public ?Carbon $start,
        public ?Carbon $end,
        public string $label,
        public string $slug,
    ) {}

    public static function make(string $period, Carbon $date): self
    {
        $period = array_key_exists($period, self::PERIODS) ? $period : 'all';
        $date = $date->copy()->startOfDay();

        if ($period === 'all') {
            return new self('all', null, null, 'Semua Periode', 'semua-periode');
        }

        [$start, $end, $label, $slug] = match ($period) {
            'weekly' => [
                $date->copy()->startOfWeek(Carbon::MONDAY),
                $date->copy()->endOfWeek(Carbon::SUNDAY),
                'Mingguan · '.self::formatDate($date->copy()->startOfWeek(Carbon::MONDAY)).' – '.self::formatDate($date->copy()->endOfWeek(Carbon::SUNDAY)),
                'mingguan-'.$date->copy()->startOfWeek(Carbon::MONDAY)->format('Y-m-d'),
            ],
            'monthly' => [
                $date->copy()->startOfMonth(),
                $date->copy()->endOfMonth(),
                'Bulanan · '.self::MONTHS[(int) $date->month].' '.$date->year,
                'bulanan-'.$date->format('Y-m'),
            ],
            default => [
                $date->copy()->startOfDay(),
                $date->copy()->endOfDay(),
                'Harian · '.self::formatDate($date),
                'harian-'.$date->format('Y-m-d'),
            ],
        };

        return new self($period, $start, $end, $label, $slug);
    }

    public function hasRange(): bool
    {
        return $this->start !== null && $this->end !== null;
    }

    /**
     * Rentang tanggal dalam format laporan, aman untuk periode tanpa rentang.
     */
    public function dateLabel(): string
    {
        if (! $this->hasRange()) {
            return 'Semua tanggal';
        }

        return $this->start->format('d/m/Y').' – '.$this->end->format('d/m/Y');
    }

    public static function formatDate(Carbon $date): string
    {
        return $date->day.' '.self::MONTHS[(int) $date->month].' '.$date->year;
    }

    public function periodName(): string
    {
        return self::PERIODS[$this->period];
    }
}
