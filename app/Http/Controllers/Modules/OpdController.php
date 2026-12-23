<?php

namespace App\Http\Controllers\Modules;

use App\Http\Controllers\Controller;
use App\Models\Charge;
use App\Models\ChargeCategory;
use App\Models\ChargeTypeMaster;
use App\Models\Doctor;
use App\Models\MedicationReport;
use App\Models\MedicineCategory;
use App\Models\MedicineDosage;
use App\Models\OpdCharges;
use App\Models\OpdDetail;
use App\Models\OpdMedicine;
use App\Models\OpdPatient;
use App\Models\OpdPrescription;
use App\Models\OpdVisits;
use App\Models\OperationTheatre;
use App\Models\PathologyReport;
use App\Models\Patient;
use App\Models\PatientTimeline;
use App\Models\PatientVital;
use App\Models\Pharmacy;
use App\Models\Prefix;
use App\Models\Symptom;
use App\Models\SymptomsClassification;
use App\Models\VisitDetail;
use App\Models\Transaction;
use App\Models\Vital;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Barryvdh\DomPDF\Facade\Pdf;
use App\Models\Pathology;
use App\Models\Radio;
use App\Models\DoseInterval;
use App\Models\DoseDuration;
use Illuminate\Support\Facades\Log;
use App\Models\Finding;
use App\Models\FindingCategory;
use App\Services\PmsBridgeService;
use Illuminate\Support\Facades\Storage;


class OpdController extends Controller
{
    public function index(Request $request)
    {
        $search      = $request->get('search');
        $isOpdTab    = $request->get('tab', 'opd') == 'opd';
        $perPage     = (int) $request->input('per_page', 10);
        if ($perPage <= 0) {
            $perPage = 10;
        }
        $doctors     = Doctor::all();
        $references = ['Direct', 'Doctor', 'Marketer','Parcto Opd','Medibuddy','Easy Health', 'Other'];
        $opdSymptoms = [];
        if ($isOpdTab) {
            $opdDetails = OpdDetail::with('patient.bloodGroup', 'doctor', 'chargeCategory', 'charge')
                ->when($search, function ($query) use ($search) {
                    $query->where(function ($q) use ($search) {
                        $q->where('opd_no', 'LIKE', "%{$search}%")
                            ->orWhereHas('patient', function ($p) use ($search) {
                                $p->where('patient_name', 'LIKE', "%{$search}%");
                            });

                        // // Consultant (Doctor)
                        //     ->orWhereHas('doctor', function ($d) use ($search) {
                        //         $d->where('name', 'LIKE', "%{$search}%");
                        //     });
                    });
                })->paginate($perPage)->withQueryString();
            foreach ($opdDetails as $opdDetail) {
                // Split comma-separated symptom IDs and clean up
                $symptomIds = array_filter(
                    explode(',', $opdDetail->symptoms_title),
                    fn ($id) => $id !== null && trim($id) !== ''
                );

                // Fetch symptoms related to this OPD
                $symptoms = !empty($symptomIds)
                    ? Symptom::whereIn('id', $symptomIds)->get()
                    : collect();

                // Store in array using OPD number as key
                $opdSymptoms[$opdDetail->opd_no] = $symptoms;
            }
            $opd = $opdDetails;
        } else {
            $patients = Patient::with(['opds.doctor'])
                ->when($search, function ($query) use ($search) {
                    $query->where(function ($q) use ($search) {
                        $q->where('patient_name', 'LIKE', "%{$search}%")
                            ->orWhere('mobileno', 'LIKE', "%{$search}%")
                            ->orWhere('email', 'LIKE', "%{$search}%");
                    });
                })->paginate($perPage)->withQueryString();
            $opd = $patients;
            // dd($opd[1]->opds[0]->doctor);
            // dd($opd);
        }

        // $opd         = OpdDetail::with('patient', 'doctor', 'chargeCategory', 'charge')->get();
        return view("admin.opd.index", compact("opd", 'references', 'opdSymptoms', 'doctors', 'isOpdTab'));
    }

