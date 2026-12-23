<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\PathologyBilling;
use App\Models\PathologyReport;
use App\Models\Pathology;
use App\Models\Patient;
use App\Models\Doctor;
use App\Models\CaseReference;
use App\Models\OpdDetail;
use App\Models\OpdPrescription;
use App\Models\Organisation;
use App\Models\OrganisationsCharge;
use App\Services\BillingTpaHelper;
use App\Services\InsuranceBillingRateResolver;
use App\Models\IpdPrescription;
use App\Models\IpdDetail;
use App\Models\IpdPrescriptionTest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;

class PathologyBillingController extends Controller
{
    /**
     * Display a listing of pathology bills
     */
    public function index(Request $request)
    {
         $perPage = (int) $request->input('perPage', 10);
    if ($perPage <= 0) {
        $perPage = 10;
    }

    $search = $request->input('search');
        $query = PathologyBilling::with(['patient', 'doctor', 'organisation'])
            ->orderByDesc('date')
            ->orderByDesc('id');
      
            if (!empty($search)) {
        $query->where(function ($q) use ($search) {
            $q->where('doctor_name', 'like', "%{$search}%")
                ->orWhereHas('patient', function ($patientQuery) use ($search) {
                    $patientQuery->where('patient_name', 'like', "%{$search}%");
                });
        });
    }

     $bills = $query->paginate($perPage);
    //      return response()->json([
    //     'status' => true,
    //     'message' => 'Staff list fetched successfully',
    //     'data' => $bills
    // ]);
        
        return view('admin.pathology.billing.index', compact('bills'));
    }

    /**
     * Show the form for creating a new pathology bill.
     * OPD and non-discharged IPD patients are allowed.
     */
    public function create()
    {
        $patients = Patient::select('id', 'patient_name', 'mobileno')->get();
        $doctors = Doctor::select('id', 'name', 'surname', 'doctor_id')
            ->where(function($query) {
                $query->where('is_active', true)
                      ->orWhere('is_active', 1)
                      ->orWhere('is_active', 'yes');
            })
            ->get();
        $tests = Pathology::with(['category'])->get();
        
        return view('admin.pathology.billing.create', compact('patients', 'doctors', 'tests'));
    }

