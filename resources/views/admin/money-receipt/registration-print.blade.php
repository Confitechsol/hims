<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Money Receipt / Invoice - {{ $receipt->receipt_no }}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 22mm 14mm;
        }

        body {
            color: #111;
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
            font-size: 18px;
            font-weight: bold;
        }

        .title {
            font-size: 14px;
            font-weight: bold;
            text-align: center;
            padding: 8px 0;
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
    </style>
</head>
<body>
    @php
        $amount = (float) ($receipt->amount ?? 0);
        $discount = (float) ($receipt->discount ?? 0);
        $tds = (float) ($receipt->tds ?? 0);
        $paidAmount = max(0, $amount - $discount - $tds);
        $caseNo = $receipt->final_bill_no
            ?? ($receipt->ipd->ipd_no ?? ($receipt->opd->opd_no ?? '-'));
    @endphp

    <table class="header">
        <tr>
            <td style="width: 20%;">
                @if (file_exists(public_path('assets/images/logo.webp')))
                    <img src="{{ public_path('assets/images/logo.webp') }}" alt="Logo" style="max-width: 120px; max-height: 55px;">
                @endif
            </td>
            <td class="hospital">
                <div class="hospital-name">{{ $hospital->name ?? 'Hospital Name' }}</div>
                <div>{{ $hospital->address ?? '' }}</div>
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
            <tr>
                <td>1</td>
                <td>{{ $receipt->receipt_type }}</td>
                <td>-</td>
                <td>-</td>
                <td class="amount">{{ number_format($amount, 2) }}</td>
            </tr>
        </tbody>
    </table>

    <table class="totals">
        <tr>
            <td><strong>Total Amount</strong></td>
            <td>{{ number_format($amount, 2) }}</td>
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