    public function store(Request $request)
    {
        // dd($request->all());
        $request->validate([
            'patient_id'           => 'required|exists:patients,id',
            'appointment_date'     => 'required|date',
            'case_type'            => 'required|string',
            'casualty'             => 'required|string',
            'reference'            => 'nullable|string',
            'doctor_id'            => 'required|exists:doctor,id',
            'charge_category'      => 'required|exists:charge_categories,id',
            'charge'               => 'required|exists:charges,id',
            'standard_charge'      => 'required|numeric|min:0',
           // 'applied_charge'       => 'required|numeric|min:0',
           // 'discount'             => 'required|numeric|min:0',
          //  'tax'                  => 'nullable|numeric|min:0',
            'amount'               => 'nullable|numeric|min:0',
            'payment_mode'         => 'nullable|string|max:50',
            'payment_date'         => 'nullable|date',
            'paid_amount'          => 'nullable|numeric|min:0',
            'live_consultation'    => 'nullable|string|max:100',
            'symptoms_type'        => 'nullable|array',
            'symptoms_type.*'      => 'nullable|integer|exists:symptoms_classification,id',
            // 'symptoms_title'       => 'nullable|array',
            // 'symptoms_title.*'     => 'nullable|string',
            // 'symptoms_description' => 'nullable|string',
            // 'allergies'            => 'nullable|string',
            // 'note'                 => 'nullable|string',
            // 'status'               => 'nullable|string|max:50',
            // 'apply_tpa'            => 'nullable|string|max:10',
        ]);

        DB::beginTransaction();
        $user = Auth::user();
        // dd($user);
        if (!$user || !$user->hospital_id) {
            return redirect()->back()->with('error', 'User not authenticated or hospital ID missing.');
        }
                    try {
                       $symptomType = array_filter(
                (array) $request->symptoms_type,
                fn ($type) => $type !== null && $type !== ''
            );
                        $symptomTitle         = array_filter(
                (array) $request->symptoms_title,
                fn ($title) => $title !== null && $title !== ''
            );
            $implodedSymptomTitle = implode(", ", $symptomTitle);

            $lastOpd = OpdDetail::whereNotNull('opd_no')
                ->where('opd_no', '!=', '')
                ->orderBy('id', 'desc')
                ->first();
            if ($lastOpd && preg_match('/OPDN(\d+)/', $lastOpd->opd_no, $matches)) {
                $lastNumber = intval($matches[1]);
            } else {
                $lastNumber = 0;
            }
            $opdPrefix  = Prefix::where("type", 'opd_no')->firstOrFail();
            $nextNumber = str_pad($lastNumber + 1, 4, '0', STR_PAD_LEFT);
            $opdNo      = $opdPrefix->prefix . $nextNumber;
            // 🔹 Create OPD record
            $opd        = new OpdDetail();
            $opdPatient = new OpdPatient();
            $opdVistis  = new OpdVisits();
            $opdCharge  = new OpdCharges();
            // dd($opd);
            $opd->hospital_id = $user->hospital_id;
            // Patient Details
            $opd->patient_id = $request->patient_id;
            // Doctor Details
            $opd->doctor_id = $request->doctor_id;

            // Visit Details
            $opd->charge_category_id = $request->charge_category;
            $opd->charge_id          = $request->charge;
            $opd->appointment_date   = $request->appointment_date;
            $opd->case_type          = $request->case_type;
            $opd->casualty           = $request->casualty;
            $opd->reference          = $request->reference;

            // Billing / Payment
            $opd->standard_charge = $request->standard_charge ?? 0;
         //   $opd->applied_charge  = $request->applied_charge;
        //    $opd->discount        = $request->discount;
        //    $opd->tax             = $request->tax ?? 0;
        //    $opd->amount          = $request->amount ?? 0;
            $opd->paid_amount     = $request->paid_amount ?? 0;
            $opd->payment_date    = $request->payment_date;
            $opd->payment_mode    = $request->payment_mode;

            // Misc
            $opd->live_consultation    = $request->live_consultation;
            // $opd->symptoms_type        = $implodedSymptomType ?? "";
            // $opd->symptoms_title       = $implodedSymptomTitle ?? "";
            // $opd->symptoms_description = $request->symptoms_description;
            // $opd->allergies            = $request->allergies;
            // $opd->note                 = $request->note;
            // $opd->status               = $request->status ?? 'Active';
            $opd->created_by           = Auth::user()->id ?? null;
            $opd->opd_no               = $opdNo;
            // Save OPD Record
            $opd->save();

            // dd($opd->id);
            $opdPatient->patient_id = $request->patient_id ?? null;
            $opdPatient->opd_id     = $opd->id ?? null;
            $opdPatient->doctor_id  = $request->doctor_id ?? null;
            $opdPatient->save();

            $opdCharge->opd_id         = $opd->id;
            $opdCharge->charge_id      = $opd->charge_id;
            $opdCharge->discount       = $opd->discount;
            $opdCharge->charge_type_id = $opd->charge_category_id;
            $opdCharge->save();

            $lastVisit = VisitDetail::orderBy('id', 'desc')->first();
            if ($lastVisit && preg_match('/OCID(\d+)/', $lastVisit->checkup_id, $matches)) {
                $lastNumber = intval($matches[1]);
            } else {
                $lastNumber = 0;
            }
            $visitPrefix = Prefix::where("type", 'opd_checkup_id')->firstOrFail();
            $nextNumber  = str_pad($lastNumber + 1, 4, '0', STR_PAD_LEFT);
            $visitNo     = $visitPrefix->prefix . $nextNumber;

            $opdVistis->visit_id   = $visitNo ?? null;
            $opdVistis->patient_id = $request->patient_id ?? null;
            $opdVistis->opd_id     = $opd->id ?? null;
            $opdVistis->save();

            // ===============================
            // 🔹 Save Visit Detail (checkup)
            // ===============================
            $visitDetail = new VisitDetail();

            $visitDetail->hospital_id       = $user->hospital_id;
            $visitDetail->branch_id         = $user->branch_id;
            $visitDetail->checkup_id        = $visitNo ?? null;
            $visitDetail->opd_details_id    = $opd->id; // link to opd_details
            $visitDetail->patient_id        = $request->patient_id;
            $visitDetail->organisation_id   = $request->organisation_id ?? null;
            $visitDetail->patient_charge_id = $opdCharge->id ?? null;
            $visitDetail->transaction_id    = null; // add later when payment comes
            $visitDetail->cons_doctor       = $request->doctor_id;
            $visitDetail->case_type         = $request->case_type;
            $visitDetail->appointment_date  = $request->appointment_date;

            $visitDetail->symptoms_type = $symptomType ? (int) reset($symptomType) : null;
            $visitDetail->symptoms      = $implodedSymptomTitle ?? "";

            $visitDetail->bp          = $request->bp;
            $visitDetail->height      = $request->height;
            $visitDetail->weight      = $request->weight;
            $visitDetail->pulse       = $request->pulse;
            $visitDetail->temperature = $request->temperature;
            $visitDetail->respiration = $request->respiration;

            $visitDetail->known_allergies = $request->allergies;
            $visitDetail->note            = $request->note;
            $visitDetail->note_remark     = $request->symptoms_description;

            $visitDetail->payment_mode = $request->payment_mode;
            $visitDetail->generated_by = $user->id;
            $visitDetail->live_consult = $request->live_consultation;

            $visitDetail->patient_old = $request->case_type == "Old Patient" ? 1 : 0;
            $visitDetail->casualty    = $request->casualty;
            $visitDetail->refference  = $request->reference;
            $visitDetail->date        = date('Y-m-d');

            $visitDetail->is_antenatal = 0;
            $visitDetail->can_delete   = 1;

            $visitDetail->save();

            DB::commit();

            if ($request->boolean('save_print')) {
                return redirect()->route('money-receipt.create', [
                    'patient_id' => $opd->patient_id,
                    'opd_id' => $opd->id,
                    'receipt_type' => 'REG.FEES',
                ]);
            }

            return redirect()->route('opd')->with('success', 'OPD record created successfully . ');
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to store OPD record.', ['exception' => $e]);
            return redirect()->back()->withInput()->with('error', 'Failed to save OPD record. Please try again.');
        }
    }

