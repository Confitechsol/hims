<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Bed Wise Report</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; margin: 16px; color: #222; }
        h2 { margin: 0 0 4px 0; font-size: 16px; text-align: center; }
        .meta { margin-bottom: 12px; text-align: center; font-size: 10px; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        thead { display: table-header-group; }
        th, td { border: 1px solid #333; padding: 6px 8px; word-wrap: break-word; }
        th { background: #f0f0f0; font-weight: bold; }
        .text-right { text-align: right; }
        .totals-row { background: #f0f0f0; font-weight: bold; }
        .empty { text-align: center; padding: 18px; color: #666; }
        .col-name { width: 50%; }
        .col-days { width: 25%; }
        .col-amount { width: 25%; }
    </style>
</head>
<body>
    @if(!empty($hospital?->name) || !empty($result['company_name']))
        <div style="text-align:center; font-weight:bold; font-size:13px; margin-bottom:4px;">
            {{ $hospital->name ?? $result['company_name'] }}
        </div>
    @endif
    <h2>Bed Wise Report</h2>
    <div class="meta">
        <strong>Period:</strong>
        {{ \Carbon\Carbon::parse($result['date_from'])->format('d/m/Y') }}
        to
        {{ \Carbon\Carbon::parse($result['date_to'])->format('d/m/Y') }}
        @if(!empty($hospital?->phone))
            | Phone: {{ $hospital->phone }}
        @endif
    </div>

    <table>
        <colgroup>
            <col class="col-name">
            <col class="col-days">
            <col class="col-amount">
        </colgroup>
        <thead>
            <tr>
                <th class="col-name">Bed Name</th>
                <th class="col-days text-right">Total Occupied Days</th>
                <th class="col-amount text-right">Total Amount (Rs.)</th>
            </tr>
        </thead>
        <tbody>
            @forelse($result['rows'] as $row)
                <tr>
                    <td>{{ $row['bed_name'] }}</td>
                    <td class="text-right">{{ number_format($row['total_occupied_days']) }}</td>
                    <td class="text-right">{{ number_format($row['total_amount'], 2) }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="3" class="empty">No bed occupancy found for the selected date range.</td>
                </tr>
            @endforelse
            @if(($result['row_count'] ?? 0) > 0)
                <tr class="totals-row">
                    <td>Total</td>
                    <td class="text-right">{{ number_format($result['totals']['total_occupied_days']) }}</td>
                    <td class="text-right">{{ number_format($result['totals']['total_amount'], 2) }}</td>
                </tr>
            @endif
        </tbody>
    </table>
</body>
</html>
