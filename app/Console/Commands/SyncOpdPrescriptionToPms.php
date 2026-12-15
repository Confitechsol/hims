<?php

namespace App\Console\Commands;

use App\Models\OpdPrescription;
use App\Services\PmsBridgeService;
use Illuminate\Console\Command;

class SyncOpdPrescriptionToPms extends Command
{
    protected $signature = 'hims:sync-opd-prescription-to-pms {prescription : Prescription id or number e.g. OPDP0001}';

    protected $description = 'Force-push an OPD prescription pathology tests to PMS Orders';

    public function handle(PmsBridgeService $bridge): int
    {
        $key = trim((string) $this->argument('prescription'));
        $prescription = ctype_digit($key)
            ? OpdPrescription::find((int) $key)
            : OpdPrescription::where('prescription_number', $key)->first();

        if (! $prescription) {
            $this->error("OPD prescription not found: {$key}");

            return self::FAILURE;
        }

        $this->info("Syncing {$prescription->prescription_number} (id={$prescription->id}) to PMS...");
        $result = $bridge->sendOpdPathologyOrder($prescription->fresh());

        if (! empty($result['success'])) {
            $orderNo = $result['data']['pms_order_no'] ?? 'n/a';
            $this->info('OK — PMS order: '.$orderNo);

            return self::SUCCESS;
        }

        $this->error('FAILED — '.($result['message'] ?? 'unknown'));
        if (! empty($result['data'])) {
            $this->line(json_encode($result['data'], JSON_PRETTY_PRINT));
        }

        return self::FAILURE;
    }
}
