<?php

namespace App\Services;

use App\Models\IpdPrescription;
use App\Models\IpdPrescriptionTest;
use App\Models\OpdPrescription;
use App\Models\Pathology;
use App\Models\PathologyParameterDetail;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class PmsBridgeService
{
    /**
     * Send IPD pathology prescription tests to PMS as an order.
     *
     * This uses the mapping and payload shape described in hims-pms-integration-plan.md.
     * It ONLY sends pathology tests (not radiology/pharmacy).
     *
     * @param IpdPrescription $prescription
     * @param  list<int>|null  $onlyPathologyIds  When set, only these HIMS pathology IDs are sent (e.g. newly added on edit).
     * @return array ['success' => bool, 'message' => string, 'data' => mixed|null]
     */
    public function sendIpdPathologyOrder(IpdPrescription $prescription, ?array $onlyPathologyIds = null): array
    {
        try {
            $ipd = $prescription->ipd()->with('patient', 'bedGroup', 'bedDetail', 'doctor')->first();
            $prescription->loadMissing('prescribedBy');
            if (!$ipd || !$ipd->patient) {
                return [
                    'success' => false,
                    'message' => 'IPD or patient not found for prescription '.$prescription->id,
                    'data' => null,
                ];
            }

            // Collect pathology test IDs from normalized tests table
            $query = IpdPrescriptionTest::where('ipd_prescription_id', $prescription->id)
                ->whereNotNull('pathology_id');

            if ($onlyPathologyIds !== null) {
                $only = array_values(array_unique(array_map('intval', $onlyPathologyIds)));
                if (empty($only)) {
                    return [
                        'success' => false,
                        'message' => 'No pathology tests to send for prescription '.$prescription->id,
                        'data' => null,
                    ];
                }
                $query->whereIn('pathology_id', $only);
            }

            $pathologyTestIds = $query
                ->pluck('pathology_id')
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values()
                ->all();

            // Fallback: legacy CSV column when ipd_prescription_tests rows are missing
            if (empty($pathologyTestIds) && ! empty($prescription->pathology_id)) {
                $pathologyTestIds = collect(preg_split('/\s*,\s*/', (string) $prescription->pathology_id) ?: [])
                    ->map(fn ($id) => (int) trim((string) $id))
                    ->filter(fn ($id) => $id > 0)
                    ->unique()
                    ->values()
                    ->all();
                if ($onlyPathologyIds !== null) {
                    $only = array_fill_keys(array_map('intval', $onlyPathologyIds), true);
                    $pathologyTestIds = array_values(array_filter(
                        $pathologyTestIds,
                        fn ($id) => isset($only[$id])
                    ));
                }
            }

            if (empty($pathologyTestIds)) {
                return [
                    'success' => false,
                    'message' => 'No pathology tests to send for prescription '.$prescription->id,
                    'data' => null,
                ];
            }

            // Include names as well so PMS does not need to rely only on ID mapping.
            $pathologyMap = Pathology::whereIn('id', $pathologyTestIds)
                ->get(['id', 'test_name', 'short_name'])
                ->keyBy('id');

            // Fetch parameter metadata (reference range + unit) for each pathology test.
            $parameterDetailsByPathology = PathologyParameterDetail::with(['parameter.unitRelation'])
                ->whereIn('pathology_id', $pathologyTestIds)
                ->get()
                ->groupBy('pathology_id');

            $testsPayload = collect($pathologyTestIds)->map(function ($testId) use ($pathologyMap, $parameterDetailsByPathology) {
                $pathology = $pathologyMap->get((int) $testId);
                $parameterRows = collect();
                if (isset($parameterDetailsByPathology[(int) $testId])) {
                    $parameterRows = collect($parameterDetailsByPathology[(int) $testId])->map(function ($detail) {
                        $parameter = $detail->parameter;
                        return [
                            'parameter_name' => $parameter->parameter_name ?? null,
                            'reference_interval' => $parameter->reference_range ?? null,
                            'unit' => $parameter->unitRelation->unit_name ?? null,
                        ];
                    })->filter(function ($row) {
                        return !empty($row['parameter_name']) || !empty($row['reference_interval']) || !empty($row['unit']);
                    })->values();
                }

                $referenceIntervals = $parameterRows->pluck('reference_interval')->filter()->unique()->values()->all();
                $units = $parameterRows->pluck('unit')->filter()->unique()->values()->all();

                return [
                    'external_test_id' => (string) $testId,
                    'external_test_name' => $pathology->test_name ?? ('HIMS test '.$testId),
                    'external_test_short_name' => $pathology->short_name ?? null,
                    // Test-level convenience fields for PMS UI.
                    'reference_interval' => !empty($referenceIntervals) ? implode(', ', $referenceIntervals) : null,
                    'unit' => !empty($units) ? implode(', ', $units) : null,
                    // Parameter-wise metadata for structured entry in PMS.
                    'parameters' => $parameterRows->all(),
                ];
            })->values()->all();

            $patient = $ipd->patient;
            $doctor = $ipd->doctor ?: $prescription->prescribedBy;
            $genderRaw = strtolower(trim((string) ($patient->gender ?? '')));
            $gender = in_array($genderRaw, ['male', 'female', 'other'], true)
                ? $genderRaw
                : (in_array($genderRaw, ['m', 'man', 'boy'], true)
                    ? 'male'
                    : (in_array($genderRaw, ['f', 'woman', 'girl'], true) ? 'female' : null));

            $payload = [
                'external_system' => 'HIMS',
                'external_patient_id' => (string) ($patient->id ?? ''),
                // Stable id so edit/re-sync appends to the same PMS order instead of duplicating.
                'external_order_id' => 'IPD-RX-'.(string) $prescription->id,
                'patient' => [
                    'name' => $patient->patient_name ?? '',
                    'gender' => $gender,
                    'dob' => $patient->dob ?? null,
                    'mobile' => $patient->mobileno ?? null,
                    'address' => $patient->address ?? null,
                ],
                'encounter' => [
                    'ipd_admission_id' => $ipd->ipd_no ?? (string) $ipd->id,
                    'ward' => $ipd->bedGroup->name ?? null,
                    'bed' => $ipd->bedDetail->name ?? null,
                ],
                'doctor' => [
                    'external_doctor_id' => $doctor ? (string) $doctor->id : null,
                    'name' => $doctor ? trim(($doctor->name ?? '').' '.($doctor->surname ?? '')) : null,
                ],
                'tests' => $testsPayload,
            ];

            $baseUrl = rtrim(config('services.pms.base_url', env('PMS_BASE_URL')), '/');
            $token = config('services.pms.token', env('PMS_BRIDGE_TOKEN'));

            if (!$baseUrl) {
                return [
                    'success' => false,
                    'message' => 'PMS_BASE_URL is not configured',
                    'data' => null,
                ];
            }

            $url = $baseUrl.'/api/bridge/hims/ipd-orders';

            $response = Http::withToken($token)
                ->acceptJson()
                ->timeout(60)
                ->post($url, $payload);

            Log::info('PMS bridge request sent', [
                'url' => $url,
                'prescription_id' => $prescription->id ?? null,
                'external_order_id' => $payload['external_order_id'],
                'external_patient_id' => $payload['external_patient_id'],
                'tests' => $testsPayload,
                'status' => $response->status(),
            ]);

            if (!$response->successful()) {
                $body = $response->json();
                Log::error('PMS bridge error', [
                    'status' => $response->status(),
                    'body' => $response->body(),
                    'tests_payload' => $testsPayload,
                ]);

                $msg = 'PMS returned HTTP '.$response->status();
                if (is_array($body) && ! empty($body['message'])) {
                    $msg .= ': '.$body['message'];
                }
                if (is_array($body) && ! empty($body['unmapped_tests'])) {
                    $msg .= ' (unmapped: '.implode(', ', $body['unmapped_tests']).')';
                }

                return [
                    'success' => false,
                    'message' => $msg,
                    'data' => $body,
                ];
            }

            $data = $response->json();

            $this->persistPmsOrderNo($prescription, is_array($data) ? $data : null);

            return [
                'success' => true,
                'message' => 'PMS order created',
                'data' => $data,
            ];
        } catch (\Throwable $e) {
            Log::error('Error sending IPD pathology order to PMS', [
                'prescription_id' => $prescription->id ?? null,
                'error' => $e->getMessage(),
            ]);

            return [
                'success' => false,
                'message' => $e->getMessage(),
                'data' => null,
            ];
        }
    }

    /**
     * Send OPD pathology prescription tests to PMS as an order (same bridge endpoint as IPD).
     *
     * OPD stores pathology as CSV on opd_prescription.pathology_id.
     * external_order_id = OPD-RX-{id} so edit/re-sync appends to the same PMS order.
     *
     * @param  list<int>|null  $onlyPathologyIds
     * @return array{success: bool, message: string, data: mixed|null}
     */
    public function sendOpdPathologyOrder(OpdPrescription $prescription, ?array $onlyPathologyIds = null): array
    {
        try {
            $opd = $prescription->opd()->with(['patient', 'doctor'])->first();
            $prescription->loadMissing('prescribedBy');
            if (! $opd || ! $opd->patient) {
                return [
                    'success' => false,
                    'message' => 'OPD or patient not found for prescription '.$prescription->id,
                    'data' => null,
                ];
            }

            $pathologyTestIds = collect(preg_split('/\s*,\s*/', (string) ($prescription->pathology_id ?? '')) ?: [])
                ->map(fn ($id) => (int) trim((string) $id))
                ->filter(fn ($id) => $id > 0)
                ->unique()
                ->values()
                ->all();

            if ($onlyPathologyIds !== null) {
                $only = array_fill_keys(array_map('intval', $onlyPathologyIds), true);
                $pathologyTestIds = array_values(array_filter(
                    $pathologyTestIds,
                    fn ($id) => isset($only[$id])
                ));
            }

            if (empty($pathologyTestIds)) {
                return [
                    'success' => false,
                    'message' => 'No pathology tests to send for OPD prescription '.$prescription->id,
                    'data' => null,
                ];
            }

            $testsPayload = $this->buildPathologyTestsPayload($pathologyTestIds);

            $patient = $opd->patient;
            $doctor = $prescription->prescribedBy ?: $opd->doctor;
            $genderRaw = strtolower(trim((string) ($patient->gender ?? '')));
            $gender = in_array($genderRaw, ['male', 'female', 'other'], true)
                ? $genderRaw
                : (in_array($genderRaw, ['m', 'man', 'boy'], true)
                    ? 'male'
                    : (in_array($genderRaw, ['f', 'woman', 'girl'], true) ? 'female' : null));

            $payload = [
                'external_system' => 'HIMS',
                'external_patient_id' => (string) ($patient->id ?? ''),
                'external_order_id' => 'OPD-RX-'.(string) $prescription->id,
                'patient' => [
                    'name' => $patient->patient_name ?? '',
                    'gender' => $gender,
                    'dob' => $patient->dob ?? null,
                    'mobile' => $patient->mobileno ?? null,
                    'address' => $patient->address ?? null,
                ],
                'encounter' => [
                    // PMS accepts opd_visit_id; also send ipd_admission_id fallback for older PMS builds.
                    'opd_visit_id' => $opd->opd_no ?? (string) $opd->id,
                    'ipd_admission_id' => $opd->opd_no ?? (string) $opd->id,
                    'ward' => null,
                    'bed' => null,
                ],
                'doctor' => [
                    'external_doctor_id' => $doctor ? (string) ($doctor->id ?? $doctor->doctor_id ?? '') : null,
                    'name' => $doctor ? trim(($doctor->name ?? '').' '.($doctor->surname ?? '')) : null,
                ],
                'tests' => $testsPayload,
            ];

            $baseUrl = rtrim((string) config('services.pms.base_url', env('PMS_BASE_URL')), '/');
            $token = config('services.pms.token', env('PMS_BRIDGE_TOKEN'));

            if ($baseUrl === '') {
                return [
                    'success' => false,
                    'message' => 'PMS_BASE_URL is not configured',
                    'data' => null,
                ];
            }

            // Same bridge endpoint as IPD; PMS distinguishes via OPD-RX- external_order_id.
            $url = $baseUrl.'/api/bridge/hims/ipd-orders';

            $response = Http::withToken($token)
                ->acceptJson()
                ->timeout(60)
                ->post($url, $payload);

            Log::info('PMS bridge OPD request sent', [
                'url' => $url,
                'prescription_id' => $prescription->id ?? null,
                'external_order_id' => $payload['external_order_id'],
                'external_patient_id' => $payload['external_patient_id'],
                'tests' => $testsPayload,
                'status' => $response->status(),
            ]);

            if (! $response->successful()) {
                $body = $response->json();
                Log::error('PMS bridge OPD error', [
                    'status' => $response->status(),
                    'body' => $response->body(),
                    'tests_payload' => $testsPayload,
                ]);

                $msg = 'PMS returned HTTP '.$response->status();
                if (is_array($body) && ! empty($body['message'])) {
                    $msg .= ': '.$body['message'];
                }
                if (is_array($body) && ! empty($body['unmapped_tests'])) {
                    $msg .= ' (unmapped: '.implode(', ', $body['unmapped_tests']).')';
                }

                return [
                    'success' => false,
                    'message' => $msg,
                    'data' => $body,
                ];
            }

            $data = $response->json();
            $this->persistPmsOrderNo($prescription, is_array($data) ? $data : null);

            return [
                'success' => true,
                'message' => 'PMS order created',
                'data' => $data,
            ];
        } catch (\Throwable $e) {
            Log::error('Error sending OPD pathology order to PMS', [
                'prescription_id' => $prescription->id ?? null,
                'error' => $e->getMessage(),
            ]);

            return [
                'success' => false,
                'message' => $e->getMessage(),
                'data' => null,
            ];
        }
    }

    /**
     * @param  list<int>  $pathologyTestIds
     * @return list<array<string, mixed>>
     */
    protected function buildPathologyTestsPayload(array $pathologyTestIds): array
    {
        $pathologyMap = Pathology::whereIn('id', $pathologyTestIds)
            ->get(['id', 'test_name', 'short_name'])
            ->keyBy('id');

        $parameterDetailsByPathology = PathologyParameterDetail::with(['parameter.unitRelation'])
            ->whereIn('pathology_id', $pathologyTestIds)
            ->get()
            ->groupBy('pathology_id');

        return collect($pathologyTestIds)->map(function ($testId) use ($pathologyMap, $parameterDetailsByPathology) {
            $pathology = $pathologyMap->get((int) $testId);
            $parameterRows = collect();
            if (isset($parameterDetailsByPathology[(int) $testId])) {
                $parameterRows = collect($parameterDetailsByPathology[(int) $testId])->map(function ($detail) {
                    $parameter = $detail->parameter;

                    return [
                        'parameter_name' => $parameter->parameter_name ?? null,
                        'reference_interval' => $parameter->reference_range ?? null,
                        'unit' => $parameter->unitRelation->unit_name ?? null,
                    ];
                })->filter(function ($row) {
                    return ! empty($row['parameter_name']) || ! empty($row['reference_interval']) || ! empty($row['unit']);
                })->values();
            }

            $referenceIntervals = $parameterRows->pluck('reference_interval')->filter()->unique()->values()->all();
            $units = $parameterRows->pluck('unit')->filter()->unique()->values()->all();

            return [
                'external_test_id' => (string) $testId,
                'external_test_name' => $pathology->test_name ?? ('HIMS test '.$testId),
                'external_test_short_name' => $pathology->short_name ?? null,
                'reference_interval' => ! empty($referenceIntervals) ? implode(', ', $referenceIntervals) : null,
                'unit' => ! empty($units) ? implode(', ', $units) : null,
                'parameters' => $parameterRows->all(),
            ];
        })->values()->all();
    }

    /**
     * @param  IpdPrescription|OpdPrescription  $prescription
     * @param  array<string, mixed>|null  $data
     */
    protected function persistPmsOrderNo($prescription, ?array $data): void
    {
        if (! is_array($data) || empty($data['pms_order_no'])) {
            return;
        }
        if (! Schema::hasColumn($prescription->getTable(), 'pms_order_no')) {
            return;
        }

        try {
            $prescription->pms_order_no = $data['pms_order_no'];
            $prescription->save();
        } catch (\Throwable $persistEx) {
            Log::warning('PMS order created but failed to store pms_order_no', [
                'prescription_id' => $prescription->id ?? null,
                'table' => $prescription->getTable(),
                'pms_order_no' => $data['pms_order_no'],
                'error' => $persistEx->getMessage(),
            ]);
        }
    }

    /**
     * Push a single doctor profile to PMS (report signatory cache).
     *
     * @param \App\Models\Doctor $doctor
     * @return array{success: bool, message: string, data: mixed}
     */
    public function pushDoctor(\App\Models\Doctor $doctor): array
    {
        try {
            $baseUrl = rtrim((string) config('services.pms.base_url', env('PMS_BASE_URL')), '/');
            $token = (string) config('services.pms.token', env('PMS_BRIDGE_TOKEN'));

            if ($baseUrl === '') {
                return ['success' => false, 'message' => 'PMS_BASE_URL is not configured', 'data' => null];
            }

            $degree = trim((string) ($doctor->qualification ?? ''));
            if ($degree === '') {
                $degree = trim((string) ($doctor->specialization ?? ''));
            }

            $designation = '';
            if (! empty($doctor->staff_designation_id)) {
                $sd = \App\Models\StaffDesignation::find($doctor->staff_designation_id);
                $designation = $sd ? trim((string) $sd->designation) : '';
            }
            if ($designation === '' && is_string($doctor->designation ?? null)) {
                $designation = trim((string) $doctor->designation);
            }

            $department = '';
            if (! empty($doctor->department_id)) {
                $dept = $doctor->relationLoaded('department')
                    ? $doctor->department
                    : \App\Models\Department::find($doctor->department_id);
                $department = $dept ? trim((string) ($dept->department_name ?? '')) : '';
            }

            $signatureFile = trim((string) ($doctor->signature ?? ''));
            $signatureUrl = $signatureFile !== ''
                ? url('uploads/Doctor/signatures/'.$signatureFile)
                : null;

            $payload = [
                'external_id' => (string) $doctor->id,
                'doctor_code' => $doctor->doctor_id ?? null,
                'name' => trim(($doctor->name ?? '').' '.($doctor->surname ?? '')),
                'degree' => $degree !== '' ? $degree : null,
                'qualification' => $degree !== '' ? $degree : null,
                'designation' => $designation !== '' ? $designation : null,
                'department' => $department !== '' ? $department : null,
                'department_name' => $department !== '' ? $department : null,
                'registration_no' => $doctor->registration_no ?? null,
                'signature_filename' => $signatureFile !== '' ? $signatureFile : null,
                'signature_url' => $signatureUrl,
                'is_active' => (bool) ($doctor->is_active ?? true),
            ];

            $url = $baseUrl.'/api/bridge/hims/doctors';
            $response = Http::withToken($token)->acceptJson()->timeout(30)->post($url, $payload);

            if (! $response->successful()) {
                Log::warning('PMS doctor push failed', [
                    'doctor_id' => $doctor->id,
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);

                return [
                    'success' => false,
                    'message' => 'PMS returned HTTP '.$response->status(),
                    'data' => $response->json(),
                ];
            }

            return ['success' => true, 'message' => 'Doctor pushed to PMS', 'data' => $response->json()];
        } catch (\Throwable $e) {
            Log::error('PMS doctor push exception', [
                'doctor_id' => $doctor->id ?? null,
                'error' => $e->getMessage(),
            ]);

            return ['success' => false, 'message' => $e->getMessage(), 'data' => null];
        }
    }

    /**
     * Ask PMS whether a HIMS pathology test can still be cancelled.
     *
     * @return array{success:bool,message:string,data:mixed}
     */
    public function pathologyCancelStatus(string $externalOrderId, string $externalTestId): array
    {
        return $this->postCancelBridge('cancel-status', [
            'external_system' => 'HIMS',
            'external_order_id' => $externalOrderId,
            'external_test_id' => $externalTestId,
        ]);
    }

    /**
     * Mark the matching PMS order item cancelled so report entry stays blocked.
     *
     * @return array{success:bool,message:string,data:mixed}
     */
    public function cancelPathologyTest(string $externalOrderId, string $externalTestId, string $reason): array
    {
        return $this->postCancelBridge('cancel-test', [
            'external_system' => 'HIMS',
            'external_order_id' => $externalOrderId,
            'external_test_id' => $externalTestId,
            'cancel_reason' => $reason,
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{success:bool,message:string,data:mixed}
     */
    private function postCancelBridge(string $action, array $payload): array
    {
        try {
            $baseUrl = rtrim((string) config('services.pms.base_url', env('PMS_BASE_URL')), '/');
            $token = (string) config('services.pms.token', env('PMS_BRIDGE_TOKEN'));
            if ($baseUrl === '') {
                return ['success' => false, 'message' => 'PMS base URL is not configured.', 'data' => null];
            }

            $response = Http::withToken($token)
                ->acceptJson()
                ->timeout(20)
                ->post($baseUrl.'/api/bridge/hims/'.$action, $payload);

            $body = $response->json();
            if ($response->status() === 404 && is_array($body) && ($body['code'] ?? '') === 'order_not_found') {
                return ['success' => true, 'message' => 'No PMS order found for this test.', 'data' => ['report_generated' => false, 'skipped' => true]];
            }
            if (! $response->successful()) {
                $message = is_array($body) ? (string) ($body['message'] ?? '') : '';

                return [
                    'success' => false,
                    'message' => $message !== '' ? $message : 'PMS returned HTTP '.$response->status(),
                    'data' => $body,
                ];
            }

            return [
                'success' => true,
                'message' => is_array($body) ? (string) ($body['message'] ?? 'OK') : 'OK',
                'data' => is_array($body) ? ($body['data'] ?? $body) : null,
            ];
        } catch (\Throwable $e) {
            Log::error('PMS cancel bridge failed', [
                'action' => $action,
                'payload' => $payload,
                'error' => $e->getMessage(),
            ]);

            return ['success' => false, 'message' => 'PMS is unreachable. Test was not cancelled.', 'data' => null];
        }
    }
}

