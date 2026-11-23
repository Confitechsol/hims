<?php

namespace Tests\Feature;

use App\Services\BedWiseReportService;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Tests\TestCase;

class BedWiseReportServiceTest extends TestCase
{
    public function test_rejects_inverted_date_range(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Date To cannot be before Date From');

        app(BedWiseReportService::class)->build('2026-11-10', '2026-11-01');
    }

    public function test_rejects_range_over_max_days(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Date range cannot exceed');

        app(BedWiseReportService::class)->build('2024-01-01', '2026-01-10');
    }

    public function test_build_returns_totals_shape_when_table_exists(): void
    {
        if (! Schema::hasTable('ipd_daywise_bed_charges')) {
            $this->markTestSkipped('ipd_daywise_bed_charges table not available in test database.');
        }

        $result = app(BedWiseReportService::class)->build('2026-11-01', '2026-11-12', 'Demo Hospital');

        $this->assertSame('2026-11-01', $result['date_from']);
        $this->assertSame('2026-11-12', $result['date_to']);
        $this->assertSame('Demo Hospital', $result['company_name']);
        $this->assertArrayHasKey('rows', $result);
        $this->assertArrayHasKey('totals', $result);
        $this->assertSame(count($result['rows']), $result['row_count']);

        $sumDays = 0;
        $sumAmount = 0.0;
        foreach ($result['rows'] as $row) {
            $this->assertNotSame('', $row['bed_name']);
            $sumDays += $row['total_occupied_days'];
            $sumAmount += $row['total_amount'];
        }
        $this->assertSame($sumDays, $result['totals']['total_occupied_days']);
        $this->assertEqualsWithDelta($sumAmount, $result['totals']['total_amount'], 0.001);
    }
}
