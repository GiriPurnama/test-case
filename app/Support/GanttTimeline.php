<?php

namespace App\Support;

use App\Models\ProjectPhase;
use App\Models\UatFinding;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Perhitungan posisi batang Gantt (timeline proyek).
 *
 * Seluruh batang diposisikan dalam persentase terhadap rentang tanggal
 * proyek sehingga tampilan tetap proporsional pada berbagai lebar layar.
 */
class GanttTimeline
{
    public function __construct(
        public Carbon $start,
        public Carbon $end,
        public int $totalDays,
    ) {}

    /**
     * @param  Collection<int, ProjectPhase>  $phases
     * @param  Collection<int, UatFinding>  $findings
     */
    public static function build(Collection $phases, Collection $findings): self
    {
        $start = Carbon::today()->startOfDay();
        $end = Carbon::today()->startOfDay();

        foreach ($phases as $phase) {
            if ($phase->start_date->lt($start)) {
                $start = $phase->start_date->copy()->startOfDay();
            }

            if ($phase->end_date->gt($end)) {
                $end = $phase->end_date->copy()->startOfDay();
            }
        }

        foreach ($findings as $finding) {
            $created = $finding->created_at?->copy()->startOfDay();

            if ($created && $created->lt($start)) {
                $start = $created;
            }

            $finished = $finding->closed_at?->copy()->startOfDay()
                ?? ($finding->due_date?->copy()->startOfDay())
                ?? $created;

            if ($finished && $finished->gt($end)) {
                $end = $finished;
            }
        }

        if ($end->lt($start)) {
            $end = $start->copy();
        }

        $totalDays = (int) $start->diffInDays($end) + 1;

        return new self($start, $end, max(1, $totalDays));
    }

    /**
     * Posisi batang dalam persen (kiri, lebar).
     *
     * @return array{left: float, width: float}
     */
    public function span(Carbon $from, Carbon $to): array
    {
        $from = $from->copy()->startOfDay();
        $to = $to->copy()->startOfDay();

        if ($to->lt($from)) {
            $to = $from->copy();
        }

        $offset = (int) $this->start->diffInDays($from);
        $length = (int) $from->diffInDays($to) + 1;

        $offset = max(0, min($offset, $this->totalDays - 1));
        $length = max(1, min($length, $this->totalDays - $offset));

        return [
            'left' => round($offset / $this->totalDays * 100, 4),
            'width' => round($length / $this->totalDays * 100, 4),
        ];
    }

    /**
     * Posisi garis "hari ini" dalam persen, atau null bila di luar rentang.
     */
    public function todayPercent(): ?float
    {
        $today = Carbon::today()->startOfDay();

        if ($today->lt($this->start) || $today->gt($this->end)) {
            return null;
        }

        $offset = (int) $this->start->diffInDays($today);

        return round($offset / $this->totalDays * 100, 4);
    }

    /**
     * Pembagian timeline per bulan.
     *
     * @return Collection<int, array{label: string, width: float}>
     */
    public function months(): Collection
    {
        $months = collect();
        $cursor = $this->start->copy()->startOfMonth();

        while ($cursor->lte($this->end)) {
            $monthStart = $cursor->copy()->startOfMonth()->max($this->start);
            $monthEnd = $cursor->copy()->endOfMonth()->startOfDay()->min($this->end);

            $days = (int) $monthStart->diffInDays($monthEnd) + 1;

            $months->push([
                'label' => $cursor->format('M Y'),
                'width' => round($days / $this->totalDays * 100, 4),
            ]);

            $cursor->addMonth()->startOfMonth();
        }

        return $months;
    }
}
