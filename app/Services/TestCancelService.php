<?php

namespace App\Services;

use App\Models\IpdPrescription;
use App\Models\IpdPrescriptionTest;
use App\Models\OpdPrescription;
use App\Models\PathologyBilling;
use App\Models\PathologyReport;
use App\Models\RadiologyBilling;
use App\Models\RadiologyReport;
use App\Models\Transaction;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class TestCancelService
{
    public function __construct(private PmsBridgeService $pmsBridge)
    {
    }

    public function cancelPathologyReport(int $reportId, ?string $reason = null): array
    {
        return DB::transaction(function () use ($reportId, $reason) {
            $report = PathologyReport::lockForUpdate()->find($reportId);
            if (! $report) {
                throw new RuntimeException('Pathology test was not found.');
            }
            if ($this->isCancelled($report)) {
                $this->syncPathologyCancelToPms($report);

                return $this->billSummary('pathology', (int) $report->pathology_bill_id);
            }
            if ($this->pathologyReportGenerated($report)) {
                throw new RuntimeException('This pathology test cannot be cancelled because the report has already been generated.');
            }

            $this->assertPmsAllowsCancel($report);

            $report->is_cancelled = true;
            $report->cancelled_at = now();
            $report->cancelled_by = Auth::id();
            $report->cancel_reason = $reason ?: 'Cancelled by patient / patient party';
            $report->save();

            $this->markPrescriptionTestCancelled($report->ipd_prescription_test_id, $reason);
            $this->recalculatePathologyBill((int) $report->pathology_bill_id);
            $this->syncPathologyCancelToPms($report);

            return $this->billSummary('pathology', (int) $report->pathology_bill_id);
        });
    }

    public function cancelRadiologyReport(int $reportId, ?string $reason = null): array
    {
        return DB::transaction(function () use ($reportId, $reason) {
            $report = RadiologyReport::lockForUpdate()->find($reportId);
            if (! $report) {
                throw new RuntimeException('Radiology test was not found.');
            }
            if ($this->isCancelled($report)) {
                return $this->billSummary('radiology', (int) $report->radiology_bill_id);
            }
            if ($this->radiologyReportGenerated($report)) {
                throw new RuntimeException('This radiology test cannot be cancelled because the report has already been generated.');
            }

            $report->is_cancelled = true;
            $report->cancelled_at = now();
            $report->cancelled_by = Auth::id();
            $report->cancel_reason = $reason ?: 'Cancelled by patient / patient party';
            $report->save();

            $this->markPrescriptionTestCancelled($report->ipd_prescription_test_id, $reason);
            $this->recalculateRadiologyBill((int) $report->radiology_bill_id);

            return $this->billSummary('radiology', (int) $report->radiology_bill_id);
        });
    }

    public function resyncCancelledPathologyBill(int $billId): void
    {
        $reports = PathologyReport::where('pathology_bill_id', $billId)
            ->where('is_cancelled', 1)
            ->get();
        foreach ($reports as $report) {
            try {
                $this->syncPathologyCancelToPms($report);
            } catch (\Throwable $e) {
                \Log::warning('PMS cancel resync failed', [
                    'pathology_report_id' => $report->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    public function billSummary(string $type, int $billId): array
    {
        if ($type === 'pathology') {
            $bill = PathologyBilling::with(['reports.pathology'])->find($billId);
            $reports = $bill?->reports ?? collect();
            $paid = $this->paidAgainst('pathology', $billId);
        } else {
            $bill = RadiologyBilling::with(['reports.radiology'])->find($billId);
            $reports = $bill?->reports ?? collect();
            $paid = $this->paidAgainst('radiology', $billId);
        }

        $net = (float) ($bill->net_amount ?? 0);
        $cancelledAmount = 0.0;
        $tests = [];
        foreach ($reports as $report) {
            $cancelled = $this->isCancelled($report);
            $amount = (float) ($report->apply_charge ?? 0);
            if ($cancelled) {
                $cancelledAmount += $amount;
            }
            $name = $type === 'pathology'
                ? ($report->pathology->test_name ?? 'Pathology test')
                : ($report->radiology->test_name ?? 'Radiology test');
            $tests[] = [
                'report_id' => (int) $report->id,
                'name' => $name,
                'amount' => $amount,
                'cancelled' => $cancelled,
                'report_generated' => $type === 'pathology'
                    ? $this->pathologyReportGenerated($report)
                    : $this->radiologyReportGenerated($report),
            ];
        }

        $refundable = round(min(max(0, $cancelledAmount), max(0, $paid - $net)), 2);

        return [
            'type' => $type,
            'bill_id' => $billId,
            'net_amount' => round($net, 2),
            'paid_amount' => round($paid, 2),
            'balance' => round(max(0, $net - $paid), 2),
            'cancelled_amount' => round($cancelledAmount, 2),
            'refundable_amount' => $refundable,
            'tests' => $tests,
        ];
    }

    public function refundableForBill(string $type, int $billId): float
    {
        return (float) ($this->billSummary($type, $billId)['refundable_amount'] ?? 0);
    }

    public function recalculatePathologyBill(int $billId): void
    {
        $bill = PathologyBilling::find($billId);
        if (! $bill) {
            return;
        }
        $reports = PathologyReport::where('pathology_bill_id', $billId)->get();
        $this->applyBillTotals($bill, $reports);
    }

    public function recalculateRadiologyBill(int $billId): void
    {
        $bill = RadiologyBilling::find($billId);
        if (! $bill) {
            return;
        }
        $reports = RadiologyReport::where('radiology_bill_id', $billId)->get();
        $this->applyBillTotals($bill, $reports);
    }

    public function pathologyReportGenerated(PathologyReport $report): bool
    {
        if (! empty($report->approved_by) || trim((string) $report->pathology_result) !== '' || trim((string) $report->path_doc_path) !== '') {
            return true;
        }
        if (Schema::hasTable('pathology_report_parameterdetails')) {
            $hasValue = DB::table('pathology_report_parameterdetails')
                ->where('pathology_report_id', $report->id)
                ->whereNotNull('pathology_report_value')
                ->where('pathology_report_value', '!=', '')
                ->exists();
            if ($hasValue) {
                return true;
            }
        }

        return false;
    }

    public function radiologyReportGenerated(RadiologyReport $report): bool
    {
        return ! empty($report->approved_by)
            || trim((string) $report->radiology_result) !== ''
            || trim((string) ($report->radio_doc_path ?? '')) !== '';
    }

    private function applyBillTotals($bill, $reports): void
    {
        $active = $reports->filter(fn ($report) => ! $this->isCancelled($report));
        $total = round($active->sum(fn ($report) => (float) ($report->apply_charge ?? 0)), 2);
        $tax = round($active->sum(function ($report) {
            return (float) ($report->apply_charge ?? 0) * (float) ($report->tax_percentage ?? 0) / 100;
        }), 2);
        $discountPercentage = (float) ($bill->discount_percentage ?? 0);
        $discount = round($total * $discountPercentage / 100, 2);
        $bill->total = $total;
        $bill->tax = $tax;
        $bill->discount = $discount;
        $bill->net_amount = round($total - $discount + $tax, 2);
        $bill->save();
    }

    private function markPrescriptionTestCancelled($prescriptionTestId, ?string $reason): void
    {
        if (! $prescriptionTestId || ! Schema::hasColumn('ipd_prescription_test', 'is_cancelled')) {
            return;
        }
        $test = IpdPrescriptionTest::find($prescriptionTestId);
        if (! $test) {
            return;
        }
        $test->is_cancelled = true;
        $test->cancelled_at = now();
        $test->cancelled_by = Auth::id();
        $test->cancel_reason = $reason ?: 'Cancelled by patient / patient party';
        $test->save();
    }

    private function assertPmsAllowsCancel(PathologyReport $report): void
    {
        $context = $this->pmsContext($report);
        if (! $context) {
            return;
        }
        $status = $this->pmsBridge->pathologyCancelStatus($context['external_order_id'], $context['external_test_id']);
        if (! ($status['success'] ?? false)) {
            throw new RuntimeException($status['message'] ?? 'Unable to check PMS before cancelling this test.');
        }
        if (! empty($status['data']['report_generated'])) {
            throw new RuntimeException('This pathology test cannot be cancelled because the PMS report has already been generated.');
        }
    }

    private function syncPathologyCancelToPms(PathologyReport $report): void
    {
        $context = $this->pmsContext($report);
        if (! $context) {
            return;
        }

        $stillActive = PathologyReport::where('pathology_id', $report->pathology_id)
            ->where('pathology_bill_id', $report->pathology_bill_id)
            ->where(function ($q) {
                $q->whereNull('is_cancelled')->orWhere('is_cancelled', 0);
            })
            ->exists();
        if ($stillActive) {
            return;
        }

        $result = $this->pmsBridge->cancelPathologyTest(
            $context['external_order_id'],
            $context['external_test_id'],
            (string) ($report->cancel_reason ?? 'Cancelled in HIMS')
        );
        if (! ($result['success'] ?? false)) {
            throw new RuntimeException($result['message'] ?? 'PMS did not accept the test cancellation.');
        }
    }

    /**
     * @return array{external_order_id:string,external_test_id:string}|null
     */
    private function pmsContext(PathologyReport $report): ?array
    {
        $bill = PathologyBilling::find($report->pathology_bill_id);
        if (! $bill || empty($bill->case_reference_id) || empty($report->pathology_id)) {
            return null;
        }

        $ipdRx = IpdPrescription::find($bill->case_reference_id);
        if ($ipdRx) {
            return [
                'external_order_id' => 'IPD-RX-'.$ipdRx->id,
                'external_test_id' => (string) $report->pathology_id,
            ];
        }

        if (! empty($report->ipd_prescription_test_id)) {
            $rxTest = IpdPrescriptionTest::find($report->ipd_prescription_test_id);
            if ($rxTest && $rxTest->ipd_prescription_id) {
                return [
                    'external_order_id' => 'IPD-RX-'.$rxTest->ipd_prescription_id,
                    'external_test_id' => (string) $report->pathology_id,
                ];
            }
        }

        $opdRx = OpdPrescription::find($bill->case_reference_id);
        if ($opdRx) {
            return [
                'external_order_id' => 'OPD-RX-'.$opdRx->id,
                'external_test_id' => (string) $report->pathology_id,
            ];
        }

        $opdRxByVisit = OpdPrescription::where('opd_id', $bill->case_reference_id)->orderByDesc('id')->first();
        if ($opdRxByVisit) {
            return [
                'external_order_id' => 'OPD-RX-'.$opdRxByVisit->id,
                'external_test_id' => (string) $report->pathology_id,
            ];
        }

        return null;
    }

    private function paidAgainst(string $type, int $billId): float
    {
        $column = $type === 'pathology' ? 'pathology_billing_id' : 'radiology_billing_id';
        $rows = Transaction::query()
            ->whereNotNull('receipt_no')
            ->where('type', 'payment')
            ->where($column, $billId)
            ->get(['amount', 'receipt_type']);
        $net = 0.0;
        foreach ($rows as $row) {
            $amt = abs((float) $row->amount);
            $net += strcasecmp((string) $row->receipt_type, 'Refund') === 0 ? -$amt : $amt;
        }

        return round($net, 2);
    }

    private function isCancelled($report): bool
    {
        return (bool) ($report->is_cancelled ?? false);
    }
}
