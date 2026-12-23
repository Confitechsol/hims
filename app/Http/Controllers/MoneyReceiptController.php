<?php

namespace App\Http\Controllers;

use App\Models\Transaction;
use App\Models\IpdDetail;
use App\Models\OpdDetail;
use App\Models\OpdPrescription;
use App\Models\IpdPrescription;
use App\Models\Patient;
use App\Models\Hospital;
use App\Models\User;
use App\Services\MoneyReceiptBillService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;

class MoneyReceiptController extends Controller
{
    /**
     * Display list of money receipts
     */
    public function index(Request $request)
    {
        $perPage = (int) $request->input('perPage', 25);
        if ($perPage <= 0) {
            $perPage = 25;
        }

        // One list row per receipt_no (multi-bill lines share a number).
        $representativeIds = Transaction::query()
            ->whereNotNull('receipt_no')
            ->where('type', 'payment')
            ->selectRaw('MIN(id) as id')
            ->groupBy('receipt_no');

        $query = Transaction::with(['patient', 'ipd', 'receiver'])
            ->whereIn('id', $representativeIds)
            ->orderBy('payment_date', 'desc')
            ->orderBy('receipt_no', 'desc');

        // Filter by receipt type
        if ($request->has('receipt_type') && $request->receipt_type != '') {
            $query->where('receipt_type', $request->receipt_type);
        }

        // Filter by date range
        if ($request->has('date_from') && $request->date_from) {
            $query->whereDate('payment_date', '>=', $request->date_from);
        }
        if ($request->has('date_to') && $request->date_to) {
            $query->whereDate('payment_date', '<=', $request->date_to);
        }

        // Search by receipt no, patient name, phone, final bill no
        if ($request->has('search') && $request->search != '') {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('receipt_no', 'LIKE', "%{$search}%")
                  ->orWhere('final_bill_no', 'LIKE', "%{$search}%")
                  ->orWhere('slip_no', 'LIKE', "%{$search}%")
                  ->orWhere('booking_no', 'LIKE', "%{$search}%")
                  ->orWhereHas('patient', function($subQ) use ($search) {
                      $subQ->where('patient_name', 'LIKE', "%{$search}%")
                           ->orWhere('mobileno', 'LIKE', "%{$search}%");
                  });
            });
        }

        $receipts = $query->paginate($perPage);

        // Attach summed totals across sibling lines for display.
        $receipts->getCollection()->transform(function (Transaction $receipt) {
            $totals = Transaction::totalsForReceiptNo($receipt->receipt_no);
            $receipt->setAttribute('receipt_amount_total', $totals['amount']);
            $receipt->setAttribute('receipt_discount_total', $totals['discount']);
            $receipt->setAttribute('receipt_tds_total', $totals['tds']);
            $receipt->setAttribute('receipt_final_total', $totals['final']);
            $receipt->setAttribute('receipt_line_count', $totals['line_count']);

            return $receipt;
        });

        $receiptTypes = [
            'Current',
            'Patient Due',
            'Corporate Due',
            'In Admissible',
            'Booking',
            'Refund',
            'OPD Doctor Consultation',
            'OPD Pathology',
            'OPD Radiology',
            'IPD Pathology',
            'IPD Radiology',
            'IPD Pharmacy',
            'EXTRA BED CHARGES',
            'EXTRA PLATE CHARGES',
            'DISPOSABLE CHARGES',
            'Dialysis',
        ];

        return view('admin.money-receipt.index', compact('receipts', 'perPage', 'receiptTypes'));
    }

    /**
     * Show form for creating new money receipt
     */
    public function create(Request $request)
    {
        $selectedPatient = $request->filled('patient_id')
            ? Patient::find($request->input('patient_id'))
            : null;
        $selectedOpd = $request->filled('opd_id') && $selectedPatient
            ? OpdDetail::where('id', $request->input('opd_id'))
                ->where('patient_id', $selectedPatient->id)
                ->first()
            : null;

        $receiptTypes = [
            'Current',
            'Patient Due',
            'Corporate Due',
            'In Admissible',
            'Booking',
            'Refund',
            'OPD Doctor Consultation',
            'OPD Pathology',
            'OPD Radiology',
            'IPD Pathology',
            'IPD Radiology',
            'IPD Pharmacy',
            'EXTRA BED CHARGES',
            'EXTRA PLATE CHARGES',
            'DISPOSABLE CHARGES',
            'Dialysis',
            'REG.FEES',
            'REG.FEES+OPD Doctor Consultation',

        ];
        $paymentModes = ['Cash', 'Cheque', 'Card', 'UPI', 'Online', 'Transfer to Bank Account', 'Other'];
        
        // Get the next receipt number (latest + 1) for display
        $nextReceiptNo = Transaction::generateReceiptNo(now());
        
        return view('admin.money-receipt.create', compact(
            'receiptTypes',
            'paymentModes',
            'nextReceiptNo',
            'selectedPatient',
            'selectedOpd'
        ));
    }

    /**
     * Store a newly created money receipt
     */
    public function store(Request $request)
    {
        $request->validate([
            'payment_date' => 'required|date',
            'receipt_type' => 'required|in:Current,Patient Due,Corporate Due,In Admissible,Booking,Refund,OPD Doctor Consultation,OPD Pathology,OPD Radiology,IPD Pathology,IPD Radiology,IPD Pharmacy,EXTRA BED CHARGES,EXTRA PLATE CHARGES,DISPOSABLE CHARGES,Dialysis,REG.FEES,REG.FEES+OPD Doctor Consultation',
            'amount' => 'required|numeric|min:0.01',
            'discount' => 'nullable|numeric|min:0',
            'payment_mode' => 'required|string',
            'patient_id' => 'nullable|integer|exists:patients,id',
            'ipd_id' => 'nullable|integer|exists:ipd_details,id',
            'opd_id' => 'nullable|integer|exists:opd_details,id',
            'final_bill_no' => 'nullable|string',
            'selected_bill_keys' => 'nullable|array',
            'selected_bill_keys.*' => 'string',
            'selected_bill_amounts' => 'nullable|array',
            'selected_bill_amounts.*' => 'nullable|numeric|min:0.01',
        ]);

        // Generate receipt number based on payment date (financial year)
        $paymentDate = $request->payment_date ?? now();
        $receiptNo = Transaction::generateReceiptNo($paymentDate);

        // Determine if this is an OPD or IPD receipt type
        $isOpdReceiptType = in_array($request->receipt_type, ['OPD Doctor Consultation', 'OPD Pathology', 'OPD Radiology'], true);
        $isIpdReceiptType = in_array($request->receipt_type, ['IPD Pathology', 'IPD Radiology', 'IPD Pharmacy'], true);

        // Get IPD/OPD and final bill number
        $ipd = null;
        $opd = null;
        $finalBillNo = $request->final_bill_no;
        
        if ($request->ipd_id) {
            $ipd = IpdDetail::find($request->ipd_id);
            $finalBillNo = $ipd ? $ipd->ipd_no : $finalBillNo;
        } elseif ($request->opd_id) {
            $opd = OpdDetail::find($request->opd_id);
            $finalBillNo = $opd ? $opd->opd_no : $finalBillNo;
        } elseif ($finalBillNo) {
            // Try IPD first
            $ipd = IpdDetail::where('ipd_no', $finalBillNo)->first();
            if (!$ipd) {
                // Try OPD
                $opd = OpdDetail::where('opd_no', $finalBillNo)->first();
            }
        }

        // Patient Due stays IPD-linked (existing behaviour). Refund allows IPD or OPD.
        if ($request->receipt_type === 'Patient Due' && ! $ipd) {
            return redirect()->back()
                ->withInput()
                ->withErrors(['final_bill_no' => 'For Receipt Type "Patient Due", an IPD / Final Bill must be selected.']);
        }
        if ($request->receipt_type === 'Refund' && ! $ipd && ! $opd) {
            return redirect()->back()
                ->withInput()
                ->withErrors(['final_bill_no' => 'For Receipt Type "Refund", an IPD or OPD record must be selected.']);
        }

        // For OPD receipt types, require OPD linkage
        if ($isOpdReceiptType && !$opd && !$request->opd_id) {
            return redirect()->back()
                ->withInput()
                ->withErrors(['final_bill_no' => 'For Receipt Type "' . $request->receipt_type . '", an OPD record must be selected.']);
        }

        // For IPD receipt types (Pathology/Radiology/Pharmacy), require IPD linkage
        if ($isIpdReceiptType && !$ipd && !$request->ipd_id) {
            return redirect()->back()
                ->withInput()
                ->withErrors(['final_bill_no' => 'For Receipt Type "' . $request->receipt_type . '", an IPD record must be selected.']);
        }

        // Get hospital and branch IDs
        $hospitalId = '1';
        $branchId = '1';
        if ($ipd) {
            $hospitalId = $ipd->hospital_id ?? '1';
            $branchId = $ipd->branch_id ?? '1';
        } elseif ($opd) {
            $hospitalId = $opd->hospital_id ?? '1';
            $branchId = $opd->branch_id ?? '1';
        }

        // Determine patient_id
        $patientId = $request->patient_id;
        if (!$patientId && $ipd) {
            $patientId = $ipd->patient_id;
        } elseif (!$patientId && $opd) {
            $patientId = $opd->patient_id;
        }

        // Section: IPD linkage / Patient Due / IPD-typed receipts → ipd.
        // OPD Refund (and other OPD receipts) → opd — do not force Refund onto ipd.
        $section = $this->resolveReceiptSection(
            $request->receipt_type,
            $ipd,
            $opd,
            $isIpdReceiptType,
            $isOpdReceiptType
        );

        $selectedKeys = array_values(array_filter((array) $request->input('selected_bill_keys', [])));
        $isRefund = strcasecmp((string) $request->receipt_type, 'Refund') === 0;
        $selectedBills = [];
        $remarks = $request->remarks;
        if (! empty($selectedKeys)) {
            $postedAmounts = (array) $request->input('selected_bill_amounts', []);
            foreach ($selectedKeys as $selectedKey) {
                if (! array_key_exists($selectedKey, $postedAmounts) || $postedAmounts[$selectedKey] === null || $postedAmounts[$selectedKey] === '') {
                    return redirect()->back()
                        ->withInput()
                        ->withErrors(['selected_bill_keys' => 'Enter the collect amount for each selected bill.']);
                }
            }
            try {
                $selectedBills = app(MoneyReceiptBillService::class)->resolveSelectedKeys(
                    $selectedKeys,
                    $patientId ? (int) $patientId : null,
                    $ipd?->id,
                    $opd?->id,
                    $isRefund,
                    $postedAmounts
                );
            } catch (\InvalidArgumentException $e) {
                return redirect()->back()
                    ->withInput()
                    ->withErrors(['selected_bill_keys' => $e->getMessage()]);
            }
            if (empty($selectedBills)) {
                return redirect()->back()
                    ->withInput()
                    ->withErrors(['selected_bill_keys' => 'Selected bills are invalid or have no payable/refundable balance.']);
            }

            $allocatedTotal = round(array_sum(array_column($selectedBills, 'amount')), 2);
            if (abs(round((float) $request->amount, 2) - $allocatedTotal) > 0.009) {
                return redirect()->back()
                    ->withInput()
                    ->withErrors(['amount' => 'Receipt amount must equal the total allocated across the selected bills ('.number_format($allocatedTotal, 2).').']);
            }
            $headerDiscountCheck = (float) ($request->discount ?? 0);
            $headerTdsCheck = (float) ($request->tds ?? 0);
            if (($headerDiscountCheck + $headerTdsCheck) - $allocatedTotal > 0.009) {
                return redirect()->back()
                    ->withInput()
                    ->withErrors(['discount' => 'Discount and TDS cannot exceed the allocated receipt amount.']);
            }
            if (! $isRefund && ($remarks === null || trim((string) $remarks) === '')) {
                $isPartialAllocation = false;
                foreach ($selectedBills as $bill) {
                    if (($bill['amount'] + 0.009) < (float) ($bill['limit'] ?? $bill['amount'])) {
                        $isPartialAllocation = true;
                        break;
                    }
                }
                $remarks = $isPartialAllocation ? 'Partial Payment' : 'Full Payment';
            }
        }

        $basePayload = [
            'hospital_id' => $hospitalId,
            'branch_id' => $branchId,
            'receipt_no' => $receiptNo,
            'receipt_type' => $request->receipt_type,
            'slip_no' => $request->slip_no ?? null,
            'booking_no' => $request->booking_no ?? null,
            'final_bill_no' => $finalBillNo,
            'paid_by' => $request->paid_by ?? null,
            'narration' => $request->narration ?? null,
            'remarks' => $remarks ?? null,
            'bank_name' => $request->bank_name ?? null,
            'payment_date' => $request->payment_date ?? now(),
            'payment_mode' => $request->payment_mode,
            'cheque_no' => $request->cheque_no ?? null,
            'cheque_date' => $request->cheque_date ?? null,
            'payment_reference' => $request->payment_reference ?? null,
            'patient_id' => $patientId,
            'ipd_id' => $ipd ? $ipd->id : null,
            'opd_id' => $opd ? $opd->id : null,
            'type' => 'payment',
            'section' => $section,
            'received_by' => Auth::id(),
            'created_at' => now(),
        ];

        // For Refund receipts we keep amount positive; IpdBillingController subtracts Refunds.

        $receipt = null;
        if (! empty($selectedBills)) {
            $headerDiscount = (float) ($request->discount ?? 0);
            $headerTds = (float) ($request->tds ?? 0);
            $headerNote = trim((string) ($request->note ?? ''));

            DB::transaction(function () use (
                &$receipt,
                $selectedBills,
                $basePayload,
                $headerDiscount,
                $headerTds,
                $headerNote,
                $request
            ) {
                // Line amounts are authoritative. Pathology/radiology may be partial; IPD charges stay at full balance.
                foreach ($selectedBills as $index => $bill) {
                    $lineAmount = round((float) $bill['amount'], 2);
                    if ($lineAmount <= 0) {
                        continue;
                    }

                    $payload = $basePayload;
                    $payload['amount'] = $lineAmount;
                    $payload['discount'] = $index === 0 ? $headerDiscount : 0;
                    $payload['tds'] = $index === 0 ? $headerTds : 0;
                    $payload['pathology_billing_id'] = null;
                    $payload['radiology_billing_id'] = null;
                    $payload['bill_id'] = null;
                    $payload['case_reference_id'] = $bill['case_reference_id'] ?? null;

                    $noteParts = [];
                    if ($headerNote !== '') {
                        $noteParts[] = $headerNote;
                    }
                    $noteParts[] = 'Bill: '.$bill['label'];

                    if ($bill['type'] === 'pathology') {
                        $payload['pathology_billing_id'] = $bill['id'];
                        if (in_array($request->receipt_type, ['Current', 'Booking'], true)) {
                            $payload['receipt_type'] = $bill['receipt_type_hint'];
                        }
                    } elseif ($bill['type'] === 'radiology') {
                        $payload['radiology_billing_id'] = $bill['id'];
                        if (in_array($request->receipt_type, ['Current', 'Booking'], true)) {
                            $payload['receipt_type'] = $bill['receipt_type_hint'];
                        }
                    } elseif ($bill['type'] === 'ipd_charge') {
                        if (Schema::hasColumn('transactions', 'ipd_charge_id')) {
                            $payload['ipd_charge_id'] = $bill['id'];
                        } else {
                            $payload['bill_id'] = $bill['id'];
                            $noteParts[] = '[ipd_charge:'.$bill['id'].']';
                        }
                    }

                    $payload['note'] = implode(' | ', $noteParts);
                    $created = Transaction::create($payload);
                    $this->linkBillTransactionId($bill['type'], (int) $bill['id'], (int) $created->id);
                    if ($receipt === null) {
                        $receipt = $created;
                    }
                }
            });
        } else {
            $receipt = Transaction::create(array_merge($basePayload, [
                'tds' => (float) ($request->tds ?? 0),
                'amount' => $request->amount,
                'discount' => (float) ($request->discount ?? 0),
                'note' => $request->note ?? null,
            ]));
        }

        if (! $receipt) {
            return redirect()->back()
                ->withInput()
                ->withErrors(['amount' => 'Unable to create receipt from the selected bills.']);
        }

        if (in_array($request->receipt_type, ['REG.FEES', 'REG.FEES+OPD Doctor Consultation'], true)) {
            return redirect()->route('money-receipt.print', $receipt->id);
        }

        $billCount = count($selectedBills);
        $msg = 'Money Receipt created successfully. Receipt No: '.$receiptNo;
        if ($billCount > 0) {
            $msg .= ' ('.$billCount.' bill line'.($billCount > 1 ? 's' : '').')';
        }

        return redirect()->route('money-receipt.index')
            ->with('success', $msg);
    }

    /**
     * Display the specified money receipt
     */
    public function show($id)
    {
        $receipt = Transaction::with(['patient', 'ipd', 'opd', 'receiver', 'ipd.duePatientPartyDoctor'])
            ->whereNotNull('receipt_no')
            ->findOrFail($id);

        $receiptLines = Transaction::linesForReceiptNo($receipt->receipt_no)
            ->with(['pathologyBilling', 'radiologyBilling'])
            ->get();
        $receiptTotals = Transaction::totalsForReceiptNo($receipt->receipt_no);
        $hospital = Hospital::first();
        $billStatuses = app(MoneyReceiptBillService::class)->statusForLines($receiptLines);

        return view('admin.money-receipt.show', compact('receipt', 'hospital', 'receiptLines', 'receiptTotals', 'billStatuses'));
    }

    /**
     * Show form for editing money receipt
     */
    public function edit($id)
    {
        $receipt = Transaction::with(['patient', 'ipd', 'opd'])
            ->whereNotNull('receipt_no')
            ->findOrFail($id);

        $receiptLines = Transaction::linesForReceiptNo($receipt->receipt_no)->get();
        $receiptTotals = Transaction::totalsForReceiptNo($receipt->receipt_no);
        $isRefundEdit = strcasecmp((string) $receipt->receipt_type, 'Refund') === 0;
        $billService = app(MoneyReceiptBillService::class);
        $lineLimits = [];
        foreach ($receiptLines as $line) {
            $lineLimits[$line->id] = $billService->editableLimitForLine($line, $isRefundEdit);
        }
        $billStatuses = $billService->statusForLines($receiptLines);

        $receiptTypes = [
            'Current',
            'Patient Due',
            'Corporate Due',
            'In Admissible',
            'Booking',
            'Refund',
            'OPD Doctor Consultation',
            'OPD Pathology',
            'OPD Radiology',
            'IPD Pathology',
            'IPD Radiology',
            'IPD Pharmacy',
            'EXTRA BED CHARGES',
            'EXTRA PLATE CHARGES',
            'DISPOSABLE CHARGES',
            'Dialysis',
            'REG.FEES',
            'REG.FEES+OPD Doctor Consultation',
        ];
        $paymentModes = ['Cash', 'Cheque', 'Card', 'UPI', 'Online', 'Transfer to Bank Account', 'Other'];

        return view('admin.money-receipt.edit', compact('receipt', 'receiptTypes', 'paymentModes', 'receiptLines', 'receiptTotals', 'lineLimits', 'billStatuses'));
    }

    /**
     * Update the specified money receipt
     */
    public function update(Request $request, $id)
    {
        $receipt = Transaction::whereNotNull('receipt_no')->findOrFail($id);

        $request->validate([
            'payment_date' => 'required|date',
            'receipt_type' => 'required|in:Current,Patient Due,Corporate Due,In Admissible,Booking,Refund,OPD Doctor Consultation,OPD Pathology,OPD Radiology,IPD Pathology,IPD Radiology,IPD Pharmacy,EXTRA BED CHARGES,EXTRA PLATE CHARGES,DISPOSABLE CHARGES,Dialysis,REG.FEES,REG.FEES+OPD Doctor Consultation',
            'amount' => 'required|numeric|min:0.01',
            'discount' => 'nullable|numeric|min:0',
            'payment_mode' => 'required|string',
            'patient_id' => 'nullable|integer|exists:patients,id',
            'ipd_id' => 'nullable|integer|exists:ipd_details,id',
            'opd_id' => 'nullable|integer|exists:opd_details,id',
            'final_bill_no' => 'nullable|string',
            'line_amounts' => 'nullable|array',
            'line_amounts.*' => 'nullable|numeric|min:0.01',
        ]);

        // Determine if this is an OPD or IPD receipt type
        $isOpdReceiptType = in_array($request->receipt_type, ['OPD Doctor Consultation', 'OPD Pathology', 'OPD Radiology'], true);
        $isIpdReceiptType = in_array($request->receipt_type, ['IPD Pathology', 'IPD Radiology', 'IPD Pharmacy'], true);

        // Get IPD/OPD and final bill number
        $ipd = null;
        $opd = null;
        $finalBillNo = $request->final_bill_no;
        
        if ($request->ipd_id) {
            $ipd = IpdDetail::find($request->ipd_id);
            $finalBillNo = $ipd ? $ipd->ipd_no : $finalBillNo;
        } elseif ($request->opd_id) {
            $opd = OpdDetail::find($request->opd_id);
            $finalBillNo = $opd ? $opd->opd_no : $finalBillNo;
        } elseif ($finalBillNo) {
            // Try IPD first
            $ipd = IpdDetail::where('ipd_no', $finalBillNo)->first();
            if (!$ipd) {
                // Try OPD
                $opd = OpdDetail::where('opd_no', $finalBillNo)->first();
            }
        }

        // Patient Due stays IPD-linked. Refund allows IPD or OPD.
        if ($request->receipt_type === 'Patient Due' && ! $ipd) {
            return redirect()->back()
                ->withInput()
                ->withErrors(['final_bill_no' => 'For Receipt Type "Patient Due", an IPD / Final Bill must be selected.']);
        }
        if ($request->receipt_type === 'Refund' && ! $ipd && ! $opd) {
            return redirect()->back()
                ->withInput()
                ->withErrors(['final_bill_no' => 'For Receipt Type "Refund", an IPD or OPD record must be selected.']);
        }

        // Determine patient_id
        $patientId = $request->patient_id;
        if (!$patientId && $ipd) {
            $patientId = $ipd->patient_id;
        } elseif (!$patientId && $opd) {
            $patientId = $opd->patient_id;
        }

        $section = $this->resolveReceiptSection(
            $request->receipt_type,
            $ipd,
            $opd,
            $isIpdReceiptType,
            $isOpdReceiptType
        );

        $siblingLines = Transaction::linesForReceiptNo($receipt->receipt_no)->orderBy('id')->get();
        $oldTotals = Transaction::totalsForReceiptNo($receipt->receipt_no);
        $newAmount = round((float) $request->amount, 2);
        $newDiscount = (float) ($request->discount ?? 0);
        $newTds = (float) ($request->tds ?? 0);
        $postedLineAmounts = (array) $request->input('line_amounts', []);
        $hasLinkedBills = $siblingLines->contains(function ($line) {
            return $line->pathology_billing_id || $line->radiology_billing_id || ! empty($line->ipd_charge_id);
        });
        $isRefundUpdate = strcasecmp((string) $request->receipt_type, 'Refund') === 0
            || strcasecmp((string) $receipt->receipt_type, 'Refund') === 0;
        $billService = app(MoneyReceiptBillService::class);
        $resolvedLineAmounts = [];

        if ($hasLinkedBills) {
            foreach ($siblingLines as $line) {
                $allowsPartial = (bool) ($line->pathology_billing_id || $line->radiology_billing_id);
                $limit = $billService->editableLimitForLine($line, $isRefundUpdate);
                if (array_key_exists($line->id, $postedLineAmounts) || array_key_exists((string) $line->id, $postedLineAmounts)) {
                    $requested = round((float) ($postedLineAmounts[$line->id] ?? $postedLineAmounts[(string) $line->id]), 2);
                } elseif ($allowsPartial) {
                    $requested = round((float) $line->amount, 2);
                } else {
                    $requested = round((float) $line->amount, 2);
                }
                if (! $allowsPartial && ($line->pathology_billing_id || $line->radiology_billing_id || ! empty($line->ipd_charge_id))) {
                    // IPD charge lines stay within the remaining bill amount; they are not split as a part payment.
                    $requested = min($requested, $limit > 0 ? $limit : $requested);
                }
                if ($requested <= 0) {
                    return redirect()->back()
                        ->withInput()
                        ->withErrors(['amount' => 'Each linked bill amount must be greater than zero.']);
                }
                if ($limit > 0 && $requested - $limit > 0.009) {
                    return redirect()->back()
                        ->withInput()
                        ->withErrors(['amount' => 'Amount '.number_format($requested, 2).' exceeds the allowed limit of '.number_format($limit, 2).' for a linked bill.']);
                }
                $resolvedLineAmounts[$line->id] = $requested;
            }
            $newAmount = round(array_sum($resolvedLineAmounts), 2);
        }

        $scale = (! $hasLinkedBills && $oldTotals['amount'] > 0 && abs($newAmount - $oldTotals['amount']) > 0.009)
            ? ($newAmount / $oldTotals['amount'])
            : 1.0;

        $shared = [
            'receipt_type' => $request->receipt_type,
            'slip_no' => $request->slip_no ?? null,
            'booking_no' => $request->booking_no ?? null,
            'final_bill_no' => $finalBillNo,
            'paid_by' => $request->paid_by ?? null,
            'narration' => $request->narration ?? null,
            'remarks' => $request->remarks ?? null,
            'bank_name' => $request->bank_name ?? null,
            'payment_date' => $request->payment_date ?? now(),
            'payment_mode' => $request->payment_mode,
            'cheque_no' => $request->cheque_no ?? null,
            'cheque_date' => $request->cheque_date ?? null,
            'payment_reference' => $request->payment_reference ?? null,
            'patient_id' => $patientId,
            'ipd_id' => $ipd ? $ipd->id : null,
            'opd_id' => $opd ? $opd->id : null,
            'section' => $section,
        ];

        DB::transaction(function () use (
            $siblingLines,
            $shared,
            $scale,
            $newDiscount,
            $newTds,
            $request,
            $resolvedLineAmounts
        ) {
            foreach ($siblingLines as $index => $line) {
                $payload = $shared;
                $payload['amount'] = array_key_exists($line->id, $resolvedLineAmounts)
                    ? $resolvedLineAmounts[$line->id]
                    : round(((float) $line->amount) * $scale, 2);
                // Keep discount/TDS on first line only (same as create).
                $payload['discount'] = $index === 0 ? $newDiscount : 0;
                $payload['tds'] = $index === 0 ? $newTds : 0;
                if ($siblingLines->count() === 1) {
                    $payload['note'] = $request->note ?? null;
                }
                $line->update($payload);
            }
        });

        if (in_array($request->receipt_type, ['REG.FEES', 'REG.FEES+OPD Doctor Consultation'], true)) {
            return redirect()->route('money-receipt.print', $receipt->id);
        }

        return redirect()->route('money-receipt.index')
            ->with('success', 'Money Receipt updated successfully.');
    }

    /**
     * Remove the specified money receipt
     */
    public function destroy($id)
    {
        $receipt = Transaction::whereNotNull('receipt_no')->findOrFail($id);
        $receiptNo = $receipt->receipt_no;
        $deleted = Transaction::linesForReceiptNo($receiptNo)->delete();

        return redirect()->route('money-receipt.index')
            ->with('success', 'Money Receipt '.$receiptNo.' deleted successfully'
                .($deleted > 1 ? ' ('.$deleted.' lines)' : '').'.');
    }

    /**
     * Print money receipt as PDF
     */
    public function print($id)
    {
        $receipt = Transaction::with([
            'patient', 
            'ipd', 
            'opd',
            'ipd.doctor',
            'ipd.duePatientPartyDoctor',
            'receiver'
        ])
            ->whereNotNull('receipt_no')
            ->findOrFail($id);

        $receiptLines = Transaction::linesForReceiptNo($receipt->receipt_no)
            ->with(['pathologyBilling', 'radiologyBilling'])
            ->get();
        $receiptTotals = Transaction::totalsForReceiptNo($receipt->receipt_no);
        // Expose aggregated totals on the primary row for the print template.
        $receipt->setAttribute('amount', $receiptTotals['amount']);
        $receipt->setAttribute('discount', $receiptTotals['discount']);
        $receipt->setAttribute('tds', $receiptTotals['tds']);

        $hospital = Hospital::first();
        $billService = app(MoneyReceiptBillService::class);
        $isPartPayment = $billService->isPartPaymentReceipt($receiptLines);
        $partPaymentItems = [];
        $partPaymentBillTotal = 0.0;
        $partPaymentLetterhead = 'opd';
        $opdPartPaymentAddress = '13 Lala Lajpat Rai Sarani (Elgin Road), Kolkata - 700020';

        $isRegistrationReceipt = in_array($receipt->receipt_type, ['REG.FEES', 'REG.FEES+OPD Doctor Consultation'], true);
        if ($isRegistrationReceipt) {
            $view = 'admin.money-receipt.registration-print';
        } elseif ($isPartPayment) {
            $printData = $billService->partPaymentPrintItems($receiptLines);
            $partPaymentItems = $printData['items'];
            $partPaymentBillTotal = $printData['bill_total'];
            // IPD keeps the existing hospital letterhead. OPD part payment uses the clinic receipt layout.
            $partPaymentLetterhead = $receipt->ipd_id ? 'ipd' : 'opd';
            $view = 'admin.money-receipt.part-payment-print';
        } else {
            $view = 'admin.money-receipt.print';
        }

        $pdf = Pdf::loadView($view, compact(
            'receipt',
            'hospital',
            'receiptLines',
            'receiptTotals',
            'partPaymentItems',
            'partPaymentBillTotal',
            'partPaymentLetterhead',
            'opdPartPaymentAddress'
        ));
        $pdf->setPaper('a4', 'portrait');

        $isRefund = strcasecmp($receipt->receipt_type ?? '', 'Refund') === 0;
        $baseName = $isRefund ? 'Refund_Receipt_' : 'Money_Receipt_';
        $fileName = $baseName . $receipt->receipt_no . '.pdf';

        if ($isRegistrationReceipt || $isPartPayment) {
            return $pdf->stream($fileName);
        }

        return $pdf->download($fileName);
    }

    /**
     * Resolve ledger section for a money/refund receipt.
     */
    private function resolveReceiptSection(
        string $receiptType,
        $ipd,
        $opd,
        bool $isIpdReceiptType,
        bool $isOpdReceiptType
    ): string {
        // IPD visit / IPD-typed receipts / Patient Due → ipd (keeps final-bill payments working).
        if ($ipd || $isIpdReceiptType || $receiptType === 'Patient Due') {
            return 'ipd';
        }
        // OPD visit / OPD-typed receipts / OPD-only Refund → opd.
        if ($opd || $isOpdReceiptType || $receiptType === 'Refund') {
            return 'opd';
        }

        return 'money_receipt';
    }

    /**
     * Keep legacy bill.transaction_id in sync when a receipt line is created.
     */
    private function linkBillTransactionId(string $type, int $billId, int $transactionId): void
    {
        try {
            if ($type === 'pathology') {
                DB::table('pathology_billing')->where('id', $billId)->update(['transaction_id' => $transactionId]);
            } elseif ($type === 'radiology') {
                DB::table('radiology_billing')->where('id', $billId)->update(['transaction_id' => $transactionId]);
            }
        } catch (\Throwable $e) {
            \Log::warning('Failed to set bill transaction_id after money receipt', [
                'type' => $type,
                'bill_id' => $billId,
                'transaction_id' => $transactionId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * API: Pathology / Radiology / IPD charge bills for Money/Refund multi-select.
     */
    public function getSelectableBills(Request $request)
    {
        try {
            $patientId = $request->filled('patient_id') ? (int) $request->patient_id : null;
            $ipdId = $request->filled('ipd_id') ? (int) $request->ipd_id : null;
            $opdId = $request->filled('opd_id') ? (int) $request->opd_id : null;

            if (! $patientId && ! $ipdId && ! $opdId) {
                return response()->json(['data' => [], 'message' => 'Select a patient / IPD / OPD first.']);
            }

            $bills = app(MoneyReceiptBillService::class)->listForVisit($patientId, $ipdId, $opdId);

            return response()->json([
                'data' => $bills,
                'counts' => [
                    'pathology' => collect($bills)->where('type', 'pathology')->count(),
                    'radiology' => collect($bills)->where('type', 'radiology')->count(),
                    'ipd_charge' => collect($bills)->where('type', 'ipd_charge')->count(),
                ],
            ]);
        } catch (\Throwable $e) {
            \Log::error('Selectable bills failed', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'data' => [],
                'error' => 'Unable to load bills',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * API: Search IPD by final bill number
     */
    public function searchIpd(Request $request)
    {
        try {
            $search = $request->get('search', '');
            
            $query = IpdDetail::with(['patient', 'doctor']);
            
            if (!empty($search)) {
                $query->where(function($q) use ($search) {
                    $q->where('ipd_no', 'LIKE', "%{$search}%")
                      ->orWhereHas('patient', function($subQ) use ($search) {
                          $subQ->where('patient_name', 'LIKE', "%{$search}%")
                               ->orWhere('mobileno', 'LIKE', "%{$search}%");
                      });
                });
            }

            $ipds = $query->orderBy('date', 'desc')->limit(50)->get();

            $data = $ipds->map(function($ipd) {
                return [
                    'id' => $ipd->id,
                    'ipd_no' => $ipd->ipd_no ?? 'N/A',
                    'patient_name' => $ipd->patient->patient_name ?? 'N/A',
                    'patient_id' => $ipd->patient_id,
                    'phone' => $ipd->patient->mobileno ?? '',
                    'display_text' => ($ipd->ipd_no ?? 'N/A') . ' - ' . ($ipd->patient->patient_name ?? 'N/A'),
                ];
            });

            return response()->json(['data' => $data]);
        } catch (\Exception $e) {
            \Log::error('Search IPD failed', ['error' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
            return response()->json([
                'data' => [],
                'error' => 'An error occurred while searching for IPD records',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * API: Search patient (by IPD/OPD number, patient name, phone)
     */
    public function searchPatient(Request $request)
    {
        try {
            $search = $request->get('search', '');
            
            // Log for debugging
            \Log::info('Patient search called', ['search' => $search]);
            
            $results = [];
            
            if (!empty($search) && strlen($search) >= 2) {
                // Escape special characters for LIKE query
                $searchEscaped = str_replace(['%', '_'], ['\%', '\_'], $search);
                
                // Search IPD patients
                try {
                    $ipds = IpdDetail::with('patient')
                        ->where(function($q) use ($searchEscaped) {
                            $q->where('ipd_no', 'LIKE', "%{$searchEscaped}%")
                              ->orWhereHas('patient', function($subQ) use ($searchEscaped) {
                                  $subQ->where('patient_name', 'LIKE', "%{$searchEscaped}%")
                                       ->orWhere('mobileno', 'LIKE', "%{$searchEscaped}%");
                              });
                        })
                        ->orderBy('date', 'desc')
                        ->limit(50)
                        ->get();
                    
                    foreach ($ipds as $ipd) {
                        if ($ipd->patient) {
                            $patient = $ipd->patient;
                            $results[] = [
                                'id' => $ipd->patient_id,
                                'patient_name' => $patient->patient_name ?? 'N/A',
                                'phone' => $patient->mobileno ?? '',
                                'address' => $patient->address ?? '',
                                'age' => $patient->age ?? '',
                                'gender' => $patient->gender ?? '',
                                'marital_status' => $patient->marital_status ?? '',
                                'guardian_name' => $patient->guardian_name ?? '',
                                'area' => $patient->area ?? '',
                                'bill_type' => 'IPD',
                                'bill_no' => $ipd->ipd_no,
                                'bill_id' => $ipd->id,
                                'display_text' => ($ipd->ipd_no ?? 'N/A') . ' - ' . ($patient->patient_name ?? 'N/A') . ' (IPD)',
                            ];
                        }
                    }
                } catch (\Exception $e) {
                    \Log::error('Error searching IPD patients', ['error' => $e->getMessage(), 'search' => $search]);
                }

                // Search OPD patients
                try {
                    $opds = OpdDetail::with('patient')
                        ->where(function($q) use ($searchEscaped) {
                            $q->where('opd_no', 'LIKE', "%{$searchEscaped}%")
                              ->orWhereHas('patient', function($subQ) use ($searchEscaped) {
                                  $subQ->where('patient_name', 'LIKE', "%{$searchEscaped}%")
                                       ->orWhere('mobileno', 'LIKE', "%{$searchEscaped}%");
                              });
                        })
                        ->orderBy('appointment_date', 'desc')
                        ->limit(50)
                        ->get();
                    
                    foreach ($opds as $opd) {
                        if ($opd->patient) {
                            $patient = $opd->patient;
                            $results[] = [
                                'id' => $opd->patient_id,
                                'patient_name' => $patient->patient_name ?? 'N/A',
                                'phone' => $patient->mobileno ?? '',
                                'address' => $patient->address ?? '',
                                'age' => $patient->age ?? '',
                                'gender' => $patient->gender ?? '',
                                'marital_status' => $patient->marital_status ?? '',
                                'guardian_name' => $patient->guardian_name ?? '',
                                'area' => $patient->area ?? '',
                                'bill_type' => 'OPD',
                                'bill_no' => $opd->opd_no,
                                'bill_id' => $opd->id,
                                'display_text' => ($opd->opd_no ?? 'N/A') . ' - ' . ($patient->patient_name ?? 'N/A') . ' (OPD)',
                            ];
                        }
                    }
                } catch (\Exception $e) {
                    \Log::error('Error searching OPD patients', ['error' => $e->getMessage(), 'search' => $search]);
                }

                // Also search patients directly (in case they don't have IPD/OPD records yet)
                try {
                    $directPatients = Patient::where(function($q) use ($searchEscaped) {
                            $q->where('patient_name', 'LIKE', "%{$searchEscaped}%")
                              ->orWhere('mobileno', 'LIKE', "%{$searchEscaped}%");
                        })
                        ->orderBy('id', 'desc')
                        ->limit(20)
                        ->get();
                    
                    foreach ($directPatients as $patient) {
                        // Check if this patient is already in results
                        $exists = false;
                        foreach ($results as $result) {
                            if ($result['id'] == $patient->id) {
                                $exists = true;
                                break;
                            }
                        }
                        
                        if (!$exists) {
                            $results[] = [
                                'id' => $patient->id,
                                'patient_name' => $patient->patient_name ?? 'N/A',
                                'phone' => $patient->mobileno ?? '',
                                'address' => $patient->address ?? '',
                                'age' => $patient->age ?? '',
                                'gender' => $patient->gender ?? '',
                                'marital_status' => $patient->marital_status ?? '',
                                'guardian_name' => $patient->guardian_name ?? '',
                                'area' => $patient->area ?? '',
                                'bill_type' => '',
                                'bill_no' => '',
                                'bill_id' => '',
                                'display_text' => ($patient->patient_name ?? 'N/A') . ' (No IPD/OPD)',
                            ];
                        }
                    }
                } catch (\Exception $e) {
                    \Log::error('Error searching direct patients', ['error' => $e->getMessage(), 'search' => $search]);
                }
            }

            // Log results for debugging
            \Log::info('Patient search results', ['count' => count($results), 'search' => $search]);
            
            return response()->json(['data' => $results]);
        } catch (\Exception $e) {
            \Log::error('Patient search failed', ['error' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
            return response()->json([
                'data' => [],
                'error' => 'An error occurred while searching for patients',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * API: Get final bill number for a selected IPD/OPD (or patient fallback).
     * Prefer bill_id + bill_type from autocomplete so re-admitted patients keep the selected IPD.
     */
    public function getPatientFinalBill(Request $request)
    {
        try {
            $patientId = $request->get('patient_id');
            $billType = strtoupper(trim((string) $request->get('bill_type', '')));
            $billId = $request->get('bill_id');

            // Selected IPD from search — never substitute another admission for the same patient.
            if ($billType === 'IPD' && $billId) {
                $ipd = IpdDetail::with('duePatientPartyDoctor')->find($billId);
                if ($ipd && (! $patientId || (int) $ipd->patient_id === (int) $patientId)) {
                    return response()->json([
                        'final_bill_no' => $ipd->ipd_no,
                        'bill_type' => 'IPD',
                        'bill_id' => $ipd->id,
                        'doctor_charges' => $ipd->due_patient_party_amount ?? 0,
                        'doctor_name' => $ipd->duePatientPartyDoctor
                            ? trim(($ipd->duePatientPartyDoctor->name ?? '') . ' ' . ($ipd->duePatientPartyDoctor->surname ?? ''))
                            : '',
                    ]);
                }
            }

            // Selected OPD from search
            if ($billType === 'OPD' && $billId) {
                $opd = OpdDetail::with('doctor')->find($billId);
                if ($opd && (! $patientId || (int) $opd->patient_id === (int) $patientId)) {
                    return response()->json([
                        'final_bill_no' => $opd->opd_no,
                        'bill_type' => 'OPD',
                        'bill_id' => $opd->id,
                        'doctor_charges' => 0,
                        'doctor_name' => $opd->doctor
                            ? trim(($opd->doctor->name ?? '') . ' ' . ($opd->doctor->surname ?? ''))
                            : '',
                    ]);
                }
            }

            if (!$patientId) {
                return response()->json(['final_bill_no' => null, 'bill_type' => null, 'bill_id' => null]);
            }

            // Fallback only when no specific IPD/OPD was selected (patient-only row).
            $ipd = IpdDetail::with('duePatientPartyDoctor')
                ->where('patient_id', $patientId)
                ->where('discharged', 'yes')
                ->orderBy('discharged_date', 'desc')
                ->orderBy('date', 'desc')
                ->first();

            if ($ipd) {
                return response()->json([
                    'final_bill_no' => $ipd->ipd_no,
                    'bill_type' => 'IPD',
                    'bill_id' => $ipd->id,
                    'doctor_charges' => $ipd->due_patient_party_amount ?? 0,
                    'doctor_name' => $ipd->duePatientPartyDoctor
                        ? trim(($ipd->duePatientPartyDoctor->name ?? '') . ' ' . ($ipd->duePatientPartyDoctor->surname ?? ''))
                        : '',
                ]);
            }

            $opd = OpdDetail::with('doctor')
                ->where('patient_id', $patientId)
                ->orderBy('appointment_date', 'desc')
                ->orderBy('id', 'desc')
                ->first();

            if ($opd) {
                return response()->json([
                    'final_bill_no' => $opd->opd_no,
                    'bill_type' => 'OPD',
                    'bill_id' => $opd->id,
                    'doctor_charges' => 0,
                    'doctor_name' => $opd->doctor
                        ? trim(($opd->doctor->name ?? '') . ' ' . ($opd->doctor->surname ?? ''))
                        : '',
                ]);
            }

            return response()->json(['final_bill_no' => null, 'bill_type' => null, 'bill_id' => null]);
        } catch (\Exception $e) {
            \Log::error('Get patient final bill failed', ['error' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
            return response()->json([
                'final_bill_no' => null,
                'bill_type' => null,
                'bill_id' => null,
                'error' => 'An error occurred while fetching patient bill information'
            ], 500);
        }
    }

    /**
     * API: Get IPD details including doctor charges for due patient party
     */
    public function getIpdDetails($ipdId)
    {
        try {
            $ipd = IpdDetail::with(['patient', 'duePatientPartyDoctor'])
                ->findOrFail($ipdId);

            $doctorCharges = 0;
            $doctorName = '';
            if ($ipd->due_patient_party_amount > 0 && $ipd->duePatientPartyDoctor) {
                $doctorCharges = $ipd->due_patient_party_amount;
                $doctorName = ($ipd->duePatientPartyDoctor->name ?? '') . ' ' . ($ipd->duePatientPartyDoctor->surname ?? '');
            }

            return response()->json([
                'ipd_no' => $ipd->ipd_no,
                'patient_id' => $ipd->patient_id,
                'patient_name' => $ipd->patient->patient_name ?? '',
                'phone' => $ipd->patient->mobileno ?? '',
                'doctor_charges' => $doctorCharges,
                'doctor_name' => $doctorName,
            ]);
        } catch (\Exception $e) {
            \Log::error('Get IPD details failed', ['error' => $e->getMessage(), 'ipdId' => $ipdId, 'trace' => $e->getTraceAsString()]);
            return response()->json([
                'error' => 'IPD record not found or an error occurred',
                'message' => $e->getMessage()
            ], 404);
        }
    }

    /**
     * API: Get next receipt number based on payment date
     */
    public function getNextReceiptNo(Request $request)
    {
        try {
            $paymentDate = $request->get('payment_date', now());
            $nextReceiptNo = Transaction::generateReceiptNo($paymentDate);
            
            return response()->json(['receipt_no' => $nextReceiptNo]);
        } catch (\Exception $e) {
            \Log::error('Get next receipt number failed', ['error' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
            return response()->json([
                'receipt_no' => 'ERROR',
                'error' => 'An error occurred while generating receipt number',
                'message' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * API: Get case/prescription number based on receipt type and OPD/IPD ID
     */
    public function getCasePrescriptionNo(Request $request)
    {
        try {
            $receiptType = $request->get('receipt_type');
            $opdId = $request->get('opd_id');
            $ipdId = $request->get('ipd_id');
            
            $casePrescriptionNo = null;
            
            // Receipt types that need case/prescription number
            $opdReceiptTypes = ['OPD Doctor Consultation', 'OPD Pathology', 'OPD Radiology'];
            $ipdReceiptTypes = ['IPD Pathology', 'IPD Radiology', 'IPD Pharmacy'];
            
            if (in_array($receiptType, $opdReceiptTypes) && $opdId) {
                // For OPD Doctor Consultation, get latest prescription
                if ($receiptType === 'OPD Doctor Consultation') {
                    $prescription = OpdPrescription::where('opd_id', $opdId)
                        ->orderBy('date', 'desc')
                        ->orderBy('id', 'desc')
                        ->first();
                }
                // For OPD Pathology, get prescription with pathology_id
                elseif ($receiptType === 'OPD Pathology') {
                    $prescription = OpdPrescription::where('opd_id', $opdId)
                        ->whereNotNull('pathology_id')
                        ->orderBy('date', 'desc')
                        ->orderBy('id', 'desc')
                        ->first();
                }
                // For OPD Radiology, get prescription with radiology_id
                elseif ($receiptType === 'OPD Radiology') {
                    $prescription = OpdPrescription::where('opd_id', $opdId)
                        ->whereNotNull('radiology_id')
                        ->orderBy('date', 'desc')
                        ->orderBy('id', 'desc')
                        ->first();
                }
                
                if ($prescription && $prescription->prescription_number) {
                    $casePrescriptionNo = $prescription->prescription_number;
                }
            }
            elseif (in_array($receiptType, $ipdReceiptTypes) && $ipdId) {
                // For IPD Pathology, get prescription with pathology tests
                if ($receiptType === 'IPD Pathology') {
                    $prescription = IpdPrescription::where('ipd_id', $ipdId)
                        ->where(function($q) {
                            $q->whereNotNull('pathology_id')
                              ->orWhereHas('pathologyTests');
                        })
                        ->orderBy('date', 'desc')
                        ->orderBy('id', 'desc')
                        ->first();
                }
                // For IPD Radiology, get prescription with radiology tests
                elseif ($receiptType === 'IPD Radiology') {
                    $prescription = IpdPrescription::where('ipd_id', $ipdId)
                        ->where(function($q) {
                            $q->whereNotNull('radiology_id')
                              ->orWhereHas('radiologyTests');
                        })
                        ->orderBy('date', 'desc')
                        ->orderBy('id', 'desc')
                        ->first();
                }
                // For IPD Pharmacy, optional: could link to pharmacy prescription if available
                elseif ($receiptType === 'IPD Pharmacy') {
                    $casePrescriptionNo = null;
                }
                
                if (isset($prescription) && $prescription && $prescription->prescription_number) {
                    $casePrescriptionNo = $prescription->prescription_number;
                }
            }
            
            return response()->json(['case_prescription_no' => $casePrescriptionNo]);
        } catch (\Exception $e) {
            \Log::error('Get case/prescription number failed', ['error' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
            return response()->json([
                'case_prescription_no' => null,
                'error' => 'An error occurred while fetching case/prescription number',
                'message' => $e->getMessage()
            ], 500);
        }
    }
}