    /**
     * Store a newly created pathology bill
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'patient_id' => 'required|exists:patients,id',
            // Case reference must be selected (generic case / prescription ID)
            'case_reference_id' => 'required',
            'doctor_id' => 'nullable|exists:doctor,id',
            'doctor_name' => 'nullable|string|max:100',
            'date' => 'required|date',
            'total' => 'required|numeric|min:0',
            'discount_percentage' => 'nullable|numeric|min:0|max:100',
            'discount' => 'nullable|numeric|min:0',
            'tax_percentage' => 'nullable|numeric|min:0|max:100',
            'tax' => 'nullable|numeric|min:0',
            'net_amount' => 'required|numeric|min:0',
            'note' => 'nullable|string',
            'organisation_id' => 'nullable|exists:organisation,id',
            'activate_tpa' => 'nullable',
            'tests' => 'required|array|min:1',
            'tests.*.report_id' => 'nullable|integer|exists:pathology_report,id',
            'tests.*.pathology_id' => 'required|exists:pathology,id',
            'tests.*.report_days' => 'required|integer|min:0',
            'tests.*.report_date' => 'required|date',
            'tests.*.tax_percentage' => 'nullable|numeric|min:0',
            'tests.*.amount' => 'required|numeric|min:0',
            'tests.*.is_cancelled' => 'nullable|boolean',
        ]);

        try {
            $linkedIpd = app(\App\Services\IpdStayWindowValidator::class)
                ->assertPatientChargeDateForIpdBilling((int) $validated['patient_id'], $validated['date'], 'Pathology bill date');
        } catch (\App\Exceptions\IpdConstraintException $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }

        DB::beginTransaction();
        
        try {
            // Get bill number
            $billNo = 'PATB' . str_pad(PathologyBilling::max('id') + 1, 2, '0', STR_PAD_LEFT);
            
            // Get doctor name if doctor_id is provided
            $doctorName = $validated['doctor_name'] ?? null;
            if (!$doctorName && $validated['doctor_id']) {
                $doctor = Doctor::find($validated['doctor_id']);
                if ($doctor) {
                    $doctorName = 'Dr. ' . trim($doctor->name . ' ' . ($doctor->surname ?? ''));
                }
            }
            
            $bill = PathologyBilling::create([
                'date' => $validated['date'],
                'patient_id' => $validated['patient_id'],
                // The selector contains either an OPD visit ID or an IPD prescription ID.
                'case_reference_id' => $validated['case_reference_id'],
                'doctor_id' => $validated['doctor_id'] ?? null,
                'doctor_name' => $doctorName ?? '',
                'total' => $validated['total'],
                'discount_percentage' => $validated['discount_percentage'] ?? 0,
                'discount' => $validated['discount'] ?? 0,
                'tax_percentage' => $validated['tax_percentage'] ?? 0,
                'tax' => $validated['tax'] ?? 0,
                'net_amount' => $validated['net_amount'],
                'note' => $validated['note'] ?? null,
                'organisation_id' => ($request->has('activate_tpa') && $request->activate_tpa) ? ($validated['organisation_id'] ?? null) : null,
                'generated_by' => Auth::id(),
            ] + PathologyBilling::billVisibilityFromRequest($request));
            
            // Create pathology reports with instance tracking
            foreach ($validated['tests'] as $test) {
                $prescriptionTestInstance = null;
                $instanceNumber = null;
                $customerType = 'OPD';
                
                // If prescription_test_id is provided, link to it
                if (!empty($test['prescription_test_id'])) {
                    $prescriptionTestInstance = IpdPrescriptionTest::find($test['prescription_test_id']);
                    if ($prescriptionTestInstance) {
                        $instanceNumber = $prescriptionTestInstance->instance_number;
                        $customerType = 'IPD'; // If linked to prescription, it's IPD
                    }
                }
                
                $created = PathologyReport::create([
                    'pathology_bill_id' => $bill->id,
                    'pathology_id' => $test['pathology_id'],
                    'ipd_prescription_test_id' => $prescriptionTestInstance?->id,
                    'instance_number' => $instanceNumber,
                    'patient_id' => $validated['patient_id'],
                    'reporting_date' => $test['report_date'],
                    'tax_percentage' => $test['tax_percentage'] ?? 0,
                    'apply_charge' => $test['amount'],
                    'customer_type' => $customerType,
                ]);
                if (! empty($test['is_cancelled'])) {
                    app(\App\Services\TestCancelService::class)->cancelPathologyReport((int) $created->id);
                }
            }

            app(\App\Services\TestCancelService::class)->recalculatePathologyBill((int) $bill->id);

            DB::commit();

            app(\App\Services\Audit\AuditLogger::class)->log([
                'module' => 'ipd',
                'entity_type' => 'pathology_billing',
                'entity_id' => $bill->id,
                'parent_type' => $linkedIpd ? 'ipd_details' : null,
                'parent_id' => $linkedIpd?->id,
                'patient_id' => $bill->patient_id,
                'case_no' => $linkedIpd?->ipd_no,
                'action' => 'created',
                'reason' => $request->input('audit_reason'),
                'new_values' => [
                    'date' => (string) $bill->date,
                    'net_amount' => $bill->net_amount,
                ],
            ]);
            
            return redirect()->route('pathology.billing.index')
                ->with('success', 'Pathology bill created successfully!');
                
        } catch (\Illuminate\Validation\ValidationException $e) {
            DB::rollBack();
            \Log::error('Validation error creating pathology bill: ' . json_encode($e->errors()));
            return redirect()->back()
                ->withInput()
                ->withErrors($e->errors())
                ->with('error', 'Please check the form for errors.');
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Error creating pathology bill: ' . $e->getMessage());
            \Log::error('Stack trace: ' . $e->getTraceAsString());
            \Log::error('Request data: ' . json_encode($request->all()));
            return redirect()->back()
                ->withInput()
                ->with('error', 'Error creating pathology bill: ' . $e->getMessage());
        }
    }

    /**
     * Display the specified pathology bill
     */
    public function show($id)
    {
        $bill = PathologyBilling::with([
            'patient',
            'doctor',
            'reports.pathology',
            'organisation',
            'prescription',
        ])
            ->findOrFail($id);

        $caseReferenceLabel = 'Case Reference ID';
        $caseReferenceNumber = (string) ($bill->case_reference_id ?? '-');
        $opdVisit = OpdDetail::where('id', $bill->case_reference_id)
            ->where('patient_id', $bill->patient_id)
            ->first();

        if ($opdVisit) {
            $opdPrescriptions = OpdPrescription::where('opd_id', $opdVisit->id)
                ->orderByDesc('date')
                ->orderByDesc('id')
                ->get();
            $reportedTestIds = $bill->reports
                ->pluck('pathology_id')
                ->map(fn ($testId) => (int) $testId)
                ->filter()
                ->unique()
                ->values();
            $opdPrescription = $opdPrescriptions->first(function ($prescription) use ($reportedTestIds) {
                $prescribedTestIds = collect(explode(',', (string) $prescription->pathology_id))
                    ->map(fn ($testId) => (int) trim($testId))
                    ->filter();

                return $reportedTestIds->isEmpty()
                    || $reportedTestIds->every(fn ($testId) => $prescribedTestIds->contains($testId));
            }) ?? $opdPrescriptions->first();

            if ($opdPrescription) {
                $caseReferenceLabel = 'Prescription No.';
                $caseReferenceNumber = $opdPrescription->prescription_number
                    ?: 'OPDP' . str_pad($opdPrescription->id, 4, '0', STR_PAD_LEFT);
            } else {
                $caseReferenceLabel = 'OPD Case No.';
                $caseReferenceNumber = $opdVisit->opd_no ?: (string) $opdVisit->id;
            }
        } elseif ($bill->prescription) {
            $caseReferenceLabel = 'Prescription No.';
            $caseReferenceNumber = $bill->prescription->prescription_number
                ?: 'IPDP' . str_pad($bill->prescription->id, 4, '0', STR_PAD_LEFT);
        }

        $hospital = \App\Models\Hospital::first();
        
        return view('admin.pathology.billing.show', compact(
            'bill',
            'hospital',
            'caseReferenceLabel',
            'caseReferenceNumber'
        ));
    }

