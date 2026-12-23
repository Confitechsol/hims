@extends('layouts.adminLayout')
@section('content')
<style>
    .pathology-print-header {
        display: none;
    }

    @media print {
        @page {
            size: A4;
            margin: 12mm;
        }

        body {
            margin: 0 !important;
            background: #fff !important;
            color: #000 !important;
        }

        .navbar-header,
        #sidebar,
        #searchModal,
        .footer,
        .no-print {
            display: none !important;
        }

        .main-wrapper {
            display: block !important;
            min-height: 0 !important;
        }

        .page-wrapper {
            width: 100% !important;
            min-height: 0 !important;
            margin: 0 !important;
            padding: 0 !important;
        }

        .row.justify-content-center {
            margin: 0 !important;
        }

        .row.justify-content-center > .col-md-11 {
            width: 100% !important;
            max-width: 100% !important;
            padding: 0 !important;
        }

        .card {
            margin: 0 !important;
            border: 0 !important;
            box-shadow: none !important;
        }

        .card-header {
            display: none !important;
        }

        .card-body {
            padding: 0 !important;
        }

        .pathology-print-header {
            display: block !important;
            margin-bottom: 16px;
            color: #000;
        }

        .pathology-print-header table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }

        .pathology-print-header td {
            padding: 0 5px;
            border: 0;
            vertical-align: middle;
        }

        .pathology-print-header .nabh-cell {
            width: 30%;
            text-align: center;
            font-size: 9px;
        }

        .pathology-print-header .logo-cell {
            width: 20%;
        }

        .pathology-print-header .hospital-cell {
            width: 50%;
            text-align: right;
            font-size: 9px;
            line-height: 1.2;
        }

        .pathology-print-header .hospital-cell p {
            margin: 1px 0;
        }

        .pathology-print-header h4 {
            margin: 8px 0 5px;
            text-align: center;
            font-size: 14px;
            font-weight: bold;
        }

        .pathology-print-header hr {
            margin: 0;
            border-top: 2px solid #282828;
            opacity: 1;
        }

        .table th,
        .table td {
            padding: 5px 6px !important;
            font-size: 10px;
        }

        .bill-information-row {
            margin: 24px 0 0 !important;
        }

        .bill-information-column {
            flex: 0 0 50% !important;
            width: 50% !important;
            padding: 0 8px !important;
        }

        .bill-information-column h6 {
            margin-bottom: 8px !important;
            text-align: center;
        }

        .bill-information-table {
            width: 100%;
            table-layout: fixed;
        }

        .bill-information-table th {
            width: 40% !important;
        }

        .bill-information-table td {
            width: 60% !important;
            overflow-wrap: anywhere;
        }

        .test-details-table {
            width: 100%;
            table-layout: fixed;
        }

        .test-details-table th:nth-child(1),
        .test-details-table td:nth-child(1) {
            width: 6%;
            text-align: center;
        }

        .test-details-table th:nth-child(2),
        .test-details-table td:nth-child(2) {
            width: 29%;
            text-align: left;
            overflow-wrap: anywhere;
        }

        .test-details-table th:nth-child(3),
        .test-details-table td:nth-child(3) {
            width: 12%;
            text-align: center;
        }

        .test-details-table th:nth-child(4),
        .test-details-table td:nth-child(4) {
            width: 20%;
            text-align: center;
        }

        .test-details-table th:nth-child(5),
        .test-details-table td:nth-child(5) {
            width: 12%;
            text-align: center;
        }

        .test-details-table th:nth-child(6),
        .test-details-table td:nth-child(6) {
            width: 21%;
            text-align: right;
            white-space: nowrap;
        }

        .bill-total-table {
            width: 100%;
            table-layout: fixed;
        }

        .bill-total-table th {
            width: 58%;
            text-align: left;
        }

        .bill-total-table td {
            width: 42%;
            text-align: right;
            white-space: nowrap;
        }

        .row {
            break-inside: avoid;
        }
    }
</style>

