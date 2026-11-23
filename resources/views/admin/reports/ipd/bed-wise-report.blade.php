@extends('layouts.adminLayout')
@section('content')

<div class="row justify-content-center">
    <div class="col-md-11">
        <div class="card shadow-sm border-0 mt-4">
            <div class="card-header" style="background: linear-gradient(-90deg, #75009673 0%, #CB6CE673 100%)">
                <div class="d-flex justify-content-between align-items-center">
                    <h5 class="mb-0" style="color: #750096"><i class="fas fa-bed me-2"></i> Bed Wise Report</h5>
                    <a href="{{ route('ipd.reports') }}" class="text-white fw-bold">
                        <i class="fa-solid fa-angles-left text-white"></i> IPD Reports
                    </a>
                </div>
            </div>
            <div class="card-body">
                @if(!empty($error))
                    <div class="alert alert-danger mb-3">{{ $error }}</div>
                @endif
                @if(session('error'))
                    <div class="alert alert-danger mb-3">{{ session('error') }}</div>
                @endif
                @if(session('success'))
                    <div class="alert alert-success mb-3">{{ session('success') }}</div>
                @endif

                <form action="{{ route('reports.bed-wise') }}" method="GET" id="bedWiseReportForm">
                    <div class="row align-items-end gy-3">
                        <div class="col-md-3">
                            <label class="form-label">Date From <span class="text-danger">*</span></label>
                            <input type="date" name="date_from" id="date_from" class="form-control"
                                value="{{ $dateFrom }}" max="{{ date('Y-m-d') }}" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Date To <span class="text-danger">*</span></label>
                            <input type="date" name="date_to" id="date_to" class="form-control"
                                value="{{ $dateTo }}" max="{{ date('Y-m-d') }}" required>
                        </div>
                        <div class="col-md-6 d-flex gap-2 align-items-end flex-wrap">
                            <button type="submit" class="btn btn-primary btn-sm" id="bedWiseSearchBtn">
                                <i class="fas fa-search me-1"></i> Search
                            </button>
                            <a href="{{ route('reports.bed-wise') }}" class="btn btn-secondary btn-sm">Reset</a>
                        </div>
                    </div>
                    <p class="text-muted small mt-2 mb-0">
                        Shows occupied bed days and bed charge amount from day-wise bed billing for the selected period
                        (max {{ \App\Services\BedWiseReportService::MAX_RANGE_DAYS }} days).
                    </p>
                </form>
            </div>
        </div>
    </div>

    @if($result)
    <div class="col-md-11 mt-3">
        <div class="card shadow-sm border-0">
            <div class="card-header bg-light d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    <h6 class="mb-0">
                        {{ $result['company_name'] ?? 'Hospital' }} — Bed Wise Report
                    </h6>
                    <small class="text-muted">
                        {{ \Carbon\Carbon::parse($result['date_from'])->format('d/m/Y') }}
                        to
                        {{ \Carbon\Carbon::parse($result['date_to'])->format('d/m/Y') }}
                        @if(($result['row_count'] ?? 0) > 0)
                            · {{ $result['row_count'] }} bed(s)
                        @endif
                    </small>
                </div>
                <div class="d-flex gap-2">
                    <form action="{{ route('reports.bed-wise.excel') }}" method="GET" class="d-inline">
                        <input type="hidden" name="date_from" value="{{ $result['date_from'] }}">
                        <input type="hidden" name="date_to" value="{{ $result['date_to'] }}">
                        <button type="submit" class="btn btn-success btn-sm">
                            <i class="ti ti-file-spreadsheet me-1"></i> Export Excel
                        </button>
                    </form>
                    <form action="{{ route('reports.bed-wise.pdf') }}" method="GET" class="d-inline">
                        <input type="hidden" name="date_from" value="{{ $result['date_from'] }}">
                        <input type="hidden" name="date_to" value="{{ $result['date_to'] }}">
                        <button type="submit" class="btn btn-danger btn-sm">
                            <i class="ti ti-file-text me-1"></i> Export PDF
                        </button>
                    </form>
                </div>
            </div>
            <div class="card-body">
                <div class="row mb-3 g-3">
                    <div class="col-md-6">
                        <div class="border rounded p-3 bg-light h-100">
                            <div class="text-muted small">Total Occupied Days</div>
                            <div class="fs-4 fw-semibold">{{ number_format($result['totals']['total_occupied_days']) }}</div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="border rounded p-3 bg-light h-100">
                            <div class="text-muted small">Total Amount</div>
                            <div class="fs-4 fw-semibold">₹ {{ number_format($result['totals']['total_amount'], 2) }}</div>
                        </div>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table table-bordered table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th style="width: 50%;">Bed Name</th>
                                <th class="text-end" style="width: 25%;">Total Occupied Days</th>
                                <th class="text-end" style="width: 25%;">Total Amount (₹)</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($result['rows'] as $row)
                                <tr>
                                    <td>{{ $row['bed_name'] }}</td>
                                    <td class="text-end">{{ number_format($row['total_occupied_days']) }}</td>
                                    <td class="text-end">{{ number_format($row['total_amount'], 2) }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="3" class="text-center text-muted py-4">
                                        No bed occupancy found for the selected date range.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                        @if(($result['row_count'] ?? 0) > 0)
                            <tfoot>
                                <tr class="table-secondary fw-bold">
                                    <td>Total</td>
                                    <td class="text-end">{{ number_format($result['totals']['total_occupied_days']) }}</td>
                                    <td class="text-end">{{ number_format($result['totals']['total_amount'], 2) }}</td>
                                </tr>
                            </tfoot>
                        @endif
                    </table>
                </div>
            </div>
        </div>
    </div>
    @endif
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var form = document.getElementById('bedWiseReportForm');
    var btn = document.getElementById('bedWiseSearchBtn');
    if (!form || !btn) {
        return;
    }
    form.addEventListener('submit', function (e) {
        var from = document.getElementById('date_from');
        var to = document.getElementById('date_to');
        if (from && to && from.value && to.value && from.value > to.value) {
            e.preventDefault();
            alert('Date To must be on or after Date From.');
            return;
        }
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Loading...';
    });
});
</script>

@endsection
