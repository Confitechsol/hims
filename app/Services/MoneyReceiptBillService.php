<?php

namespace App\Services;

use App\Models\IpdCharges;
use App\Models\IpdDetail;
use App\Models\IpdPrescription;
use App\Models\OpdDetail;
use App\Models\OpdPrescription;
use App\Models\PathologyBilling;
use App\Models\RadiologyBilling;
use App\Models\Transaction;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

class MoneyReceiptBillService
{
    /**
     * List selectable Pathology / Radiology / IPD charge bills for a visit.
     *
     * @return list<array<string, mixed>>
     */
    public function listForVisit(?int $patientId, ?int $ipdId, ?int $opdId): array
    {
        if (! $patientId && ! $ipdId && ! $opdId) {
            return [];
        }

        $ipd = $ipdId ? IpdDetail::find($ipdId) : null;
        $opd = $opdId ? OpdDetail::find($opdId) : null;
        $patientId = $patientId ?: ($ipd->patient_id ?? $opd->patient_id ?? null);
        if (! $patientId) {
            return [];
        }

        $rows = collect();

        $rows = $rows->merge($this->pathologyRows($patientId, $ipd, $opd));
        $rows = $rows->merge($this->radiologyRows($patientId, $ipd, $opd));

        if ($ipd) {
            $rows = $rows->merge($this->ipdChargeRows($ipd));
        }

        return $rows
            ->sortByDesc(fn ($r) => $r['date'] ?? '')
            ->values()
            ->all();
    }

    /**
     * Resolve posted selected_bill_keys into validated bill payloads.
     * Pathology and radiology accept a partial amount up to the payable/refundable limit.
     * IPD charge bills stay at the full balance (or full paid amount on refund).
     *
     * @param  list<string>  $keys  e.g. ["pathology:12","radiology:3","ipd_charge:9"]
     * @param  array<string, mixed>  $amounts  keyed by bill key
     * @return list<array{type:string,id:int,amount:float,limit:float,label:string,receipt_type_hint:string,case_reference_id:mixed}>
     */
    public function resolveSelectedKeys(
        array $keys,
        ?int $patientId,
        ?int $ipdId,
        ?int $opdId,
        bool $forRefund = false,
        array $amounts = []
    ): array {
        $available = collect($this->listForVisit($patientId, $ipdId, $opdId))
            ->keyBy('key');

        $resolved = [];
        foreach ($keys as $key) {
            $key = trim((string) $key);
            if ($key === '' || ! $available->has($key)) {
                continue;
            }
            $row = $available->get($key);
            $limit = $forRefund
                ? (float) ($row['paid_amount'] ?? 0)
                : (float) ($row['balance'] ?? 0);
            if ($forRefund && ! empty($row['has_cancelled_tests'])) {
                $limit = min($limit, (float) ($row['refundable_amount'] ?? 0));
            }
            if ($limit <= 0) {
                continue;
            }

            $allowsPartial = in_array($row['type'], ['pathology', 'radiology'], true);
            $requested = array_key_exists($key, $amounts) && $amounts[$key] !== null && $amounts[$key] !== ''
                ? round((float) $amounts[$key], 2)
                : round($limit, 2);

            if (! $allowsPartial) {
                $requested = round($limit, 2);
            }

            if ($requested <= 0) {
                throw new InvalidArgumentException(
                    ($row['bill_no'] ?? $key).' amount must be greater than zero.'
                );
            }
            if ($requested - $limit > 0.009) {
                $verb = $forRefund ? 'refund' : 'pay';
                throw new InvalidArgumentException(
                    ($row['bill_no'] ?? $key).' cannot '.$verb.' '.number_format($requested, 2)
                    .'. Maximum is '.number_format($limit, 2).'.'
                );
            }

            if ($forRefund && ! empty($row['has_cancelled_tests'])) {
                $refundable = (float) ($row['refundable_amount'] ?? 0);
                if ($requested - $refundable > 0.009) {
                    throw new InvalidArgumentException(
                        ($row['bill_no'] ?? $key).' refund cannot exceed the cancelled test amount of '.number_format($refundable, 2).'.'
                    );
                }
            }

            $resolved[] = [
                'type' => $row['type'],
                'id' => (int) $row['id'],
                'amount' => $requested,
                'limit' => round($limit, 2),
                'label' => $row['bill_no'].' '.$row['description'],
                'receipt_type_hint' => $row['receipt_type_hint'] ?? 'Current',
                'case_reference_id' => $row['case_reference_id'] ?? null,
            ];
        }

        return $resolved;
    }

