<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Fast bed-wise occupied days + amount report from stored daywise bed charges.
 */
class BedWiseReportService
{
    public const MAX_RANGE_DAYS = 366;

    /**
     * @return array{
     *     date_from: string,
     *     date_to: string,
     *     company_name: string|null,
     *     rows: list<array{bed_id: int|null, bed_name: string, total_occupied_days: int, total_amount: float}>,
     *     totals: array{total_occupied_days: int, total_amount: float},
     *     row_count: int
     * }
     */
    public function build(string $dateFrom, string $dateTo, ?string $companyName = null): array
    {
        $from = Carbon::parse($dateFrom)->startOfDay();
        $to = Carbon::parse($dateTo)->startOfDay();

        if ($to->lt($from)) {
            throw new InvalidArgumentException('Date To cannot be before Date From.');
        }

        if ($from->diffInDays($to) > self::MAX_RANGE_DAYS) {
            throw new InvalidArgumentException(
                'Date range cannot exceed ' . self::MAX_RANGE_DAYS . ' days. Please narrow the filter.'
            );
        }

        $fromYmd = $from->format('Y-m-d');
        $toYmd = $to->format('Y-m-d');

        // Single aggregated query — uses idx_charge_date / idx_bed_id.
        $rows = DB::table('ipd_daywise_bed_charges as c')
            ->leftJoin('bed as b', 'b.id', '=', 'c.bed_id')
            ->leftJoin('bed_group as g', 'g.id', '=', 'c.bed_group_id')
            ->where(function ($q) {
                $q->where('c.is_active', 'yes')
                    ->orWhereNull('c.is_active');
            })
            ->whereBetween('c.charge_date', [$fromYmd, $toYmd])
            ->groupBy('c.bed_id', 'b.name', 'g.name')
            ->orderByRaw("COALESCE(g.name, '') ASC")
            ->orderByRaw("COALESCE(b.name, '') ASC")
            ->selectRaw("
                c.bed_id as bed_id,
                TRIM(CONCAT(
                    COALESCE(g.name, ''),
                    CASE
                        WHEN g.name IS NOT NULL AND g.name != '' AND b.name IS NOT NULL AND b.name != '' THEN ' / '
                        ELSE ''
                    END,
                    COALESCE(b.name, '')
                )) as bed_name,
                SUM(COALESCE(c.no_of_days, 1)) as total_occupied_days,
                SUM(COALESCE(c.bed_charge, 0)) as total_amount
            ")
            ->get();

        $formatted = [];
        $totalDays = 0;
        $totalAmount = 0.0;

        foreach ($rows as $row) {
            $days = (int) ($row->total_occupied_days ?? 0);
            $amount = round((float) ($row->total_amount ?? 0), 2);
            $name = trim((string) ($row->bed_name ?? ''));
            if ($name === '') {
                $name = $row->bed_id ? ('Bed #' . $row->bed_id) : 'Unknown Bed';
            }

            $formatted[] = [
                'bed_id' => $row->bed_id !== null ? (int) $row->bed_id : null,
                'bed_name' => $name,
                'total_occupied_days' => $days,
                'total_amount' => $amount,
            ];

            $totalDays += $days;
            $totalAmount += $amount;
        }

        return [
            'date_from' => $fromYmd,
            'date_to' => $toYmd,
            'company_name' => $companyName,
            'rows' => $formatted,
            'totals' => [
                'total_occupied_days' => $totalDays,
                'total_amount' => round($totalAmount, 2),
            ],
            'row_count' => count($formatted),
        ];
    }
}