    /**
     * Show the form for editing the specified pathology bill
     */
    public function edit($id)
    {
        $bill = PathologyBilling::with([
            'patient.organisation',
            'doctor',
            'reports.pathology',
            'reports.prescriptionTestInstance.prescription',
            'organisation',
            'prescription',
        ])->findOrFail($id);
        $patients = Patient::select('id', 'patient_name', 'mobileno')->get();
        $doctors = Doctor::select('id', 'name', 'surname', 'doctor_id')
            ->where(function($query) {
                $query->where('is_active', true)
                      ->orWhere('is_active', 1)
                      ->orWhere('is_active', 'yes');
            })
            ->get();
        $tests = Pathology::with(['category'])->get();
        
        $linkedPrescription = $bill->prescription
            ?? collect($bill->reports)->first(fn ($report) => $report->prescriptionTestInstance?->prescription)
                ?->prescriptionTestInstance?->prescription
            ?? $this->inferLegacyPrescription($bill);
        $caseReferenceId = $bill->case_reference_id ?? $linkedPrescription?->id;
        $prescriptionNumber = $linkedPrescription
            ? ($linkedPrescription->prescription_number ?? 'IPDP' . str_pad($linkedPrescription->id, 4, '0', STR_PAD_LEFT))
            : (OpdDetail::find($caseReferenceId)?->opd_no ?? '');
        
        return view('admin.pathology.billing.edit', compact(
            'bill',
            'patients',
            'doctors',
            'tests',
            'prescriptionNumber',
            'caseReferenceId'
        ));
    }

    /**
     * Recover an IPD prescription for older bills whose case link was not saved.
     * Only return an unambiguous same-date prescription containing every billed test.
     */
    private function inferLegacyPrescription(PathologyBilling $bill): ?IpdPrescription
    {
        $reportDates = collect($bill->reports)
            ->pluck('reporting_date')
            ->filter()
            ->map(fn ($date) => date('Y-m-d', strtotime($date)))
            ->unique()
            ->values();
        $testIds = collect($bill->reports)->pluck('pathology_id')->filter()->unique()->values();

        if ($reportDates->count() !== 1 || $testIds->isEmpty()) {
            return null;
        }

        $query = IpdPrescription::whereHas(
            'ipd',
            fn ($ipdQuery) => $ipdQuery->where('patient_id', $bill->patient_id)
        )->where('date', $reportDates->first());

        foreach ($testIds as $testId) {
            $query->whereHas('tests', fn ($testQuery) => $testQuery->where('pathology_id', $testId));
        }

        $candidates = $query->limit(2)->get();

        return $candidates->count() === 1 ? $candidates->first() : null;
    }