<div class="row justify-content-center">
    <div class="col-md-11">
        <div class="card shadow-sm border-0 mt-4">
            <div class="card-header" style="background: linear-gradient(-90deg, #75009673 0%, #CB6CE673 100%)">
                <h5 class="mb-0" style="color: #750096">
                    <i class="fas fa-eye me-2"></i>Pathology Bill Details
                </h5>
            </div>
            <div class="card-body">
                <div class="pathology-print-header">
                    <table>
                        <tr>
                            <td class="nabh-cell">
                                @if (file_exists(public_path('assets/images/nabh-logo.png')))
                                    <img src="{{ asset('assets/images/nabh-logo.png') }}" alt="NABH" style="height: 55px; width: auto;">
                                @endif
                                <p style="margin: 2px 0 0;">NABH/PESHCO-2018-3150/L-03</p>
                            </td>
                            <td class="logo-cell">
                                @if (file_exists(public_path('assets/images/logo.webp')))
                                    <img src="{{ asset('assets/images/logo.webp') }}" alt="Hospital logo" style="height: 45px; width: auto;">
                                @endif
                            </td>
                            <td class="hospital-cell">
                                <p><strong>{{ $hospital->name ?? 'Hospital Name' }}</strong></p>
                                <p>{{ $hospital->address ?? 'Hospital Address' }}</p>
                                <p>Phone - {{ $hospital->phone ?? 'Phone Number' }}</p>
                                @if (!empty($hospital->hospital_landline_1) || !empty($hospital->hospital_landline_2))
                                    <p>
                                        Landline -
                                        {{ $hospital->hospital_landline_1 ?? '' }}{{ !empty($hospital->hospital_landline_1) && !empty($hospital->hospital_landline_2) ? ', ' : '' }}{{ $hospital->hospital_landline_2 ?? '' }}
                                    </p>
                                @endif
                                <p>E-mail: {{ $hospital->email ?? 'Email' }}</p>
                            </td>
                        </tr>
                    </table>
                    <h4>PATHOLOGY BILL</h4>
                    <hr>
                </div>

                <div class="row mb-3 no-print">
                    <div class="col-md-6">
                        <a href="{{ route('pathology.billing.index') }}" class="btn btn-secondary">
                            <i class="ti ti-arrow-left me-1"></i>Back to List
                        </a>
                    </div>
                    <div class="col-md-6 text-end">
                        <a href="{{ route('pathology.billing.edit', $bill->id) }}" class="btn btn-warning text-white me-2">
                            <i class="ti ti-edit me-1"></i>Edit
                        </a>
                        <button class="btn btn-primary" onclick="window.print()">
                            <i class="ti ti-printer me-1"></i>Print
                        </button>
                    </div>
                </div>

                <div class="row bill-information-row">
                    <div class="col-md-6 bill-information-column">
                        <h6 class="mb-3">Patient Information</h6>
                        <table class="table table-bordered bill-information-table">
                            <tr>
                                <th width="40%">Patient Name:</th>
                                <td>{{ $bill->patient->patient_name ?? '-' }}</td>
                            </tr>
                            <tr>
                                <th>Patient ID:</th>
                                <td>{{ $bill->patient_id }}</td>
                            </tr>
                            <tr>
                                <th>Mobile No:</th>
                                <td>{{ $bill->patient->mobileno ?? '-' }}</td>
                            </tr>
                            <tr>
                                <th>{{ $caseReferenceLabel }}:</th>
                                <td>{{ $caseReferenceNumber }}</td>
                            </tr>
                        </table>
                    </div>

                    <div class="col-md-6 bill-information-column">
                        <h6 class="mb-3">Bill Information</h6>
                        <table class="table table-bordered bill-information-table">
                            <tr>
                                <th width="40%">Bill No:</th>
                                <td>PATB{{ str_pad($bill->id, 2, '0', STR_PAD_LEFT) }}</td>
                            </tr>
                            <tr>
                                <th>Reporting Date:</th>
                                <td>{{ date('m/d/Y h:i A', strtotime($bill->date)) }}</td>
                            </tr>
                            <tr>
                                <th>Reference Doctor:</th>
                                <td>{{ $bill->doctor_name ?? '-' }}</td>
                            </tr>
                            @if($bill->organisation_id && $bill->organisation)
                            <tr>
                                <th>TPA:</th>
                                <td>
                                    <span class="badge bg-info">{{ $bill->organisation->organisation_name }}</span>
                                    @if($bill->organisation->code)
                                        <small class="text-muted">({{ $bill->organisation->code }})</small>
                                    @endif
                                </td>
                            </tr>
                            @endif
                            @if($bill->note)
                            <tr>
                                <th>Note:</th>
                                <td>{{ $bill->note }}</td>
                            </tr>
                            @endif
                        </table>
                    </div>
                </div>

                @if($bill->reports && $bill->reports->count() > 0)
                <div class="row mt-4">
                    <div class="col-12">
                        <h6 class="mb-3">Tests</h6>
                        <div class="table-responsive">
                            <table class="table table-bordered test-details-table">
                                <thead>
                                    <tr>
                                        <th>#</th>
                                        <th>Test Name</th>
                                        <th>Report Days</th>
                                        <th>Report Date</th>
                                        <th>Tax (%)</th>
                                        <th>Amount (INR)</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($bill->reports as $index => $report)
                                    <tr @if(!empty($report->is_cancelled)) style="background:#f8d7da;" @endif>
                                        <td>{{ $index + 1 }}</td>
                                        <td>
                                            {{ $report->pathology->test_name ?? '-' }}
                                            @if(!empty($report->is_cancelled))
                                                <span class="badge bg-danger">Cancelled</span>
                                            @endif
                                        </td>
                                        <td>{{ $report->pathology->report_days ?? '-' }}</td>
                                        <td>{{ $report->reporting_date ? date('m/d/Y', strtotime($report->reporting_date)) : '-' }}</td>
                                        <td>{{ number_format($report->tax_percentage ?? 0, 2) }}%</td>
                                        <td>₹{{ number_format($report->apply_charge ?? 0, 2) }}</td>
                                    </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
                @endif

                <div class="row mt-4">
                    <div class="col-md-6 offset-md-6">
                        <div class="card">
                            <div class="card-body">
                                <table class="table bill-total-table">
                                    <tr>
                                        <th>Total Amount:</th>
                                        <td class="text-end">₹{{ number_format($bill->total ?? 0, 2) }}</td>
                                    </tr>
                                    <tr>
                                        <th>Discount:</th>
                                        <td class="text-end">₹{{ number_format($bill->discount ?? 0, 2) }} ({{ number_format($bill->discount_percentage ?? 0, 2) }}%)</td>
                                    </tr>
                                    <tr>
                                        <th>Tax:</th>
                                        <td class="text-end">₹{{ number_format($bill->tax ?? 0, 2) }}</td>
                                    </tr>
                                    <tr class="fw-bold">
                                        <th>Net Amount:</th>
                                        <td class="text-end">₹{{ number_format($bill->net_amount ?? 0, 2) }}</td>
                                    </tr>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

