<?php

namespace App\Http\Controllers;

use App\Services\TestCancelService;
use Illuminate\Http\Request;
use RuntimeException;

class TestCancelController extends Controller
{
    public function cancelPathology(Request $request, int $reportId, TestCancelService $service)
    {
        return $this->respond($request, fn () => $service->cancelPathologyReport($reportId, $request->input('cancel_reason')));
    }

    public function cancelRadiology(Request $request, int $reportId, TestCancelService $service)
    {
        return $this->respond($request, fn () => $service->cancelRadiologyReport($reportId, $request->input('cancel_reason')));
    }

    public function billTests(Request $request, TestCancelService $service)
    {
        $type = $request->query('type');
        $billId = (int) $request->query('bill_id');
        if (! in_array($type, ['pathology', 'radiology'], true) || $billId < 1) {
            return response()->json(['message' => 'Bill type and bill id are required.'], 422);
        }

        if ($type === 'pathology') {
            $service->resyncCancelledPathologyBill($billId);
        }

        return response()->json(['data' => $service->billSummary($type, $billId)]);
    }

    private function respond(Request $request, callable $action)
    {
        try {
            $summary = $action();
        } catch (RuntimeException $e) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['message' => $e->getMessage()], 422);
            }

            return redirect()->back()->with('error', $e->getMessage());
        }

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'message' => 'Test cancelled.',
                'data' => $summary,
            ]);
        }

        $refund = (float) ($summary['refundable_amount'] ?? 0);
        $message = 'Test cancelled.';
        if ($refund > 0) {
            $message .= ' Refundable amount: Rs. '.number_format($refund, 2).'. Create a Refund receipt to return this amount.';
        }

        return redirect()->back()->with('success', $message);
    }
}
