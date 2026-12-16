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
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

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
     *
     * @param  list<string>  $keys  e.g. ["pathology:12","radiology:3","ipd_charge:9"]
     * @return list<array{type:string,id:int,amount:float,label:string,receipt_type_hint:string,case_reference_id:mixed}>
     */
    public function resolveSelectedKeys(
        array $keys,
        ?int $patientId,
        ?int $ipdId,
        ?int $opdId,
        bool $forRefund = false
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
            if ($forRefund) {
                // Refund only against what was already receipted for this bill.
                $amount = (float) ($row['paid_amount'] ?? 0);
            } else {
                // Pay only remaining balance — never re-pay settled bills.
                $amount = (float) ($row['balance'] ?? 0);
            }
            if ($amount <= 0) {
                continue;
            }
            $resolved[] = [
                'type' => $row['type'],
                'id' => (int) $row['id'],
                'amount' => round($amount, 2),
                'label' => $row['bill_no'].' '.$row['description'],
                'receipt_type_hint' => $row['receipt_type_hint'] ?? 'Current',
                'case_reference_id' => $row['case_reference_id'] ?? null,
            ];
        }

        return $resolved;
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

    protected function paidAgainstPathology(int $billId): float
    {
        return $this->netPaid(fn ($q) => $q->where('pathology_billing_id', $billId));
    }

    protected function paidAgainstRadiology(int $billId): float
    {
        return $this->netPaid(fn ($q) => $q->where('radiology_billing_id', $billId));
    }

    protected function paidAgainstIpdCharge(int $chargeId): float
    {
        return $this->netPaid(function ($q) use ($chargeId) {
            if (Schema::hasColumn('transactions', 'ipd_charge_id')) {
                $q->where('ipd_charge_id', $chargeId);
            } else {
                // Fallback until column is added: bill_id + note marker.
                $q->where('bill_id', $chargeId)
                    ->where('note', 'like', '%[ipd_charge:'.$chargeId.']%');
            }
        });
    }

    /**
     * @param  callable(\Illuminate\Database\Eloquent\Builder):void  $constrain
     */
    protected function netPaid(callable $constrain): float
    {
        $query = Transaction::query()
            ->whereNotNull('receipt_no')
            ->where('type', 'payment');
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