    /**
     * Update the specified pathology bill
     */
    public function update(Request $request, $id)
    {
        $validated = $request->validate([
            'patient_id' => 'required|exists:patients,id',
            // Case reference must be selected (generic case / prescription ID)
            'case_reference_id' => 'required',
            'doctor_id' => 'nullable|exists:doctor,id',
            'doctor_name' => 'nullable|string|max:100',
            'date' => 'required|date',
            'total' => 'required|numeric|min:0',
            'discount_percentage' => 'nullable|numeric|min:0|max:100',
            'discount' => 'nullable|numeric|min:0',
            'tax_percentage' => 'nullable|numeric|min:0|max:100',
            'tax' => 'nullable|numeric|min:0',
            'net_amount' => 'required|numeric|min:0',
            'note' => 'nullable|string',
            'organisation_id' => 'nullable|exists:organisation,id',
            'activate_tpa' => 'nullable',
            'tests' => 'required|array|min:1',
            'tests.*.report_id' => 'nullable|integer|exists:pathology_report,id',
            'tests.*.pathology_id' => 'required|exists:pathology,id',
            'tests.*.prescription_test_id' => 'nullable|exists:ipd_prescription_test,id',
            'tests.*.report_days' => 'required|integer|min:0',
            'tests.*.report_date' => 'required|date',
            'tests.*.tax_percentage' => 'nullable|numeric|min:0',
            'tests.*.amount' => 'required|numeric|min:0',
            'tests.*.is_cancelled' => 'nullable|boolean',
        ]);

        try {
            $linkedIpd = app(\App\Services\IpdStayWindowValidator::class)
                ->assertPatientChargeDateForIpdBilling((int) $validated['patient_id'], $validated['date'], 'Pathology bill date');
        } catch (\App\Exceptions\IpdConstraintException $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }

        DB::beginTransaction();
        
        try {
            $bill = PathologyBilling::findOrFail($id);

            // Do not trust hidden summary fields: derive totals from submitted editable amounts.
            $total = collect($validated['tests'])->sum(fn ($test) => (float) $test['amount']);
            $tax = collect($validated['tests'])->sum(function ($test) {
                return (float) $test['amount'] * (float) ($test['tax_percentage'] ?? 0) / 100;
            });
            $discountPercentage = (float) ($validated['discount_percentage'] ?? 0);
            $discount = $total * $discountPercentage / 100;
            $netAmount = $total - $discount + $tax;
            
            // Get doctor name if doctor_id is provided
            $doctorName = $validated['doctor_name'] ?? null;
            if (!$doctorName && $validated['doctor_id']) {
                $doctor = Doctor::find($validated['doctor_id']);
                if ($doctor) {
                    $doctorName = 'Dr. ' . trim($doctor->name . ' ' . ($doctor->surname ?? ''));
                }
            }
            
            // Update pathology bill
            $bill->update([
                'date' => $validated['date'],
                'patient_id' => $validated['patient_id'],
                'case_reference_id' => $validated['case_reference_id'] ?? null,
                'doctor_id' => $validated['doctor_id'] ?? null,
                'doctor_name' => $doctorName ?? '',
                'total' => round($total, 2),
                'discount_percentage' => $discountPercentage,
                'discount' => round($discount, 2),
                'tax_percentage' => $validated['tax_percentage'] ?? 0,
                'tax' => round($tax, 2),
                'net_amount' => round($netAmount, 2),
                'note' => $validated['note'] ?? null,
                'organisation_id' => ($request->has('activate_tpa') && $request->activate_tpa) ? ($validated['organisation_id'] ?? null) : null,
            ] + PathologyBilling::billVisibilityFromRequest($request));

            // Update existing rows in place so report results/parameters remain linked.
            $retainedReportIds = [];
            foreach ($validated['tests'] as $test) {
                $report = !empty($test['report_id'])
                    ? PathologyReport::where('pathology_bill_id', $bill->id)->find($test['report_id'])
                    : null;

                $prescriptionTestInstance = $report?->prescriptionTestInstance;
                if (!empty($test['prescription_test_id'])) {
                    $prescriptionTestInstance = IpdPrescriptionTest::find($test['prescription_test_id']);
                }

                $values = [
                    'pathology_bill_id' => $bill->id,
                    'pathology_id' => $test['pathology_id'],
                    'ipd_prescription_test_id' => $prescriptionTestInstance?->id,
                    'instance_number' => $prescriptionTestInstance?->instance_number ?? $report?->instance_number,
                    'patient_id' => $validated['patient_id'],
                    'reporting_date' => $test['report_date'],
                    'tax_percentage' => $test['tax_percentage'] ?? 0,
                    'apply_charge' => $test['amount'],
                    'customer_type' => $prescriptionTestInstance ? 'IPD' : ($report?->customer_type ?? 'OPD'),
                ];

                if ($report) {
                    $report->update($values);
                } else {
                    $report = PathologyReport::create($values);
                }
                $retainedReportIds[] = $report->id;
                if (! empty($test['is_cancelled'])) {
                    app(\App\Services\TestCancelService::class)->cancelPathologyReport((int) $report->id);
                }
            }

            // Cancelled tests stay on the bill. Other removed rows can still be deleted.
            $cancelledIds = PathologyReport::where('pathology_bill_id', $bill->id)
                ->where('is_cancelled', 1)
                ->pluck('id')
                ->all();
            $retainedReportIds = array_values(array_unique(array_merge($retainedReportIds, $cancelledIds)));

            PathologyReport::where('pathology_bill_id', $bill->id)
                ->whereNotIn('id', $retainedReportIds)
                ->delete();

            app(\App\Services\TestCancelService::class)->recalculatePathologyBill((int) $bill->id);

            DB::commit();

            app(\App\Services\Audit\AuditLogger::class)->log([
                'module' => 'ipd',
                'entity_type' => 'pathology_billing',
                'entity_id' => $bill->id,
                'parent_type' => $linkedIpd ? 'ipd_details' : null,
                'parent_id' => $linkedIpd?->id,
                'patient_id' => $bill->patient_id,
                'case_no' => $linkedIpd?->ipd_no,
                'action' => 'updated',
                'reason' => $request->input('audit_reason'),
                'new_values' => [
                    'date' => (string) $bill->date,
                    'net_amount' => $bill->net_amount,
                ],
            ]);
            
            return redirect()->route('pathology.billing.index')
                ->with('success', 'Pathology bill updated successfully!');
                
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Error updating pathology bill: ' . $e->getMessage());
            \Log::error('Stack trace: ' . $e->getTraceAsString());
            return redirect()->back()
                ->withInput()
                ->with('error', 'Error updating pathology bill: ' . $e->getMessage());
        }
    }

