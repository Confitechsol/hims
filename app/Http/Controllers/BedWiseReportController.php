<?php

namespace App\Http\Controllers;

use App\Models\Hospital;
use App\Services\BedWiseReportService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Throwable;

class BedWiseReportController extends Controller
{
    public function __construct(
        protected BedWiseReportService $reportService
    ) {}

    protected function companyName(): ?string
    {
        return Hospital::query()->value('name');
    }

    /**
     * @return array{date_from: string, date_to: string}
     */
    protected function validateReportRequest(Request $request): array
    {
        $validated = $request->validate([
            'date_from' => 'required|date',
            'date_to' => 'required|date|after_or_equal:date_from',
        ], [
            'date_from.required' => 'Please select Date From.',
            'date_to.required' => 'Please select Date To.',
            'date_to.after_or_equal' => 'Date To must be on or after Date From.',
        ]);

        return [
            'date_from' => Carbon::parse($validated['date_from'])->format('Y-m-d'),
            'date_to' => Carbon::parse($validated['date_to'])->format('Y-m-d'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function buildResult(string $dateFrom, string $dateTo): array
    {
        return $this->reportService->build($dateFrom, $dateTo, $this->companyName());
    }

    public function index(Request $request)
    {
        $dateFrom = $request->input('date_from', Carbon::now()->startOfMonth()->format('Y-m-d'));
        $dateTo = $request->input('date_to', Carbon::now()->format('Y-m-d'));
        $result = null;
        $error = null;

        if ($request->filled('date_from') && $request->filled('date_to')) {
            try {
                $dates = $this->validateReportRequest($request);
                $result = $this->buildResult($dates['date_from'], $dates['date_to']);
                $dateFrom = $dates['date_from'];
                $dateTo = $dates['date_to'];
            } catch (ValidationException $e) {
                $error = collect($e->errors())->flatten()->first() ?: 'Invalid date range.';
            } catch (InvalidArgumentException $e) {
                $error = $e->getMessage();
            } catch (Throwable $e) {
                Log::error('Bed-wise report failed', [
                    'message' => $e->getMessage(),
                    'trace' => $e->getTraceAsString(),
                ]);
                $error = 'Unable to generate bed-wise report. Please try again or contact support.';
            }
        }

        return view('admin.reports.ipd.bed-wise-report', compact('result', 'dateFrom', 'dateTo', 'error'));
    }

    public function exportExcel(Request $request)
    {
        try {
            $dates = $this->validateReportRequest($request);
            $result = $this->buildResult($dates['date_from'], $dates['date_to']);
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first() ?: 'Invalid date range.');
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        } catch (Throwable $e) {
            Log::error('Bed-wise Excel export failed', ['message' => $e->getMessage()]);

            return back()->with('error', 'Excel export failed. Please try again.');
        }

        try {
            $spreadsheet = new Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle('Bed Wise Report');

            $rowNum = 1;
            $company = $result['company_name'] ?? '';
            if ($company !== '') {
                $sheet->setCellValue('A' . $rowNum, $company);
                $sheet->mergeCells('A' . $rowNum . ':C' . $rowNum);
                $sheet->getStyle('A' . $rowNum)->getFont()->setBold(true)->setSize(14);
                $sheet->getStyle('A' . $rowNum)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $rowNum++;
            }

            $sheet->setCellValue('A' . $rowNum, 'Bed Wise Report');
            $sheet->mergeCells('A' . $rowNum . ':C' . $rowNum);
            $sheet->getStyle('A' . $rowNum)->getFont()->setBold(true)->setSize(13);
            $sheet->getStyle('A' . $rowNum)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $rowNum++;

            $period = Carbon::parse($result['date_from'])->format('d/m/Y') . ' to '
                . Carbon::parse($result['date_to'])->format('d/m/Y');
            $sheet->setCellValue('A' . $rowNum, 'Period: ' . $period);
            $sheet->mergeCells('A' . $rowNum . ':C' . $rowNum);
            $sheet->getStyle('A' . $rowNum)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $rowNum += 2;

            $headers = ['Bed Name', 'Total Occupied Days', 'Total Amount (₹)'];
            $col = 'A';
            foreach ($headers as $header) {
                $sheet->setCellValue($col . $rowNum, $header);
                $col++;
            }
            $sheet->getStyle('A' . $rowNum . ':C' . $rowNum)->getFont()->setBold(true);
            $sheet->getStyle('A' . $rowNum . ':C' . $rowNum)->getFill()
                ->setFillType(Fill::FILL_SOLID)
                ->getStartColor()->setRGB('E8D5F0');
            $sheet->getStyle('A' . $rowNum . ':C' . $rowNum)->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $rowNum++;

            foreach ($result['rows'] as $r) {
                $sheet->setCellValue('A' . $rowNum, $r['bed_name']);
                $sheet->setCellValue('B' . $rowNum, $r['total_occupied_days']);
                $sheet->setCellValue('C' . $rowNum, $r['total_amount']);
                $sheet->getStyle('C' . $rowNum)->getNumberFormat()
                    ->setFormatCode(NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED1);
                $sheet->getStyle('B' . $rowNum)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $sheet->getStyle('C' . $rowNum)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $rowNum++;
            }

            $sheet->setCellValue('A' . $rowNum, 'Total');
            $sheet->setCellValue('B' . $rowNum, $result['totals']['total_occupied_days']);
            $sheet->setCellValue('C' . $rowNum, $result['totals']['total_amount']);
            $sheet->getStyle('A' . $rowNum . ':C' . $rowNum)->getFont()->setBold(true);
            $sheet->getStyle('A' . $rowNum . ':C' . $rowNum)->getFill()
                ->setFillType(Fill::FILL_SOLID)
                ->getStartColor()->setRGB('F0F0F0');
            $sheet->getStyle('C' . $rowNum)->getNumberFormat()
                ->setFormatCode(NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED1);
            $sheet->getStyle('B' . $rowNum . ':C' . $rowNum)->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_RIGHT);

            foreach (range('A', 'C') as $column) {
                $sheet->getColumnDimension($column)->setAutoSize(true);
            }

            $filename = 'Bed_Wise_Report_' . $result['date_from'] . '_to_' . $result['date_to'] . '.xlsx';
            $writer = new Xlsx($spreadsheet);
            $tempFile = storage_path('app/public/' . $filename);
            @mkdir(dirname($tempFile), 0755, true);
            $writer->save($tempFile);

            return response()->download($tempFile, $filename)->deleteFileAfterSend(true);
        } catch (Throwable $e) {
            Log::error('Bed-wise Excel file build failed', ['message' => $e->getMessage()]);

            return back()->with('error', 'Excel export failed while writing the file.');
        }
    }

    public function exportPdf(Request $request)
    {
        try {
            $dates = $this->validateReportRequest($request);
            $result = $this->buildResult($dates['date_from'], $dates['date_to']);
            $hospital = Hospital::query()->first();
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first() ?: 'Invalid date range.');
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        } catch (Throwable $e) {
            Log::error('Bed-wise PDF export failed', ['message' => $e->getMessage()]);

            return back()->with('error', 'PDF export failed. Please try again.');
        }

        try {
            $pdf = Pdf::loadView('admin.reports.ipd.bed-wise-report-pdf', compact('result', 'hospital'));
            $pdf->setPaper('a4', 'portrait');
            $filename = 'Bed_Wise_Report_' . $result['date_from'] . '_to_' . $result['date_to'] . '.pdf';

            return $pdf->download($filename);
        } catch (Throwable $e) {
            Log::error('Bed-wise PDF render failed', ['message' => $e->getMessage()]);

            return back()->with('error', 'PDF export failed while generating the document.');
        }
    }
}
