<?php

namespace App\Http\Controllers;

use App\Models\Pathology;
use App\Models\Radio;
use App\Models\Hospital;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;
use RuntimeException;

class EstimateController extends Controller
{
    public function index(): View
    {
        $pathologyTests = Pathology::query()
            ->orderBy('test_name')
            ->get(['id', 'test_name', 'standard_charge_opd', 'standard_charge_ipd'])
            ->map(function (Pathology $test) {
                return [
                    'id' => $test->id,
                    'name' => $test->test_name,
                    'rate_opd' => (float) ($test->standard_charge_opd ?? 0),
                    'rate_ipd' => (float) ($test->standard_charge_ipd ?? 0),
                ];
            })
            ->values();

        $radioColumns = ['id', 'test_name'];
        $hasRadiologyChargeId = Schema::hasColumn('radio', 'charge_id');

        foreach (['standard_charge_opd', 'standard_charge_ipd', 'standard_charge', 'amount'] as $rateColumn) {
            if (Schema::hasColumn('radio', $rateColumn)) {
                $radioColumns[] = $rateColumn;
            }
        }

        if ($hasRadiologyChargeId) {
            $radioColumns[] = 'charge_id';
        }

        if (count($radioColumns) === 2 && !$hasRadiologyChargeId) {
            throw new RuntimeException('The radio table has no supported rate columns or charge_id.');
        }

        $radiologyQuery = Radio::query();
        if ($hasRadiologyChargeId) {
            $radiologyQuery->with('charge:id,standard_charge');
        }

        $radiologyTests = $radiologyQuery
            ->orderBy('test_name')
            ->get($radioColumns)
            ->map(function (Radio $test) use ($hasRadiologyChargeId) {
                $chargeRate = $hasRadiologyChargeId && $test->charge
                    ? $test->charge->standard_charge
                    : null;
                $baseRate = $test->standard_charge ?? $test->amount ?? $chargeRate ?? 0;

                return [
                    'id' => $test->id,
                    'name' => $test->test_name,
                    'rate_opd' => (float) ($test->standard_charge_opd ?? $baseRate),
                    'rate_ipd' => (float) ($test->standard_charge_ipd ?? $baseRate),
                ];
            })
            ->values();

        $hospital = Hospital::first();

        return view('admin.estimates.index', compact('pathologyTests', 'radiologyTests', 'hospital'));
    }
}
