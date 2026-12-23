<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Money Receipt / Invoice - {{ $receipt->receipt_no }}</title>
    @php
        $isIpdLetterhead = ($partPaymentLetterhead ?? 'opd') === 'ipd';
        $amount = (float) ($receiptTotals['amount'] ?? $receipt->amount ?? 0);
        $discount = (float) ($receiptTotals['discount'] ?? $receipt->discount ?? 0);
        $tds = (float) ($receiptTotals['tds'] ?? $receipt->tds ?? 0);
        $paidAmount = max(0, $amount - $discount - $tds);
        $billTotal = (float) ($partPaymentBillTotal ?? $amount);
        $caseNo = $receipt->final_bill_no
            ?? ($receipt->ipd->ipd_no ?? ($receipt->opd->opd_no ?? '-'));
        $items = $partPaymentItems ?? [];
        $clinicAddress = $isIpdLetterhead
            ? ($hospital->address ?? '')
            : ($opdPartPaymentAddress ?? '13 Lala Lajpat Rai Sarani (Elgin Road), Kolkata - 700020');
    @endphp
    <style>
        @page {
            size: A4 portrait;
            margin: {{ $isIpdLetterhead ? '18mm 14mm 16mm 14mm' : '16mm 14mm' }};
        }

        body {
            color: #111;
            background: #fff;
            font-family: DejaVu Sans, sans-serif;
            font-size: 10px;
        }

        table {
            border-collapse: collapse;
            width: 100%;
        }

        .header td {
            vertical-align: middle;
        }

        .hospital {
            text-align: center;
        }

        .hospital-name {
            font-size: 16px;
            font-weight: bold;
        }

        .ipd-letterhead .hospital-name {
            font-size: 13px;
        }

        .title {
            font-size: 14px;
            font-weight: bold;
            text-align: center;
            padding: 8px 0 2px;
        }

        .paid {
            font-size: 14px;
            font-weight: bold;
            text-align: center;
            padding-bottom: 8px;
        }

        .details td {
            width: 50%;
            padding: 3px 4px;
            vertical-align: top;
        }

        .items {
            margin-top: 12px;
        }

        .items th,
        .items td {
            border: 1px solid #444;
            padding: 6px;
            text-align: left;
        }

        .items th {
            font-weight: bold;
        }

        .amount {
            text-align: right !important;
            white-space: nowrap;
        }

        .totals {
            width: 38%;
            margin-left: auto;
            margin-top: 6px;
        }

        .totals td {
            padding: 3px 5px;
        }

        .totals td:last-child {
            text-align: right;
            white-space: nowrap;
        }

        .payment {
            margin-top: 8px;
            border-top: 1px solid #444;
            padding-top: 6px;
        }

        .footer {
            border-top: 1px solid #444;
            margin-top: 14px;
            padding-top: 6px;
            font-size: 9px;
        }

        .rule {
            border-top: 2px solid #282828;
            margin: 6px 0 8px;
        }
    </style>