    public function edit(Request $request, $id)
    {
        $opd     = OpdDetail::with('patient', 'doctor', 'chargeCategory', 'charge')->where('id', $id)->firstOrFail();
        $doctors = Doctor::all();

        // $symptomTypeIds = array_filter(
        //     explode(', ', $opd->symptoms_type ?? ''),
        //     fn ($id) => $id !== null && trim($id) !== ''
        // );
        // $symptomIds = array_filter(
        //     explode(', ', $opd->symptoms_title ?? ''),
        //     fn ($id) => $id !== null && trim($id) !== ''
        // );

        // // Fetch symptoms related to this OPD
        // $symptoms = !empty($symptomIds)
        //     ? Symptom::whereIn('id', $symptomIds)->get()
        //     : collect();

        // $allSymptomTypes = SymptomsClassification::all();
        return view('admin.opd.edit-opd', compact(
            'opd',
            'doctors'
            // 'symptomTypeIds',
            // 'allSymptomTypes',
            // 'symptoms'
        ));
    }

    public function update(Request $request, $id)
    {
        //dd($request->all());
        // $request->validate([
        //     'appointment_date'     => 'required|date',
        //     'old_patient'          => 'required|string',
        //     'casualty'             => 'required|string',
        //     'reference'            => 'nullable|string',
        //     'consultant_doctor'    => 'required|exists:doctor,id',
        //     'payment_date'         => 'nullable|date',
        //     'paid_amount'          => 'required|numeric|min:0',
        //     'payment_mode'         => 'nullable|string|max:50',
        //     'symptoms_type'        => 'required|array',
        //     'symptoms_type.*'      => 'string',
        //     'symptoms_title'       => 'required|array',
        //     'symptoms_title.*'     => 'string',
        //     'symptoms_description' => 'required|string',
        //     'known_allergies'      => 'nullable|string',
        //     'note'                 => 'nullable|string',
        // ]);
        $validator = Validator::make($request->all(), [
            'appointment_date'     => 'required|date',
            'old_patient'          => 'required|string',
            'casualty'             => 'nullable|string',
            'reference'            => 'nullable|string',
            'consultant_doctor'    => 'required|exists:doctor,id',
            'payment_date'         => 'nullable|date',
            'paid_amount'          => 'required|numeric|min:0',
            'payment_mode'         => 'nullable|string|max:50',
            'symptoms_type'        => 'nullable|array',
            'symptoms_type.*'      => 'string',
            'symptoms_title'       => 'nullable|array',
            'symptoms_title.*'     => 'string',
            'symptoms_description' => 'nullable|string',
            'known_allergies'      => 'nullable|string',
            'note'                 => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return redirect()->back()->withErrors($validator)->withInput();
        }

        DB::beginTransaction();
        $user = Auth::user();
        // dd($user);
        if (!$user || !$user->hospital_id) {
            return redirect()->back()->with('error', 'User not authenticated or hospital ID missing.');
        }
        try {
            // 🔹 Update OPD record
            $opd = OpdDetail::findOrFail($id);
            // dd($opd);
            // Doctor Details
            $opd->doctor_id = $request->consultant_doctor;

            // Visit Details
            $opd->appointment_date = $request->appointment_date;
            $opd->case_type        = $request->old_patient;
            if ($request->has('casualty')) {
                $opd->casualty = $request->casualty;
            }
            $opd->reference        = $request->reference;

            // Billing / Payment
            $opd->paid_amount  = $request->paid_amount;
            $opd->payment_date = $request->payment_date;
            $opd->payment_mode = $request->payment_mode;

            // Misc
            if ($request->has('symptoms_type')) {
                $symptomType = array_filter(
                    (array) $request->input('symptoms_type'),
                    fn ($type) => $type !== null && $type !== ''
                );
                $opd->symptoms_type = implode(", ", $symptomType);
            }
            if ($request->has('symptoms_title')) {
                $symptomTitle = array_filter(
                    (array) $request->input('symptoms_title'),
                    fn ($title) => $title !== null && $title !== ''
                );
                $opd->symptoms_title = implode(", ", $symptomTitle);
            }
            if ($request->has('symptoms_description')) {
                $opd->symptoms_description = $request->symptoms_description;
            }
            if ($request->has('known_allergies')) {
                $opd->allergies = $request->known_allergies;
            }
            if ($request->has('note')) {
                $opd->note = $request->note;
            }
            // Save OPD Record
            $opd->save();

            DB::commit();

            app(\App\Services\Audit\AuditLogger::class)->log([
                'module' => 'opd',
                'entity_type' => 'opd_details',
                'entity_id' => $opd->id,
                'parent_type' => 'opd_details',
                'parent_id' => $opd->id,
                'patient_id' => $opd->patient_id,
                'case_no' => $opd->opd_no ?? null,
                'action' => 'updated',
                'reason' => $request->input('audit_reason'),
                'new_values' => [
                    'appointment_date' => (string) $opd->appointment_date,
                    'doctor_id' => $opd->doctor_id,
                    'paid_amount' => $opd->paid_amount,
                ],
            ]);

            return redirect()->route('opd')->with('success', 'OPD record Updated successfully . ');
        } catch (\Exception $e) {
            DB::rollBack();
            dd($e);
            return redirect()->back()->withInput()->with('error', 'Failed to save OPD record: ' . $e->getMessage());
        }
    }

    public function getDoctors(Request $request)
    {
        $doctors = Doctor::all();
        return response()->json($doctors, 200, [], JSON_INVALID_UTF8_SUBSTITUTE);
    }
    public function getChargeCategories(Request $request)
    {
        $chargeCategories = ChargeCategory::all();
        return response()->json($chargeCategories, 200, [], JSON_INVALID_UTF8_SUBSTITUTE);
    }
    public function getCharges(Request $request, $id)
    {
        // dd($id);
        $charges = Charge::with('taxCategory')->where('charge_category_id', $id)->whereNull('deleted_at')->get();
        // dd($charges);
        return response()->json($charges, 200, [], JSON_INVALID_UTF8_SUBSTITUTE);
    }
    public function getSymptomsType(Request $request)
    {
        // dd($id);
        $symptomTypes = SymptomsClassification::all();
        // dd($charges);
        return response()->json($symptomTypes, 200, [], JSON_INVALID_UTF8_SUBSTITUTE);
    }
    public function getSymptoms(Request $request)
    {
        $selectedTypeIds = $request->input('selectedTypeIds', []);
        if (empty($selectedTypeIds)) {
            return response()->json(['message' => 'No type IDs provided'], 400);
        }
        $symptoms = Symptom::whereIn('type', $selectedTypeIds)->get();
        // dd($symptoms);

        return response()->json($symptoms, 200, [], JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public function downloadPdf(Request $request, $id)
    {
        $opd = OpdDetail::with(['patient', 'doctor.department', 'doctor.staffDesignation'])->findOrFail($id);
        $symptomTypeIds = array_filter(array_map('trim', explode(',', (string) $opd->symptoms_type)));
        $symptomIds = array_filter(array_map('trim', explode(',', (string) $opd->symptoms_title)));
        $symptomTypes = $symptomTypeIds
            ? SymptomsClassification::whereIn('id', $symptomTypeIds)->get()
            : collect();
        $symptoms = $symptomIds
            ? Symptom::whereIn('id', $symptomIds)->get()
            : collect();

        $pdf = Pdf::loadView('admin.opd.pdf', [
            'opd' => $opd,
            'symptomTypes' => $symptomTypes,
            'symptoms' => $symptoms,
            'includeHeader' => $request->boolean('include_header', true),
            'includeFooter' => $request->boolean('include_footer', true),
            'showDoctorDetails' => $request->boolean('show_doctor_details', true),
        ])->setPaper('A4', 'portrait');

        $opdNumber = $opd->opd_no ?: 'OPD-' . $opd->id;
        $filename = 'OPD_' . preg_replace('/[^A-Za-z0-9_-]/', '_', $opdNumber) . '.pdf';

        return $pdf->stream($filename, ['Attachment' => false]);
    }

    public function showOpd(Request $request, $id)
    {
        $opd        = OpdDetail::with('patient.bloodGroup', 'patient.organisation', 'doctor', 'chargeCategory', 'charge')->where('id', $id)->firstOrFail();
        $symptomIds = array_filter(
            explode(',', $opd->symptoms_title),
            fn ($id) => $id !== null && trim($id) !== ''
        );

        // Fetch symptoms related to this OPD
        $symptoms = !empty($symptomIds)
            ? Symptom::whereIn('id', $symptomIds)->get()
            : collect();
        $vitals = Vital::all();

        $vitalDetails        = PatientVital::with('vital')->where('patient_id', $opd->patient->id)->get();
        $PatientTimelines    = PatientTimeline::with('patient')->where('patient_id', $opd->patient->id)->get();
        $medicineCategories  = MedicineCategory::all();
        $pharmacyDetails     = Pharmacy::all();
        $medicinesByCategory = Pharmacy::select('id', 'medicine_name', 'medicine_category_id')
            ->get()
            ->groupBy('medicine_category_id');
        $dosages = MedicineDosage::select('id', 'medicine_category_id', 'dosage')
            ->get()
            ->groupBy('medicine_category_id');
        $medicationReport  = MedicationReport::with('medicineDosage.unit', 'pharmacy', 'generatedBy.userRole')->where('opd_details_id', $id)->get();
        $medDosages        = MedicineDosage::all();
        $operationDetail   = OperationTheatre::with('operation.category')->where('opd_details_id', $id)->get();
        $opdCharges        = OpdCharges::with('opd', 'charge.taxCategory', 'chargeCategory.chargeType')->where('opd_id', $id)->get();
        $labInvestigations = PathologyReport::with('pathology')->where('patient_id', $opd->patient->id)->get();
        // $opdVisits         = OpdVisits::with('patient', 'opd.doctor')->where('opd_id', $id)->get();
        $opdVisits   = VisitDetail::with('opdDetail', 'doctor')->where('opd_details_id', $id)->get();
        $opdPrescriptions  = OpdPrescription::where('opd_id', $id)->get();
        $transactions      = Transaction::with('opd')->where('opd_id', $opd->id)->where('patient_id', $opd->patient->id)->get();
        $opdSymptoms = [];
        foreach ($opdVisits as $opdDetail) {
            // Split comma-separated symptom IDs and clean up
            $symptomIds = array_filter(
                explode(',', $opdDetail->symptoms_title ?? ''),
                fn ($id) => $id !== null && trim($id) !== ''
            );

            // Fetch symptoms related to this OPD
            $symptoms = !empty($symptomIds)
                ? Symptom::whereIn('id', $symptomIds)->get()
                : collect();

            // Store in array using OPD number as key
            $opdSymptoms[$opdDetail->opd_no] = $symptoms;
        }
        $doctors     = Doctor::all();
        $findings    = Finding::all();
        $pathologies = Pathology::all();
        $radiologies = Radio::all();
        $doseIntervals = DoseInterval::select('id', 'name')->get();
        $doseDurations  = DoseDuration::select('id', 'name')->get();
        // Store in array using OPD number as key
        return view('admin.opd.opd_view', compact('opd', 'symptoms','transactions', 'vitals', 'vitalDetails', 'pharmacyDetails', 'medDosages', 'dosages', 'PatientTimelines', 'medicineCategories', 'medicationReport', 'operationDetail', 'opdCharges', 'labInvestigations', 'opdVisits', 'opdSymptoms', 'opdPrescriptions', 'pathologies', 'radiologies', 'doseIntervals', 'doseDurations'));
    }

    public function storePrescription(Request $request)
    {
        Log::info('Prescription request data (before validation):', $request->all());
        $request->validate([
            'opd_id'              => 'required|string',
            'header_note'         => 'nullable|string',
            'footer_note'         => 'nullable|string',
            'finding_description' => 'nullable|string',
            'finding_print'       => 'nullable|string',
            'finding_type'        => 'nullable|array',
            'finding_type.*'      => 'string',
            'findings'            => 'nullable|array',
            'findings.*'          => 'string',
            'pathology'           => 'nullable|array',
            'pathology.*'         => 'string',
            'radiology'           => 'nullable|array',
            'radiology.*'         => 'string',
            'visible'             => 'nullable|array',
            'visible.*'           => 'string',
            'medicine_categories'     => 'nullable|array',
            'medicine_categories.*'   => 'nullable|string',
            'medicines'               => 'nullable|array',
            'medicines.*'             => 'nullable|string',
            'dosages'                 => 'nullable|array',
            'dosages.*'               => 'nullable|string',
            'interval_dosages'        => 'nullable|array',
            'interval_dosages.*'      => 'nullable|string',
            'duration_dosages'        => 'nullable|array',
            'duration_dosages.*'      => 'nullable|string',
            'instructions'            => 'nullable|array',
            'instructions.*'          => 'nullable|string',
        ]);
        // dd($request->all());
        $findingTypes = array_filter($request->input('finding_type', []));
        $findings     = array_filter($request->input('findings', []));
        $pathology_ids = array_filter($request->input('pathology', []));
        $radiology_ids = array_filter($request->input('radiology', []));
        $notification_to = array_filter($request->input('visible', []));
        $implodedFindingTypes = implode(", ", $findingTypes);
        $implodedFindings     = implode(", ", $findings);
        $implodedPathologies  = implode(", ", $pathology_ids);
        $implodedRadiologies  = implode(", ", $radiology_ids);
        $implodedVisibles     = implode(", ", $notification_to);

        // Handle file upload
        $attachment     = null;
        $attachmentName = null;
        if ($request->hasFile('document')) {
            $file           = $request->file('document');
            $attachmentName = $file->getClientOriginalName();
            $attachment     = $file->store('prescription_documents', 'public');
        }

        // Generate prescription number
        $lastPrescription = OpdPrescription::orderBy('id', 'desc')->first();
        if ($lastPrescription && preg_match('/OPDP(\d+)/', $lastPrescription->prescription_number, $matches)) {
            $lastNumber = intval($matches[1]);
        } else {
            $lastNumber = 0;
        }
        $prescriptionPrefix = Prefix::where("type", 'opd_pre')->firstOrFail();
        $nextNumber         = str_pad($lastNumber + 1, 4, '0', STR_PAD_LEFT);
        $prescriptionNo     = $prescriptionPrefix->prefix . $nextNumber;

        // Get user info for hospital_id and branch_id
        $user = Auth::user();

        $prescription         = OpdPrescription::create([
            'prescription_number' => $prescriptionNo,
            'opd_id'              => $request->opd_id,
            'prescribed_by'       => $request->prescribe_by,
            'header_note'         => $request->header_note ?? null,
            'footer_note'         => $request->footer_note ?? null,
            'finding_description' => $request->finding_description ?? null,
            'is_finding_print'    => $request->finding_print ?? null,
            'date'                => Carbon::now()->toDateString(),
            'finding_categories'  => $implodedFindingTypes,
            'findings'            => $implodedFindings,
            'pathology_id'        => $implodedPathologies,
            'radiology_id'        => $implodedRadiologies,
            'notification_to'     => $implodedVisibles,
            'attachment'          => $attachment,     // NEW
            'attachment_name'     => $attachmentName, // NEW
        ]);
        if ($request->filled('medicines')) {
            foreach ($request->medicines as $i => $med) {

                OpdMedicine::create([
                    "prescription_id"    => $prescription->id,
                    "pharmacy_id"        => intval($med),
                    "medicine_dosage_id" => intval($request->dosages[$i] ?? 0),
                    "dose_interval_id"   => intval($request->interval_dosages[$i] ?? 0),
                    "dose_duration_id"   => intval($request->duration_dosages[$i] ?? 0),
                    "instruction"        => $request->instructions[$i] ?? null,
                ]);
            }
        }

        app(\App\Services\Audit\AuditLogger::class)->log([
            'module' => 'opd',
            'entity_type' => 'opd_prescriptions',
            'entity_id' => $prescription->id,
            'parent_type' => 'opd_details',
            'parent_id' => $prescription->opd_id,
            'patient_id' => optional(OpdDetail::find($prescription->opd_id))->patient_id,
            'case_no' => $prescription->prescription_number,
            'action' => 'created',
            'reason' => $request->input('audit_reason'),
        ]);

        // Sync pathology to PMS (same pattern as IPD). Do not fail the Rx save if PMS is down.
        $flash = 'Prescription created successfully.';
        if (! empty($pathology_ids)) {
            $pmsSync = $this->syncOpdPathologyToPms($prescription->fresh());
            if (! empty($pmsSync['success'])) {
                $orderNo = $pmsSync['data']['pms_order_no'] ?? null;
                $flash .= $orderNo
                    ? ' Pathology synced to PMS (order '.$orderNo.').'
                    : ' Pathology synced to PMS.';
            } else {
                $flash .= ' Pathology PMS sync pending: '.($pmsSync['message'] ?? 'unknown error');
            }
        }

        return redirect()->back()->with('success', $flash);
    }

    public function createOpdMedication(Request $request)
    {
        try {

            $request->validate([
                'date'     => 'required|date',
                'time'     => 'required|date_format:H:i',
                'med_cat'  => 'required|exists:medicine_category,id',
                'med_name' => 'required|exists:pharmacy,id',
                'dosage'   => 'required|exists:medicine_dosage,id',
                'remark'   => 'nullable|string',
                'opd_id'   => 'required|exists:opd_details,id',
            ]);

            MedicationReport::create([
                'opd_details_id'     => $request->opd_id,
                'medicine_dosage_id' => $request->dosage,
                'pharmacy_id'        => $request->med_name,
                'date'               => $request->date,
                'time'               => $request->time,
                'remark'             => $request->remark,
                'generated_by'       => 1,
            ]);
            return redirect()->back()->with('success', 'Medication created successfully.');
        } catch (Exception $e) {
            //throw $th;
            return back()->with('error', 'Something went wrong: ' . $e->getMessage());
        }
    }

    public function getOpdById(Request $request, $id)
    {
        $opd = OpdDetail::with('patient.bloodGroup', 'doctor.department')->where('id', $id)->firstOrFail();
        return response()->json($opd, 200, [], JSON_INVALID_UTF8_SUBSTITUTE);
    }
    public function getOpdMedicineById(Request $request, $id)
    {
        // $opdPrescription = OpdPrescription::where('visit_id', $id)->firstOrFail();
        $opdMedicines    = OpdMedicine::with('pharmacy', 'medicineDosage.unit', 'doseInterval', 'doseDuration')->where('prescription_id', $id)->get();
        // dd($opdMedicines);
        return response()->json($opdMedicines, 200, [], JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public function getOpdRadPathById($id)
    {
        $prescription = OpdPrescription::with('prescribedBy')->find($id);

        if (! $prescription) {
            return response()->json([
                'prescription' => null,
                'pathology'    => [],
                'radiology'    => [],
            ]);
        }

        // Convert "3,4" → [3,4]
        $pathologyIds = $prescription->pathology_id
            ? array_filter(explode(',', $prescription->pathology_id))
            : [];

        $radiologyIds = $prescription->radiology_id
            ? array_filter(explode(',', $prescription->radiology_id))
            : [];

        $pathology = Pathology::whereIn('id', $pathologyIds)->get();
        $radiology = Radio::whereIn('id', $radiologyIds)->get();

        return response()->json([
            'prescription' => $prescription,
            'pathology'    => $pathology,
            'radiology'    => $radiology,
        ]);
    }

    public function getChargeTypes(Request $request)
    {
        $chargeTypes = ChargeTypeMaster::whereNotIn('charge_type', ['IPD', 'OPD'])->get();
        return response()->json($chargeTypes, 200, [], JSON_INVALID_UTF8_SUBSTITUTE);
    }
    public function getChargeCategoriesByTypeId(Request $request, $id)
    {
        $chargeCategories = ChargeCategory::where('charge_type_id', $id)->get();
        return response()->json($chargeCategories, 200, [], JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public function addOpdCharge(Request $request)
    {
        // dd($request->charge_category);         // dd($request->all());
        $count = count($request->charge_type); // Number of rows

        for ($i = 0; $i < $count; $i++) {

            OpdCharges::create([
                'opd_id'              => $request->opd_id ?? null,
                'charge_type_id'      => $request->charge_type[$i],
                'charge_category_id'  => $request->charge_category[$i],
                'charge_id'           => $request->charge_id[$i],
                'standard_charge'     => $request->standard_charge[$i],
                'tpa_charge'          => $request->tpa_charge[$i],
                'qty'                 => $request->qty[$i],
                'total'               => $request->total[$i],
                'discount_percentage' => $request->discount_percentage[$i],
                'tax'                 => $request->tax[$i],
                'net_amount'          => $request->net_amount[$i],
                'charge_note'         => $request->charge_note[$i],
                'date'                => $request->charge_date[$i],
            ]);
        }

        app(\App\Services\Audit\AuditLogger::class)->log([
            'module' => 'opd',
            'entity_type' => 'opd_charges',
            'entity_id' => null,
            'parent_type' => 'opd_details',
            'parent_id' => $request->opd_id,
            'patient_id' => null,
            'case_no' => null,
            'action' => 'created',
            'reason' => $request->input('audit_reason'),
            'meta' => ['rows' => $count],
        ]);

        return redirect()->back()->with('success', 'Charges saved successfully!');
    }
    public function storeVisitDetails(Request $request)
    {
        // ----------------------------------------
        // ✅ VALIDATOR (No ValidationException)
        // ----------------------------------------
        $validator = Validator::make($request->all(), [
            'opd_id'           => 'required|exists:opd_details,id',
            'patient_id'       => 'required|exists:patients,id',
            'appointment_date' => 'required|date',
            'doctor_id'        => 'required|exists:doctor,id',

            'symptoms_type'    => 'nullable|array',
            'symptoms_type.*'      => 'nullable|integer|exists:symptoms_classification,id',
            'symptoms_title'   => 'nullable|array',

            'bp'               => 'nullable|string',
            'height'           => 'nullable|string',
            'weight'           => 'nullable|string',
            'pulse'            => 'nullable|string',
            'temperature'      => 'nullable|string',
            'respiration'      => 'nullable|string',

            'payment_mode'     => 'nullable|string',
        ]);

        // ----------------------------------------
        // 🔥 If validation fails → Dump all errors
        // ----------------------------------------
        if ($validator->fails()) {
            dd($validator->errors()->toArray());
        }

        try {

            $symptomType          = array_filter((array) $request->input('symptoms_type', []), fn ($type) => $type !== null && $type !== '');
            $symptomTitle         = array_filter((array) $request->input('symptoms_title', []), fn ($title) => $title !== null && $title !== '');
            $implodedSymptomTitle = implode(", ", $symptomTitle);

            DB::beginTransaction();

            $user = Auth::user();

            // ----------------------------------------
            // 🔥 GENERATE VISIT NUMBER
            // ----------------------------------------
            $lastVisit = VisitDetail::orderBy('id', 'desc')->first();
            if ($lastVisit && preg_match('/OCID(\d+)/', $lastVisit->checkup_id, $matches)) {
                $lastNumber = intval($matches[1]);
            } else {
                $lastNumber = 0;
            }

            $visitPrefix = Prefix::where("type", 'opd_checkup_id')->firstOrFail();
            $nextNumber  = str_pad($lastNumber + 1, 4, '0', STR_PAD_LEFT);
            $visitNo     = $visitPrefix->prefix . $nextNumber;

            // ----------------------------------------
            // 🔥 SAVE VISIT DETAILS
            // ----------------------------------------
            $visit = new VisitDetail();

            $visit->hospital_id       = $user->hospital_id;
            $visit->branch_id         = $user->branch_id;
            $visit->checkup_id        = $visitNo;
            $visit->opd_details_id    = $request->opd_id;
            $visit->patient_id        = $request->patient_id;
            $visit->organisation_id   = $request->organisation_id ?? null;
            $visit->patient_charge_id = $request->patient_charge_id ?? null;
            $visit->transaction_id    = null;

            $visit->cons_doctor      = $request->doctor_id;
            $visit->case_type        = $request->case_type;
            $visit->appointment_date = $request->appointment_date;

            $visit->symptoms_type = $symptomType ? (int) reset($symptomType) : null;
            $visit->symptoms      = $implodedSymptomTitle ?? "";
            $visit->bp            = $request->bp;
            $visit->height        = $request->height;
            $visit->weight        = $request->weight;
            $visit->pulse         = $request->pulse;
            $visit->temperature   = $request->temperature;
            $visit->respiration   = $request->respiration;

            $visit->known_allergies = $request->known_allergies;
            $visit->note            = $request->note;
            $visit->note_remark     = $request->note_remark;

            $visit->payment_mode = $request->payment_mode;
            $visit->generated_by = $user->id;
            $visit->live_consult = $request->live_consultation;

            $visit->patient_old = $request->case_type == "Old Patient" ? 1 : 0;
            $visit->casualty    = $request->casualty;
            $visit->refference  = $request->reference;
            $visit->date        = now()->format('Y-m-d');

            $visit->is_antenatal = 0;
            $visit->can_delete   = 1;

            $visit->save();

            DB::commit();

            return redirect()->back()->with('success', 'Visit details saved successfully!');
        } catch (\Exception $e) {

            DB::rollBack();
            return redirect()->back()->with('error', "Something went wrong: " . $e->getMessage());
        }
    }
    public function editPrescription($id)
    {
        $prescription = OpdPrescription::with(['medicines.pharmacy.medicineCategory.dosages'])->findOrFail($id);
        if (isset($_GET['view'])) {
            return $prescription;
        }
        $doctors     = Doctor::all();
        $findings    = Finding::all();
        $findingCategories = FindingCategory::all();
        $pathologies = Pathology::all();
        $selectedPathologies = $prescription->pathology_id
            ? explode(',', $prescription->pathology_id)
            : [];
        $radiologies = Radio::all();
        $selectedRadiologyIds = $prescription->radiology_id
            ? explode(',', $prescription->radiology_id)
            : [];
        $doseIntervals = DoseInterval::select('id', 'name')->get();
        $doseDurations  = DoseDuration::select('id', 'name')->get();
        $medicineCategories  = MedicineCategory::all();
        return view('admin.opd.prescription.edit', compact('prescription', 'doctors', 'findings', 'pathologies', 'radiologies', 'doseIntervals', 'doseDurations', 'selectedPathologies', 'selectedRadiologyIds', 'findingCategories', 'medicineCategories'));
    }
    public function updatePrescription(Request $request, $id)
    {
        Log::info('Prescription update request data (before validation):', $request->all());

        $request->validate([
            'header_note'         => 'nullable|string',
            'footer_note'         => 'nullable|string',
            'finding_description' => 'nullable|string',
            'finding_print'       => 'nullable|string',
            'finding_type'        => 'nullable|array',
            'finding_type.*'      => 'string',
            'findings'            => 'nullable|array',
            'findings.*'          => 'string',
            'pathology'           => 'nullable|array',
            'pathology.*'         => 'string',
            'radiology'           => 'nullable|array',
            'radiology.*'         => 'string',
            'visible'             => 'nullable|array',
            'visible.*'           => 'string',
            'medicine_categories' => 'nullable|array',
            'medicine_categories.*' => 'nullable|string',
            'medicines'           => 'nullable|array',
            'medicines.*'         => 'nullable|string',
            'dosages'             => 'nullable|array',
            'dosages.*'           => 'nullable|string',
            'interval_dosages'    => 'nullable|array',
            'interval_dosages.*'  => 'nullable|string',
            'duration_dosages'    => 'nullable|array',
            'duration_dosages.*'  => 'nullable|string',
            'instructions'        => 'nullable|array',
            'instructions.*'      => 'nullable|string',
        ]);

        $prescription = OpdPrescription::findOrFail($id);

        $findingTypes     = array_filter($request->input('finding_type', []));
        $findings         = array_filter($request->input('findings', []));
        $pathology_ids    = array_filter($request->input('pathology', []));
        $radiology_ids    = array_filter($request->input('radiology', []));
        $caseIds = array_values(array_filter([$prescription->id, $prescription->opd_id]));
        $cancelledPathIds = \App\Models\PathologyReport::where('is_cancelled', 1)
            ->whereIn('pathology_bill_id', \App\Models\PathologyBilling::whereIn('case_reference_id', $caseIds)->pluck('id'))
            ->pluck('pathology_id')
            ->all();
        $cancelledRadIds = \App\Models\RadiologyReport::where('is_cancelled', 1)
            ->whereIn('radiology_bill_id', \App\Models\RadiologyBilling::whereIn('case_reference_id', $caseIds)->pluck('id'))
            ->pluck('radiology_id')
            ->all();
        $pathology_ids = array_values(array_unique(array_merge($pathology_ids, $cancelledPathIds)));
        $radiology_ids = array_values(array_unique(array_merge($radiology_ids, $cancelledRadIds)));
        $notification_to  = array_filter($request->input('visible', []));
        $implodedFindingTypes = implode(", ", $findingTypes);
        $implodedFindings     = implode(", ", $findings);
        $implodedPathologies  = implode(", ", $pathology_ids);
        $implodedRadiologies  = implode(", ", $radiology_ids);
        $implodedVisibles     = implode(", ", $notification_to);

        // Handle file upload
        if ($request->hasFile('document')) {
            $file = $request->file('document');
            $attachmentName = $file->getClientOriginalName();
            $attachment     = $file->store('prescription_documents', 'public');

            // Optionally delete old attachment
            if ($prescription->attachment) {
                Storage::disk('public')->delete($prescription->attachment);
            }

            $prescription->attachment      = $attachment;
            $prescription->attachment_name = $attachmentName;
        }

        // Update prescription fields
        $prescription->update([
            'prescribed_by'       => $request->prescribe_by,
            'header_note'         => $request->header_note ?? null,
            'footer_note'         => $request->footer_note ?? null,
            'finding_description' => $request->finding_description ?? null,
            'is_finding_print'    => $request->finding_print ?? null,
            'finding_categories'  => $implodedFindingTypes,
            'findings'            => $implodedFindings,
            'pathology_id'        => $implodedPathologies,
            'radiology_id'        => $implodedRadiologies,
            'notification_to'     => $implodedVisibles,
        ]);

        // Update medicines: delete old and insert new
        OpdMedicine::where('prescription_id', $prescription->id)->delete();

        if ($request->filled('medicines')) {
            foreach ($request->medicines as $i => $med) {
                OpdMedicine::create([
                    "prescription_id"    => $prescription->id,
                    "pharmacy_id"        => intval($med),
                    "medicine_dosage_id" => intval($request->dosages[$i] ?? 0),
                    "dose_interval_id"   => intval($request->interval_dosages[$i] ?? 0),
                    "dose_duration_id"   => intval($request->duration_dosages[$i] ?? 0),
                    "instruction"        => $request->instructions[$i] ?? null,
                ]);
            }
        }

        app(\App\Services\Audit\AuditLogger::class)->log([
            'module' => 'opd',
            'entity_type' => 'opd_prescriptions',
            'entity_id' => $prescription->id,
            'parent_type' => 'opd_details',
            'parent_id' => $prescription->opd_id,
            'patient_id' => optional(OpdDetail::find($prescription->opd_id))->patient_id,
            'case_no' => $prescription->prescription_number,
            'action' => 'updated',
            'reason' => $request->input('audit_reason'),
            'new_values' => [
                'prescribed_by' => $prescription->prescribed_by,
                'pathology_id' => $prescription->pathology_id,
                'radiology_id' => $prescription->radiology_id,
            ],
        ]);

        // Re-sync all pathology on this Rx to PMS (idempotent via OPD-RX-{id}).
        $flash = 'Prescription updated successfully.';
        $hasPathology = trim((string) ($prescription->pathology_id ?? '')) !== '';
        if ($hasPathology || ! empty($pathology_ids)) {
            $pmsSync = $this->syncOpdPathologyToPms($prescription->fresh());
            if (! empty($pmsSync['success'])) {
                $orderNo = $pmsSync['data']['pms_order_no'] ?? null;
                $flash .= $orderNo
                    ? ' Pathology synced to PMS (order '.$orderNo.').'
                    : ' Pathology synced to PMS.';
            } elseif (empty($pmsSync['skipped']) && $hasPathology) {
                $flash .= ' Pathology PMS sync pending: '.($pmsSync['message'] ?? 'unknown error');
            }
        }

        return redirect()
            ->route('opd.show', ['id' => $prescription->opd_id, 'tab' => 'prescription'])
            ->with('success', $flash);
    }

    /**
     * Manual / recovery sync: push OPD prescription pathology to PMS.
     */
    public function syncPrescriptionToPms($id): \Illuminate\Http\JsonResponse
    {
        $prescription = OpdPrescription::findOrFail($id);
        $result = $this->syncOpdPathologyToPms($prescription->fresh());

        return response()->json([
            'success' => (bool) ($result['success'] ?? false),
            'prescription_id' => $prescription->id,
            'prescription_number' => $prescription->prescription_number,
            'pms_sync' => $result,
        ], ! empty($result['success']) ? 200 : 422);
    }

    /**
     * @param  list<int>|null  $onlyPathologyIds
     * @return array{success: bool, message: string, data?: mixed, skipped?: bool}
     */
    private function syncOpdPathologyToPms(OpdPrescription $prescription, ?array $onlyPathologyIds = null): array
    {
        $pmsBaseUrl = config('services.pms.base_url');
        if (! $pmsBaseUrl) {
            Log::warning('OPD PMS sync skipped: services.pms.base_url is empty', [
                'prescription_id' => $prescription->id ?? null,
            ]);

            return [
                'success' => false,
                'message' => 'PMS_BASE_URL is not configured on HIMS',
                'skipped' => true,
            ];
        }

        try {
            $pmsResult = app(PmsBridgeService::class)->sendOpdPathologyOrder($prescription, $onlyPathologyIds);
            if (! empty($pmsResult['success'])) {
                Log::info('OPD pathology order synced to PMS', [
                    'prescription_id' => $prescription->id ?? null,
                    'only_pathology_ids' => $onlyPathologyIds,
                    'message' => $pmsResult['message'] ?? null,
                    'pms_order_no' => $pmsResult['data']['pms_order_no'] ?? null,
                ]);
            } else {
                Log::warning('OPD pathology PMS sync failed', [
                    'prescription_id' => $prescription->id ?? null,
                    'only_pathology_ids' => $onlyPathologyIds,
                    'message' => $pmsResult['message'] ?? null,
                    'data' => $pmsResult['data'] ?? null,
                ]);
            }

            return [
                'success' => (bool) ($pmsResult['success'] ?? false),
                'message' => (string) ($pmsResult['message'] ?? 'Unknown PMS sync result'),
                'data' => $pmsResult['data'] ?? null,
            ];
        } catch (\Throwable $e) {
            Log::error('Error sending OPD pathology order to PMS: '.$e->getMessage(), [
                'prescription_id' => $prescription->id ?? null,
            ]);

            return [
                'success' => false,
                'message' => $e->getMessage(),
            ];
        }
    }

    public function printPrescription(){
        return "Under Development";
    }
    public function reports()
    {
       return view('admin.reports.opd.index');
    }
    public function opdReport(Request $request)
    {
        $opdReports = OpdDetail::query()
            ->join('opd_visits', 'opd_visits.opd_id', '=', 'opd_details.id')
            ->with(['patient', 'doctor'])
            ->select('opd_details.*', 'opd_visits.visit_id', 'opd_visits.created_at')
            ->when($request->date_from && $request->date_to, function ($q) use ($request) {
                $q->whereBetween('opd_visits.created_at', [
                    $request->date_from,
                    $request->date_to,
                ]);
            })
            ->when($request->gender, function ($q) use ($request) {
                $q->whereHas('patient', function ($sub) use ($request) {
                    $sub->where('gender', $request->gender);
                });
            })
            ->when($request->search, function ($q) use ($request) {
                $q->where('opd_visits.opd_id', 'like', '%' . $request->search . '%');
            })
            ->orderBy('opd_visits.created_at', 'desc')
            ->get();

        return view('admin.reports.opd.opd_reports', compact('opdReports'));
    }
    public function opdBalanceReport(Request $request)
{
    $opdReports = OpdDetail::query()

        ->with(['patient', 'visits'])

        ->withSum('charge as amount_charged', 'standard_charge')
        ->withSum('transactions as amount_paid', 'amount')

        ->when($request->date_from && $request->date_to, function ($q) use ($request) {
            $q->whereHas('visits', function ($sub) use ($request) {
                $sub->whereBetween('appointment_date', [
                    $request->date_from,
                    $request->date_to
                ]);
            });
        })

        ->when($request->gender, function ($q) use ($request) {
            $q->whereHas('patient', function ($sub) use ($request) {
                $sub->where('gender', $request->gender);
            });
        })

        ->when($request->search, function ($q) use ($request) {
            $q->where('opd_no', 'like', '%' . $request->search . '%');
        })

        ->orderByDesc('id')
        ->get()
        ->map(function ($opd) {
            $opd->amount_charged = $opd->amount_charged ?? 0;
            $opd->amount_paid = $opd->amount_paid ?? 0;
            $opd->balance = $opd->amount_charged - $opd->amount_paid;
            return $opd;
        });

    return view('admin.reports.opd.opd_balance_reports', compact('opdReports'));
}



}