    /**
     * Remove the specified pathology bill
     */
    public function destroy($id)
    {
        DB::beginTransaction();
        
        try {
            $bill = PathologyBilling::findOrFail($id);
            
            // Delete related reports
            PathologyReport::where('pathology_bill_id', $bill->id)->delete();
            
            // Delete bill
            $bill->delete();
            
            DB::commit();
            
            return redirect()->route('pathology.billing.index')
                ->with('success', 'Pathology bill deleted successfully!');
                
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()
                ->with('error', 'Error deleting pathology bill: ' . $e->getMessage());
        }
    }

    /**
     * Quick toggle for a single IPD bill-visibility flag (pathology bill list).
     */
    public function updateBillVisibility(Request $request, $id)
    {
        $validated = $request->validate([
            'field' => 'required|in:show_on_approval_bill,show_on_approval_preview,show_on_final_preview,show_on_final_bill',
            'value' => 'required|boolean',
            'audit_reason' => 'nullable|string|max:2000',
        ]);

        $bill = PathologyBilling::findOrFail($id);
        $stayValidator = app(\App\Services\IpdStayWindowValidator::class);
        $linkedIpd = $stayValidator->resolveIpdForPatientBilling((int) $bill->patient_id);
        if (! $linkedIpd) {
            $latest = \App\Models\IpdDetail::where('patient_id', $bill->patient_id)
                ->orderByDesc('date')->orderByDesc('id')->first();
            if ($latest && $stayValidator->isFinalized($latest)) {
                return response()->json([
                    'success' => false,
                    'code' => 'FINAL_BILL_LOCKED',
                    'message' => 'Cannot update bill visibility: final bill is generated. Please reopen discharge first.',
                ], 422);
            }
        } else {
            try {
                $stayValidator->assertMutable($linkedIpd, 'update pathology bill visibility');
            } catch (\App\Exceptions\IpdConstraintException $e) {
                return response()->json($e->toArray() + ['success' => false], 422);
            }
        }

        $before = (bool) ($bill->{$validated['field']} ?? false);
        $bill->update([
            $validated['field'] => (bool) $validated['value'],
        ]);

        app(\App\Services\Audit\AuditLogger::class)->log([
            'module' => 'pathology',
            'entity_type' => 'pathology_billing',
            'entity_id' => $bill->id,
            'parent_type' => $linkedIpd ? 'ipd_details' : null,
            'parent_id' => $linkedIpd?->id,
            'patient_id' => $bill->patient_id,
            'case_no' => $linkedIpd?->ipd_no,
            'action' => 'visibility_changed',
            'reason' => $validated['audit_reason'] ?? null,
            'old_values' => [$validated['field'] => $before],
            'new_values' => [$validated['field'] => (bool) $validated['value']],
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Bill visibility updated.',
            'data' => [
                'id' => $bill->id,
                'field' => $validated['field'],
                'value' => (bool) $validated['value'],
            ],
        ]);
    }