    /**
     * Maximum amount this existing receipt line may be edited to.
     */
    public function editableLimitForLine(Transaction $line, bool $forRefund): float
    {
        $current = round(abs((float) $line->amount), 2);
        $excludeReceiptNo = $line->receipt_no;

        if ($line->pathology_billing_id) {
            $bill = PathologyBilling::find($line->pathology_billing_id);
            $net = (float) ($bill->net_amount ?? 0);
            $paidOthers = $this->paidAgainstPathology((int) $line->pathology_billing_id, $excludeReceiptNo);
            if ($forRefund) {
                return round(max(0, $paidOthers), 2);
            }

            return round(max(0, $net - $paidOthers), 2);
        }

        if ($line->radiology_billing_id) {
            $bill = RadiologyBilling::find($line->radiology_billing_id);
            $net = (float) ($bill->net_amount ?? 0);
            $paidOthers = $this->paidAgainstRadiology((int) $line->radiology_billing_id, $excludeReceiptNo);
            if ($forRefund) {
                return round(max(0, $paidOthers), 2);
            }

            return round(max(0, $net - $paidOthers), 2);
        }

        if (! empty($line->ipd_charge_id) || $this->ipdChargeIdFromNote($line)) {
            $chargeId = (int) ($line->ipd_charge_id ?: $this->ipdChargeIdFromNote($line));
            $charge = IpdCharges::find($chargeId);
            $net = (float) ($charge->net_amount ?? 0);
            $paidOthers = $this->paidAgainstIpdCharge($chargeId, $excludeReceiptNo);
            if ($forRefund) {
                return round(max(0, $paidOthers), 2);
            }

            return round(max(0, $net - $paidOthers), 2);
        }

        return $current;
    }

    /**
     * @param  Collection<int, Transaction>|iterable<Transaction>  $lines
     * @return array<int, array{net:float,paid:float,balance:float,this_amount:float,bill_no:string}>
     */
    public function statusForLines($lines): array
    {
        $status = [];
        foreach ($lines as $line) {
            $thisAmount = round(abs((float) $line->amount), 2);
            if ($line->pathology_billing_id) {
                $bill = $line->relationLoaded('pathologyBilling')
                    ? $line->pathologyBilling
                    : PathologyBilling::find($line->pathology_billing_id);
                $net = (float) ($bill->net_amount ?? 0);
                $paid = $this->paidAgainstPathology((int) $line->pathology_billing_id);
                $status[$line->id] = [
                    'net' => $net,
                    'paid' => $paid,
                    'balance' => max(0, round($net - $paid, 2)),
                    'this_amount' => $thisAmount,
                    'bill_no' => 'PATB'.str_pad((string) $line->pathology_billing_id, 2, '0', STR_PAD_LEFT),
                ];
            } elseif ($line->radiology_billing_id) {
                $bill = $line->relationLoaded('radiologyBilling')
                    ? $line->radiologyBilling
                    : RadiologyBilling::find($line->radiology_billing_id);
                $net = (float) ($bill->net_amount ?? 0);
                $paid = $this->paidAgainstRadiology((int) $line->radiology_billing_id);
                $status[$line->id] = [
                    'net' => $net,
                    'paid' => $paid,
                    'balance' => max(0, round($net - $paid, 2)),
                    'this_amount' => $thisAmount,
                    'bill_no' => 'RADB'.str_pad((string) $line->radiology_billing_id, 2, '0', STR_PAD_LEFT),
                ];
            } elseif (! empty($line->ipd_charge_id) || $this->ipdChargeIdFromNote($line)) {
                $chargeId = (int) ($line->ipd_charge_id ?: $this->ipdChargeIdFromNote($line));
                $charge = IpdCharges::find($chargeId);
                $net = (float) ($charge->net_amount ?? 0);
                $paid = $this->paidAgainstIpdCharge($chargeId);
                $status[$line->id] = [
                    'net' => $net,
                    'paid' => $paid,
                    'balance' => max(0, round($net - $paid, 2)),
                    'this_amount' => $thisAmount,
                    'bill_no' => 'IPDC'.str_pad((string) $chargeId, 2, '0', STR_PAD_LEFT),
                ];
            }
        }

        return $status;
    }