</head>
<body>
    @if($isIpdLetterhead)
        <table class="header ipd-letterhead">
            <tr>
                <td style="width: 28%; text-align: center;">
                    @if (file_exists(public_path('assets/images/nabh-logo.png')))
                        <img src="{{ public_path('assets/images/nabh-logo.png') }}" alt="NABH" style="height: 58px;">
                    @endif
                    <div style="font-size: 8px;">NABH/PESHCO-2018-3150/L-03</div>
                </td>
                <td style="width: 22%;">
                    @if (file_exists(public_path('assets/images/logo.webp')))
                        <img src="{{ public_path('assets/images/logo.webp') }}" alt="Logo" style="height: 48px;">
                    @endif
                </td>
                <td style="width: 50%; text-align: right; font-size: 9px; line-height: 1.25;">
                    <div class="hospital-name">{{ $hospital->name ?? 'Hospital Name' }}</div>
                    <div>{{ $hospital->address ?? '' }}</div>
                    <div>Phone - {{ $hospital->phone ?? '' }}</div>
                    @if(!empty($hospital->hospital_landline_1) || !empty($hospital->hospital_landline_2))
                        <div>Landline -
                            {{ $hospital->hospital_landline_1 ?? '' }}@if(!empty($hospital->hospital_landline_1) && !empty($hospital->hospital_landline_2)), @endif{{ $hospital->hospital_landline_2 ?? '' }}
                        </div>
                    @endif
                    <div>E-mail: {{ $hospital->email ?? '' }}</div>
                    <div style="margin-top: 4px;"><strong>Receipt No.</strong> {{ $receipt->receipt_no }}</div>
                </td>
            </tr>
        </table>
        <div class="rule"></div>
    @else
        <table class="header">
            <tr>
                <td style="width: 20%;">
                    @if (file_exists(public_path('assets/images/logo.webp')))
                        <img src="{{ public_path('assets/images/logo.webp') }}" alt="Logo" style="max-width: 120px; max-height: 55px;">
                    @endif
                </td>
                <td class="hospital">
                    <div class="hospital-name">{{ $hospital->name ?? 'Hospital Name' }}</div>
                    <div>{{ $clinicAddress }}</div>
                    <div>
                        @if($hospital->phone ?? false)Phone: {{ $hospital->phone }}@endif
                        @if($hospital->email ?? false) | {{ $hospital->email }}@endif
                    </div>
                </td>
                <td style="width: 20%; text-align: right;">
                    <strong>Receipt No.</strong><br>{{ $receipt->receipt_no }}
                </td>
            </tr>
        </table>
    @endif

    <div class="title">Money Receipt / Invoice</div>
    <div class="paid">PAID</div>

    <table class="details">
        <tr>
            <td><strong>Case No.:</strong> {{ $caseNo }}</td>
            <td><strong>Receipt Date:</strong> {{ $receipt->payment_date ? \Carbon\Carbon::parse($receipt->payment_date)->format('d/m/Y H:i:s') : '-' }}</td>
        </tr>
        <tr>
            <td><strong>Patient Name:</strong> {{ $receipt->patient->patient_name ?? '-' }}</td>
            <td><strong>Phone:</strong> {{ $receipt->patient->mobileno ?? '-' }}</td>
        </tr>
        <tr>
            <td><strong>Address:</strong> {{ $receipt->patient->address ?? '-' }}</td>
            <td><strong>Age / Sex:</strong> {{ $receipt->patient->age ?? '-' }}{{ $receipt->patient && $receipt->patient->gender ? ' / ' . $receipt->patient->gender : '' }}</td>
        </tr>
    </table>

    <table class="items">
        <thead>
            <tr>
                <th style="width: 8%;">Sl. No.</th>
                <th>Test Name</th>
                <th style="width: 16%;">Test Code</th>
                <th style="width: 20%;">Delivery Date</th>
                <th class="amount" style="width: 18%;">Amount (Rs.)</th>
            </tr>
        </thead>
        <tbody>
            @forelse($items as $index => $item)
                <tr>
                    <td>{{ $index + 1 }}</td>
                    <td @if(str_contains($item['name'], 'CANCELLED')) style="background:#f8d7da;" @endif>{{ $item['name'] }}</td>
                    <td>{{ $item['code'] ?: '-' }}</td>
                    <td>{{ $item['delivery'] ?: '-' }}</td>
                    <td class="amount">{{ number_format((float) $item['amount'], 2) }}</td>
                </tr>
            @empty
                <tr>
                    <td>1</td>
                    <td>{{ $receipt->receipt_type }}</td>
                    <td>-</td>
                    <td>-</td>
                    <td class="amount">{{ number_format($amount, 2) }}</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    @php $allocationLines = $receiptLines ?? collect(); @endphp
    @if($allocationLines->count() > 1)
    <table class="items" style="margin-top: 10px;">
        <thead>
            <tr>
                <th>Bill allocation</th>
                <th class="amount" style="width: 22%;">Collected (Rs.)</th>
            </tr>
        </thead>
        <tbody>
            @foreach($allocationLines as $allocationLine)
                <tr>
                    <td>{{ $allocationLine->note ?: ('Line #'.$allocationLine->id) }}</td>
                    <td class="amount">{{ number_format((float) ($allocationLine->amount ?? 0), 2) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    @endif

    <table class="totals">
        <tr>
            <td><strong>Total Amount</strong></td>
            <td>{{ number_format($billTotal, 2) }}</td>
        </tr>
        @if($discount > 0)
        <tr>
            <td>Discount</td>
            <td>{{ number_format($discount, 2) }}</td>
        </tr>
        @endif
        @if($tds > 0)
        <tr>
            <td>TDS</td>
            <td>{{ number_format($tds, 2) }}</td>
        </tr>
        @endif
        <tr>
            <td><strong>Paid Amount</strong></td>
            <td><strong>{{ number_format($paidAmount, 2) }}</strong></td>
        </tr>
    </table>

    <div class="payment">
        <strong>Payment Type:</strong> {{ strtoupper($receipt->payment_mode ?? 'CASH') }}
        <br><strong>Amount in Words:</strong> {{ \App\Helpers\NumberToWords::convert($paidAmount) }}
    </div>

    <div class="footer">
        <strong>Received By:</strong> {{ $receipt->receiver->username ?? Auth::user()->username ?? '-' }}
        <span style="float: right;">Printed: {{ now()->format('d/m/Y H:i:s') }}</span>
    </div>
</body>
</html>