    /**
     * API: Get patient prescriptions (OPD Case References and IPD Prescriptions)
     */
    public function getPatientPrescriptions($patientId)
    {
        try {
            \Log::info('Getting prescriptions for patient ID: ' . $patientId);

            // Case/prescription IDs already billed for this patient (do not show again)
            $billedCaseRefIds = PathologyBilling::where('patient_id', $patientId)
                ->whereNotNull('case_reference_id')
                ->pluck('case_reference_id')
                ->map(function ($id) {
                    return (int) $id;
                })
                ->unique()
                ->values()
                ->all();
            // When editing, allow current bill's case to still appear in the list
            $showCaseRefId = request()->get('show_case_ref_id');
            if ($showCaseRefId !== null && $showCaseRefId !== '') {
                $showCaseRefId = (int) $showCaseRefId;
                $billedCaseRefIds = array_values(array_diff($billedCaseRefIds, [$showCaseRefId]));
            }
            
            $prescriptions = collect();
            
            // Return OPD prescription numbers for selection and test lookup.
            $opdVisits = collect();
            if (\Illuminate\Support\Facades\Schema::hasTable('opd_details')) {
                $hasOpdPrescriptions = \Illuminate\Support\Facades\Schema::hasTable('opd_prescription');

                if ($hasOpdPrescriptions) {
                    $opdPrescriptionQuery = OpdPrescription::with(['opd.doctor', 'prescribedBy'])
                        ->whereHas('opd', function ($query) use ($patientId) {
                            $query->where('patient_id', $patientId);
                        });

                    $opdPrescriptions = $opdPrescriptionQuery
                        ->orderByDesc('date')
                        ->orderByDesc('id')
                        ->get()
                        ->map(function ($prescription) {
                            $doctor = $prescription->prescribedBy ?: optional($prescription->opd)->doctor;

                            return [
                                'id' => $prescription->opd_id,
                                'prescription_id' => $prescription->id,
                                'case_id' => $prescription->prescription_number
                                    ?: 'OPDP' . str_pad($prescription->id, 4, '0', STR_PAD_LEFT),
                                'prescription_number' => $prescription->prescription_number,
                                'date' => $prescription->date
                                    ? $prescription->date->format('Y-m-d')
                                    : (optional($prescription->opd)->appointment_date
                                        ? date('Y-m-d', strtotime($prescription->opd->appointment_date))
                                        : null),
                                'symptoms' => $prescription->finding_description
                                    ?: (optional($prescription->opd)->symptoms_description
                                        ?? optional($prescription->opd)->symptoms_title
                                        ?? ''),
                                'doctor' => $doctor
                                    ? trim($doctor->name . ' ' . ($doctor->surname ?? ''))
                                    : null,
                                'doctor_id' => $doctor ? $doctor->id : null,
                                'type' => 'opd',
                            ];
                        });

                    $prescriptions = $prescriptions->merge($opdPrescriptions);
                    \Log::info('OPD prescriptions found: ' . $opdPrescriptions->count());
                }

                $opdQuery = OpdDetail::where('patient_id', $patientId);
                if ($hasOpdPrescriptions) {
                    $opdQuery->whereNotIn('id', OpdPrescription::select('opd_id')
                        ->whereNotNull('opd_id'));
                }
                if (!empty($billedCaseRefIds)) {
                    $opdQuery->whereNotIn('id', $billedCaseRefIds);
                }
                $opdVisits = $opdQuery
                    ->with('doctor')
                    ->orderBy('appointment_date', 'desc')
                    ->get()
                    ->map(function($opd) {
                        return [
                            'id' => $opd->id,
                            'case_id' => $opd->opd_no ?? 'OPD' . str_pad($opd->id, 4, '0', STR_PAD_LEFT),
                            'date' => $opd->appointment_date ? date('Y-m-d', strtotime($opd->appointment_date)) : null,
                            'symptoms' => $opd->symptoms_description ?? $opd->symptoms_title ?? '',
                            'doctor' => $opd->doctor
                                ? trim($opd->doctor->name . ' ' . ($opd->doctor->surname ?? ''))
                                : null,
                            'doctor_id' => $opd->doctor ? $opd->doctor->id : null,
                            'type' => 'opd',
                        ];
                    });
            
                $prescriptions = $prescriptions->merge($opdVisits);
                \Log::info('Unprescribed OPD visits found: ' . $opdVisits->count());
            }
            
            // Get IPD Prescriptions (exclude already billed)
            $ipdQuery = IpdPrescription::join('ipd_details', 'ipd_prescription.ipd_id', '=', 'ipd_details.id')
                ->where('ipd_details.patient_id', $patientId);
            if (!empty($billedCaseRefIds)) {
                $ipdQuery->whereNotIn('ipd_prescription.id', $billedCaseRefIds);
            }
            $ipdPrescriptions = $ipdQuery
                ->select('ipd_prescription.*')
                ->with(['ipd', 'prescribedBy'])
                ->orderBy('ipd_prescription.date', 'desc')
                ->get()
                ->map(function($prescription) {
                    return [
                        'id' => $prescription->id,
                        'case_id' => $prescription->prescription_number ?? 'IPDP' . str_pad($prescription->id, 4, '0', STR_PAD_LEFT),
                        'date' => $prescription->date ? $prescription->date->format('Y-m-d') : null,
                        'symptoms' => $prescription->finding_description ?? '',
                        'doctor' => $prescription->prescribedBy
                            ? trim($prescription->prescribedBy->name . ' ' . ($prescription->prescribedBy->surname ?? ''))
                            : null,
                        'doctor_id' => $prescription->prescribedBy ? $prescription->prescribedBy->id : null,
                        'type' => 'ipd',
                        'prescription_id' => $prescription->id,
                        'ipd_id' => $prescription->ipd_id,
                    ];
                });
            
            $prescriptions = $prescriptions->merge($ipdPrescriptions);
            \Log::info('IPD Prescriptions found: ' . $ipdPrescriptions->count());
            \Log::info('Total prescriptions: ' . $prescriptions->count());
            
            return response()->json($prescriptions->values());
        } catch (\Exception $e) {
            \Log::error('Error getting patient prescriptions: ' . $e->getMessage());
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * API: Get pathology test details
     */
    public function getTestDetails(Request $request)
    {
        $testId = $request->input('test_id');
        $customerType = $request->input('customer_type', 'OPD'); // Default to OPD
        
        $test = Pathology::find($testId);
        
        if (!$test) {
            return response()->json(['error' => 'Test not found'], 404);
        }
        
        // Determine which charge to use based on customer type (IPD or OPD)
        $standardCharge = ($customerType === 'IPD') ? ($test->standard_charge_ipd ?? 0) : ($test->standard_charge_opd ?? 0);
        
        return response()->json([
            'id' => $test->id,
            'test_name' => $test->test_name,
            'report_days' => $test->report_days,
            'standard_charge_ipd' => $test->standard_charge_ipd ?? 0,
            'standard_charge_opd' => $test->standard_charge_opd ?? 0,
            'amount' => $standardCharge,
        ]);
    }

    /**
     * API: Get TPA names for a patient — prefers latest IPD admission TPA + insurance.
     */
    public function getPatientTpas($patientId, Request $request)
    {
        try {
            $ipdId = $request->query('ipd_id') ? (int) $request->query('ipd_id') : null;
            $uniqueTpas = BillingTpaHelper::collectPatientTpas((int) $patientId, 'pathology', $ipdId);

            return response()->json($uniqueTpas);
        } catch (\Exception $e) {
            \Log::error('Error getting patient TPAs: ' . $e->getMessage());
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * API: Get prescription tests (pathology tests from IPD prescription)
     */
    public function getPrescriptionTests($prescriptionId)
    {
        $prescription = IpdPrescription::with([
            'tests.pathology',
            'ipd.patient.organisation.insuranceCompany',
            'ipd.organisation.insuranceCompany',
        ])
            ->find($prescriptionId);
        
        if (!$prescription) {
            return response()->json(['error' => 'Prescription not found'], 404);
        }
        
        // Get pathology tests from the prescription
        $pathologyTests = $prescription->tests()
            ->whereNotNull('pathology_id')
            ->with('pathology')
            ->get()
            ->filter(function($test) {
                return $test->pathology !== null; // Filter out tests with null pathology
            })
            ->map(function($test) {
                $pathology = $test->pathology;
                // Use IPD charge since this is from IPD prescription
                $standardCharge = $pathology->standard_charge_ipd ?? 0;
                
                // Get instance number and format display
                $instanceNumber = $test->instance_number ?? 1;
                $instanceSuffix = $instanceNumber > 1 
                    ? ($instanceNumber == 2 ? ' (2nd time)' : ($instanceNumber == 3 ? ' (3rd time)' : " ({$instanceNumber}th time)"))
                    : '';
                
                return [
                    'id' => $pathology->id,
                    'prescription_test_id' => $test->id, // Include prescription test instance ID
                    'instance_number' => $instanceNumber,
                    'test_name' => $pathology->test_name . $instanceSuffix,
                    'test_name_base' => $pathology->test_name, // Base name without instance suffix
                    'report_days' => $pathology->report_days ?? 0,
                    'standard_charge_ipd' => $pathology->standard_charge_ipd ?? 0,
                    'standard_charge_opd' => $pathology->standard_charge_opd ?? 0,
                    'amount' => $standardCharge,
                    'notes' => $test->notes ?? null,
                ];
            });
        
        // Prefer this IPD admission's TPA + insurance (not stale patient master / TPA default)
        $tpa = BillingTpaHelper::tpaFromPrescriptionIpd($prescription->ipd);
        
        // Get full doctor name with surname
        $doctorName = null;
        $doctorId = null;
        if ($prescription->prescribedBy) {
            $name = trim($prescription->prescribedBy->name . ' ' . ($prescription->prescribedBy->surname ?? ''));
            $doctorName = $name;
            $doctorId = $prescription->prescribedBy->id;
        }
        
        return response()->json([
            'prescription' => [
                'id' => $prescription->id,
                'prescription_number' => $prescription->prescription_number,
                'date' => $prescription->date ? $prescription->date->format('Y-m-d') : null,
                'doctor' => $doctorName,
                'doctor_id' => $doctorId,
            ],
            'tests' => $pathologyTests,
            'tpa' => $tpa, // Include TPA if available
        ]);
    }

    /**
     * API: Get pathology tests from the selected OPD prescription.
     */
    public function getOpdPrescriptionTests($prescriptionId)
    {
        $prescription = OpdPrescription::with(['opd', 'prescribedBy'])->find($prescriptionId);

        if (!$prescription) {
            return response()->json(['error' => 'Prescription not found'], 404);
        }

        $pathologyIds = array_values(array_filter(
            array_map('intval', explode(',', (string) $prescription->pathology_id)),
            function ($id) {
                return $id > 0;
            }
        ));
        $pathologies = Pathology::whereIn('id', $pathologyIds)->get()->keyBy('id');
        $tests = collect($pathologyIds)
            ->map(function ($pathologyId) use ($pathologies) {
                $pathology = $pathologies->get($pathologyId);

                if (!$pathology) {
                    return null;
                }

                return [
                    'id' => $pathology->id,
                    'test_name' => $pathology->test_name,
                    'test_name_base' => $pathology->test_name,
                    'report_days' => $pathology->report_days ?? 0,
                    'standard_charge_ipd' => $pathology->standard_charge_ipd ?? 0,
                    'standard_charge_opd' => $pathology->standard_charge_opd ?? 0,
                    'amount' => $pathology->standard_charge_opd ?? 0,
                ];
            })
            ->filter()
            ->values();

        $doctor = $prescription->prescribedBy ?: optional($prescription->opd)->doctor;
        $doctorName = $doctor
            ? trim($doctor->name . ' ' . ($doctor->surname ?? ''))
            : null;

        return response()->json([
            'prescription' => [
                'id' => $prescription->id,
                'date' => $prescription->date ? $prescription->date->format('Y-m-d') : null,
                'doctor' => $doctorName,
                'doctor_id' => $doctor ? $doctor->id : null,
            ],
            'tests' => $tests,
        ]);
    }

    /**
     * API: Get TPA charge for a specific test and TPA
     */
    public function getTpaCharge(Request $request, InsuranceBillingRateResolver $rateResolver)
    {
        $testId = $request->input('test_id');
        $organisationId = $request->input('organisation_id');
        $insuranceCompanyId = BillingTpaHelper::resolveInsuranceCompanyId(
            $organisationId ? (int) $organisationId : null,
            $request->input('insurance_company_id') ? (int) $request->input('insurance_company_id') : null
        );

        // If UI did not send insurance, use latest IPD admission insurance for this TPA
        if (!$request->filled('insurance_company_id') && $request->filled('patient_id') && $organisationId) {
            $latestIpd = BillingTpaHelper::latestIpdForPatient(
                (int) $request->input('patient_id'),
                $request->input('ipd_id') ? (int) $request->input('ipd_id') : null
            );
            if ($latestIpd
                && (int) $latestIpd->organisation_id === (int) $organisationId
                && $latestIpd->insurance_company_id
            ) {
                $insuranceCompanyId = (int) $latestIpd->insurance_company_id;
            }
        }

        $customerType = $request->input('customer_type', 'OPD');

        if (!$testId) {
            return response()->json(['error' => 'Test ID is required'], 400);
        }

        $test = Pathology::find($testId);
        if (!$test) {
            return response()->json(['error' => 'Test not found'], 404);
        }

        $resolved = $rateResolver->resolvePathology(
            (int) $testId,
            $insuranceCompanyId ? (int) $insuranceCompanyId : null,
            $organisationId ? (int) $organisationId : null,
            $customerType
        );

        $charge = (float) $resolved['rate'];
        $standardCharge = (float) ($resolved['standard_rate'] ?? 0);

        return response()->json([
            'tpa_charge_ipd' => ($customerType === 'IPD') ? $charge : null,
            'tpa_charge_opd' => ($customerType === 'OPD') ? $charge : null,
            'standard_charge_ipd' => $test->standard_charge_ipd ?? 0,
            'standard_charge_opd' => $test->standard_charge_opd ?? 0,
            'tpa_charge' => $charge,
            'standard_charge' => $standardCharge,
            'rate_source' => $resolved['source'],
            'insurer_test_name' => $resolved['insurer_test_name'],
            'insurance_test_rate_id' => $resolved['insurance_test_rate_id'],
        ]);
    }
}