    /**
     * A pathology/radiology receipt is a part payment when any linked line is below that bill's net amount.
     *
     * @param  Collection<int, Transaction>|iterable<Transaction>  $lines
     */
    public function isPartPaymentReceipt($lines): bool
    {
        foreach ($lines as $line) {
            if (strcasecmp((string) ($line->receipt_type ?? ''), 'Refund') === 0) {
                return false;
            }
            $amount = round(abs((float) $line->amount), 2);
            if ($line->pathology_billing_id) {
                $bill = $line->relationLoaded('pathologyBilling')
                    ? $line->pathologyBilling
                    : PathologyBilling::find($line->pathology_billing_id);
                $net = round((float) ($bill->net_amount ?? 0), 2);
                if ($net > 0 && $amount + 0.009 < $net) {
                    return true;
                }
            } elseif ($line->radiology_billing_id) {
                $bill = $line->relationLoaded('radiologyBilling')
                    ? $line->radiologyBilling
                    : RadiologyBilling::find($line->radiology_billing_id);
                $net = round((float) ($bill->net_amount ?? 0), 2);
                if ($net > 0 && $amount + 0.009 < $net) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Test rows and bill total for the part-payment receipt body.
     *
     * @param  Collection<int, Transaction>|iterable<Transaction>  $lines
     * @return array{items:list<array{name:string,code:string,delivery:string,amount:float}>,bill_total:float}
     */
    public function partPaymentPrintItems($lines): array
    {
        $items = [];
        $billTotal = 0.0;

        foreach ($lines as $line) {
            if ($line->pathology_billing_id) {
                $bill = PathologyBilling::with(['reports.pathology:id,test_name,short_name,report_days'])
                    ->find($line->pathology_billing_id);
                if (! $bill) {
                    continue;
                }
                $billTotal += (float) ($bill->net_amount ?? 0);
                $billDate = $bill->date ? Carbon::parse($bill->date) : null;
                $reports = $bill->reports ?? collect();
                if ($reports->isEmpty()) {
                    $items[] = [
                        'name' => $bill->note ?: 'Pathology bill',
                        'code' => '-',
                        'delivery' => '-',
                        'amount' => (float) ($bill->net_amount ?? 0),
                    ];
                    continue;
                }
                foreach ($reports as $report) {
                    $test = $report->pathology;
                    $items[] = [
                        'name' => ($test->test_name ?? ($report->report_name ?: 'Pathology test')).(! empty($report->is_cancelled) ? ' (CANCELLED)' : ''),
                        'code' => $test->short_name ?: '-',
                        'delivery' => $this->deliveryDate($report->reporting_date, $report->collection_date, $billDate, $test->report_days ?? 0),
                        'amount' => (float) ($report->apply_charge ?? 0),
                    ];
                }
            } elseif ($line->radiology_billing_id) {
                $bill = RadiologyBilling::with(['reports.radiology:id,test_name,short_name,report_days'])
                    ->find($line->radiology_billing_id);
                if (! $bill) {
                    continue;
                }
                $billTotal += (float) ($bill->net_amount ?? 0);
                $billDate = $bill->date ? Carbon::parse($bill->date) : null;
                $reports = $bill->reports ?? collect();
                if ($reports->isEmpty()) {
                    $items[] = [
                        'name' => $bill->note ?: 'Radiology bill',
                        'code' => '-',
                        'delivery' => '-',
                        'amount' => (float) ($bill->net_amount ?? 0),
                    ];
                    continue;
                }
                foreach ($reports as $report) {
                    $test = $report->radiology;
                    $items[] = [
                        'name' => ($test->test_name ?? ($report->report_name ?: 'Radiology test')).(! empty($report->is_cancelled) ? ' (CANCELLED)' : ''),
                        'code' => $test->short_name ?: '-',
                        'delivery' => $this->deliveryDate($report->reporting_date, $report->collection_date, $billDate, $test->report_days ?? 0),
                        'amount' => (float) ($report->apply_charge ?? 0),
                    ];
                }
            }
        }

        if ($items === []) {
            foreach ($lines as $line) {
                $items[] = [
                    'name' => $line->note ?: ($line->receipt_type ?: 'Payment'),
                    'code' => '-',
                    'delivery' => '-',
                    'amount' => (float) ($line->amount ?? 0),
                ];
                $billTotal += (float) ($line->amount ?? 0);
            }
        }

        return [
            'items' => $items,
            'bill_total' => round($billTotal, 2),
        ];
    }

    protected function deliveryDate($reportingDate, $collectionDate, ?Carbon $billDate, $reportDays): string
    {
        if (! empty($reportingDate)) {
            try {
                return Carbon::parse($reportingDate)->format('d/m/Y');
            } catch (\Throwable $e) {
                // Fall through to the calculated delivery date.
            }
        }

        $base = null;
        if (! empty($collectionDate)) {
            try {
                $base = Carbon::parse($collectionDate);
            } catch (\Throwable $e) {
                $base = null;
            }
        }
        $base = $base ?: $billDate;
        if (! $base) {
            return '-';
        }

        return $base->copy()->addDays((int) $reportDays)->format('d/m/Y');
    }

    protected function ipdChargeIdFromNote(Transaction $line): ?int
    {
        if (preg_match('/\[ipd_charge:(\d+)\]/', (string) $line->note, $m)) {
            return (int) $m[1];
        }

        return null;
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    protected function pathologyRows(int $patientId, ?IpdDetail $ipd, ?OpdDetail $opd): Collection
    {
        $query = PathologyBilling::query()
            ->with(['reports.pathology:id,test_name'])
            ->where('patient_id', $patientId);
        if (Schema::hasColumn('pathology_billing', 'deleted_at')) {
            $query->whereNull('deleted_at');
        }

        if ($ipd) {
            $query->where(function ($q) use ($ipd) {
                $q->where(function ($inner) use ($ipd) {
                    $inner->where('patient_id', $ipd->patient_id)
                        ->where('date', '>=', $ipd->date);
                });
                if (! empty($ipd->case_reference_id)) {
                    $q->orWhere('case_reference_id', $ipd->case_reference_id);
                }
                $ipdRxIds = IpdPrescription::where('ipd_id', $ipd->id)->pluck('id');
                if ($ipdRxIds->isNotEmpty()) {
                    $q->orWhereIn('case_reference_id', $ipdRxIds);
                }
            });
        } elseif ($opd) {
            $opdRxIds = OpdPrescription::where('opd_id', $opd->id)->pluck('id');
            $query->where(function ($q) use ($opd, $opdRxIds) {
                // Prefer OPD visit id, else OPD prescription ids (not ambiguous IPD RX ids alone).
                $q->where('case_reference_id', $opd->id);
                if ($opdRxIds->isNotEmpty()) {
                    $q->orWhereIn('case_reference_id', $opdRxIds);
                }
            });
        }

        return $query->orderByDesc('date')->orderByDesc('id')->get()
            ->filter(function (PathologyBilling $bill) use ($ipd, $opd) {
                return $this->billBelongsToVisit($bill->case_reference_id, $ipd, $opd, $bill->reports ?? collect());
            })
            ->map(function (PathologyBilling $bill) use ($ipd, $opd) {
            $net = (float) ($bill->net_amount ?? 0);
            $paid = $this->paidAgainstPathology((int) $bill->id);
            $balance = max(0, round($net - $paid, 2));
            $tests = $bill->reports
                ->map(fn ($r) => $r->pathology->test_name ?? null)
                ->filter()
                ->unique()
                ->values()
                ->all();
            $rxLabel = $this->prescriptionLabelForCaseRef($bill->case_reference_id, $ipd, $opd);

            return [
                'key' => 'pathology:'.$bill->id,
                'type' => 'pathology',
                'id' => (int) $bill->id,
                'bill_no' => 'PATB'.str_pad((string) $bill->id, 2, '0', STR_PAD_LEFT),
                'date' => optional($bill->date)->format('Y-m-d') ?? (string) $bill->date,
                'prescription_no' => $rxLabel,
                'description' => ! empty($tests) ? implode(', ', $tests) : ($bill->note ?: 'Pathology bill'),
                'net_amount' => $net,
                'paid_amount' => $paid,
                'balance' => $balance,
                'case_reference_id' => $bill->case_reference_id,
                'receipt_type_hint' => $ipd ? 'IPD Pathology' : 'OPD Pathology',
                'has_cancelled_tests' => $bill->reports->contains(fn ($r) => ! empty($r->is_cancelled)),
                'refundable_amount' => app(TestCancelService::class)->refundableForBill('pathology', (int) $bill->id),
            ];
        });
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    protected function radiologyRows(int $patientId, ?IpdDetail $ipd, ?OpdDetail $opd): Collection
    {
        $query = RadiologyBilling::query()
            ->with(['reports.radiology:id,test_name'])
            ->where('patient_id', $patientId);
        if (Schema::hasColumn('radiology_billing', 'deleted_at')) {
            $query->whereNull('deleted_at');
        }

        if ($ipd) {
            $query->where(function ($q) use ($ipd) {
                $q->where(function ($inner) use ($ipd) {
                    $inner->where('patient_id', $ipd->patient_id)
                        ->where('date', '>=', $ipd->date);
                });
                if (! empty($ipd->case_reference_id)) {
                    $q->orWhere('case_reference_id', $ipd->case_reference_id);
                }
                $ipdRxIds = IpdPrescription::where('ipd_id', $ipd->id)->pluck('id');
                if ($ipdRxIds->isNotEmpty()) {
                    $q->orWhereIn('case_reference_id', $ipdRxIds);
                }
            });
        } elseif ($opd) {
            $opdRxIds = OpdPrescription::where('opd_id', $opd->id)->pluck('id');
            $query->where(function ($q) use ($opd, $opdRxIds) {
                $q->where('case_reference_id', $opd->id);
                if ($opdRxIds->isNotEmpty()) {
                    $q->orWhereIn('case_reference_id', $opdRxIds);
                }
            });
        }

        return $query->orderByDesc('date')->orderByDesc('id')->get()
            ->filter(function (RadiologyBilling $bill) use ($ipd, $opd) {
                return $this->billBelongsToVisit($bill->case_reference_id, $ipd, $opd, $bill->reports ?? collect());
            })
            ->map(function (RadiologyBilling $bill) use ($ipd, $opd) {
            $net = (float) ($bill->net_amount ?? 0);
            $paid = $this->paidAgainstRadiology((int) $bill->id);
            $balance = max(0, round($net - $paid, 2));
            $tests = $bill->reports
                ->map(fn ($r) => $r->radiology->test_name ?? null)
                ->filter()
                ->unique()
                ->values()
                ->all();
            $rxLabel = $this->prescriptionLabelForCaseRef($bill->case_reference_id, $ipd, $opd);

            return [
                'key' => 'radiology:'.$bill->id,
                'type' => 'radiology',
                'id' => (int) $bill->id,
                'bill_no' => 'RADB'.str_pad((string) $bill->id, 2, '0', STR_PAD_LEFT),
                'date' => optional($bill->date)->format('Y-m-d') ?? (string) $bill->date,
                'prescription_no' => $rxLabel,
                'description' => ! empty($tests) ? implode(', ', $tests) : ($bill->note ?: 'Radiology bill'),
                'net_amount' => $net,
                'paid_amount' => $paid,
                'balance' => $balance,
                'case_reference_id' => $bill->case_reference_id,
                'receipt_type_hint' => $ipd ? 'IPD Radiology' : 'OPD Radiology',
                'has_cancelled_tests' => $bill->reports->contains(fn ($r) => ! empty($r->is_cancelled)),
                'refundable_amount' => app(TestCancelService::class)->refundableForBill('radiology', (int) $bill->id),
            ];
        });
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    protected function ipdChargeRows(IpdDetail $ipd): Collection
    {
        $query = IpdCharges::query()
            ->with(['charge:id,name', 'chargeCategory:id,name'])
            ->where('ipd_id', $ipd->id);
        if (Schema::hasColumn('ipd_charges', 'deleted_at')) {
            $query->whereNull('deleted_at');
        }

        return $query
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->get()
            ->map(function (IpdCharges $charge) use ($ipd) {
                $net = (float) ($charge->net_amount ?? 0);
                $paid = $this->paidAgainstIpdCharge((int) $charge->id);
                $balance = max(0, round($net - $paid, 2));
                $name = $charge->charge->name
                    ?? $charge->chargeCategory->name
                    ?? ($charge->charge_note ?: 'IPD charge');

                return [
                    'key' => 'ipd_charge:'.$charge->id,
                    'type' => 'ipd_charge',
                    'id' => (int) $charge->id,
                    'bill_no' => 'IPDC'.str_pad((string) $charge->id, 2, '0', STR_PAD_LEFT),
                    'date' => optional($charge->date)->format('Y-m-d') ?? (string) $charge->date,
                    'prescription_no' => $ipd->ipd_no ?? ('IPD#'.$ipd->id),
                    'description' => $name,
                    'net_amount' => $net,
                    'paid_amount' => $paid,
                    'balance' => $balance,
                    'case_reference_id' => null,
                    'receipt_type_hint' => 'Current',
                ];
            });
    }

    /**
     * case_reference_id is overloaded (OPD visit id OR IPD/OPD prescription id).
     * Drop rows that clearly belong to the other visit type.
     *
     * @param  mixed  $caseReferenceId
     * @param  \Illuminate\Support\Collection|iterable  $reports
     */
    protected function billBelongsToVisit($caseReferenceId, ?IpdDetail $ipd, ?OpdDetail $opd, $reports): bool
    {
        if ($ipd) {
            if (empty($caseReferenceId)) {
                return true; // date/patient scoped already
            }
            if (! empty($ipd->case_reference_id) && (int) $caseReferenceId === (int) $ipd->case_reference_id) {
                return true;
            }
            $ipdRx = IpdPrescription::find($caseReferenceId);
            if ($ipdRx) {
                return (int) $ipdRx->ipd_id === (int) $ipd->id;
            }
            // Exclude clear OPD visit / OPD prescription links from IPD list.
            if (OpdPrescription::find($caseReferenceId) || OpdDetail::find($caseReferenceId)) {
                return false;
            }

            return true;
        }

        if ($opd) {
            if ((int) $caseReferenceId === (int) $opd->id) {
                // Ambiguous if an IPD prescription shares the same numeric id.
                $ipdRx = IpdPrescription::find($caseReferenceId);
                if ($ipdRx) {
                    $reportList = collect($reports);
                    $hasOpd = $reportList->contains(function ($r) {
                        return strtoupper((string) ($r->customer_type ?? '')) === 'OPD';
                    });
                    $hasIpd = $reportList->contains(function ($r) {
                        return strtoupper((string) ($r->customer_type ?? '')) === 'IPD';
                    });
                    if ($hasOpd) {
                        return true;
                    }
                    if ($hasIpd) {
                        return false;
                    }
                    // No report hint: treat as OPD visit match only if no IPD RX ownership conflict preferred.
                    return false;
                }

                return true;
            }

            $opdRx = OpdPrescription::find($caseReferenceId);

            return $opdRx && (int) $opdRx->opd_id === (int) $opd->id;
        }

        return true;
    }

    protected function prescriptionLabelForCaseRef($caseReferenceId, ?IpdDetail $ipd, ?OpdDetail $opd): string
    {
        if (empty($caseReferenceId)) {
            return $ipd->ipd_no ?? $opd->opd_no ?? '—';
        }

        $ipdRx = IpdPrescription::find($caseReferenceId);
        if ($ipdRx) {
            return $ipdRx->prescription_number ?: ('IPD-RX-'.$ipdRx->id);
        }

        $opdRx = OpdPrescription::find($caseReferenceId);
        if ($opdRx) {
            return $opdRx->prescription_number ?: ('OPD-RX-'.$opdRx->id);
        }

        $opdVisit = OpdDetail::find($caseReferenceId);
        if ($opdVisit) {
            $latest = OpdPrescription::where('opd_id', $opdVisit->id)
                ->orderByDesc('id')
                ->value('prescription_number');

            return $latest ?: ($opdVisit->opd_no ?: 'OPD#'.$opdVisit->id);
        }

        return (string) $caseReferenceId;
    }

    protected function paidAgainstPathology(int $billId, ?string $excludeReceiptNo = null): float
    {
        return $this->netPaid(fn ($q) => $q->where('pathology_billing_id', $billId), $excludeReceiptNo);
    }

    protected function paidAgainstRadiology(int $billId, ?string $excludeReceiptNo = null): float
    {
        return $this->netPaid(fn ($q) => $q->where('radiology_billing_id', $billId), $excludeReceiptNo);
    }

    protected function paidAgainstIpdCharge(int $chargeId, ?string $excludeReceiptNo = null): float
    {
        return $this->netPaid(function ($q) use ($chargeId) {
            if (Schema::hasColumn('transactions', 'ipd_charge_id')) {
                $q->where('ipd_charge_id', $chargeId);
            } else {
                // Fallback until column is added: bill_id + note marker.
                $q->where('bill_id', $chargeId)
                    ->where('note', 'like', '%[ipd_charge:'.$chargeId.']%');
            }
        }, $excludeReceiptNo);
    }

    /**
     * @param  callable(\Illuminate\Database\Eloquent\Builder):void  $constrain
     */
    protected function netPaid(callable $constrain, ?string $excludeReceiptNo = null): float
    {
        $query = Transaction::query()
            ->whereNotNull('receipt_no')
            ->where('type', 'payment');
        if ($excludeReceiptNo) {
            $query->where('receipt_no', '!=', $excludeReceiptNo);
        }
        $constrain($query);

        $rows = $query->get(['amount', 'receipt_type']);
        $net = 0.0;
        foreach ($rows as $row) {
            $amt = abs((float) $row->amount);
            if (strcasecmp((string) $row->receipt_type, 'Refund') === 0) {
                $net -= $amt;
            } else {
                $net += $amt;
            }
        }

        return round($net, 2);
    }
}
